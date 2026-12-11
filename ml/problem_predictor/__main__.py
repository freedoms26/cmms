"""python -m problem_predictor [--input dataset.json] [--url https://host] [--dry-run] [--output result.json]

The token is read from ML_API_TOKEN and the address from ML_API_URL (or --url). Never pass the
token on the command line: it would end up in shell history and process lists.
"""

import argparse
import json
import os
import sys

from . import dataset, publish, train


def percent(value):
    return "-" if value is None else f"{value * 100:.1f}%"


def summary(result):
    lines = [f"Status: {result['status']}"]
    lines.append("Eligible types: " + ", ".join(f"{r['type']} ({r['pm_count']})" for r in result["readiness"] if r["eligible"]))

    if result["status"] != "TRAINED":
        return "\n".join(lines + [result["reason"]])

    split = result["split"]
    for name in ("train", "test"):
        s = split[name]
        lines.append(f"{name.title():5}: {s['pms']} PMs, {s['rows']} rows, {s['from']} to {s['to']}")

    lines.append(f"\nCross-validation on training data ({result['cv']['folds']} time folds), average precision:")
    for c in result["candidates"]:
        mark = "  <- chosen" if c["chosen"] else ""
        lines.append(f"  {c['name']:20} {c['cv_average_precision']:.3f}  recall@5 {percent(c['cv']['recall_at_5'])}  {c['params']}{mark}")
    lines.append(f"  {'Baseline':20} {result['cv']['baseline_average_precision']:.3f}")

    for name in ("train", "test"):
        lines.append(f"\n{name.upper()}" + (" (the model saw these answers)" if name == "train" else " (never used to fit or choose)"))
        for who in ("model", "baseline", "statistical"):
            m = result["metrics"][name][who]
            lines.append(
                f"  {who:11} recall@5 {percent(m['recall_at_5'])} ({m['hits']}/{m['actual']})  "
                f"precision@5 {percent(m['precision_at_5'])}  PM hit {percent(m['pm_hit_rate'])}  "
                f"pair recall {percent(m['pair_recall_at_5'])}  AP {m['average_precision']:.3f}"
            )
        m = result["metrics"][name]["model"]
        lines.append(f"  accuracy {percent(m['accuracy'])} vs always-no {percent(m['always_no_accuracy'])}, confusion {m['confusion']}")

    lines.append(f"\nRelease gate: {'RELEASED' if result['gate']['released'] else 'HELD BACK'}")
    for check in result["gate"]["checks"]:
        lines.append(f"  {'pass' if check['passed'] else 'FAIL'}  {check['key']}: {check['value']} (needs {check['required']})")

    v = result["vs_statistical"]
    lines.append(f"Against the statistical engine: {'ahead' if v['model_ahead'] else 'not ahead'}, wins {percent(v['win_share'])} of resamples (information only)")
    lines.append("\nMost influential variables: " + ", ".join(f"{i['feature']} {i['drop']:+.3f}" for i in result["importance"][:6]))
    lines.append(f"Dataset rows: {len(result['dataset_rows'])}, current predictions: {len(result['predictions'])}")
    return "\n".join(lines)


def main(argv=None):
    parser = argparse.ArgumentParser(prog="problem_predictor")
    parser.add_argument("--input", help="read the dataset from this JSON file instead of the API")
    parser.add_argument("--url", default=os.environ.get("ML_API_URL"), help="API address, default $ML_API_URL")
    parser.add_argument("--output", help="also write the full result JSON here")
    parser.add_argument("--dry-run", action="store_true", help="train and report only; nothing is sent")
    args = parser.parse_args(argv)
    token = os.environ.get("ML_API_TOKEN", "")

    needs_api = args.input is None or not args.dry_run
    if needs_api and (not args.url or not token):
        parser.error("set ML_API_URL (or --url) and ML_API_TOKEN, or use --input together with --dry-run")

    try:
        if args.input:
            with open(args.input, encoding="utf-8") as handle:
                raw = json.load(handle)
        else:
            raw = publish.fetch_dataset(args.url, token)

        result = train.run(dataset.load(raw))
        print(summary(result))

        if args.output:
            with open(args.output, "w", encoding="utf-8") as handle:
                json.dump(result, handle, allow_nan=False)

        if not args.dry_run:
            answer = publish.publish(args.url, token, result)
            print(f"Sent to the app: run #{answer.get('run_id')}, {answer.get('status')}")
    except publish.ApiError as error:
        print(f"ERROR: {error}", file=sys.stderr)
        return 1

    return 0


if __name__ == "__main__":
    sys.exit(main())
