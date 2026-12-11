import random
from datetime import date, timedelta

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
