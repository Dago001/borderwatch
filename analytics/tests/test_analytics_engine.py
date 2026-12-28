"""Automated unit tests for BORDERWATCH isolated Python analytical engine."""

from __future__ import annotations

import unittest
from borderwatch_analytics.engine import analyze_tenant_snapshot


class AnalyticsEngineTest(unittest.TestCase):
    def test_rejects_cross_tenant_mixed_snapshot(self) -> None:
        snapshot = {
            "tenant_id": "tenant-a",
            "incidents": [
                {"tenant_id": "tenant-a", "uuid": "1", "category_code": "suspicious_activity"},
                {"tenant_id": "tenant-b", "uuid": "2", "category_code": "suspicious_activity"},
            ],
        }
        with self.assertRaises(ValueError):
            analyze_tenant_snapshot(snapshot)

    def test_detects_potential_duplicate_recurring_location_and_returns_explainability(self) -> None:
        snapshot = {
            "tenant_id": "tenant-a",
            "time_window": {"from_utc": "2026-12-01T00:00:00Z", "to_utc": "2026-12-28T23:59:59Z", "days": 30},
            "duplicate_radius_km": 5.0,
            "incidents": [
                {
                    "tenant_id": "tenant-a",
                    "uuid": "inc-1",
                    "category_code": "infrastructure_damage",
                    "stage_code": "submitted",
                    "title": "Damaged perimeter marker Sector 4",
                    "description": "Fence section damaged near Sector 4 gate",
                    "border_area": "Sector 4",
                    "occurred_at": "2026-12-28T08:00:00Z",
                    "latitude": 6.3792,
                    "longitude": 2.7073,
                },
                {
                    "tenant_id": "tenant-a",
                    "uuid": "inc-2",
                    "category_code": "infrastructure_damage",
                    "stage_code": "initial_review",
                    "title": "Perimeter fence damage Sector 4 gate",
                    "description": "Damaged fence section reported near Sector 4 gate",
                    "border_area": "Sector 4",
                    "occurred_at": "2026-12-28T09:30:00Z",
                    "latitude": 6.3801,
                    "longitude": 2.7080,
                },
            ],
        }

        result = analyze_tenant_snapshot(snapshot)

        self.assertTrue(result["advisory_only"])
        self.assertEqual(result["totals"]["incidents_analysed"], 2)
        self.assertEqual(len(result["recurring_locations"]), 1)
        self.assertEqual(result["recurring_locations"][0]["border_area"], "Sector 4")
        self.assertEqual(len(result["related_and_duplicate_candidates"]), 1)
        candidate = result["related_and_duplicate_candidates"][0]
        self.assertEqual(candidate["classification"], "potential_duplicate")
        self.assertIn("data_sources", result["explainability"])
        self.assertIn("known_limitations", result["explainability"])
        self.assertIn("method_or_rule", result["explainability"])


if __name__ == "__main__":
    unittest.main()
