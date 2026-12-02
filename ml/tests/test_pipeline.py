import json
import random
from datetime import date, timedelta

import pytest

from problem_predictor import dataset, evaluate, features, train

PROBLEMS = ["belt a", "belt b", "capstan 1", "capstan 2", "capstan 3", "level wind", "spool", "motor"]


def raw_dataset(pm_count=60, seed=1, small_type_pms=4):
    rng = random.Random(seed)
    rates = dict(zip(PROBLEMS, [0.7, 0.55, 0.4, 0.3, 0.2, 0.1, 0.05, 0.05]))
    pms = []

    for i in range(pm_count + small_type_pms):
        kind = "BIG" if i % ((pm_count + small_type_pms) // max(small_type_pms, 1)) else "SMALL"
        if small_type_pms == 0:
            kind = "BIG"
        day = date(2026, 1, 1) + timedelta(days=i)
        found = [key for key in PROBLEMS if rng.random() < rates[key]] or ["belt a"]
        pms.append({"pm_id": i + 1, "machine_id": i + 1, "type": kind,
                    "completed_on": day.isoformat(), "started_on": day.isoformat(),
                    "problems": [{"key": key, "finding_id": 1} for key in found]})

    return {
        "schema_version": 1,
        "generated_at": "2026-06-01 08:00:00",
        "catalog": [{"machine_type": kind, "key": key, "problem_id": n, "name": key.title(), "category": "part"}
                    for n, (kind, key) in enumerate(((k, p) for k in ("BIG", "SMALL") for p in PROBLEMS), 1)],
        "findings": [{"id": 1, "category": "part", "name": "Worn"}, {"id": 2, "category": "part", "name": "Loose"}],
        "pms": pms,
        "machines": [{"id": 1000 + n, "type": kind, "area": "WWD"} for n, kind in enumerate(["BIG", "BIG", "SMALL"])],
        "oil_audits": [], "oil_followups": [], "greasing_findings": [], "predictive_orders": [],
    }


def load(raw=None):
    return dataset.load(raw or raw_dataset())


def test_features_ignore_everything_on_or_after_the_start_day():
    raw = raw_dataset()
    target = raw["pms"][30]
    before = features.pm_rows(load(raw), [load(raw).pms[30]])

    day = target["started_on"]
    machine = target["machine_id"]
    for pm in raw["pms"]:
        if pm["started_on"] >= day and pm["pm_id"] != target["pm_id"]:
            pm["problems"] = [{"key": "motor", "finding_id": 2}]
    raw["oil_audits"].append({"machine_id": machine, "date": day, "condition": "KRITIS"})
    raw["oil_followups"].append({"machine_id": machine, "date": day, "problem": "Bocor Oli", "location": "Kapstan 1"})
    after = features.pm_rows(load(raw), [load(raw).pms[30]])

    assert before[features.FEATURES].equals(after[features.FEATURES])
    assert before[["finding_id"]].equals(after[["finding_id"]])


def test_the_tested_pm_never_feeds_its_own_features():
    raw = raw_dataset()
    before = features.pm_rows(load(raw), [load(raw).pms[30]])
    raw["pms"][30]["problems"] = [{"key": "motor", "finding_id": 2}]
    after = features.pm_rows(load(raw), [load(raw).pms[30]])

    assert before[features.FEATURES].equals(after[features.FEATURES])
    assert not before.label.equals(after.label)


def test_earlier_oil_evidence_reaches_the_pointed_problem_only():
    raw = raw_dataset()
    target = raw["pms"][30]
    day = (date.fromisoformat(target["started_on"]) - timedelta(days=3)).isoformat()
    raw["oil_followups"].append({"machine_id": target["machine_id"], "date": day, "problem": "Bocor Oli", "location": "Kapstan 2"})
    rows = features.pm_rows(load(raw), [load(raw).pms[30]]).set_index("problem")

    assert rows.loc["capstan 2", "oil_followup_here"] == 1
    assert rows.loc["capstan 1", "oil_followup_here"] == 0


def test_oil_follow_up_mapping():
    assert features.oil_targets("Bocor Oli", "Kapstan 3") == ["capstan 3"]
    assert features.oil_targets("Baut Kendor", "Kapstan 3") == []
    assert features.oil_targets("Bocor Oli", "Innershaft") == ["innershaft 1", "innershaft 2"]


def test_split_keeps_days_and_pms_whole_and_tests_only_eligible_types():
    raw = raw_dataset()
    raw["pms"][-2]["started_on"] = raw["pms"][-2]["completed_on"] = raw["pms"][-1]["started_on"]
    data = load(raw)
    train_pms, test_pms, cutoff = train.split(data, {"BIG"})

    assert {p["type"] for p in test_pms} == {"BIG"}
    assert all(p["completed_on"] < cutoff for p in train_pms)
    assert all(p["started_on"] >= cutoff for p in test_pms)
    assert not {p["pm_id"] for p in train_pms} & {p["pm_id"] for p in test_pms}


def test_cross_validation_folds_only_look_back():
    data = load()
    train_pms, _, _ = train.split(data, {"BIG"})
    folds = train.time_folds(train_pms, features.pm_rows(data, train_pms))

    assert folds
    for fit, held, _ in folds:
        assert fit.pm_date.max() < held.pm_date.min()


def test_small_types_are_not_tested_or_predicted():
    result = train.run(load())

    assert [r["eligible"] for r in result["readiness"] if r["type"] == "SMALL"] == [False]
    assert {r["machine_type"] for r in result["dataset_rows"] if r["split"] == "TEST"} == {"BIG"}
    assert {p["machine_id"] for p in result["predictions"]} == {1000, 1001}


def test_test_answers_do_not_change_which_model_is_chosen():
    raw = raw_dataset()
    first = train.run(load(raw))
    for pm in raw["pms"]:
        if pm["started_on"] >= first["split"]["cutoff"]:
            pm["problems"] = [{"key": "motor", "finding_id": 2}]
    second = train.run(load(raw))

    assert [(c["name"], c["params"], c["cv_average_precision"]) for c in first["candidates"]] == \
           [(c["name"], c["params"], c["cv_average_precision"]) for c in second["candidates"]]


def test_run_is_deterministic_and_json_safe():
    first, second = train.run(load()), train.run(load())

    assert json.dumps(first, allow_nan=False) == json.dumps(second, allow_nan=False)


def test_no_eligible_type_reports_insufficient_without_numbers():
    result = train.run(load(raw_dataset(pm_count=6, small_type_pms=0)))

    assert result["status"] == "INSUFFICIENT_DATA"
    assert "metrics" not in result and "predictions" not in result


@pytest.mark.parametrize("test_pms, recall, precision, share, failed", [
    (19, 0.7, 0.6, 0.95, "test_size"),
    (20, 0.5, 0.6, 0.95, "recall"),
    (20, 0.7, 0.4, 0.95, "average_precision"),
    (20, 0.7, 0.6, 0.89, "bootstrap"),
])
def test_each_gate_check_can_hold_predictions_back(test_pms, recall, precision, share, failed):
    gate = evaluate.release_gate(test_pms, {"recall_at_5": recall, "average_precision": precision},
                                 {"recall_at_5": 0.5, "average_precision": 0.4}, share)

    assert not gate["released"]
    assert [c["key"] for c in gate["checks"] if not c["passed"]] == [failed]


def test_gate_releases_when_every_check_passes():
    gate = evaluate.release_gate(20, {"recall_at_5": 0.7, "average_precision": 0.6},
                                 {"recall_at_5": 0.5, "average_precision": 0.4}, 0.9)

    assert gate["released"]


def test_bootstrap_does_not_reward_a_tie():
    counts = [{"hits": 1}] * 20

    assert evaluate.bootstrap_win_share(counts, counts) == 0.0
