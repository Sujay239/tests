#!/usr/bin/env python3
"""
Launch all 8 PageSpeed worker scripts for remaining links simultaneously.

Each worker runs in its own console window (on Windows) and safely writes
combined results into:
  ./other_pages_report/other_pagespeed_report.html

Any CLI arguments passed here (e.g. --resume, --delay 8, --headless, --mode api)
are forwarded to every worker.
"""

import os
import subprocess
import sys
from pathlib import Path

ROOT_DIR = Path(__file__).resolve().parent
SCANS_DIR = ROOT_DIR / "other_scans"
REPORT_PATH = ROOT_DIR / "other_pages_report" / "other_pagespeed_report.html"


def main() -> int:
    REPORT_PATH.parent.mkdir(parents=True, exist_ok=True)
    extra_args = sys.argv[1:]
    creationflags = subprocess.CREATE_NEW_CONSOLE if os.name == "nt" else 0
    procs = []

    for i in range(1, 9):
        script = SCANS_DIR / f"other_scan_{i}.py"
        cmd = [sys.executable, str(script), *extra_args]
        proc = subprocess.Popen(cmd, cwd=str(ROOT_DIR), creationflags=creationflags)
        procs.append((i, proc))
        print(f"Started worker {i}: {script.relative_to(ROOT_DIR)} (PID {proc.pid})")

    print("\nAll 8 workers launched. Combined report will update live at:")
    print(f"  {REPORT_PATH}")

    exit_codes = [proc.wait() for _, proc in procs]
    failed = [(i, code) for (i, _), code in zip(procs, exit_codes) if code != 0]
    if failed:
        print(f"Workers finished with non-zero exits: {failed}", file=sys.stderr)
        return 1
    print("All 8 workers finished successfully.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
