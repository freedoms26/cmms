"""Scores rankings against what each PM recorded, and decides whether predictions may be shown."""

import numpy as np
from sklearn.metrics import average_precision_score, brier_score_loss, confusion_matrix, roc_auc_score

from . import SEED, TOP

MIN_TEST_PMS = 20
MIN_BOOTSTRAP_WIN = 0.90
BOOTSTRAP_ROUNDS = 2000


def ranks(frame, score_column):
    """1 = most likely, within each PM. Ties fall back to the problem name."""
    ordered = frame.sort_values(["pm_id", score_column, "problem"], ascending=[True, False, True])
    return (ordered.groupby("pm_id").cumcount() + 1).reindex(frame.index)


def per_pm_counts(frame, rank_column, pms):
    top = frame[frame[rank_column] <= TOP]
    counts = []

    for pm in pms:
        listed = top[top.pm_id == pm["pm_id"]]
        keys = {r["key"] for r in pm["problems"]}
        pairs = {(r["key"], r["finding_id"]) for r in pm["problems"] if r["finding_id"] is not None}
        counts.append({
            "predicted": len(listed),
            "actual": len(keys),
            "actual_pairs": len(pairs),
            "hits": sum(1 for p in listed.problem if p in keys),
            "pair_hits": sum(1 for r in listed.itertuples() if (r.problem, r.finding_id) in pairs),
        })

    return counts


def ranking_metrics(counts):
    total = {k: sum(c[k] for c in counts) for k in ("predicted", "actual", "actual_pairs", "hits", "pair_hits")}
    with_problem = [c for c in counts if c["actual"]]
    pms_hit = sum(1 for c in with_problem if c["hits"])

    def ratio(part, whole):
        return part / whole if whole else None

    return {
        "pms": len(counts),
        "hits": total["hits"],
        "actual": total["actual"],
        "predicted": total["predicted"],
        "pair_hits": total["pair_hits"],
        "actual_pairs": total["actual_pairs"],
        "pms_with_hit": pms_hit,
        "pms_with_problem": len(with_problem),
        "recall_at_5": ratio(total["hits"], total["actual"]),
        "precision_at_5": ratio(total["hits"], total["predicted"]),
        "pm_hit_rate": ratio(pms_hit, len(with_problem)),
        "pair_recall_at_5": ratio(total["pair_hits"], total["actual_pairs"]),
    }


def average_precision(labels, scores):
    return float(average_precision_score(labels, scores)) if np.any(labels) else None


def score_metrics(labels, scores):
    labels = np.asarray(labels)
    return {
        "average_precision": average_precision(labels, scores),
        "roc_auc": float(roc_auc_score(labels, scores)) if len(set(labels)) == 2 else None,
    }


def probability_metrics(labels, probabilities):
    """Accuracy sits next to "always no": most rows are negative, so accuracy alone flatters."""
    labels = np.asarray(labels)
    predicted = (np.asarray(probabilities) >= 0.5).astype(int)
    tn, fp, fn, tp = confusion_matrix(labels, predicted, labels=[0, 1]).ravel()

    return {
        "rows": int(len(labels)),
        "positives": int(labels.sum()),
        "accuracy": float((predicted == labels).mean()),
        "always_no_accuracy": float(1 - labels.mean()),
        "brier": float(brier_score_loss(labels, probabilities)),
        "confusion": {"true_negative": int(tn), "false_positive": int(fp),
                      "false_negative": int(fn), "true_positive": int(tp)},
    }


def bootstrap_win_share(model_counts, baseline_counts, rounds=BOOTSTRAP_ROUNDS):
    """Share of PM resamples in which the model finds strictly more problems than the baseline."""
    difference = np.array([m["hits"] - b["hits"] for m, b in zip(model_counts, baseline_counts)])
    if not len(difference):
        return 0.0
    picks = np.random.default_rng(SEED).integers(0, len(difference), size=(rounds, len(difference)))
    return float((difference[picks].sum(axis=1) > 0).mean())


def release_gate(test_pms, model, baseline, win_share):
    """Fixed before any result was seen. Do not loosen it to make a model pass."""

    def beats(key):
        return model[key] is not None and baseline[key] is not None and model[key] > baseline[key]

    checks = [
        {"key": "test_size", "passed": test_pms >= MIN_TEST_PMS, "value": test_pms, "required": MIN_TEST_PMS},
        {"key": "recall", "passed": beats("recall_at_5"),
         "value": model["recall_at_5"], "required": baseline["recall_at_5"]},
        {"key": "average_precision", "passed": beats("average_precision"),
         "value": model["average_precision"], "required": baseline["average_precision"]},
        {"key": "bootstrap", "passed": win_share >= MIN_BOOTSTRAP_WIN,
         "value": win_share, "required": MIN_BOOTSTRAP_WIN},
    ]

    return {"released": all(c["passed"] for c in checks), "checks": checks}


def compare(model, other, win_share):
    """Information only, never a release condition: how the model sits against another ranking."""
    return {
        "recall_model": model["recall_at_5"],
        "recall_other": other["recall_at_5"],
        "average_precision_model": model["average_precision"],
        "average_precision_other": other["average_precision"],
        "win_share": win_share,
        "model_ahead": bool(
            model["recall_at_5"] is not None and other["recall_at_5"] is not None
            and model["recall_at_5"] > other["recall_at_5"]
            and model["average_precision"] is not None and other["average_precision"] is not None
            and model["average_precision"] > other["average_precision"]
        ),
    }
