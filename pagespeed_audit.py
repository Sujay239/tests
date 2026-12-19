#!/usr/bin/env python3
"""
Google PageSpeed Insights batch analyzer.

Supports two modes:
1. --mode api (default):
   Uses Google PageSpeed Insights v5 API (with your API key) to analyze every URL
   in Links.txt for Mobile & Desktop, prints scores to the console, saves instant
   pre-rendered visual HTML reports under ./reports/, and writes ./pagespeed_report.html.

2. --mode browser:
   Uses Playwright + Chrome against https://pagespeed.web.dev/ to run each URL in
   the web UI, prints Mobile & Desktop scores to the console, and captures the
   hosted https://pagespeed.web.dev/analysis/<slug>/<runId>?form_factor=... links
   into ./pagespeed_report.html.
"""

from __future__ import annotations

import argparse
from contextlib import contextmanager
import datetime as dt
import html
import json
import os
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path
from typing import Any, Iterator

if os.name == "nt":
    import msvcrt
else:
    import fcntl

# Paste your Google PageSpeed Insights API key here (used in --mode api),
# or pass --api-key YOUR_KEY, or set environment variable PAGESPEED_API_KEY.
API_KEY = ""

PSI_ENDPOINT = "https://www.googleapis.com/pagespeedonline/v5/runPagespeed"
PSI_WEB_BASE = "https://pagespeed.web.dev/analysis"


def derive_page_name(url: str) -> str:
    """Return a readable page name from a URL path."""
    parsed = urllib.parse.urlparse(url.strip())
    path = parsed.path.strip("/")
    if not path:
        return "Home"
    parts = [p for p in path.split("/") if p]
    if parts and parts[0] == "product-category" and len(parts) > 1:
        parts = parts[1:]
    return " / ".join(part.replace("-", " ").title() for part in parts)


def make_report_slug(index: int, url: str) -> str:
    """Create a filesystem-safe unique filename slug for a URL."""
    parsed = urllib.parse.urlparse(url.strip())
    path = parsed.path.strip("/") or "home"
    safe = re.sub(r"[^a-zA-Z0-9_-]+", "-", path).strip("-").lower()
    if len(safe) > 70:
        safe = safe[:70].rstrip("-")
    return f"{index:02d}-{safe or 'page'}"


def load_urls(links_path: Path) -> list[str]:
    """Load non-empty, non-comment URLs from a text file preserving order."""
    if not links_path.is_file():
        raise FileNotFoundError(f"Links file not found: {links_path}")

    urls: list[str] = []
    seen: set[str] = set()
    for raw_line in links_path.read_text(encoding="utf-8").splitlines():
        line = raw_line.strip()
        if not line or line.startswith("#"):
            continue
        if line not in seen:
            seen.add(line)
            urls.append(line)
    return urls


def build_psi_live_url(target_url: str, form_factor: str | None = None) -> str:
    """Build the fallback live pagespeed.web.dev URL (triggers a fresh web scan)."""
    params = {"url": target_url}
    if form_factor in ("mobile", "desktop"):
        params["form_factor"] = form_factor
    return f"{PSI_WEB_BASE}?{urllib.parse.urlencode(params)}"


def normalize_hosted_report_url(url: str, form_factor: str) -> str:
    """Given a pagespeed.web.dev/analysis/<slug>/<id>?... URL, set form_factor."""
    parsed = urllib.parse.urlparse(url)
    query = urllib.parse.parse_qs(parsed.query)
    query["form_factor"] = [form_factor]
    new_query = urllib.parse.urlencode(query, doseq=True)
    return urllib.parse.urlunparse(parsed._replace(query=new_query))


def fetch_psi(
    target_url: str,
    strategy: str,
    api_key: str = "",
    timeout: int = 90,
    max_retries: int = 3,
) -> dict[str, Any]:
    """Call Google PageSpeed Insights API v5 for a single URL and strategy."""
    params: list[tuple[str, str]] = [
        ("url", target_url),
        ("strategy", strategy),
        ("category", "performance"),
        ("category", "accessibility"),
        ("category", "best-practices"),
        ("category", "seo"),
    ]
    if api_key:
        params.append(("key", api_key))

    request_url = f"{PSI_ENDPOINT}?{urllib.parse.urlencode(params)}"
    last_error: Exception | None = None

    for attempt in range(1, max_retries + 1):
        try:
            req = urllib.request.Request(
                request_url,
                headers={"User-Agent": "PSI-Batch-Auditor/1.0"},
            )
            with urllib.request.urlopen(req, timeout=timeout) as resp:
                return json.loads(resp.read().decode("utf-8"))
        except urllib.error.HTTPError as exc:
            body = exc.read().decode("utf-8", errors="replace")
            last_error = RuntimeError(f"HTTP {exc.code}: {body[:300]}")
            if exc.code in (429, 500, 502, 503, 504) and attempt < max_retries:
                time.sleep(3 * (2 ** (attempt - 1)))
                continue
            raise last_error from exc
        except (urllib.error.URLError, TimeoutError) as exc:
            last_error = exc
            if attempt < max_retries:
                time.sleep(3 * (2 ** (attempt - 1)))
                continue
            raise RuntimeError(f"Network error: {exc}") from exc

    raise RuntimeError(str(last_error or "Unknown PSI API error"))


def extract_strategy_report(payload: dict[str, Any]) -> dict[str, Any]:
    """Extract scores, CWV, screenshot, opportunities, diagnostics, and passed audits."""
    lh = payload.get("lighthouseResult") or {}
    categories = lh.get("categories") or {}

    def cat_score(key: str) -> int | None:
        raw = (categories.get(key) or {}).get("score")
        return round(raw * 100) if isinstance(raw, (int, float)) else None

    audits = lh.get("audits") or {}
    screenshot_data = (
        ((audits.get("final-screenshot") or {}).get("details") or {}).get("data") or ""
    )

    cwv = {
        "fcp": (audits.get("first-contentful-paint") or {}).get("displayValue", "-"),
        "lcp": (audits.get("largest-contentful-paint") or {}).get("displayValue", "-"),
        "tbt": (audits.get("total-blocking-time") or {}).get("displayValue", "-"),
        "cls": (audits.get("cumulative-layout-shift") or {}).get("displayValue", "-"),
        "si": (audits.get("speed-index") or {}).get("displayValue", "-"),
    }

    opportunities: list[dict[str, Any]] = []
    diagnostics: list[dict[str, Any]] = []
    passed: list[dict[str, Any]] = []

    perf_refs = (categories.get("performance") or {}).get("auditRefs") or []
    perf_ids = {ref.get("id") for ref in perf_refs if ref.get("id")}
    iterable_audits = (
        [(aid, audits[aid]) for aid in perf_ids if aid in audits]
        if perf_ids
        else list(audits.items())
    )

    for aid, audit in iterable_audits:
        if not isinstance(audit, dict):
            continue
        title = audit.get("title") or aid
        score = audit.get("score")
        mode = audit.get("scoreDisplayMode", "")
        details = audit.get("details") or {}
        dtype = details.get("type")
        display = audit.get("displayValue") or ""
        description = audit.get("description") or ""

        rows: list[str] = []
        headings = details.get("headings") or []
        items = details.get("items") or []
        if isinstance(items, list) and items:
            first_key = (
                headings[0].get("key")
                if headings and isinstance(headings[0], dict)
                else None
            )
            for row in items[:8]:
                if not isinstance(row, dict):
                    continue
                val = row.get(first_key) if first_key else None
                if isinstance(val, dict):
                    val = val.get("value") or val.get("snippet") or val.get("url") or ""
                if not val:
                    val = row.get("url") or row.get("source") or row.get("label") or ""
                if not val and isinstance(row.get("node"), dict):
                    val = row["node"].get("snippet") or row["node"].get("nodeLabel") or ""
                if val:
                    extra = []
                    if isinstance(row.get("wastedMs"), (int, float)) and row["wastedMs"] > 0:
                        extra.append(f"{round(row['wastedMs'])} ms")
                    if isinstance(row.get("wastedBytes"), (int, float)) and row["wastedBytes"] > 0:
                        extra.append(f"{round(row['wastedBytes'] / 1024, 1)} KiB")
                    if isinstance(row.get("totalBytes"), (int, float)) and row["totalBytes"] > 0 and not extra:
                        extra.append(f"{round(row['totalBytes'] / 1024, 1)} KiB")
                    suffix = f" ({', '.join(extra)})" if extra else ""
                    rows.append(f"{val}{suffix}")

        record = {
            "id": aid,
            "title": title,
            "display": display,
            "description": re.sub(r"\[([^\]]+)\]\([^)]+\)", r"\1", description),
            "score": score,
            "savings_ms": details.get("overallSavingsMs") or 0,
            "savings_bytes": details.get("overallSavingsBytes") or 0,
            "items": rows,
        }

        if mode in ("notApplicable", "manual", "error"):
            continue
        if isinstance(score, (int, float)) and score >= 0.9:
            passed.append(record)
        elif dtype == "opportunity" or record["savings_ms"] > 0:
            opportunities.append(record)
        elif (isinstance(score, (int, float)) and score < 0.9) or mode == "informative":
            if dtype in ("table", "list", "criticalrequestchain", "opportunity") or display:
                diagnostics.append(record)

    opportunities.sort(key=lambda r: (r["savings_ms"], r["savings_bytes"]), reverse=True)
    diagnostics.sort(key=lambda r: (r["score"] if isinstance(r["score"], (int, float)) else 1.0))

    return {
        "score": cat_score("performance"),
        "categories": {
            "Performance": cat_score("performance"),
            "Accessibility": cat_score("accessibility"),
            "Best Practices": cat_score("best-practices"),
            "SEO": cat_score("seo"),
        },
        "cwv": cwv,
        "screenshot": screenshot_data,
        "opportunities": opportunities,
        "diagnostics": diagnostics,
        "passed": passed,
        "fetched_at": payload.get("analysisUTCTimestamp", ""),
    }


def extract_tab_perf_score(page: Any, tab_id: str) -> int | None:
    """Read the Performance gauge score from a pagespeed.web.dev tabpanel."""
    try:
        val = page.evaluate(
            """(tabId) => {
                const panel = document.querySelector(`[role="tabpanel"][aria-labelledby="${tabId}"]`);
                if (!panel) return null;
                const wrappers = panel.querySelectorAll('.lh-gauge__wrapper');
                for (const w of wrappers) {
                    const lbl = w.querySelector('.lh-gauge__label');
                    const pct = w.querySelector('.lh-gauge__percentage');
                    if (lbl && pct && lbl.textContent.trim() === 'Performance') {
                        const n = parseInt(pct.textContent.trim(), 10);
                        if (!Number.isNaN(n)) return n;
                    }
                }
                const firstPct = panel.querySelector('.lh-gauge__percentage');
                if (firstPct) {
                    const n = parseInt(firstPct.textContent.trim(), 10);
                    if (!Number.isNaN(n)) return n;
                }
                return null;
            }""",
            tab_id,
        )
        return int(val) if isinstance(val, (int, float)) else None
    except Exception:  # noqa: BLE001
        return None


def scan_url_via_browser(
    page: Any,
    target_url: str,
    timeout_seconds: int = 120,
    max_retries: int = 2,
) -> dict[str, Any]:
    """Run one URL in pagespeed.web.dev via Playwright and return scores + snapshot URLs."""
    last_error = ""
    encoded = urllib.parse.quote(target_url, safe="")

    for attempt in range(1, max_retries + 1):
        rate_limited = False

        def on_response(resp: Any) -> None:
            nonlocal rate_limited
            if "batchexecute" in resp.url and resp.status == 429:
                rate_limited = True

        page.on("response", on_response)
        try:
            page.goto(
                f"{PSI_WEB_BASE}?url={encoded}",
                wait_until="domcontentloaded",
                timeout=60000,
            )

            deadline = time.monotonic() + timeout_seconds
            both_wait_deadline: float | None = None
            clicked_other_tab = False
            permalink = ""
            mobile_score: int | None = None
            desktop_score: int | None = None

            while time.monotonic() < deadline:
                time.sleep(1.5)
                current_url = page.url

                if rate_limited:
                    last_error = "HTTP 429 rate-limited by pagespeed.web.dev"
                    break

                body_text = ""
                try:
                    body_text = page.locator("body").inner_text()
                except Exception:  # noqa: BLE001
                    pass

                if "Unable to resolve" in body_text or "Something went wrong" in body_text:
                    last_error = "pagespeed.web.dev reported an error / rate limit"
                    break

                # Wait until URL transitions to /analysis/<slug>/<runId> and both tab scores render
                if "/analysis/" in current_url and "url=" not in current_url:
                    permalink = current_url
                    mobile_score = extract_tab_perf_score(page, "mobile_tab")
                    desktop_score = extract_tab_perf_score(page, "desktop_tab")

                    if mobile_score is not None and desktop_score is not None:
                        break

                    if mobile_score is not None or desktop_score is not None:
                        if both_wait_deadline is None:
                            both_wait_deadline = time.monotonic() + 25.0
                        if not clicked_other_tab:
                            target_tab = "Desktop" if mobile_score is not None else "Mobile"
                            other_tab = page.get_by_role("tab", name=target_tab)
                            if other_tab.count():
                                try:
                                    other_tab.first.click()
                                    clicked_other_tab = True
                                except Exception:  # noqa: BLE001
                                    pass
                        if time.monotonic() >= both_wait_deadline:
                            break
            else:
                if not permalink:
                    last_error = f"Timed out after {timeout_seconds}s waiting for analysis permalink"

            if permalink:
                return {
                    "mobile_score": mobile_score,
                    "desktop_score": desktop_score,
                    "mobile_link": normalize_hosted_report_url(permalink, "mobile"),
                    "desktop_link": normalize_hosted_report_url(permalink, "desktop"),
                    "error": "",
                }
        finally:
            try:
                page.remove_listener("response", on_response)
            except Exception:  # noqa: BLE001
                pass

        if attempt < max_retries:
            wait_s = 15 * attempt
            print(f"    -> Retrying in {wait_s}s ({last_error})...", flush=True)
            time.sleep(wait_s)

    return {
        "mobile_score": None,
        "desktop_score": None,
        "mobile_link": "",
        "desktop_link": "",
        "error": last_error or "Unknown browser mode failure",
    }


def score_color(score: int | None) -> tuple[str, str, str]:
    """Return (css_class, fg_hex, bg_hex) for a 0-100 score."""
    if score is None:
        return ("err", "#555555", "#eceef2")
    if score >= 90:
        return ("good", "#0c6b2d", "#e6f6ec")
    if score >= 50:
        return ("avg", "#9a5b00", "#fff4e0")
    return ("poor", "#b42318", "#fde8e8")


def score_badge(score: int | None) -> str:
    """Return an HTML badge span for a Lighthouse 0-100 score."""
    cls, _, _ = score_color(score)
    label = str(score) if score is not None else "ERR"
    return f'<span class="badge badge-{cls}">{label}</span>'


def render_gauge_svg(score: int | None, label: str) -> str:
    """Render a Lighthouse-style circular SVG score gauge."""
    _, fg, bg = score_color(score)
    pct = max(0, min(100, score)) if isinstance(score, int) else 0
    radius = 34
    circumference = 2 * 3.14159265 * radius
    dash = (pct / 100.0) * circumference
    display = str(score) if score is not None else "ERR"
    return f"""
    <div class="gauge">
      <svg viewBox="0 0 84 84" width="84" height="84">
        <circle cx="42" cy="42" r="{radius}" fill="{bg}" stroke="#e6e9ef" stroke-width="6"></circle>
        <circle cx="42" cy="42" r="{radius}" fill="none" stroke="{fg}" stroke-width="6"
                stroke-linecap="round" stroke-dasharray="{dash:.2f} {circumference:.2f}"
                transform="rotate(-90 42 42)"></circle>
        <text x="42" y="47" text-anchor="middle" font-size="20" font-weight="700" fill="{fg}">{display}</text>
      </svg>
      <div class="gauge-label">{html.escape(label)}</div>
    </div>
    """


def render_audit_list(records: list[dict[str, Any]], empty_text: str) -> str:
    """Render expandable audit rows."""
    if not records:
        return f'<p class="muted">{html.escape(empty_text)}</p>'
    parts: list[str] = []
    for rec in records:
        cls, _, _ = score_color(round(rec["score"] * 100) if isinstance(rec["score"], (int, float)) else 50)
        val = f'<span class="audit-val">{html.escape(rec["display"])}</span>' if rec["display"] else ""
        items_html = ""
        if rec["items"]:
            lis = "".join(f"<li><code>{html.escape(item)}</code></li>" for item in rec["items"])
            items_html = f'<ul class="audit-items">{lis}</ul>'
        parts.append(
            f"""
            <details class="audit-row audit-{cls}">
              <summary>
                <span class="dot dot-{cls}"></span>
                <span class="audit-title">{html.escape(rec["title"])}</span>
                {val}
              </summary>
              <div class="audit-body">
                <p>{html.escape(rec["description"])}</p>
                {items_html}
              </div>
            </details>
            """
        )
    return "".join(parts)


def render_strategy_panel(strategy_name: str, data: dict[str, Any] | None, live_url: str) -> str:
    """Render either the Mobile or Desktop tab panel for an individual page report."""
    if not data:
        return (
            f'<div class="panel-empty">No {html.escape(strategy_name)} data was returned for this URL. '
            f'<a href="{html.escape(live_url)}" target="_blank" rel="noopener">Run on pagespeed.web.dev</a></div>'
        )

    gauges = "".join(render_gauge_svg(val, label) for label, val in data["categories"].items())
    cwv = data["cwv"]
    screenshot_html = (
        f'<img class="shot" src="{data["screenshot"]}" alt="{html.escape(strategy_name)} screenshot">'
        if data.get("screenshot")
        else '<div class="shot-empty">Screenshot unavailable</div>'
    )

    return f"""
    <div class="gauges">{gauges}</div>

    <div class="overview-grid">
      <div class="card">
        <h3>Core Web Vitals &amp; Lab Metrics</h3>
        <div class="metrics-grid">
          <div class="metric"><span>First Contentful Paint</span><strong>{html.escape(cwv["fcp"])}</strong></div>
          <div class="metric"><span>Largest Contentful Paint</span><strong>{html.escape(cwv["lcp"])}</strong></div>
          <div class="metric"><span>Total Blocking Time</span><strong>{html.escape(cwv["tbt"])}</strong></div>
          <div class="metric"><span>Cumulative Layout Shift</span><strong>{html.escape(cwv["cls"])}</strong></div>
          <div class="metric"><span>Speed Index</span><strong>{html.escape(cwv["si"])}</strong></div>
        </div>
        <div class="timestamp">Analyzed UTC: {html.escape(data.get("fetched_at") or "-")} ·
          <a href="{html.escape(live_url)}" target="_blank" rel="noopener">Re-run live on PageSpeed Insights</a>
        </div>
      </div>
      <div class="card shot-card">
        <h3>Final Screenshot</h3>
        {screenshot_html}
      </div>
    </div>

    <div class="card section">
      <h3>Opportunities ({len(data["opportunities"])})</h3>
      {render_audit_list(data["opportunities"], "No major optimization opportunities flagged.")}
    </div>

    <div class="card section">
      <h3>Diagnostics ({len(data["diagnostics"])})</h3>
      {render_audit_list(data["diagnostics"], "No diagnostics flagged.")}
    </div>

    <details class="card section">
      <summary class="passed-summary">Passed Audits ({len(data["passed"])})</summary>
      <div style="margin-top:12px;">
        {render_audit_list(data["passed"], "None")}
      </div>
    </details>
    """


def render_page_detail_report(entry: dict[str, Any], detail_path: Path) -> None:
    """Write a standalone pre-rendered visual HTML report for one scanned page."""
    url = entry["url"]
    name = entry["name"]
    mob_panel = render_strategy_panel("Mobile", entry.get("mobile"), build_psi_live_url(url, "mobile"))
    desk_panel = render_strategy_panel("Desktop", entry.get("desktop"), build_psi_live_url(url, "desktop"))
    mob_score = entry.get("mobile_score")
    desk_score = entry.get("desktop_score")
    err_banner = (
        f'<div class="err-banner">Partial/Error note: {html.escape(entry["error"])}</div>'
        if entry.get("error")
        else ""
    )

    doc = f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{html.escape(name)} — Saved PageSpeed Report</title>
<style>
  * {{ box-sizing: border-box; }}
  body {{
    margin: 0; padding: 24px 18px 60px; background: #f6f7f9; color: #1a1d21;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
  }}
  .wrap {{ max-width: 1080px; margin: 0 auto; }}
  .topbar {{ display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }}
  .back {{ color: #1a73e8; text-decoration: none; font-weight: 600; font-size: 14px; }}
  .back:hover {{ text-decoration: underline; }}
  h1 {{ margin: 0 0 4px; font-size: 24px; }}
  .url {{ color: #5f6672; font-size: 13px; word-break: break-all; text-decoration: none; }}
  .url:hover {{ color: #1a73e8; text-decoration: underline; }}
  .tabs {{ display: flex; gap: 8px; margin: 18px 0; }}
  .tab-btn {{
    border: 1px solid #d7dce3; background: #fff; color: #1a1d21; padding: 10px 18px;
    border-radius: 8px; font-weight: 600; font-size: 14px; cursor: pointer;
    display: inline-flex; align-items: center; gap: 8px;
  }}
  .tab-btn.active {{ background: #1a73e8; color: #fff; border-color: #1a73e8; }}
  .badge {{ display: inline-block; min-width: 34px; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 700; text-align: center; }}
  .badge-good {{ background: #e6f6ec; color: #0c6b2d; }}
  .badge-avg {{ background: #fff4e0; color: #9a5b00; }}
  .badge-poor {{ background: #fde8e8; color: #b42318; }}
  .badge-err {{ background: #eceef2; color: #555; }}
  .tab-panel {{ display: none; }}
  .tab-panel.active {{ display: block; }}
  .gauges {{
    display: flex; gap: 20px; flex-wrap: wrap; justify-content: center;
    background: #fff; border: 1px solid #e3e6eb; border-radius: 12px; padding: 20px; margin-bottom: 16px;
  }}
  .gauge {{ text-align: center; width: 120px; }}
  .gauge-label {{ font-size: 13px; font-weight: 600; margin-top: 6px; color: #2d333b; }}
  .overview-grid {{ display: grid; grid-template-columns: 1.5fr 1fr; gap: 16px; margin-bottom: 16px; }}
  @media (max-width: 780px) {{ .overview-grid {{ grid-template-columns: 1fr; }} }}
  .card {{ background: #fff; border: 1px solid #e3e6eb; border-radius: 12px; padding: 18px; }}
  .section {{ margin-bottom: 16px; }}
  h3 {{ margin: 0 0 12px; font-size: 16px; }}
  .metrics-grid {{ display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; }}
  .metric {{ background: #f8f9fb; border: 1px solid #ebedf2; border-radius: 8px; padding: 10px 12px; }}
  .metric span {{ display: block; font-size: 12px; color: #5f6672; margin-bottom: 4px; }}
  .metric strong {{ font-size: 18px; }}
  .timestamp {{ margin-top: 14px; font-size: 12px; color: #5f6672; }}
  .timestamp a {{ color: #1a73e8; text-decoration: none; }}
  .shot-card {{ display: flex; flex-direction: column; align-items: center; }}
  .shot {{ max-width: 100%; max-height: 260px; border: 1px solid #e3e6eb; border-radius: 6px; }}
  .shot-empty {{ color: #5f6672; font-size: 13px; padding: 40px 0; }}
  .audit-row {{ border-top: 1px solid #eef0f4; padding: 10px 0; }}
  .audit-row:first-of-type {{ border-top: none; }}
  .audit-row summary {{ cursor: pointer; display: flex; align-items: center; gap: 10px; font-weight: 600; font-size: 14px; list-style: none; }}
  .audit-title {{ flex: 1; }}
  .audit-val {{ color: #b42318; font-size: 13px; font-weight: 600; }}
  .dot {{ width: 10px; height: 10px; border-radius: 50%; flex: 0 0 auto; }}
  .dot-good {{ background: #0c6b2d; }}
  .dot-avg {{ background: #d97706; }}
  .dot-poor {{ background: #b42318; }}
  .dot-err {{ background: #6b7280; }}
  .audit-body {{ padding: 8px 0 4px 20px; font-size: 13px; color: #4b5563; line-height: 1.5; }}
  .audit-items {{ margin: 8px 0 0 18px; padding: 0; }}
  .audit-items li {{ margin: 4px 0; word-break: break-all; }}
  .audit-items code {{ background: #f3f4f6; padding: 2px 5px; border-radius: 4px; font-size: 12px; }}
  .passed-summary {{ cursor: pointer; font-weight: 700; font-size: 15px; }}
  .err-banner {{ background: #fde8e8; color: #b42318; border: 1px solid #f5c2c2; border-radius: 8px; padding: 10px 14px; margin-bottom: 14px; font-size: 13px; }}
  .muted {{ color: #5f6672; font-size: 13px; margin: 0; }}
  .panel-empty {{ background: #fff; border: 1px solid #e3e6eb; border-radius: 12px; padding: 24px; font-size: 14px; }}
</style>
</head>
<body>
<div class="wrap">
  <div class="topbar">
    <a class="back" href="../pagespeed_report.html">&larr; Back to All Pages</a>
  </div>
  <h1>{html.escape(name)}</h1>
  <a class="url" href="{html.escape(url)}" target="_blank" rel="noopener">{html.escape(url)}</a>
  {err_banner}

  <div class="tabs">
    <button class="tab-btn active" data-tab="mobile">Mobile {score_badge(mob_score)}</button>
    <button class="tab-btn" data-tab="desktop">Desktop {score_badge(desk_score)}</button>
  </div>

  <section id="tab-mobile" class="tab-panel active">{mob_panel}</section>
  <section id="tab-desktop" class="tab-panel">{desk_panel}</section>
</div>
<script>
  const buttons = document.querySelectorAll('.tab-btn');
  const panels = document.querySelectorAll('.tab-panel');
  function activate(tab) {{
    buttons.forEach((b) => b.classList.toggle('active', b.dataset.tab === tab));
    panels.forEach((p) => p.classList.toggle('active', p.id === 'tab-' + tab));
  }}
  buttons.forEach((btn) => btn.addEventListener('click', () => {{
    activate(btn.dataset.tab);
    history.replaceState(null, '', '#' + btn.dataset.tab);
  }}));
  if (location.hash === '#desktop' || location.hash === '#mobile') {{
    activate(location.hash.slice(1));
  }}
</script>
</body>
</html>
"""
    detail_path.parent.mkdir(parents=True, exist_ok=True)
    detail_path.write_text(doc, encoding="utf-8")


def render_master_html(
    results: list[dict[str, Any]],
    output_path: Path,
    mode: str,
    generated_at: str,
) -> None:
    """Render the master HTML dashboard linking directly to pre-generated reports."""
    rows_html: list[str] = []
    for idx, item in enumerate(results, start=1):
        url = item["url"]
        name = item["name"]
        mob_score = item.get("mobile_score")
        desk_score = item.get("desktop_score")
        mob_link = item.get("mobile_link") or ""
        desk_link = item.get("desktop_link") or ""
        error_html = f'<div class="err-msg">{html.escape(item["error"])}</div>' if item.get("error") else ""

        links_cells: list[str] = []
        if mob_link:
            links_cells.append(
                f'<a class="btn-link" href="{html.escape(mob_link)}" target="_blank" rel="noopener">Mobile Report</a>'
            )
        if desk_link:
            links_cells.append(
                f'<a class="btn-link" href="{html.escape(desk_link)}" target="_blank" rel="noopener">Desktop Report</a>'
            )
        if not mob_link and not desk_link:
            links_cells.append(
                f'<a class="btn-sub" href="{html.escape(build_psi_live_url(url))}" target="_blank" rel="noopener">Run Live</a>'
            )
        elif mode == "api":
            links_cells.append(
                f'<a class="btn-sub" href="{html.escape(build_psi_live_url(url))}" target="_blank" rel="noopener" title="Runs a fresh live scan on pagespeed.web.dev">Re-run Live</a>'
            )

        rows_html.append(
            f"""
            <tr data-mobile="{mob_score if mob_score is not None else -1}" data-desktop="{desk_score if desk_score is not None else -1}">
                <td class="num">{idx}</td>
                <td>
                    <div class="page-name">{html.escape(name)}</div>
                    <a class="page-url" href="{html.escape(url)}" target="_blank" rel="noopener">{html.escape(url)}</a>
                    {error_html}
                </td>
                <td class="center">{score_badge(mob_score)}</td>
                <td class="center">{score_badge(desk_score)}</td>
                <td class="links">{''.join(links_cells)}</td>
            </tr>
            """
        )

    valid_mob = [r["mobile_score"] for r in results if isinstance(r.get("mobile_score"), int)]
    valid_desk = [r["desktop_score"] for r in results if isinstance(r.get("desktop_score"), int)]
    avg_mob = round(sum(valid_mob) / len(valid_mob)) if valid_mob else "-"
    avg_desk = round(sum(valid_desk) / len(valid_desk)) if valid_desk else "-"
    subtitle = (
        "Mode: Browser (pagespeed.web.dev snapshot links)"
        if mode == "browser"
        else "Mode: API (instant saved local reports)"
    )

    html_doc = f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Google PageSpeed Insights Audit Report</title>
<style>
  :root {{
    --bg: #f6f7f9;
    --card: #ffffff;
    --text: #1a1d21;
    --muted: #5f6672;
    --border: #e3e6eb;
    --good-bg: #e6f6ec;
    --good-fg: #0c6b2d;
    --avg-bg: #fff4e0;
    --avg-fg: #9a5b00;
    --poor-bg: #fde8e8;
    --poor-fg: #b42318;
    --accent: #1a73e8;
  }}
  * {{ box-sizing: border-box; }}
  body {{
    margin: 0; padding: 28px 20px 60px;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    background: var(--bg); color: var(--text);
  }}
  .wrap {{ max-width: 1240px; margin: 0 auto; }}
  header {{
    display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end;
    gap: 16px; margin-bottom: 20px;
  }}
  h1 {{ margin: 0; font-size: 24px; }}
  .meta {{ color: var(--muted); font-size: 13px; margin-top: 4px; }}
  .summary {{ display: flex; gap: 12px; flex-wrap: wrap; }}
  .stat {{
    background: var(--card); border: 1px solid var(--border); border-radius: 10px;
    padding: 10px 16px; min-width: 130px;
  }}
  .stat-label {{ font-size: 11px; text-transform: uppercase; color: var(--muted); letter-spacing: .5px; }}
  .stat-val {{ font-size: 20px; font-weight: 700; margin-top: 2px; }}
  .toolbar {{ display: flex; gap: 12px; align-items: center; margin-bottom: 10px; flex-wrap: wrap; }}
  input[type="search"] {{
    flex: 1 1 260px; padding: 9px 12px; border: 1px solid var(--border);
    border-radius: 8px; font-size: 14px; background: var(--card);
  }}
  .filter-bar {{
    display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 14px;
  }}
  .filter-btn {{
    border: 1px solid var(--border); background: var(--card); color: var(--text);
    padding: 7px 12px; border-radius: 999px; font-size: 12px; font-weight: 600;
    cursor: pointer; transition: all .15s ease;
  }}
  .filter-btn:hover {{ border-color: var(--accent); color: var(--accent); }}
  .filter-btn.active {{ background: var(--accent); border-color: var(--accent); color: #fff; }}
  .filter-btn.warn.active {{ background: #d97706; border-color: #d97706; color: #fff; }}
  .filter-btn.poor.active {{ background: #b42318; border-color: #b42318; color: #fff; }}
  .filter-btn.good.active {{ background: #0c6b2d; border-color: #0c6b2d; color: #fff; }}
  .visible-count {{ margin-left: auto; font-size: 12px; color: var(--muted); font-weight: 600; }}
  .copy-btn {{
    border: 1px solid var(--border); background: #fff; color: var(--text);
    padding: 6px 11px; border-radius: 8px; font-size: 12px; font-weight: 600; cursor: pointer;
  }}
  .copy-btn:hover {{ border-color: var(--accent); color: var(--accent); }}
  .table-wrap {{
    background: var(--card); border: 1px solid var(--border); border-radius: 12px; overflow: hidden;
    box-shadow: 0 1px 3px rgba(0,0,0,.04);
  }}
  table {{ width: 100%; border-collapse: collapse; }}
  th, td {{ padding: 12px 14px; border-bottom: 1px solid var(--border); vertical-align: middle; text-align: left; }}
  th {{
    background: #fafbfc; font-size: 12px; text-transform: uppercase; color: var(--muted);
    letter-spacing: .4px; cursor: pointer; user-select: none;
  }}
  tr:last-child td {{ border-bottom: none; }}
  tr:hover td {{ background: #fafcff; }}
  .num {{ color: var(--muted); width: 48px; }}
  .center {{ text-align: center; width: 110px; }}
  .page-name {{ font-weight: 600; font-size: 14px; margin-bottom: 2px; }}
  .page-url {{ font-size: 12px; color: var(--muted); text-decoration: none; word-break: break-all; }}
  .page-url:hover {{ color: var(--accent); text-decoration: underline; }}
  .badge {{
    display: inline-block; min-width: 46px; padding: 4px 10px; border-radius: 999px;
    font-weight: 700; font-size: 13px; text-align: center;
  }}
  .badge-good {{ background: var(--good-bg); color: var(--good-fg); }}
  .badge-avg {{ background: var(--avg-bg); color: var(--avg-fg); }}
  .badge-poor {{ background: var(--poor-bg); color: var(--poor-fg); }}
  .badge-err {{ background: #eceef2; color: #555; }}
  .links {{ width: 320px; white-space: nowrap; }}
  .btn-link, .btn-sub {{
    display: inline-block; padding: 6px 10px; border-radius: 6px; font-size: 12px;
    font-weight: 600; text-decoration: none; margin: 2px 4px 2px 0;
  }}
  .btn-link {{ background: var(--accent); color: #fff; }}
  .btn-link:hover {{ filter: brightness(0.92); }}
  .btn-sub {{ background: #eef3fd; color: var(--accent); }}
  .btn-sub:hover {{ background: #dce8fc; }}
  .err-msg {{ margin-top: 4px; font-size: 12px; color: var(--poor-fg); }}
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div>
      <h1>Google PageSpeed Insights Audit</h1>
      <div class="meta">Generated: {html.escape(generated_at)} · {html.escape(subtitle)}</div>
    </div>
    <div class="summary">
      <div class="stat"><div class="stat-label">Pages Scanned</div><div class="stat-val">{len(results)}</div></div>
      <div class="stat"><div class="stat-label">Avg Mobile</div><div class="stat-val">{avg_mob}</div></div>
      <div class="stat"><div class="stat-label">Avg Desktop</div><div class="stat-val">{avg_desk}</div></div>
    </div>
  </header>

  <div class="toolbar">
    <input id="filter" type="search" placeholder="Filter by page name or URL...">
    <button id="copy-visible" class="copy-btn" type="button" title="Copy currently visible URLs">Copy Visible URLs</button>
    <span id="visible-count" class="visible-count"></span>
  </div>

  <div class="filter-bar" id="score-filters">
    <button class="filter-btn active" type="button" data-filter="all">All</button>
    <button class="filter-btn warn" type="button" data-filter="needs_work">Needs Improvement (&lt; 90)</button>
    <button class="filter-btn poor" type="button" data-filter="poor">Poor (&lt; 50)</button>
    <button class="filter-btn warn" type="button" data-filter="mobile_lt_90">Mobile &lt; 90</button>
    <button class="filter-btn warn" type="button" data-filter="desktop_lt_90">Desktop &lt; 90</button>
    <button class="filter-btn warn" type="button" data-filter="both_lt_90">Both &lt; 90</button>
    <button class="filter-btn good" type="button" data-filter="good">Good (90+ Both)</button>
  </div>

  <div class="table-wrap">
    <table id="psi-table">
      <thead>
        <tr>
          <th>#</th>
          <th>Page</th>
          <th class="center" data-sort="mobile">Mobile &#8597;</th>
          <th class="center" data-sort="desktop">Desktop &#8597;</th>
          <th>Generated Report Links</th>
        </tr>
      </thead>
      <tbody>
        {''.join(rows_html)}
      </tbody>
    </table>
  </div>
</div>
<script>
  const filterInput = document.getElementById('filter');
  const tbody = document.querySelector('#psi-table tbody');
  const filterBtns = Array.from(document.querySelectorAll('#score-filters .filter-btn'));
  const visibleCountEl = document.getElementById('visible-count');
  const copyVisibleBtn = document.getElementById('copy-visible');
  let activeScoreFilter = 'all';

  function matchesScoreFilter(row, mode) {{
    const m = Number(row.dataset.mobile);
    const d = Number(row.dataset.desktop);
    if (mode === 'needs_work') return m < 90 || d < 90;
    if (mode === 'poor') return (m >= 0 && m < 50) || (d >= 0 && d < 50);
    if (mode === 'mobile_lt_90') return m < 90;
    if (mode === 'desktop_lt_90') return d < 90;
    if (mode === 'both_lt_90') return m < 90 && d < 90;
    if (mode === 'good') return m >= 90 && d >= 90;
    return true;
  }}

  function updateFilterButtonCounts() {{
    const rows = Array.from(tbody.rows);
    for (const btn of filterBtns) {{
      const mode = btn.dataset.filter;
      const baseLabel = btn.dataset.baseLabel || btn.textContent;
      btn.dataset.baseLabel = baseLabel;
      const cnt = rows.filter((r) => matchesScoreFilter(r, mode)).length;
      btn.textContent = `${{baseLabel}} (${{cnt}})`;
    }}
  }}

  function applyFilters() {{
    const q = filterInput.value.toLowerCase();
    let shown = 0;
    const total = tbody.rows.length;
    for (const row of tbody.rows) {{
      const textOk = !q || row.textContent.toLowerCase().includes(q);
      const scoreOk = matchesScoreFilter(row, activeScoreFilter);
      const visible = textOk && scoreOk;
      row.style.display = visible ? '' : 'none';
      if (visible) shown += 1;
    }}
    visibleCountEl.textContent = `Showing ${{shown}} of ${{total}}`;
  }}

  filterBtns.forEach((btn) => {{
    btn.addEventListener('click', () => {{
      activeScoreFilter = btn.dataset.filter;
      filterBtns.forEach((b) => b.classList.toggle('active', b === btn));
      applyFilters();
    }});
  }});

  filterInput.addEventListener('input', applyFilters);

  copyVisibleBtn.addEventListener('click', async () => {{
    const urls = Array.from(tbody.rows)
      .filter((r) => r.style.display !== 'none')
      .map((r) => r.querySelector('.page-url')?.href || '')
      .filter(Boolean);
    if (!urls.length) return;
    try {{
      await navigator.clipboard.writeText(urls.join('\\n'));
      const orig = copyVisibleBtn.textContent;
      copyVisibleBtn.textContent = `Copied ${{urls.length}} URLs`;
      setTimeout(() => {{ copyVisibleBtn.textContent = orig; }}, 1600);
    }} catch {{
      prompt('Copy visible URLs:', urls.join('\\n'));
    }}
  }});

  let sortDir = 1;
  document.querySelectorAll('th[data-sort]').forEach((th) => {{
    th.addEventListener('click', () => {{
      const key = th.dataset.sort;
      sortDir *= -1;
      const rows = Array.from(tbody.rows);
      rows.sort((a, b) => (Number(a.dataset[key]) - Number(b.dataset[key])) * sortDir);
      rows.forEach((r) => tbody.appendChild(r));
    }});
  }});

  updateFilterButtonCounts();
  applyFilters();
</script>
</body>
</html>
"""
    atomic_write_text(output_path, html_doc)


def atomic_write_text(target: Path, content: str) -> None:
    """Write text via a unique temp file and atomic replace (safe across parallel workers)."""
    target.parent.mkdir(parents=True, exist_ok=True)
    tmp = target.with_name(f".{target.name}.{os.getpid()}.tmp")
    tmp.write_text(content, encoding="utf-8")
    for attempt in range(10):
        try:
            os.replace(tmp, target)
            return
        except PermissionError:
            if attempt == 9:
                raise
            time.sleep(0.1)


@contextmanager
def output_file_lock(output_path: Path, timeout_seconds: float = 30.0) -> Iterator[None]:
    """Acquire an inter-process exclusive lock on <output>.lock."""
    lock_path = output_path.with_suffix(".lock")
    lock_path.parent.mkdir(parents=True, exist_ok=True)
    fh = open(lock_path, "a+b")
    try:
        fh.seek(0)
        if os.path.getsize(lock_path) == 0:
            fh.write(b"0")
            fh.flush()
        deadline = time.monotonic() + timeout_seconds
        while True:
            try:
                fh.seek(0)
                if os.name == "nt":
                    msvcrt.locking(fh.fileno(), msvcrt.LK_NBLCK, 1)
                else:
                    fcntl.flock(fh.fileno(), fcntl.LOCK_EX | fcntl.LOCK_NB)
                break
            except OSError:
                if time.monotonic() >= deadline:
                    raise TimeoutError(f"Timed out waiting for lock {lock_path}")
                time.sleep(0.05)
        try:
            yield
        finally:
            try:
                fh.seek(0)
                if os.name == "nt":
                    msvcrt.locking(fh.fileno(), msvcrt.LK_UNLCK, 1)
                else:
                    fcntl.flock(fh.fileno(), fcntl.LOCK_UN)
            except OSError:
                pass
    finally:
        fh.close()


def parse_args() -> argparse.Namespace:
    default_dir = Path(__file__).resolve().parent
    parser = argparse.ArgumentParser(
        description="Analyze URLs from Links.txt with Google PageSpeed Insights (API or Browser mode)."
    )
    parser.add_argument(
        "--mode",
        choices=("browser", "api"),
        default="browser",
        help="'browser' uses Chrome on pagespeed.web.dev for hosted permalink URLs (default); 'api' uses PSI v5 API + local HTML reports.",
    )
    parser.add_argument(
        "--links",
        type=Path,
        default=default_dir / "links/Links.txt",
        help="Path to the links file (default: Links.txt beside this script).",
    )
    parser.add_argument(
        "--output",
        type=Path,
        default=default_dir / "pagespeed_report.html",
        help="Path for the master HTML dashboard (default: pagespeed_report.html).",
    )
    parser.add_argument(
        "--api-key",
        default=os.environ.get("PAGESPEED_API_KEY", API_KEY),
        help="Google PageSpeed Insights API key (used in --mode api).",
    )
    parser.add_argument(
        "--delay",
        type=float,
        default=None,
        help="Seconds to pause between URLs (default: 1.0 in api mode, 5.0 in browser mode).",
    )
    parser.add_argument(
        "--limit",
        type=int,
        default=0,
        help="Optional max number of URLs to scan (0 = all).",
    )
    parser.add_argument(
        "--headless",
        action="store_true",
        help="Run Chrome headless in --mode browser (visible Chrome is default to reduce 429 blocks).",
    )
    parser.add_argument(
        "--browser-channel",
        default="chrome",
        help="Playwright browser channel in --mode browser (default: chrome; e.g. msedge).",
    )
    parser.add_argument(
        "--resume",
        action="store_true",
        help="Resume from saved <output>.json, skipping URLs that already have a valid report.",
    )
    parser.add_argument(
        "--order-file",
        type=Path,
        default=None,
        help="Optional master URL list used to keep rows consistently ordered when multiple workers write to the same --output file.",
    )
    return parser.parse_args()


def load_saved_state(state_path: Path) -> dict[str, dict[str, Any]]:
    """Load previously completed URL results keyed by URL."""
    if not state_path.is_file():
        return {}
    try:
        raw = json.loads(state_path.read_text(encoding="utf-8"))
    except Exception:  # noqa: BLE001
        return {}
    if not isinstance(raw, list):
        return {}
    by_url: dict[str, dict[str, Any]] = {}
    for item in raw:
        if isinstance(item, dict) and item.get("url"):
            by_url[item["url"]] = item
    return by_url


def save_state(state_path: Path, results: list[dict[str, Any]]) -> None:
    """Persist lightweight scan results for --resume."""
    compact = [
        {
            "url": r.get("url", ""),
            "name": r.get("name", ""),
            "mobile_score": r.get("mobile_score"),
            "desktop_score": r.get("desktop_score"),
            "mobile_link": r.get("mobile_link", ""),
            "desktop_link": r.get("desktop_link", ""),
            "error": r.get("error", ""),
        }
        for r in results
    ]
    atomic_write_text(state_path, json.dumps(compact, indent=2))


def entry_is_complete(entry: dict[str, Any] | None) -> bool:
    """Return True when a cached result has both scores and no error."""
    return bool(
        entry
        and not entry.get("error")
        and entry.get("mobile_link")
        and entry.get("mobile_score") is not None
        and entry.get("desktop_score") is not None
    )


def merge_and_write_shared_output(
    entry: dict[str, Any],
    output_path: Path,
    state_path: Path,
    mode: str,
    order_urls: list[str] | None = None,
) -> list[dict[str, Any]]:
    """Safely merge one URL entry into the shared JSON state and combined HTML file."""
    compact_entry = {
        "url": entry.get("url", ""),
        "name": entry.get("name", ""),
        "mobile_score": entry.get("mobile_score"),
        "desktop_score": entry.get("desktop_score"),
        "mobile_link": entry.get("mobile_link", ""),
        "desktop_link": entry.get("desktop_link", ""),
        "error": entry.get("error", ""),
    }
    with output_file_lock(output_path):
        by_url = load_saved_state(state_path)
        existing = by_url.get(compact_entry["url"])
        # Preserve an already-good result if a parallel re-run hit a transient error
        if not (entry_is_complete(existing) and not entry_is_complete(compact_entry)):
            by_url[compact_entry["url"]] = compact_entry

        if order_urls:
            ordered: list[dict[str, Any]] = []
            seen: set[str] = set()
            for u in order_urls:
                if u in by_url and u not in seen:
                    ordered.append(by_url[u])
                    seen.add(u)
            for u, val in by_url.items():
                if u not in seen:
                    ordered.append(val)
        else:
            ordered = list(by_url.values())

        save_state(state_path, ordered)
        render_master_html(
            ordered,
            output_path,
            mode=mode,
            generated_at=dt.datetime.now().strftime("%Y-%m-%d %H:%M:%S"),
        )
        return ordered


def run_api_mode(args: argparse.Namespace, urls: list[str]) -> int:
    if not args.api_key:
        print(
            "Warning: No API key set (PAGESPEED_API_KEY or --api-key). "
            "Google may rate-limit requests without a key.\n",
            flush=True,
        )

    state_path = args.output.with_suffix(".json")
    order_urls = load_urls(args.order_file) if args.order_file else None
    order_index = {u: i for i, u in enumerate(order_urls, start=1)} if order_urls else {}
    reports_dir_name = "reports"
    reports_dir = args.output.parent / reports_dir_name
    total = len(urls)
    delay = 1.0 if args.delay is None else args.delay

    try:
        for index, url in enumerate(urls, start=1):
            name = derive_page_name(url)
            if args.resume:
                with output_file_lock(args.output):
                    cached = load_saved_state(state_path).get(url)
                if entry_is_complete(cached):
                    print(
                        f"[{index}/{total}] {url} | Desktop: {cached['desktop_score']} | Mobile: {cached['mobile_score']} (resumed)",
                        flush=True,
                    )
                    continue

            slug = make_report_slug(order_index.get(url, index), url)
            entry: dict[str, Any] = {
                "url": url,
                "name": name,
                "slug": slug,
                "mobile": None,
                "desktop": None,
                "mobile_score": None,
                "desktop_score": None,
                "mobile_link": f"{reports_dir_name}/{slug}.html#mobile",
                "desktop_link": f"{reports_dir_name}/{slug}.html#desktop",
                "error": "",
            }
            errors: list[str] = []

            for strategy in ("mobile", "desktop"):
                try:
                    payload = fetch_psi(url, strategy=strategy, api_key=args.api_key)
                    parsed = extract_strategy_report(payload)
                    entry[strategy] = parsed
                    entry[f"{strategy}_score"] = parsed.get("score")
                except Exception as exc:  # noqa: BLE001
                    errors.append(f"{strategy}: {exc}")

            entry["error"] = " | ".join(errors)

            render_page_detail_report(entry, reports_dir / f"{slug}.html")
            merge_and_write_shared_output(
                entry,
                args.output,
                state_path,
                mode="api",
                order_urls=order_urls,
            )

            mob_str = str(entry["mobile_score"]) if entry["mobile_score"] is not None else "ERR"
            desk_str = str(entry["desktop_score"]) if entry["desktop_score"] is not None else "ERR"
            print(f"[{index}/{total}] {url} | Desktop: {desk_str} | Mobile: {mob_str}", flush=True)
            if entry["error"]:
                print(f"    -> Error: {entry['error']}", flush=True)

            if index < total and delay > 0:
                time.sleep(delay)
    except KeyboardInterrupt:
        print("\nInterrupted by user. Progress so far is saved in shared report.", flush=True)
        return 130

    print(f"\nDone. Master report: {args.output}", flush=True)
    print(f"Per-page saved reports: {reports_dir}", flush=True)
    return 0


def run_browser_mode(args: argparse.Namespace, urls: list[str]) -> int:
    try:
        from playwright.sync_api import sync_playwright
    except ImportError:
        print(
            "Playwright is not installed. Run: python -m pip install --user playwright",
            file=sys.stderr,
        )
        return 1

    state_path = args.output.with_suffix(".json")
    order_urls = load_urls(args.order_file) if args.order_file else None
    total = len(urls)
    delay = 5.0 if args.delay is None else args.delay

    with sync_playwright() as p:
        browser = p.chromium.launch(channel=args.browser_channel, headless=args.headless)
        context = browser.new_context(viewport={"width": 1366, "height": 900})
        page = context.new_page()

        try:
            for index, url in enumerate(urls, start=1):
                name = derive_page_name(url)
                if args.resume:
                    with output_file_lock(args.output):
                        cached = load_saved_state(state_path).get(url)
                    if entry_is_complete(cached):
                        print(
                            f"[{index}/{total}] {url} | Desktop: {cached['desktop_score']} | Mobile: {cached['mobile_score']} (resumed)",
                            flush=True,
                        )
                        continue

                scan = scan_url_via_browser(page, url)
                entry = {
                    "url": url,
                    "name": name,
                    "mobile_score": scan["mobile_score"],
                    "desktop_score": scan["desktop_score"],
                    "mobile_link": scan["mobile_link"],
                    "desktop_link": scan["desktop_link"],
                    "error": scan["error"],
                }

                merge_and_write_shared_output(
                    entry,
                    args.output,
                    state_path,
                    mode="browser",
                    order_urls=order_urls,
                )

                mob_str = str(entry["mobile_score"]) if entry["mobile_score"] is not None else "ERR"
                desk_str = str(entry["desktop_score"]) if entry["desktop_score"] is not None else "ERR"
                print(f"[{index}/{total}] {url} | Desktop: {desk_str} | Mobile: {mob_str}", flush=True)
                if entry["mobile_link"]:
                    print(f"    -> Mobile : {entry['mobile_link']}", flush=True)
                    print(f"    -> Desktop: {entry['desktop_link']}", flush=True)
                if entry["error"]:
                    print(f"    -> Error: {entry['error']}", flush=True)

                if index < total and delay > 0:
                    time.sleep(delay)
        except KeyboardInterrupt:
            print("\nInterrupted by user. Progress so far is saved in shared report.", flush=True)
            return 130
        finally:
            browser.close()

    print(f"\nDone. Master report: {args.output}", flush=True)
    return 0


def main() -> int:
    args = parse_args()
    urls = load_urls(args.links)
    if args.limit > 0:
        urls = urls[: args.limit]

    if not urls:
        print("No URLs found to analyze.", file=sys.stderr)
        return 1

    if args.mode == "browser":
        return run_browser_mode(args, urls)
    return run_api_mode(args, urls)


if __name__ == "__main__":
    raise SystemExit(main())
