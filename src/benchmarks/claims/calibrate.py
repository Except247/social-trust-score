"""Fixed diagnostics only. Stop the series at the first failed worker."""
import argparse
import json
from pathlib import Path
import subprocess
import sys
import time

HERE = Path(__file__).resolve().parent
MATRIX = [
    (f"D05.1-{n+1}", ["--iterations", "200", "--warmup-calls", "50"]
     + (["--profile-first"] if n % 2 else [])) for n in range(5)
]
BASE = ["--mode", "profile", "--iterations", "40"]
MATRIX += [(f"D05.2-{n+1}", BASE + ["--warmup-calls", str(w)])
           for n, w in enumerate([10, 50, 100, 100, 50, 10])]
MATRIX += [(f"D05.{n}", BASE + ["--warmup-calls", "50"] + options)
           for n, options in enumerate([["--size", "100"], ["--vectors", "dense"],
                                        ["--storage", "volume"], ["--exact", "conflict"]], 3)]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--execute", action="store_true", help="run the displayed series")
    parser.add_argument("--resume", type=Path, help="existing manifest of completed runs")
    args = parser.parse_args()
    manifest = args.resume or HERE / "results" / f"series-{time.time_ns()}.json"
    done = json.loads(manifest.read_text()) if args.resume else {}
    for key, options in MATRIX:
        if key in done:
            continue
        print(key, *options, flush=True)
        if not args.execute:
            continue
        process = subprocess.Popen([sys.executable, "run.py", *options], cwd=HERE,
                                   stdout=subprocess.PIPE, text=True)
        folder = Path(process.stdout.readline().strip())
        print(folder, flush=True)
        for line in process.stdout:
            print(line.rstrip(), flush=True)
        if process.wait() or not (folder / "report.json").is_file():
            raise SystemExit(f"Stopped at {key}, see {folder}")
        done[key] = folder.name
        manifest.write_text(json.dumps(done, indent=2))
        print("Manifest", manifest, flush=True)


if __name__ == "__main__":
    main()
