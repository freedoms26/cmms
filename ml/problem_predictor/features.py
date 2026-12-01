"""One row per (PM or machine) x catalog problem, using only data dated before `as_of`.

Measurements, spareparts, checklist and severity are absent on purpose: they are
filled during the PM being predicted, so they would leak the answer.
"""

import re
from collections import Counter

import pandas as pd

from .dataset import normalize

CONDITIONS = ["PANTAU", "HAMPIR_GARIS", "PAS_GARIS", "KRITIS", "OLI_KERUH", "GLASS_BUREM"]
CATEGORICAL = ["machine_type", "problem", "category"]
NUMERIC = (
    ["type_pm_count", "type_hits", "type_rate", "pool_pm_count", "pool_rate", "smoothed_rate",
     "oil_audits_30d", "oil_audits_60d", "oil_no_audit_60d"]
    + [f"oil_{c.lower()}_60d" for c in CONDITIONS]
    + ["oil_days_since_abnormal", "oil_followup_here", "oil_followups_since_pm",
       "greasing_since_pm", "predictive_since_pm"]
)
FEATURES = CATEGORICAL + NUMERIC

PRIOR = 10
ABNORMAL_CAP_DAYS = 90


def oil_targets(problem, location):
    """Catalog problems an Oil Audit follow-up points at."""
    problem, location = normalize(problem), normalize(location)
    capstan = re.fullmatch(r"kapstan (\d)", location)

    if capstan:
        return [f"capstan {capstan.group(1)}"] if problem in ("bocor oli", "bearing oblak") else []
    if location == "mainshaft":
        return ["mainshaft"]
    if location == "innershaft":
        return ["innershaft 1", "innershaft 2"]
    return []


class History:
    """What finished PMs had shown by a given day."""

    def __init__(self, data, as_of):
        self.catalog = data.catalog
        self.findings = data.findings
        self.type_pms = Counter()
        self.hits = Counter()  # (type, problem)
        self.own_findings = Counter()  # (type, problem, finding id)
        self.category_findings = Counter()  # (category, finding id)
        self.last_pm = {}

        for pm in data.pms:
            if pm["completed_on"] >= as_of:
                continue
            kind = pm["type"]
            self.type_pms[kind] += 1
            self.last_pm[pm["machine_id"]] = pm["completed_on"]

            for key in {row["key"] for row in pm["problems"]}:
                self.hits[kind, key] += 1

            for key, finding in {(r["key"], r["finding_id"]) for r in pm["problems"] if r["finding_id"] is not None}:
                self.own_findings[kind, key, finding] += 1
                item = self.catalog.get(kind, {}).get(key)
                if item:
                    self.category_findings[item["category"], finding] += 1

    def rates(self, kind, key):
        own_n, own_k = self.type_pms[kind], self.hits[kind, key]
        others = [t for t in self.type_pms if t != kind and key in self.catalog.get(t, {})]
        pool_n = sum(self.type_pms[t] for t in others)
        pool_rate = sum(self.hits[t, key] for t in others) / pool_n if pool_n else 0.0
        type_rate = own_k / own_n if own_n else 0.0
        borrowed = pool_rate if pool_n else type_rate

        return {
            "type_pm_count": own_n,
            "type_hits": own_k,
            "type_rate": type_rate,
            "pool_pm_count": pool_n,
            "pool_rate": pool_rate,
            "smoothed_rate": (own_k + PRIOR * borrowed) / (own_n + PRIOR),
        }

    def likely_finding(self, kind, key):
        """Frequency estimate, not machine learning: findings are too sparse to train on."""
        item = self.catalog[kind][key]
        options = self.findings.get(item["category"], {})
        category_total = sum(self.category_findings[item["category"], f] for f in options)
        if not category_total:
            return None, None

        own_total = sum(self.own_findings[kind, key, f] for f in options)

        def share(finding):
            base = self.category_findings[item["category"], finding] / category_total
            return (self.own_findings[kind, key, finding] + PRIOR * base) / (own_total + PRIOR)

        best = min(options, key=lambda f: (-share(f), f))
        return best, options[best]


def machine_signals(data, history, machine_id, as_of):
    since = history.last_pm.get(machine_id)

    def after_last_pm(day):
        return day < as_of and (since is None or day > since)

    audits = [(d, c) for d, c in data.audits.get(machine_id, []) if d < as_of]
    recent = [(d, c) for d, c in audits if (as_of - d).days <= 60]
    abnormal = [(as_of - d).days for d, c in audits if c != "OKE"]
    followups = [f for f in data.followups.get(machine_id, []) if after_last_pm(f[0])]

    signals = {
        "oil_audits_30d": sum(1 for d, _ in recent if (as_of - d).days <= 30),
        "oil_audits_60d": len(recent),
        "oil_no_audit_60d": int(not recent),
        "oil_days_since_abnormal": min(abnormal + [ABNORMAL_CAP_DAYS]),
        "oil_followups_since_pm": len({(d, p) for d, p, _ in followups}),
        "greasing_since_pm": sum(1 for d in data.greasing.get(machine_id, []) if after_last_pm(d)),
        "predictive_since_pm": sum(1 for d in data.predictive.get(machine_id, []) if after_last_pm(d)),
    }
    for condition in CONDITIONS:
        signals[f"oil_{condition.lower()}_60d"] = sum(1 for _, c in recent if c == condition)

    return signals, followups


def rows_for(data, history, machine_id, kind, as_of):
    signals, followups = machine_signals(data, history, machine_id, as_of)
    rows = []

    for key, item in sorted(data.catalog.get(kind, {}).items()):
        pointing = [(d, p, loc) for d, p, loc in followups if key in oil_targets(p, loc)]
        finding_id, finding = history.likely_finding(kind, key)
        rows.append({
            "machine_id": machine_id,
            "machine_type": kind,
            "problem": key,
            "category": item["category"],
            "problem_id": item["problem_id"],
            "problem_name": item["name"],
            "finding_id": finding_id,
            "finding": finding,
            "oil_context": sorted({f"{d.isoformat()}: {p}, {loc}" for d, p, loc in pointing}),
            "oil_followup_here": len(pointing),
            **history.rates(kind, key),
            **signals,
        })

    return rows


def pm_rows(data, pms):
    """Labelled rows for finished PMs, each built as of the day its work started."""
    histories, rows = {}, []

    for pm in pms:
        as_of = pm["started_on"]
        history = histories.setdefault(as_of, History(data, as_of))
        recorded = {row["key"] for row in pm["problems"]}

        for row in rows_for(data, history, pm["machine_id"], pm["type"], as_of):
            rows.append({**row, "pm_id": pm["pm_id"], "pm_date": as_of, "label": int(row["problem"] in recorded)})

    return pd.DataFrame(rows)
