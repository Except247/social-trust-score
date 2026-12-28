#!/usr/bin/env python3
"""Run L05.2 on an ephemeral PostgreSQL server, without starting project services."""
import argparse
import csv
import json
import math
import os
from pathlib import Path
import secrets
import statistics
import subprocess
import sys
import time

HERE = Path(__file__).resolve().parent
SRC = HERE.parents[1]


def output(*args):
    return subprocess.check_output(args, text=True, cwd=SRC).strip()


def docker(*args):
    return output("docker", *args)


def summarize(rows):
    summaries = {}
    for scenario in sorted({r["scenario"] for r in rows}):
        group = [r for r in rows if r["scenario"] == scenario]
        valid = [r for r in group if not r["error"]]
        summary = {"attempts": len(group), "errors": len(group) - len(valid)}
        for key in ("created", "found"):
            summary[key] = sum(r[key] for r in group)
        if valid:
            times = sorted(r["total_ms"] for r in valid)
            summary["p50_ms"] = statistics.median(times)
            summary["p95_ms"] = times[math.ceil(0.95 * len(times)) - 1]
            summary["means"] = {
                k: statistics.fmean(r[k] for r in valid)
                for k in valid[0] if k.endswith(("_ms", "_bytes", "_queries")) or k in ("sql_count", "nested_transactions", "embedding_calls")
            }
        summaries[scenario] = summary
    return summaries


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--iterations", type=int, default=5, help="measured calls per scenario per mode")
    parser.add_argument("--warmup", type=int, default=2, help="warm-up calls per scenario per mode")
    parser.add_argument("--warmup-calls", type=int, help="total warm-up calls per process, overrides --warmup")
    parser.add_argument("--size", type=int, choices=[1, 100], default=1)
    parser.add_argument("--vectors", choices=["sparse", "dense"], default="sparse")
    parser.add_argument("--storage", choices=["tmpfs", "volume"], default="tmpfs")
    parser.add_argument("--mode", choices=["pair", "profile", "plain"], default="pair")
    parser.add_argument("--exact", choices=["natural", "conflict"], default="natural")
    parser.add_argument("--profile-first", action="store_true")
    parser.add_argument("--php-image", help="local PHP image (default: compose php)")
    parser.add_argument("--pg-image", default="pgvector/pgvector:pg17")
    args = parser.parse_args()
    if args.warmup_calls is None:
        args.warmup_calls = 4 * args.warmup
    if args.warmup_calls < 0 or args.iterations < 1 or args.warmup < 0:
        parser.error("iterations must be positive and warmup nonnegative")
    if (SRC / "bootstrap/cache/config.php").exists():
        parser.error("cached Laravel config detected; use an uncached checkout")
    php = args.php_image or next(iter(docker("compose", "images", "-q", "php").splitlines()), None)
    if not php:
        parser.error("supply --php-image with a local image built from docker/php/Dockerfile")
    images = {key: docker("image", "inspect", "-f", "{{.Id}}", image)
              for key, image in (("php", php), ("postgres", args.pg_image))}
    label = "l05_" + secrets.token_hex(8)
    folder = HERE / "results" / label
    folder.mkdir(parents=True)
    report = {"revision": output("git", "rev-parse", "HEAD"), "images": images,
              "parameters": vars(args), "runs": {}, "overhead_pct": {}}
    report["docker"] = docker("info", "-f", "{{.ServerVersion}} {{.Driver}} CPUs={{.NCPU}} RAM={{.MemTotal}}")
    report["order"] = order = ["plain", "profile"] if args.mode == "pair" else [args.mode]
    print(folder, flush=True)
    if args.profile_first:
        order.reverse()
    net = docker("network", "create", "--internal", label)
    server = volume = None
    failed = False
    try:
        # One-time credentials stay out of command arguments and reports.
        os.environ["DB_PASSWORD"] = secrets.token_hex(24)
        os.environ["POSTGRES_PASSWORD"] = secrets.token_hex(24)
        mount = ["--tmpfs", "/var/lib/postgresql/data:rw,size=1g"]
        if args.storage == "volume":
            volume = docker("volume", "create", "--label", "l05=" + label)
            mount = ["--mount", f"type=volume,source={volume},target=/var/lib/postgresql/data"]
        server = docker("run", "-d", "--rm", "--network", net, "--network-alias", "l05-postgres",
                        *mount, "-e", "POSTGRES_PASSWORD",
                        images["postgres"], "postgres", "-c", "cluster_name=" + label)
        for _ in range(100):
            if subprocess.run(["docker", "exec", server, "pg_isready", "-q", "-h", "127.0.0.1",
                               "-U", "postgres"]).returncode == 0:
                break
            time.sleep(0.2)
        else:
            raise RuntimeError("PostgreSQL startup timed out")

        report["filesystem"] = docker("exec", server, "df", "-T", "/var/lib/postgresql/data")
        def sql(database, statement):
            subprocess.run(["docker", "exec", "-i", server, "psql", "-Xq", "-v", "ON_ERROR_STOP=1",
                            "-U", "postgres", "-d", database], input=statement, text=True, check=True)

        sql("postgres", "CREATE ROLE claims_bench LOGIN PASSWORD '" + os.environ["DB_PASSWORD"] + "';")
        for mode in order:
            db = "claims_bench_" + mode
            sql("postgres", f"CREATE DATABASE {db} OWNER claims_bench;")
            sql(db, "CREATE EXTENSION vector; CREATE EXTENSION pgcrypto; CREATE EXTENSION pg_prewarm;")
            data = docker("run", "--rm", "--network", net, "-u", f"{os.getuid()}:{os.getgid()}",
                          "-v", f"{SRC}:/var/www/html:ro", "-w", "/var/www/html",
                          "-e", "APP_ENV=benchmark", "-e", "APP_DEBUG=false", "-e", "LOG_CHANNEL=stderr",
                          "-e", "DB_CONNECTION=pgsql", "-e", "DB_HOST=l05-postgres", "-e", "DB_PORT=5432",
                          "-e", "DB_USERNAME=claims_bench", "-e", "DB_DATABASE=" + db, "-e", "DB_PASSWORD",
                          "-e", "L05_CLUSTER=" + label, "-e", "DB_URL=", "-e", "CACHE_STORE=array",
                          "-e", "SESSION_DRIVER=array", "-e", "QUEUE_CONNECTION=sync", "-e", "MAIL_MAILER=array",
                          "-e", "XDEBUG_MODE=off", "-e", "OPENAI_API_KEY=benchmark-fake",
                          images["php"], "php", "benchmarks/claims/worker.php", mode,
                          str(args.warmup_calls), str(args.iterations), args.exact, str(args.size), args.vectors)
            run = json.loads(data)
            report["runs"][mode] = run
            run["summary"] = summarize(run["rows"])
            n = args.iterations
            base = 3 * max(n, math.ceil(args.warmup_calls / 4))
            run["counts_ok"] = run["final_counts"] == {"claims": base*args.size + 2*n, "subjects": base + n, "claim_occurrences": 4*n}
            errors = sum(x["errors"] for x in run["summary"].values())
            failed |= bool(errors or not run["counts_ok"] or len(run["rows"]) != 4*args.iterations)
            print(mode, "errors:", errors, "counts:", run["final_counts"])
            if failed:
                raise RuntimeError("Unexpected final state")
    except Exception as exc:
        report["failure"] = str(exc)
        (folder / "failure.json").write_text(json.dumps(report, indent=2))
        raise
    finally:
        if server:
            docker("stop", server)
        docker("network", "rm", net)
        if volume and docker("volume", "inspect", "-f", '{{index .Labels "l05"}}', volume) == label:
            docker("volume", "rm", volume)

    if not failed and args.mode == "pair":
        for scenario, stats in report["runs"]["plain"]["summary"].items():
            measured = report["runs"]["profile"]["summary"][scenario]
            report["overhead_pct"][scenario] = 100 * (measured["p50_ms"] / stats["p50_ms"] - 1)
    (folder / "report.json").write_text(json.dumps(report, indent=2) + "\n")
    with (folder / "samples.csv").open("w", newline="") as stream:
        writer = csv.DictWriter(stream, fieldnames=report["runs"].get("profile", run)["rows"][0].keys())
        writer.writeheader()
        for run in report["runs"].values():
            writer.writerows(run["rows"])
    print(folder, "median overhead %:", report["overhead_pct"])
    return int(failed)


if __name__ == "__main__":
    sys.exit(main())
