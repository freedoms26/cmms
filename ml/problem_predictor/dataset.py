"""Reads the dataset exported by Laravel (PredictorData::dataset) into lookup tables."""

import re
from collections import defaultdict
from dataclasses import dataclass
from datetime import date

SCHEMA_VERSION = 1


def normalize(text):
    return re.sub(r"\s+", " ", str(text or "")).strip().lower()


def to_date(value):
    return date.fromisoformat(value[:10])


@dataclass
class Dataset:
    generated_on: date
    catalog: dict  # machine type -> {problem key: catalog item}
    findings: dict  # category -> {finding id: name}
    pms: list  # finished PMs, oldest completion first
    machines: list
    audits: dict  # machine id -> [(date, condition)]
    followups: dict  # machine id -> [(date, problem, location)]
    greasing: dict  # machine id -> [date]
    predictive: dict  # machine id -> [date]


def load(raw):
    if raw.get("schema_version") != SCHEMA_VERSION:
        raise ValueError(f"Unsupported dataset schema: {raw.get('schema_version')}")

    catalog = defaultdict(dict)
    for row in raw["catalog"]:
        catalog[row["machine_type"]][row["key"]] = row

    findings = defaultdict(dict)
    for row in raw["findings"]:
        findings[row["category"]][row["id"]] = row["name"]

    pms = [
        {**pm, "completed_on": to_date(pm["completed_on"]), "started_on": to_date(pm["started_on"])}
        for pm in raw["pms"]
    ]
    pms.sort(key=lambda pm: (pm["completed_on"], pm["pm_id"]))

    def by_machine(rows, shape):
        grouped = defaultdict(list)
        for row in rows:
            grouped[row["machine_id"]].append(shape(row))
        return grouped

    return Dataset(
        generated_on=to_date(raw["generated_at"]),
        catalog=dict(catalog),
        findings=dict(findings),
        pms=pms,
        machines=raw["machines"],
        audits=by_machine(raw["oil_audits"], lambda r: (to_date(r["date"]), r["condition"])),
        followups=by_machine(raw["oil_followups"], lambda r: (to_date(r["date"]), r["problem"], r["location"])),
        greasing=by_machine(raw["greasing_findings"], lambda r: to_date(r["date"])),
        predictive=by_machine(raw["predictive_orders"], lambda r: to_date(r["date"])),
    )
