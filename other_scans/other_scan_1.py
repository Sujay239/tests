#!/usr/bin/env python3
"""Parallel worker 1 for other_links_1.txt -> ../other_pages_report/other_pagespeed_report.html."""

import sys
from pathlib import Path

SCRIPT_DIR = Path(__file__).resolve().parent
ROOT_DIR = SCRIPT_DIR.parent
if str(ROOT_DIR) not in sys.path:
    sys.path.insert(0, str(ROOT_DIR))

import pagespeed_audit


def main() -> int:
    output_html = ROOT_DIR / "other_pages_report" / "other_pagespeed_report.html"
    output_html.parent.mkdir(parents=True, exist_ok=True)
    defaults = [
        "--links", str(SCRIPT_DIR / "other_links_1.txt"),
        "--output", str(output_html),
        "--order-file", str(ROOT_DIR / "links" / "other_new_links.txt"),
    ]
    sys.argv = [sys.argv[0], *defaults, *sys.argv[1:]]
    return pagespeed_audit.main()


if __name__ == "__main__":
    raise SystemExit(main())
