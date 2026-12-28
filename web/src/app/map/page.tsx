"use client";

import React, { useCallback, useEffect, useState } from "react";
import { AppShell } from "@/components/AppShell";
import { useAuthSession } from "@/components/AuthSessionProvider";
import { useTenantTheme } from "@/components/TenantThemeProvider";
import { GeospatialMap, type GeoIncidentFeature } from "@/components/GeospatialMap";
import { AlertBanner } from "@/components/ui/AlertBanner";
import { StatusBadge } from "@/components/ui/StatusBadge";
import { ApiClientError, apiRequest } from "@/lib/api/client";

interface AnalyticalRunResult {
  uuid: string;
  status: string;
  result?: {
    advisory_only: boolean;
    totals: { incidents_analysed: number };
    explainability: { method_or_rule: string; known_limitations: string[] };
    recurring_locations: Array<{ border_area: string; incident_count: number; reason: string }>;
    related_and_duplicate_candidates: Array<{
      incident_a_uuid: string;
      incident_b_uuid: string;
      classification: string;
      similarity_score: number;
      reason: string;
    }>;
  };
}

export default function GeospatialMapPage() {
  const { theme } = useTenantTheme();
  const { token, activeTenantCode } = useAuthSession();
  const tenantCode = activeTenantCode ?? theme.tenantCode;

  const [features, setFeatures] = useState<GeoIncidentFeature[]>([]);
  const [precision, setPrecision] = useState<string>("approximate");
  const [analyticsRun, setAnalyticsRun] = useState<AnalyticalRunResult | null>(null);
  const [error, setError] = useState<string | null>(null);

  const loadGeo = useCallback(async () => {
    if (!token) return;
    setError(null);
    try {
      const res = await apiRequest<{
        features: GeoIncidentFeature[];
        meta: { coordinate_precision: string };
      }>("/geospatial/incidents", { token, tenantCode });
      setFeatures(res.features);
      setPrecision(res.meta.coordinate_precision);
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "Failed to load geospatial incidents.");
    }
  }, [token, tenantCode]);

  useEffect(() => {
    void loadGeo();
  }, [loadGeo]);

  async function handleRunAnalytics() {
    if (!token) return;
    setError(null);
    try {
      const res = await apiRequest<{ data: AnalyticalRunResult }>("/analytics/runs", {
        method: "POST",
        token,
        tenantCode,
        body: { days: 30, duplicate_radius_km: 5 },
      });
      setAnalyticsRun(res.data);
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "Failed to queue analytical run.");
    }
  }

  return (
    <AppShell mode="operations">
      <section aria-labelledby="geo-heading" style={{ display: "grid", gap: "1.25rem" }}>
        <div style={{ display: "flex", justifyContent: "space-between", flexWrap: "wrap", gap: "0.75rem", alignItems: "center" }}>
          <div>
            <h1 id="geo-heading" style={{ margin: 0, fontSize: "1.5rem" }}>
              Geospatial Incident View &amp; Explainable Analytics
            </h1>
            <p style={{ marginBlockStart: "0.25rem", marginBlockEnd: 0, color: "var(--bw-color-text-secondary)" }}>
              MySQL 8.4 Spatial (SRID 4326) + isolated queued Python analytical service.
            </p>
          </div>
          <div style={{ display: "flex", gap: "0.5rem", alignItems: "center" }}>
            <StatusBadge tone="info" label={`Precision: ${precision}`} />
            <button type="button" className="bw-button bw-button-primary" disabled={!token} onClick={() => void handleRunAnalytics()}>
              Run Explainable Analytics
            </button>
          </div>
        </div>

        <AlertBanner tone="info" title="Human-Led Intelligence Boundary">
          Analytical outputs (trends, recurring locations, and duplicate/related candidates) are advisory indicators only. They never automate arrest, detention, or enforcement actions, and never pool data across countries or tenants.
        </AlertBanner>

        {error ? <AlertBanner tone="alert" title="Geospatial / Analytics Error" urgent>{error}</AlertBanner> : null}

        {analyticsRun?.result ? (
          <div className="bw-panel" style={{ display: "grid", gap: "0.5rem" }}>
            <h2 style={{ margin: 0, fontSize: "1.0625rem" }}>
              Analytical Run <span className="bw-mono">{analyticsRun.uuid.slice(0, 8)}</span> ({analyticsRun.status})
            </h2>
            <p style={{ margin: 0 }}>
              Incidents analysed: <strong>{analyticsRun.result.totals.incidents_analysed}</strong> · Potential duplicates/related pairs:{" "}
              <strong>{analyticsRun.result.related_and_duplicate_candidates.length}</strong> · Recurring locations:{" "}
              <strong>{analyticsRun.result.recurring_locations.length}</strong>
            </p>
            <p style={{ margin: 0, fontSize: "0.875rem", color: "var(--bw-color-text-secondary)" }}>
              Method: {analyticsRun.result.explainability.method_or_rule}
            </p>
          </div>
        ) : null}

        <GeospatialMap features={features} />
      </section>
    </AppShell>
  );
}
