import io
import json
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent.parent / "scripts"))

import daily_summary  # noqa: E402


class DailySummaryTests(unittest.TestCase):
    def setUp(self) -> None:
        self.sample_csv = Path(__file__).resolve().parent.parent / "scripts" / "sample_submissions.csv"

    def test_summarize_csv_filters_by_target_date(self) -> None:
        summary = daily_summary.summarize_csv(self.sample_csv, target_date="2026-12-01")
        self.assertEqual(summary["date"], "2026-12-01")
        self.assertEqual(summary["total_leads"], 4)
        self.assertEqual(
            summary["courses"],
            [
                {"course": "B.Tech Computer Science", "lead_count": 2},
                {"course": "BBA", "lead_count": 1},
                {"course": "MBA", "lead_count": 1},
            ],
        )

    def test_summarize_csv_all_dates_and_unspecified_course(self) -> None:
        with tempfile.TemporaryDirectory() as tmpdir:
            csv_file = Path(tmpdir) / "export.csv"
            csv_file.write_text(
                "\ufeffsubmission_id,submitted_at,form_title,course,full_name\n"
                "1,2026-12-01 09:00:00,Form A,MBA,Alice\n"
                "2,2026-11-30 10:00:00,Form A,,Bob\n",
                encoding="utf-8",
            )
            summary = daily_summary.summarize_csv(csv_file, target_date=None)
            self.assertEqual(summary["total_leads"], 2)
            self.assertEqual(
                summary["courses"],
                [
                    {"course": "MBA", "lead_count": 1},
                    {"course": "Unspecified", "lead_count": 1},
                ],
            )

    def test_fetch_api_summary_sends_api_key_and_parses_json(self) -> None:
        captured: dict[str, object] = {}

        class FakeResponse(io.BytesIO):
            def __enter__(self) -> "FakeResponse":
                return self

            def __exit__(self, *args: object) -> None:
                self.close()

        def fake_urlopen(req: object, timeout: int = 10) -> FakeResponse:
            captured["url"] = req.full_url  # type: ignore[attr-defined]
            captured["headers"] = dict(req.header_items())  # type: ignore[attr-defined]
            captured["timeout"] = timeout
            payload = {
                "date": "2026-12-01",
                "total_leads": 3,
                "courses": [
                    {"course": "B.Tech Data Science", "lead_count": 2},
                    {"course": "MCA", "lead_count": 1},
                ],
            }
            return FakeResponse(json.dumps(payload).encode("utf-8"))

        with patch("urllib.request.urlopen", side_effect=fake_urlopen):
            result = daily_summary.fetch_api_summary(
                api_url="http://127.0.0.1:8080/api/leads_summary.php",
                api_key="secret-key",
                target_date="2026-12-01",
            )

        self.assertEqual(
            captured["url"],
            "http://127.0.0.1:8080/api/leads_summary.php?date=2026-12-01",
        )
        headers = {k.lower(): v for k, v in captured["headers"].items()}  # type: ignore[union-attr]
        self.assertEqual(headers.get("x-api-key"), "secret-key")
        self.assertEqual(result["total_leads"], 3)
        self.assertEqual(len(result["courses"]), 2)

    def test_format_summary_text(self) -> None:
        text = daily_summary.format_summary_text(
            {
                "date": "2026-12-01",
                "total_leads": 2,
                "courses": [{"course": "MBA", "lead_count": 2}],
            }
        )
        self.assertIn("Admission Enquiry Daily Summary (2026-12-01)", text)
        self.assertIn("Total Leads: 2", text)
        self.assertIn("MBA", text)


if __name__ == "__main__":
    unittest.main()
