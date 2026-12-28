"""Validate the fixed L05.2 series and export tabular diagnostics beside its manifest."""
import csv
import json
from pathlib import Path
from statistics import median, quantiles
import sys

from calibrate import MATRIX


def check(ok, context):
    if not ok:
        raise ValueError(f"Inconsistent benchmark: {context}")


def spread(values):
    center = median(values)
    q1, _, q3 = quantiles(values, n=4, method="inclusive")
    return dict(median=center, mad=median(abs(x - center) for x in values),
                minimum=min(values), maximum=max(values), q1=q1, q3=q3)


def scan_nodes(plan):
    yield plan
    for subplan in plan.get("Plans", []):
        yield from scan_nodes(subplan)


def analyze(path):
    manifest = json.loads(path.read_text())
    check(list(manifest) == [key for key, _ in MATRIX], "missing or reordered trial")
    summary, configs, warm_samples, paired = [], [], [], []
    environment = None
    for key, options in MATRIX:
        folder = path.parent / manifest[key]
        report = json.loads((folder / "report.json").read_text())
        params = report["parameters"]
        for flag, default in [("size", "1"), ("vectors", "sparse"), ("exact", "natural"),
                              ("storage", "tmpfs"), ("mode", "pair"), ("warmup-calls", ""), ("iterations", "")]:
            arg = "--" + flag
            expected = options[options.index(arg) + 1] if arg in options else default
            check(str(params[flag.replace("-", "_")]) == expected, (key, flag))
        order = ["plain", "profile"] if params["mode"] == "pair" else ["profile"]
        if "--profile-first" in options:
            order.reverse()
        check(list(report["runs"]) == order, (key, "order"))
        with (folder / "samples.csv").open() as stream:
            csv_rows = list(csv.DictReader(stream))
        n = params["iterations"]
        check(len(csv_rows) == 4*n*len(order), (key, "csv length"))
        if report["overhead_pct"]:
            paired.append({"trial": key, "first": order[0], **report["overhead_pct"]})
        for mode, run in report["runs"].items():
            env = (report["images"], report["revision"], run["php"], run["laravel"], run["postgres"],
                   run["vector"], run["isolation"], run["settings"])
            if environment is None:
                environment = env
            check(env == environment, (key, "environment"))
            check(run["counts_ok"] and run["memory"]["history_end"] == 0, (key, "state"))
            check(len(run["warm_rows"]) == params["warmup_calls"], (key, "warmup length"))
            for ordinal, sample in enumerate(run["warm_rows"]):
                warm_samples.append(dict(trial=key, mode=mode, ordinal=ordinal, **sample))
            rows = run["rows"]
            exported = [r for r in csv_rows if r["mode"] == mode]
            check(len(rows) == len(exported) == 4*n, (key, "row count"))
            for i, (row, saved) in enumerate(zip(rows, exported)):
                check(row["ordinal"] == i and not row["error"] and row["created"] + row["found"] == 1
                      and row["total_ms"] == float(saved["total_ms"]), (key, i))
                if mode == "profile":
                    check(abs(sum(v for k, v in row.items() if k.endswith("_sql_ms")) - row["sql_ms"]) < 1e-6,
                          (key, i, "SQL time"))
            plan = run["plans"]["semantic"]["Plan"]
            nodes = list(scan_nodes(plan))
            configs.append({
                "trial": key, "folder": folder.name, "mode": mode, "revision": report["revision"],
                "php": run["php"], "postgres": run["postgres"], "laravel": run["laravel"],
                "pgvector": run["vector"], "isolation": run["isolation"], "docker": report["docker"],
                "fs": report["filesystem"].splitlines()[-1], **{k: v for k, v in params.items() if k != "mode"},
                **{x["name"]: x["setting"] + (x["unit"] or "") for x in run["settings"]},
                **run["timings"], **run["memory"], "prewarm_blocks": run["pg_warm_blocks"],
                "max_peak_bytes": max(r["peak_bytes"] for r in rows),
                "plan": " / ".join(x["Node Type"] for x in nodes),
                "plan_index": ",".join(x["Index Name"] for x in nodes if "Index Name" in x),
                "plan_hits": plan["Shared Hit Blocks"], "plan_reads": plan["Shared Read Blocks"],
                "filtered": sum(x.get("Rows Removed by Filter", 0) for x in nodes),
                **{f"{stage}_{table}_{k}": value for stage in ("initial", "final")
                   for table, stats in run[stage].items() if isinstance(stats, dict) for k, value in stats.items()},
                **{stage + "_db_bytes": run[stage]["database_bytes"] for stage in ("initial", "final")},
            })
            for scenario, stats in run["summary"].items():
                group = [r for r in rows if r["scenario"] == scenario]
                check(len(group) == n and not stats["errors"], (key, scenario))
                times = [r["total_ms"] for r in group]
                middle = median(times)
                summary.append({
                    "trial": key, "mode": mode, "scenario": scenario, "n": n,
                    "created": stats["created"], "found": stats["found"], "errors": stats["errors"],
                    "p95_ms": stats["p95_ms"],
                    "relative_mad_pct": 100 * median(abs(t - middle) for t in times) / middle,
                    "drift_pct": 100 * (median(times[-10:]) / median(times[:10]) - 1),
                    **{"p50_" + k: median(r[k] for r in group) for k in group[0]
                       if k.endswith("_ms") or k in ("sql_count", "peak_delta_bytes")},
                })
    overhead = {s: spread([r[s] for r in paired]) for s in paired[0] if s not in ("trial", "first")}
    results = dict(overhead=overhead, pairs=paired, summary=summary, environment=configs, warmup=warm_samples)
    for name in ("pairs", "summary", "environment", "warmup"):
        table = results[name]
        with path.with_suffix("." + name + ".csv").open("w", newline="") as stream:
            writer = csv.DictWriter(stream, fieldnames=list(dict.fromkeys(k for row in table for k in row)))
            writer.writeheader()
            writer.writerows(table)
    path.with_suffix(".analysis.json").write_text(json.dumps(results, indent=2) + "\n")
    print(json.dumps(overhead, indent=2))


if __name__ == "__main__":
    analyze(Path(sys.argv[1]))
