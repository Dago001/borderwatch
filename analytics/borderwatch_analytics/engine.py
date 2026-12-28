"""BORDERWATCH Isolated Analytical Engine (Single-Tenant, Explainable, Human-Led).

Design invariants:
- Strictly single-tenant: raises ValueError if mixed tenant_id values are present.
- Explainable outputs: every finding includes data_sources, time_window,
  method_or_rule, reason, confidence, and known_limitations.
- Human-led advisory only: never automates enforcement, detention, or demographic profiling.
"""

from __future__ import annotations

import math
import re
from collections import Counter, defaultdict
from datetime import datetime
from typing import Any


def haversine_km(lat1: float, lon1: float, lat2: float, lon2: float) -> float:
    r = 6371.0088
    phi1, phi2 = math.radians(lat1), math.radians(lat2)
    dphi = math.radians(lat2 - lat1)
    dlambda = math.radians(lon2 - lon1)
    a = (
        math.sin(dphi / 2.0) ** 2
        + math.cos(phi1) * math.cos(phi2) * math.sin(dlambda / 2.0) ** 2
    )
    return 2.0 * r * math.atan2(math.sqrt(a), math.sqrt(max(0.0, 1.0 - a)))


def _tokenize(text: str) -> set[str]:
    return {
        tok
        for tok in re.findall(r"[a-z0-9]{3,}", text.lower())
        if tok not in {"the", "and", "for", "with", "near", "from", "that", "this"}
    }


def _jaccard(a: set[str], b: set[str]) -> float:
    if not a or not b:
        return 0.0
    return len(a & b) / len(a | b)


def _parse_iso(ts: str | None) -> datetime | None:
    if not ts:
        return None
    try:
        return datetime.fromisoformat(ts.replace("Z", "+00:00"))
    except ValueError:
        return None


def analyze_tenant_snapshot(snapshot: dict[str, Any]) -> dict[str, Any]:
    expected_tenant = snapshot.get("tenant_id")
    if not expected_tenant or not isinstance(expected_tenant, str):
        raise ValueError("Missing required single-tenant identifier 'tenant_id'.")

    incidents: list[dict[str, Any]] = snapshot.get("incidents", [])
    time_window: dict[str, Any] = snapshot.get("time_window", {})
    duplicate_radius_km: float = float(snapshot.get("duplicate_radius_km", 5.0))
    duplicate_hours: float = float(snapshot.get("duplicate_hours", 24.0))

    # Hard tenant-isolation guard: refuse mixed-tenant datasets immediately
    for item in incidents:
        if item.get("tenant_id") != expected_tenant:
            raise ValueError(
                "Tenant isolation violation: analytical snapshot contains cross-tenant records."
            )

    category_counts: Counter[str] = Counter()
    stage_counts: Counter[str] = Counter()
    daily_counts: Counter[str] = Counter()
    area_counts: Counter[str] = Counter()

    for item in incidents:
        category_counts[str(item.get("category_code", "unknown"))] += 1
        stage_counts[str(item.get("stage_code", "unknown"))] += 1
        area = item.get("border_area") or "Unspecified"
        area_counts[str(area)] += 1
        dt = _parse_iso(item.get("occurred_at"))
        if dt is not None:
            daily_counts[dt.strftime("%Y-%m-%d")] += 1

    # Detect recurring areas (2+ incidents in window)
    recurring_locations = [
        {
            "border_area": area,
            "incident_count": count,
            "reason": f"{count} incidents recorded in '{area}' during the selected window.",
            "confidence": "medium" if count >= 3 else "low",
        }
        for area, count in area_counts.most_common(10)
        if area != "Unspecified" and count >= 2
    ]

    # Detect potential duplicate or related incidents (explainable rule-based scoring)
    related_pairs: list[dict[str, Any]] = []
    n = len(incidents)
    for i in range(n):
        a = incidents[i]
        dt_a = _parse_iso(a.get("occurred_at"))
        tok_a = _tokenize(f"{a.get('title', '')} {a.get('description', '')}")

        for j in range(i + 1, n):
            b = incidents[j]
            if a.get("category_code") != b.get("category_code"):
                continue

            reasons: list[str] = [f"Shared category '{a.get('category_code')}'"]
            score = 0.25

            # Temporal proximity
            dt_b = _parse_iso(b.get("occurred_at"))
            if dt_a and dt_b:
                hours_apart = abs((dt_a - dt_b).total_seconds()) / 3600.0
                if hours_apart <= duplicate_hours:
                    score += 0.30
                    reasons.append(f"Occurred within {hours_apart:.1f} hours")
                else:
                    continue

            # Spatial proximity (if both have coordinates)
            lat_a, lon_a = a.get("latitude"), a.get("longitude")
            lat_b, lon_b = b.get("latitude"), b.get("longitude")
            if all(v is not None for v in (lat_a, lon_a, lat_b, lon_b)):
                dist_km = haversine_km(float(lat_a), float(lon_a), float(lat_b), float(lon_b))
                if dist_km <= duplicate_radius_km:
                    score += 0.30
                    reasons.append(f"Located {dist_km:.2f} km apart (<= {duplicate_radius_km} km)")
                else:
                    continue

            # Textual overlap
            tok_b = _tokenize(f"{b.get('title', '')} {b.get('description', '')}")
            sim = _jaccard(tok_a, tok_b)
            if sim >= 0.25:
                score += min(0.15, sim * 0.3)
                reasons.append(f"Description token overlap {sim:.2f}")

            if score >= 0.55:
                related_pairs.append(
                    {
                        "incident_a_uuid": a.get("uuid"),
                        "incident_b_uuid": b.get("uuid"),
                        "classification": "potential_duplicate" if score >= 0.80 else "related_incident",
                        "similarity_score": round(min(1.0, score), 2),
                        "reason": "; ".join(reasons),
                        "confidence": "high" if score >= 0.80 else "medium",
                    }
                )

    return {
        "tenant_id": expected_tenant,
        "advisory_only": True,
        "explainability": {
            "data_sources": [f"tenant:{expected_tenant}:incidents"],
            "time_window": time_window,
            "method_or_rule": (
                "Deterministic aggregation + geodesic Haversine proximity + "
                "temporal window + Jaccard token similarity"
            ),
            "known_limitations": [
                "Statistical correlation does not prove causation.",
                "Unreported incidents or missing GPS coordinates reduce spatial recall.",
                "All findings require authorised human review before any operational action.",
            ],
        },
        "totals": {
            "incidents_analysed": n,
            "by_category": dict(category_counts),
            "by_stage": dict(stage_counts),
        },
        "temporal_trend": [
            {"date_utc": day, "count": daily_counts[day]}
            for day in sorted(daily_counts.keys())
        ],
        "recurring_locations": recurring_locations,
        "related_and_duplicate_candidates": related_pairs,
    }
