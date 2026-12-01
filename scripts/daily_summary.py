#!/usr/bin/env python3
"""
Daily Admission Enquiry Summary CLI.

Supports two modes:
1. --csv <file>      Reads a CSV export from the PHP admin dashboard, computes
                     daily lead counts per course, prints the summary, and
                     optionally emails it via SMTP.
2. --api-url <url>   Calls the PHP REST endpoint (/api/leads_summary.php),
                     prints lead counts per course, and optionally emails it.
"""

from __future__ import annotations

import argparse
import csv
import datetime as dt
import json
import os
import smtplib
import sys
import urllib.error
import urllib.parse
import urllib.request
from collections import Counter
from email.message import EmailMessage
from pathlib import Path
from typing import Any


def parse_submission_date(raw_timestamp: str) -> str | None:
    """Extract YYYY-MM-DD from a timestamp string."""
    value = raw_timestamp.strip().lstrip("'")
    if len(value) >= 10:
        candidate = value[:10]
        try:
            dt.date.fromisoformat(candidate)
            return candidate
        except ValueError:
            return None
    return None


def summarize_csv(
    csv_path: Path,
    target_date: str | None = None,
) -> dict[str, Any]:
    """Read a CSV export and return daily lead counts per course."""
    if not csv_path.is_file():
        raise FileNotFoundError(f"CSV file not found: {csv_path}")

    course_counts: Counter[str] = Counter()
    total_leads = 0

    with csv_path.open("r", encoding="utf-8-sig", newline="") as handle:
        reader = csv.DictReader(handle)
        if not reader.fieldnames:
            return {
                "date": target_date or "all",
                "total_leads": 0,
                "courses": [],
            }

        for row in reader:
            submitted_at = row.get("submitted_at", "")
            row_date = parse_submission_date(submitted_at)
            if target_date is not None and row_date != target_date:
                continue

            raw_course = (
                row.get("course")
                or row.get("course_name")
                or row.get("preferred_course")
                or ""
            ).strip()
            course_name = raw_course if raw_course else "Unspecified"
            course_counts[course_name] += 1
            total_leads += 1

    sorted_courses = sorted(
        course_counts.items(),
        key=lambda item: (-item[1], item[0]),
    )

    return {
        "date": target_date or "all",
        "total_leads": total_leads,
        "courses": [
            {"course": name, "lead_count": count} for name, count in sorted_courses
        ],
    }


def fetch_api_summary(
    api_url: str,
    api_key: str,
    target_date: str | None = None,
    form_id: int | None = None,
    timeout: int = 10,
) -> dict[str, Any]:
    """Call the PHP REST endpoint and return the parsed JSON summary."""
    query: dict[str, str] = {}
    if target_date:
        query["date"] = target_date
    if form_id is not None:
        query["form_id"] = str(form_id)

    parsed = urllib.parse.urlsplit(api_url)
    existing_qs = urllib.parse.parse_qs(parsed.query)
    for k, v in query.items():
        existing_qs[k] = [v]
    new_query = urllib.parse.urlencode(existing_qs, doseq=True)
    full_url = urllib.parse.urlunsplit(
        (parsed.scheme, parsed.netloc, parsed.path, new_query, parsed.fragment)
    )

    headers = {"Accept": "application/json"}
    if api_key:
        headers["X-API-Key"] = api_key

    req = urllib.request.Request(full_url, headers=headers, method="GET")
    try:
        with urllib.request.urlopen(req, timeout=timeout) as resp:
            payload = resp.read().decode("utf-8")
            data = json.loads(payload)
            if not isinstance(data, dict) or "courses" not in data:
                raise ValueError("Unexpected API response payload")
            return data
    except urllib.error.HTTPError as exc:
        body = exc.read().decode("utf-8", errors="replace")
        raise RuntimeError(f"API request failed ({exc.code}): {body}") from exc
    except urllib.error.URLError as exc:
        raise RuntimeError(f"Unable to reach API endpoint {full_url}: {exc.reason}") from exc


def format_summary_text(summary: dict[str, Any]) -> str:
    """Format lead counts per course into a clean plain-text report."""
    date_label = summary.get("date", "all")
    total = int(summary.get("total_leads", 0))
    courses = summary.get("courses", [])

    lines = [
        f"Admission Enquiry Daily Summary ({date_label})",
        "=" * 48,
        f"Total Leads: {total}",
        "",
    ]

    if not courses:
        lines.append("No leads recorded for this period.")
    else:
        max_name = max(len(str(c["course"])) for c in courses)
        width = max(max_name, 10)
        lines.append(f"{'Course':<{width}}  Leads")
        lines.append(f"{'-' * width}  -----")
        for item in courses:
            lines.append(f"{item['course']:<{width}}  {item['lead_count']}")

    return "\n".join(lines)


def send_summary_email(
    subject: str,
    body: str,
    sender: str,
    recipients: list[str],
    smtp_host: str,
    smtp_port: int,
    smtp_user: str = "",
    smtp_pass: str = "",
    use_tls: bool = True,
) -> None:
    """Send the daily summary email over SMTP."""
    if not recipients:
        raise ValueError("At least one recipient email (--to) is required.")
    if not sender:
        raise ValueError("Sender email (--from) is required.")

    msg = EmailMessage()
    msg["Subject"] = subject
    msg["From"] = sender
    msg["To"] = ", ".join(recipients)
    msg.set_content(body)

    with smtplib.SMTP(smtp_host, smtp_port, timeout=15) as server:
        if use_tls:
            server.starttls()
        if smtp_user:
            server.login(smtp_user, smtp_pass)
        server.send_message(msg)


def build_parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(
        description="Summarize daily admission enquiry leads per course from CSV or PHP REST API."
    )
    source = parser.add_mutually_exclusive_group(required=True)
    source.add_argument("--csv", type=Path, help="Path to exported CSV file.")
    source.add_argument(
        "--api-url",
        help="URL to PHP leads summary endpoint (e.g. http://127.0.0.1:8080/api/leads_summary.php).",
    )

    parser.add_argument(
        "--date",
        default=dt.date.today().isoformat(),
        help="Target date in YYYY-MM-DD format (default: today).",
    )
    parser.add_argument(
        "--all-dates",
        action="store_true",
        help="Include all dates when reading a CSV export (ignores --date).",
    )
    parser.add_argument(
        "--api-key",
        default=os.getenv("ENQUIRY_API_KEY", ""),
        help="API key for PHP REST endpoint (or set ENQUIRY_API_KEY).",
    )
    parser.add_argument("--form-id", type=int, default=None, help="Optional form ID filter for API mode.")
    parser.add_argument("--json", action="store_true", help="Print output as JSON.")

    parser.add_argument("--send-email", action="store_true", help="Email the summary via SMTP.")
    parser.add_argument("--dry-run", action="store_true", help="Print the email message instead of sending via SMTP.")
    parser.add_argument("--smtp-host", default=os.getenv("SMTP_HOST", "localhost"))
    parser.add_argument("--smtp-port", type=int, default=int(os.getenv("SMTP_PORT", "587")))
    parser.add_argument("--smtp-user", default=os.getenv("SMTP_USER", ""))
    parser.add_argument("--smtp-pass", default=os.getenv("SMTP_PASS", ""))
    parser.add_argument("--no-tls", action="store_true", help="Disable STARTTLS for local SMTP servers.")
    parser.add_argument("--from", dest="sender", default=os.getenv("SUMMARY_FROM", "admissions@example.edu"))
    parser.add_argument(
        "--to",
        nargs="+",
        default=[addr for addr in os.getenv("SUMMARY_TO", "").split(",") if addr.strip()],
        help="One or more recipient email addresses.",
    )
    return parser


def main(argv: list[str] | None = None) -> int:
    parser = build_parser()
    args = parser.parse_args(argv)

    target_date = None if args.all_dates else args.date
    if target_date is not None:
        try:
            dt.date.fromisoformat(target_date)
        except ValueError:
            parser.error(f"Invalid --date '{target_date}'. Expected YYYY-MM-DD.")

    if args.csv is not None:
        summary = summarize_csv(args.csv, target_date=target_date)
    else:
        summary = fetch_api_summary(
            api_url=args.api_url,
            api_key=args.api_key,
            target_date=target_date or dt.date.today().isoformat(),
            form_id=args.form_id,
        )

    report_text = format_summary_text(summary)
    if args.json:
        print(json.dumps(summary, indent=2))
    else:
        print(report_text)

    if args.send_email or args.dry_run:
        subject = f"Daily Admission Leads Summary - {summary.get('date', 'All Dates')}"
        if args.dry_run:
            print("\n--- Email Dry Run ---")
            print(f"From: {args.sender}")
            print(f"To: {', '.join(args.to) if args.to else '(none specified)'}")
            print(f"Subject: {subject}")
            print(report_text)
        else:
            send_summary_email(
                subject=subject,
                body=report_text,
                sender=args.sender,
                recipients=args.to,
                smtp_host=args.smtp_host,
                smtp_port=args.smtp_port,
                smtp_user=args.smtp_user,
                smtp_pass=args.smtp_pass,
                use_tls=not args.no_tls,
            )
            print(f"\nSummary email sent to: {', '.join(args.to)}")

    return 0


if __name__ == "__main__":
    sys.exit(main())
