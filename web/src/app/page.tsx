"use client";

import React, { useCallback, useEffect, useMemo, useState } from "react";
import { AppShell } from "@/components/AppShell";
import { useAuthSession } from "@/components/AuthSessionProvider";
import { useTenantTheme } from "@/components/TenantThemeProvider";
import { AlertBanner } from "@/components/ui/AlertBanner";
import { DataTable, type DataTableColumn } from "@/components/ui/DataTable";
import { StatusBadge } from "@/components/ui/StatusBadge";
import { ApiClientError, apiRequest } from "@/lib/api/client";
import { formatUtcTimestamp } from "@/lib/i18n/catalog";

interface IncidentSummaryRow {
  uuid: string;
  reference_number: string;
  title: string;
  description: string;
  category_name: string | null;
  stage_code: string | null;
  stage_name: string | null;
  border_area: string | null;
  location?: {
    latitude: number | null;
    longitude: number | null;
    accuracy_meters?: number | null;
    precision_level?: string | null;
  } | null;
  received_at: string;
  version: number;
}

interface DashboardTotals {
  incidents: number;
  evidence_items: number;
  active_legal_holds: number;
  unverified_community_submissions: number | null;
}

interface DashboardSummaryData {
  scope?: "org_unit" | "tenant";
  org_node_scoping_enforced?: boolean;
  org_node?: { uuid: string; code: string; name: string } | null;
  totals: DashboardTotals;
  unit_totals?: { incidents: number; evidence_items: number } | null;
}

export default function OperationsHomePage() {
  const { theme, locale, t } = useTenantTheme();
  const {
    token,
    mfaEnrollmentRequired,
    activeTenantCode,
    signIn,
    setupMfa,
    confirmMfa,
  } = useAuthSession();

  const tenantCode = activeTenantCode ?? theme.tenantCode;

  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [mfaCode, setMfaCode] = useState("");
  const [mfaSetupSecret, setMfaSetupSecret] = useState<string | null>(null);
  const [mfaConfirmCode, setMfaConfirmCode] = useState("");

  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [successMsg, setSuccessMsg] = useState<string | null>(null);
  const [incidents, setIncidents] = useState<IncidentSummaryRow[]>([]);
  const [summary, setSummary] = useState<DashboardSummaryData | null>(null);

  // Queue Search & Stage Filter
  const [searchQuery, setSearchQuery] = useState("");
  const [stageFilter, setStageFilter] = useState("all");

  // New Incident Form
  const [incTitle, setIncTitle] = useState("");
  const [incCategory, setIncCategory] = useState("suspicious_activity");
  const [incArea, setIncArea] = useState("");
  const [incLatitude, setIncLatitude] = useState("");
  const [incLongitude, setIncLongitude] = useState("");
  const [incDescription, setIncDescription] = useState("");

  // Selected Incident for Amendment or Supervisory Review
  const [selected, setSelected] = useState<IncidentSummaryRow | null>(null);
  const [amendDescription, setAmendDescription] = useState("");
  const [amendReason, setAmendReason] = useState("");
  const [targetStage, setTargetStage] = useState("initial_review");
  const [reviewNotes, setReviewNotes] = useState("");

  const loadOperationalData = useCallback(async () => {
    if (!token || mfaEnrollmentRequired) return;
    setError(null);
    try {
      const [incRes, dashRes] = await Promise.all([
        apiRequest<{ data: IncidentSummaryRow[] }>("/incidents", { token, tenantCode }),
        apiRequest<{ data: DashboardSummaryData }>("/dashboard/summary", { token, tenantCode }),
      ]);
      setIncidents(incRes.data);
      setSummary(dashRes.data);
    } catch (err) {
      if (err instanceof ApiClientError) {
        setError(`${err.problem.title}: ${err.problem.detail}`);
      } else {
        setError("Unable to load operational data from the BORDERWATCH API.");
      }
    }
  }, [token, mfaEnrollmentRequired, tenantCode]);

  useEffect(() => {
    void loadOperationalData();
  }, [loadOperationalData]);

  const filteredIncidents = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return incidents.filter((row) => {
      if (stageFilter !== "all" && (row.stage_code ?? "") !== stageFilter) {
        return false;
      }
      if (!q) return true;
      return (
        row.reference_number.toLowerCase().includes(q) ||
        row.title.toLowerCase().includes(q) ||
        (row.border_area ?? "").toLowerCase().includes(q) ||
        (row.category_name ?? "").toLowerCase().includes(q)
      );
    });
  }, [incidents, searchQuery, stageFilter]);

  async function handleSignIn(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setError(null);
    setSuccessMsg(null);
    setLoading(true);
    try {
      await signIn(email, password, mfaCode);
      setPassword("");
      setMfaCode("");
    } catch (err) {
      if (err instanceof ApiClientError) {
        setError(`${err.problem.title}: ${err.problem.detail}`);
      } else {
        setError("Unable to connect to the BORDERWATCH API server.");
      }
    } finally {
      setLoading(false);
    }
  }

  async function handleStartMfaSetup() {
    setError(null);
    try {
      const res = await setupMfa();
      setMfaSetupSecret(res.secret);
    } catch (err) {
      setError(err instanceof ApiClientError ? err.problem.detail : "MFA setup failed.");
    }
  }

  async function handleConfirmMfa(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setError(null);
    try {
      await confirmMfa(mfaConfirmCode);
      setMfaSetupSecret(null);
      setMfaConfirmCode("");
      setSuccessMsg("MFA enabled and session upgraded.");
    } catch (err) {
      setError(err instanceof ApiClientError ? err.problem.detail : "MFA confirmation failed.");
    }
  }

  async function handleCreateIncident(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!token) return;
    setError(null);
    setSuccessMsg(null);

    const latRaw = incLatitude.trim();
    const lngRaw = incLongitude.trim();
    let parsedLat: number | undefined;
    let parsedLng: number | undefined;

    if ((latRaw !== "" && lngRaw === "") || (latRaw === "" && lngRaw !== "")) {
      setError("Coordinate Validation: Provide both latitude and longitude, or leave both fields blank.");
      return;
    }

    if (latRaw !== "" && lngRaw !== "") {
      parsedLat = Number(latRaw);
      parsedLng = Number(lngRaw);
      if (!Number.isFinite(parsedLat) || parsedLat < -90 || parsedLat > 90) {
        setError("Coordinate Validation: Latitude must be a valid decimal degree between -90 and 90.");
        return;
      }
      if (!Number.isFinite(parsedLng) || parsedLng < -180 || parsedLng > 180) {
        setError("Coordinate Validation: Longitude must be a valid decimal degree between -180 and 180.");
        return;
      }
    }

    try {
      const idempotencyKey =
        typeof crypto !== "undefined" && "randomUUID" in crypto
          ? crypto.randomUUID()
          : `web-${Date.now()}`;
      const nowIso = new Date().toISOString();
      const body: Record<string, unknown> = {
        category_code: incCategory,
        title: incTitle.trim(),
        description: incDescription.trim(),
        border_area: incArea.trim() || null,
        occurred_at: nowIso,
        reported_at: nowIso,
      };
      if (parsedLat !== undefined && parsedLng !== undefined) {
        body.latitude = parsedLat;
        body.longitude = parsedLng;
      }

      const res = await apiRequest<{ data: IncidentSummaryRow }>("/incidents", {
        method: "POST",
        token,
        tenantCode,
        idempotencyKey,
        body,
      });
      setIncTitle("");
      setIncDescription("");
      setIncArea("");
      setIncLatitude("");
      setIncLongitude("");
      setSuccessMsg(`Created incident ${res.data.reference_number}.`);
      await loadOperationalData();
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "Incident creation failed.");
    }
  }

  async function handleAmendIncident(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!token || !selected) return;
    setError(null);
    setSuccessMsg(null);
    try {
      await apiRequest(`/incidents/${selected.uuid}`, {
        method: "PATCH",
        token,
        tenantCode,
        body: {
          expected_version: selected.version,
          change_reason: amendReason.trim(),
          description: amendDescription.trim(),
        },
      });
      setAmendReason("");
      setSuccessMsg(`Amended incident ${selected.reference_number} (immutable revision logged).`);
      await loadOperationalData();
      setSelected(null);
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "Amendment failed.");
    }
  }

  async function handleReviewTransition(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!token || !selected) return;
    setError(null);
    setSuccessMsg(null);
    try {
      await apiRequest(`/incidents/${selected.uuid}/reviews`, {
        method: "POST",
        token,
        tenantCode,
        body: {
          to_stage_code: targetStage,
          notes: reviewNotes.trim() || null,
        },
      });
      setReviewNotes("");
      setSuccessMsg(`Transitioned ${selected.reference_number} to "${targetStage}".`);
      await loadOperationalData();
      setSelected(null);
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "Workflow transition failed.");
    }
  }

  const columns: Array<DataTableColumn<IncidentSummaryRow>> = [
    {
      key: "reference",
      header: "Reference",
      render: (row) => <span className="bw-ref-chip">{row.reference_number}</span>,
    },
    {
      key: "title",
      header: "Incident Title",
      render: (row) => <span style={{ fontWeight: 600 }}>{row.title}</span>,
    },
    {
      key: "category",
      header: "Category",
      render: (row) => row.category_name ?? "Uncategorised",
    },
    {
      key: "location",
      header: "Location",
      render: (row) => {
        const area = row.border_area?.trim() ?? "";
        const lat = row.location?.latitude;
        const lng = row.location?.longitude;
        const coords =
          typeof lat === "number" && typeof lng === "number"
            ? `${lat.toFixed(4)}, ${lng.toFixed(4)}`
            : "";
        if (area && coords) {
          return (
            <div>
              <div>{area}</div>
              <div className="bw-mono" style={{ color: "var(--bw-color-text-muted)", fontSize: "0.75rem" }}>
                {coords}
              </div>
            </div>
          );
        }
        if (coords) return <span className="bw-mono">{coords}</span>;
        return area || "—";
      },
    },
    {
      key: "status",
      header: "Workflow Stage",
      render: (row) => (
        <StatusBadge
          tone={row.stage_code === "verified" ? "verified" : row.stage_code === "rejected" ? "alert" : "info"}
          label={row.stage_name ?? row.stage_code ?? "Submitted"}
        />
      ),
    },
    {
      key: "receivedAtUtc",
      header: `Received (${theme.timeZone})`,
      render: (row) => (
        <span style={{ color: "var(--bw-color-text-secondary)", whiteSpace: "nowrap" }}>
          {formatUtcTimestamp(row.received_at, locale, theme.timeZone)}
        </span>
      ),
    },
    {
      key: "actions",
      header: "Actions",
      render: (row) => (
        <button
          type="button"
          className="bw-button bw-button-secondary bw-button-sm"
          onClick={() => {
            setSelected(row);
            setAmendDescription(row.description);
          }}
        >
          Amend / Review
        </button>
      ),
    },
  ];

  const isUnitScoped = summary?.scope === "org_unit";
  const scopeTitle = isUnitScoped
    ? `Authorised Unit: ${summary?.org_node?.name ?? "Assigned Unit"}`
    : "Tenant-Wide Operational Scope";

  return (
    <AppShell mode="operations">
      <section aria-labelledby="ops-heading" style={{ display: "grid", gap: "1.5rem" }}>
        <div className="bw-page-header">
          <div>
            <h1 id="ops-heading" className="bw-page-title">
              {theme.terminology.incidentReport} Workspace
            </h1>
            <p className="bw-page-subtitle">
              Structured incident intake, controlled amendment, and supervisory verification.
            </p>
          </div>
          {summary ? (
            <StatusBadge
              tone={isUnitScoped ? "info" : "neutral"}
              label={scopeTitle}
            />
          ) : null}
        </div>

        {error ? (
          <AlertBanner tone="alert" title="Action Error" urgent>
            {error}
          </AlertBanner>
        ) : null}

        {successMsg ? (
          <AlertBanner tone="verified" title="Success">
            {successMsg}
          </AlertBanner>
        ) : null}

        {!token ? (
          <div className="bw-auth-shell">
            <form className="bw-panel" onSubmit={handleSignIn} aria-labelledby="signin-heading">
              <div className="bw-panel-header">
                <div>
                  <h2 id="signin-heading" className="bw-panel-title">
                    Authorised Officer Sign-In
                  </h2>
                  <p className="bw-panel-subtitle">
                    Tenant-isolated session · Mandatory TOTP MFA for privileged roles
                  </p>
                </div>
              </div>
              <div className="bw-field">
                <label htmlFor="ops-email">Official Email</label>
                <input
                  id="ops-email"
                  type="email"
                  autoComplete="username"
                  required
                  placeholder="officer@agency.gov"
                  className="bw-input"
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                />
              </div>
              <div className="bw-field">
                <label htmlFor="ops-password">Password</label>
                <input
                  id="ops-password"
                  type="password"
                  autoComplete="current-password"
                  required
                  className="bw-input"
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                />
              </div>
              <div className="bw-field">
                <label htmlFor="ops-mfa">TOTP MFA Code</label>
                <input
                  id="ops-mfa"
                  type="text"
                  inputMode="numeric"
                  autoComplete="one-time-code"
                  placeholder="6-digit code (if enabled)"
                  className="bw-input"
                  value={mfaCode}
                  onChange={(e) => setMfaCode(e.target.value)}
                />
              </div>
              <button
                type="submit"
                className="bw-button bw-button-primary"
                style={{ inlineSize: "100%", marginBlockStart: "0.25rem" }}
                disabled={loading}
              >
                {loading ? "Signing in..." : "Sign in to tenant workspace"}
              </button>
            </form>
          </div>
        ) : mfaEnrollmentRequired ? (
          <div className="bw-auth-shell">
            <div className="bw-panel">
              <div className="bw-panel-header">
                <div>
                  <h2 className="bw-panel-title">Mandatory MFA Enrollment</h2>
                  <p className="bw-panel-subtitle">
                    Privileged roles require TOTP verification before accessing operational records.
                  </p>
                </div>
              </div>
              {!mfaSetupSecret ? (
                <button
                  type="button"
                  className="bw-button bw-button-primary"
                  style={{ inlineSize: "100%" }}
                  onClick={() => void handleStartMfaSetup()}
                >
                  Generate TOTP Secret
                </button>
              ) : (
                <form onSubmit={handleConfirmMfa}>
                  <div
                    style={{
                      padding: "0.75rem",
                      borderRadius: "var(--bw-radius-md)",
                      backgroundColor: "var(--bw-color-surface-subtle)",
                      border: "1px solid var(--bw-color-border)",
                      marginBlockEnd: "1rem",
                    }}
                  >
                    <div style={{ fontSize: "0.75rem", color: "var(--bw-color-text-secondary)", marginBlockEnd: "0.25rem" }}>
                      Authenticator Setup Secret
                    </div>
                    <code className="bw-mono" style={{ fontWeight: 700, wordBreak: "break-all" }}>
                      {mfaSetupSecret}
                    </code>
                  </div>
                  <div className="bw-field">
                    <label htmlFor="mfa-confirm-code">Enter 6-Digit Verification Code</label>
                    <input
                      id="mfa-confirm-code"
                      type="text"
                      inputMode="numeric"
                      required
                      maxLength={6}
                      placeholder="000000"
                      className="bw-input"
                      value={mfaConfirmCode}
                      onChange={(e) => setMfaConfirmCode(e.target.value)}
                    />
                  </div>
                  <button type="submit" className="bw-button bw-button-primary" style={{ inlineSize: "100%" }}>
                    Verify and Enable MFA
                  </button>
                </form>
              )}
            </div>
          </div>
        ) : (
          <>
            {summary ? (
              <div className="bw-kpi-grid" aria-label="Operational Summary Metrics">
                <div className="bw-kpi-card">
                  <span className="bw-kpi-label">{isUnitScoped ? "Unit Incidents" : "Tenant Incidents"}</span>
                  <span className="bw-kpi-value">{summary.totals.incidents}</span>
                  <span className="bw-kpi-meta">
                    {summary.scope === "tenant" && summary.unit_totals
                      ? `Authorised Unit (${summary.org_node?.name ?? "Unit"}): ${summary.unit_totals.incidents}`
                      : scopeTitle}
                  </span>
                </div>
                <div className="bw-kpi-card">
                  <span className="bw-kpi-label">{isUnitScoped ? "Unit Evidence Items" : "Tenant Evidence Items"}</span>
                  <span className="bw-kpi-value">{summary.totals.evidence_items}</span>
                  <span className="bw-kpi-meta">
                    {summary.scope === "tenant" && summary.unit_totals
                      ? `Authorised Unit: ${summary.unit_totals.evidence_items}`
                      : "SHA-256 hash-verified"}
                  </span>
                </div>
                <div className="bw-kpi-card">
                  <span className="bw-kpi-label">Active Legal Holds</span>
                  <span className="bw-kpi-value">{summary.totals.active_legal_holds}</span>
                  <span className="bw-kpi-meta">Protected from retention purge</span>
                </div>
                {summary.totals.unverified_community_submissions !== null ? (
                  <div className="bw-kpi-card">
                    <span className="bw-kpi-label">Unverified Community Queue</span>
                    <span className="bw-kpi-value">{summary.totals.unverified_community_submissions}</span>
                    <span className="bw-kpi-meta">Awaiting officer review</span>
                  </div>
                ) : null}
              </div>
            ) : null}

            <form className="bw-panel" onSubmit={handleCreateIncident} aria-labelledby="new-inc-heading">
              <div className="bw-panel-header">
                <div>
                  <h2 id="new-inc-heading" className="bw-panel-title">
                    Create Officer Incident Report
                  </h2>
                  <p className="bw-panel-subtitle">
                    Submitted records receive a unique reference number and immutable audit trail.
                  </p>
                </div>
              </div>

              <div className="bw-form-grid-2">
                <div className="bw-field">
                  <label htmlFor="inc-title">Incident Title</label>
                  <input
                    id="inc-title"
                    required
                    placeholder="Concise operational summary"
                    className="bw-input"
                    value={incTitle}
                    onChange={(e) => setIncTitle(e.target.value)}
                  />
                </div>
                <div className="bw-field">
                  <label htmlFor="inc-cat">Incident Category</label>
                  <select
                    id="inc-cat"
                    className="bw-select"
                    value={incCategory}
                    onChange={(e) => setIncCategory(e.target.value)}
                  >
                    <option value="suspicious_activity">Suspicious Border-Related Activity</option>
                    <option value="suspected_trafficking">Suspected Trafficking or Smuggling</option>
                    <option value="irregular_crossing">Suspected Irregular Border Crossing</option>
                    <option value="infrastructure_damage">Damage to Border Infrastructure</option>
                    <option value="abandoned_items">Abandoned or Suspicious Items</option>
                    <option value="officer_patrol_log">Officer Patrol Observation</option>
                  </select>
                </div>
              </div>

              <div className="bw-form-grid-3">
                <div className="bw-field">
                  <label htmlFor="inc-area">Border Area / Control Post</label>
                  <input
                    id="inc-area"
                    placeholder="e.g. Jibia Border Post, Katsina"
                    className="bw-input"
                    value={incArea}
                    onChange={(e) => setIncArea(e.target.value)}
                  />
                </div>
                <div className="bw-field">
                  <label htmlFor="inc-lat">Latitude (optional)</label>
                  <input
                    id="inc-lat"
                    type="number"
                    step="any"
                    min={-90}
                    max={90}
                    inputMode="decimal"
                    placeholder="e.g. 12.1000"
                    className="bw-input"
                    value={incLatitude}
                    onChange={(e) => setIncLatitude(e.target.value)}
                  />
                  <span className="bw-field-hint">Range: -90 to 90</span>
                </div>
                <div className="bw-field">
                  <label htmlFor="inc-lng">Longitude (optional)</label>
                  <input
                    id="inc-lng"
                    type="number"
                    step="any"
                    min={-180}
                    max={180}
                    inputMode="decimal"
                    placeholder="e.g. 8.5000"
                    className="bw-input"
                    value={incLongitude}
                    onChange={(e) => setIncLongitude(e.target.value)}
                  />
                  <span className="bw-field-hint">Range: -180 to 180</span>
                </div>
              </div>

              <div className="bw-field">
                <label htmlFor="inc-desc">Observation Details</label>
                <textarea
                  id="inc-desc"
                  required
                  rows={3}
                  placeholder="Record factual observations, sequence of events, and relevant border context..."
                  className="bw-textarea"
                  value={incDescription}
                  onChange={(e) => setIncDescription(e.target.value)}
                />
              </div>

              <div style={{ display: "flex", justifyContent: "flex-end" }}>
                <button type="submit" className="bw-button bw-button-primary">
                  Submit Incident Report
                </button>
              </div>
            </form>

            {selected ? (
              <div className="bw-form-grid-2">
                <form className="bw-panel" onSubmit={handleAmendIncident}>
                  <div className="bw-panel-header">
                    <div>
                      <h2 className="bw-panel-title">
                        Amend {selected.reference_number} (v{selected.version})
                      </h2>
                      <p className="bw-panel-subtitle">Original report history is preserved immutably.</p>
                    </div>
                    <button
                      type="button"
                      className="bw-button bw-button-secondary bw-button-sm"
                      onClick={() => setSelected(null)}
                    >
                      Close
                    </button>
                  </div>
                  <div className="bw-field">
                    <label htmlFor="amend-desc">Updated Description</label>
                    <textarea
                      id="amend-desc"
                      required
                      rows={3}
                      className="bw-textarea"
                      value={amendDescription}
                      onChange={(e) => setAmendDescription(e.target.value)}
                    />
                  </div>
                  <div className="bw-field">
                    <label htmlFor="amend-reason">Change Reason (required for audit)</label>
                    <input
                      id="amend-reason"
                      required
                      className="bw-input"
                      value={amendReason}
                      onChange={(e) => setAmendReason(e.target.value)}
                    />
                  </div>
                  <button type="submit" className="bw-button bw-button-primary">
                    Save Controlled Amendment
                  </button>
                </form>

                <form className="bw-panel" onSubmit={handleReviewTransition}>
                  <div className="bw-panel-header">
                    <div>
                      <h2 className="bw-panel-title">
                        Supervisory Review — {selected.reference_number}
                      </h2>
                      <p className="bw-panel-subtitle">All workflow transitions are recorded permanently.</p>
                    </div>
                  </div>
                  <div className="bw-field">
                    <label htmlFor="review-stage">Target Workflow Stage</label>
                    <select
                      id="review-stage"
                      className="bw-select"
                      value={targetStage}
                      onChange={(e) => setTargetStage(e.target.value)}
                    >
                      <option value="received">Received</option>
                      <option value="initial_review">Initial Review</option>
                      <option value="clarification_required">Additional Information Required</option>
                      <option value="referred">Referred</option>
                      <option value="under_assessment">Under Assessment</option>
                      <option value="verified">Verified</option>
                      <option value="rejected">Rejected</option>
                      <option value="closed">Closed</option>
                    </select>
                  </div>
                  <div className="bw-field">
                    <label htmlFor="review-notes">Review Decision Notes</label>
                    <textarea
                      id="review-notes"
                      rows={3}
                      className="bw-textarea"
                      value={reviewNotes}
                      onChange={(e) => setReviewNotes(e.target.value)}
                    />
                  </div>
                  <button type="submit" className="bw-button bw-button-primary">
                    Record Review Decision
                  </button>
                </form>
              </div>
            ) : null}

            <div style={{ display: "grid", gap: "0.75rem" }}>
              <div
                style={{
                  display: "flex",
                  flexWrap: "wrap",
                  justifyContent: "space-between",
                  alignItems: "center",
                  gap: "0.75rem",
                }}
              >
                <input
                  type="search"
                  aria-label="Filter incident queue"
                  placeholder="Search by reference, title, category, or border post..."
                  className="bw-input"
                  style={{ maxInlineSize: "24rem", minBlockSize: "38px" }}
                  value={searchQuery}
                  onChange={(e) => setSearchQuery(e.target.value)}
                />
                <div style={{ display: "flex", alignItems: "center", gap: "0.5rem" }}>
                  <label htmlFor="queue-stage-filter" style={{ fontSize: "0.8125rem", fontWeight: 600, color: "var(--bw-color-text-secondary)" }}>
                    Stage:
                  </label>
                  <select
                    id="queue-stage-filter"
                    className="bw-select-compact"
                    value={stageFilter}
                    onChange={(e) => setStageFilter(e.target.value)}
                  >
                    <option value="all">All Stages ({incidents.length})</option>
                    <option value="submitted">Submitted</option>
                    <option value="initial_review">Initial Review</option>
                    <option value="verified">Verified</option>
                    <option value="closed">Closed</option>
                  </select>
                </div>
              </div>

              <DataTable
                caption={`${theme.terminology.incidentReport} Queue`}
                columns={columns}
                rows={filteredIncidents}
                rowKey={(row) => row.uuid}
                emptyMessage={t("empty.noRecords")}
              />
            </div>
          </>
        )}
      </section>
    </AppShell>
  );
}
