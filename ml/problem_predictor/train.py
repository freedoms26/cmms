"""Trains the candidates, picks one on training data only, tests it once, and predicts."""

import math
from collections import Counter
from datetime import timedelta

import numpy as np
import pandas as pd
from sklearn.compose import ColumnTransformer
from sklearn.ensemble import HistGradientBoostingClassifier, RandomForestClassifier
from sklearn.linear_model import LogisticRegression
from sklearn.model_selection import ParameterGrid
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder, StandardScaler

from . import ALGORITHM_VERSION, MIN_TYPE_PMS, SEED, TOP, evaluate
from .features import CATEGORICAL, FEATURES, NUMERIC, History, pm_rows, rows_for

TEST_FRACTION = 0.2
CV_FOLDS = 4
STORED_PER_MACHINE = 10
IMPORTANCE_REPEATS = 5

# Simplest first: a tie goes to the earlier candidate.
CANDIDATES = [
    ("Logistic Regression", lambda **p: LogisticRegression(max_iter=5000, **p),
     {"C": [0.03, 0.1, 0.3, 1.0]}),
    ("Random Forest", lambda **p: RandomForestClassifier(n_estimators=300, random_state=SEED, n_jobs=1, **p),
     {"max_depth": [3, 5], "min_samples_leaf": [5, 15]}),
    ("Gradient Boosting", lambda **p: HistGradientBoostingClassifier(
        max_iter=150, min_samples_leaf=20, early_stopping=False, random_state=SEED, **p),
     {"learning_rate": [0.03, 0.1], "max_depth": [2, 3]}),
]


def build(factory, params):
    encode = ColumnTransformer([
        ("category", OneHotEncoder(handle_unknown="ignore", sparse_output=False), CATEGORICAL),
        ("number", StandardScaler(), NUMERIC),
    ])
    return Pipeline([("encode", encode), ("model", factory(**params))])


def predict(model, frame):
    return model.predict_proba(frame[FEATURES])[:, 1]


def readiness(data):
    finished = Counter(pm["type"] for pm in data.pms)
    machines = Counter(m["type"] for m in data.machines)

    return [
        {"type": kind, "pm_count": finished[kind], "required": MIN_TYPE_PMS,
         "eligible": finished[kind] >= MIN_TYPE_PMS and kind in data.catalog, "machines": machines[kind]}
        for kind in sorted(set(finished) | set(machines))
    ]


def split(data, eligible):
    """Newest PMs of the eligible types are the test set. A day is never cut in two."""
    pool = sorted((pm for pm in data.pms if pm["type"] in eligible), key=lambda pm: (pm["started_on"], pm["pm_id"]))
    if not pool:
        return [], [], None

    cutoff = pool[len(pool) - math.ceil(len(pool) * TEST_FRACTION)]["started_on"]
    test = [pm for pm in pool if pm["started_on"] >= cutoff]
    train = [pm for pm in data.pms if pm["completed_on"] < cutoff and pm["type"] in data.catalog]

    return train, test, cutoff


def time_folds(train, frame, folds=CV_FOLDS):
    """Expanding window: each fold learns only from PMs completed before its first day."""
    ordered = sorted(train, key=lambda pm: (pm["started_on"], pm["pm_id"]))
    days = sorted({pm["started_on"] for pm in ordered})
    position, block_of = 0, {}

    for day in days:
        count = sum(1 for pm in ordered if pm["started_on"] == day)
        block_of[day] = min(folds, int((position + count / 2) * (folds + 1) / len(ordered)))
        position += count

    result = []
    for block in range(1, folds + 1):
        valid = [pm for pm in ordered if block_of[pm["started_on"]] == block]
        if not valid:
            continue
        first = min(pm["started_on"] for pm in valid)
        fit_ids = {pm["pm_id"] for pm in ordered if pm["completed_on"] < first}
        fit = frame[frame.pm_id.isin(fit_ids)]
        held = frame[frame.pm_id.isin({pm["pm_id"] for pm in valid})]

        if fit.label.nunique() == 2 and held.label.sum() > 0:
            result.append((fit, held, valid))

    return result


def cross_validate(folds, factory, params):
    models, scores = [], []

    for fit, held, _ in folds:
        model = build(factory, params).fit(fit[FEATURES], fit.label)
        scores.append(evaluate.average_precision(held.label, predict(model, held)))
        models.append(model)

    return float(np.mean(scores)), models


def compare_candidates(folds):
    """Best setting per algorithm, judged by cross-validation on training data."""
    results = []

    for name, factory, grid in CANDIDATES:
        best = None
        for params in ParameterGrid(grid):
            score, models = cross_validate(folds, factory, params)
            if best is None or score > best["cv_average_precision"]:
                best = {"name": name, "params": params, "cv_average_precision": score,
                        "factory": factory, "models": models}

        counts = []
        for model, (_, held, valid) in zip(best["models"], folds):
            held = held.assign(score=predict(model, held))
            held["rank"] = evaluate.ranks(held, "score")
            counts += evaluate.per_pm_counts(held, "rank", valid)
        best["cv"] = evaluate.ranking_metrics(counts)
        results.append(best)

    return results


def importance(folds, models):
    """Drop in validation average precision when one variable is shuffled."""
    rng = np.random.default_rng(SEED)
    drops = {feature: [] for feature in FEATURES}

    for model, (_, held, _) in zip(models, folds):
        base = evaluate.average_precision(held.label, predict(model, held))
        for feature in FEATURES:
            for _ in range(IMPORTANCE_REPEATS):
                shuffled = held[FEATURES].copy()
                shuffled[feature] = rng.permutation(shuffled[feature].to_numpy())
                drops[feature].append(base - evaluate.average_precision(held.label, predict(model, shuffled)))

    ranked = [{"feature": f, "drop": float(np.mean(v))} for f, v in drops.items()]
    return sorted(ranked, key=lambda item: -item["drop"])


def score_split(model, frame, pms):
    """Model, plain per-type frequency (the baseline) and the pooled statistical engine, on the same rows."""
    frame = frame.assign(probability=predict(model, frame))
    frame["rank"] = evaluate.ranks(frame, "probability")
    frame["baseline_rank"] = evaluate.ranks(frame, "type_rate")
    frame["statistical_rank"] = evaluate.ranks(frame, "smoothed_rate")

    model_counts = evaluate.per_pm_counts(frame, "rank", pms)
    baseline_counts = evaluate.per_pm_counts(frame, "baseline_rank", pms)
    statistical_counts = evaluate.per_pm_counts(frame, "statistical_rank", pms)
    metrics = {
        "model": {**evaluate.ranking_metrics(model_counts),
                  **evaluate.score_metrics(frame.label, frame.probability),
                  **evaluate.probability_metrics(frame.label, frame.probability)},
        "baseline": {**evaluate.ranking_metrics(baseline_counts),
                     **evaluate.score_metrics(frame.label, frame.type_rate)},
        "statistical": {**evaluate.ranking_metrics(statistical_counts),
                        **evaluate.score_metrics(frame.label, frame.smoothed_rate)},
    }

    return frame, metrics, model_counts, baseline_counts, statistical_counts


def dataset_rows(frame, split_name):
    return [
        {"split": split_name, "pm_id": int(r.pm_id), "machine_id": int(r.machine_id), "machine_type": r.machine_type,
         "pm_date": r.pm_date.isoformat(), "problem_key": r.problem, "problem": r.problem_name,
         "finding": r.finding, "actual": bool(r.label), "probability": round(float(r.probability), 4),
         "rank": int(r.rank), "baseline_rank": int(r.baseline_rank), "statistical_rank": int(r.statistical_rank)}
        for r in frame.itertuples()
    ]


def current_predictions(data, model, eligible):
    """Top problems for every active machine of an eligible type, as of today."""
    as_of = data.generated_on + timedelta(days=1)
    history = History(data, as_of)
    rows = []

    for machine in data.machines:
        if machine["type"] in eligible:
            rows += rows_for(data, history, machine["id"], machine["type"], as_of)

    if not rows:
        return []

    frame = pd.DataFrame(rows).assign(pm_id=lambda f: f.machine_id)
    frame["probability"] = predict(model, frame)
    frame["rank"] = evaluate.ranks(frame, "probability")
    frame["baseline_rank"] = evaluate.ranks(frame, "type_rate")
    kept = frame[(frame["rank"] <= STORED_PER_MACHINE) | (frame["baseline_rank"] <= TOP)]

    return [
        {"machine_id": int(r["machine_id"]), "problem_id": int(r["problem_id"]), "problem_key": r["problem"],
         "problem": r["problem_name"],
         "finding_id": None if pd.isna(r["finding_id"]) else int(r["finding_id"]),
         "finding": r["finding"], "probability": round(float(r["probability"]), 4),
         "rank": int(r["rank"]), "baseline_rank": int(r["baseline_rank"]),
         "type_hits": int(r["type_hits"]), "type_pm_count": int(r["type_pm_count"]),
         "oil_context": r["oil_context"]}
        for r in kept.sort_values(["machine_id", "rank"]).to_dict("records")
    ]


def insufficient(base, reason):
    return {**base, "status": "INSUFFICIENT_DATA", "reason": reason}


def run(data):
    ready = readiness(data)
    eligible = {r["type"] for r in ready if r["eligible"]}
    base = {
        "algorithm_version": ALGORITHM_VERSION,
        "dataset_generated_on": data.generated_on.isoformat(),
        "finished_pm_count": len(data.pms),
        "readiness": ready,
    }

    if not eligible:
        return insufficient(base, f"No machine type has {MIN_TYPE_PMS} finished PMs yet.")

    train_pms, test_pms, cutoff = split(data, eligible)
    if not train_pms or not test_pms:
        return insufficient(base, "No earlier PMs are left to train on.")

    train = pm_rows(data, train_pms)
    test = pm_rows(data, test_pms)
    folds = time_folds(train_pms, train)
    if train.label.nunique() < 2 or not folds:
        return insufficient(base, "The training PMs span too few days for time-ordered validation.")

    candidates = compare_candidates(folds)
    champion = max(candidates, key=lambda c: c["cv_average_precision"])
    model = build(champion["factory"], champion["params"]).fit(train[FEATURES], train.label)

    train_scored, train_metrics, *_ = score_split(model, train, train_pms)
    test_scored, test_metrics, model_counts, baseline_counts, statistical_counts = score_split(model, test, test_pms)
    win_share = evaluate.bootstrap_win_share(model_counts, baseline_counts)
    gate = evaluate.release_gate(len(test_pms), test_metrics["model"], test_metrics["baseline"], win_share)
    versus_statistical = evaluate.compare(
        test_metrics["model"], test_metrics["statistical"], evaluate.bootstrap_win_share(model_counts, statistical_counts))

    baseline_folds = [evaluate.average_precision(held.label, held.type_rate) for _, held, _ in folds]

    # The served model also learns from the test PMs; the reported metrics do not.
    every_pm = [pm for pm in data.pms if pm["type"] in data.catalog]
    everything = pm_rows(data, every_pm)
    final = build(champion["factory"], champion["params"]).fit(everything[FEATURES], everything.label)

    def span(pms):
        return {"pms": len(pms), "from": min(p["started_on"] for p in pms).isoformat(),
                "to": max(p["started_on"] for p in pms).isoformat()}

    return {
        **base,
        "status": "TRAINED",
        "split": {"cutoff": cutoff.isoformat(), "train": {**span(train_pms), "rows": len(train)},
                  "test": {**span(test_pms), "rows": len(test)}},
        "champion": champion["name"],
        "candidates": [
            {"name": c["name"], "params": c["params"], "cv_average_precision": c["cv_average_precision"],
             "cv": c["cv"], "chosen": c is champion}
            for c in candidates
        ],
        "cv": {"folds": len(folds), "baseline_average_precision": float(np.mean(baseline_folds))},
        "metrics": {"train": train_metrics, "test": test_metrics},
        "gate": gate,
        "vs_statistical": versus_statistical,
        "importance": importance(folds, champion["models"]),
        "dataset_rows": dataset_rows(train_scored, "TRAIN") + dataset_rows(test_scored, "TEST"),
        "predictions": current_predictions(data, final, eligible),
    }
