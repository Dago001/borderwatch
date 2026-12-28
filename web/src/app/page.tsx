"use client";

import React, { useCallback, useEffect, useState } from "react";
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
    user,
    mfaEnrollmentRequired,
    activeTenantCode,
    signIn,
    setupMfa,
    confirmMfa,
    signOut,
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
      render: (row) => <span className="bw-mono">{row.reference_number}</span>,
    },
    { key: "title", header: "Title", render: (row) => row.title },
    { key: "category", header: "Category", render: (row) => row.category_name ?? "Uncategorised" },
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
            <span>
              {area} <span className="bw-mono">({coords})</span>
            </span>
          );
        }
        if (coords) return <span className="bw-mono">{coords}</span>;
        return area || "—";
      },
    },
    {
      key: "status",
      header: "Stage",
      render: (row) => (
        <StatusBadge
          tone={row.stage_code === "verified" ? "verified" : "info"}
          label={row.stage_name ?? row.stage_code ?? "Submitted"}
        />
      ),
    },
    {
      key: "receivedAtUtc",
      header: `Received (${theme.timeZone})`,
      render: (row) => formatUtcTimestamp(row.received_at, locale, theme.timeZone),
    },
    {
      key: "actions",
      header: "Actions",
      render: (row) => (
        <button
          type="button"
          className="bw-button bw-button-secondary"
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

  return (
    <AppShell mode="operations">
      <section aria-labelledby="ops-heading" style={{ display: "grid", gap: "1.25rem" }}>
        <div style={{ display: "flex", flexWrap: "wrap", justifyContent: "space-between", alignItems: "baseline", gap: "0.75rem" }}>
          <div>
            <h1 id="ops-heading" style={{ margin: 0, fontSize: "1.5rem" }}>
              {theme.terminology.incidentReport} Workspace
            </h1>
            <p style={{ marginBlockStart: "0.25rem", marginBlockEnd: 0, color: "var(--bw-color-text-secondary)" }}>
              Tenant-isolated operational workspace backed by live MySQL 8.4 endpoints.
            </p>
          </div>
          <div style={{ display: "flex", gap: "0.5rem", flexWrap: "wrap", alignItems: "center" }}>
            <StatusBadge
              tone={token && !mfaEnrollmentRequired ? "verified" : "neutral"}
              label={
                token
                  ? mfaEnrollmentRequired
                    ? "MFA Enrollment Required"
                    : `Signed in: ${user?.email ?? "Officer"}`
                  : "Sign-In Required"
              }
            />
            {token ? (
              <button type="button" className="bw-button bw-button-secondary" onClick={() => void signOut()}>
                Sign out
              </button>
            ) : null}
          </div>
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
          <form className="bw-panel" onSubmit={handleSignIn} aria-labelledby="signin-heading" style={{ maxInlineSize: "32rem" }}>
            <h2 id="signin-heading" style={{ marginBlockStart: 0, fontSize: "1.125rem" }}>
              Authorised Officer Sign-In
            </h2>
            <div className="bw-field">
              <label htmlFor="ops-email">Official email</label>
              <input id="ops-email" type="email" autoComplete="username" required className="bw-input" value={email} onChange={(e) => setEmail(e.target.value)} />
            </div>
            <div className="bw-field">
              <label htmlFor="ops-password">Password</label>
              <input id="ops-password" type="password" autoComplete="current-password" required className="bw-input" value={password} onChange={(e) => setPassword(e.target.value)} />
            </div>
            <div className="bw-field">
              <label htmlFor="ops-mfa">TOTP MFA code (if enabled)</label>
              <input id="ops-mfa" type="text" inputMode="numeric" autoComplete="one-time-code" className="bw-input" value={mfaCode} onChange={(e) => setMfaCode(e.target.value)} />
            </div>
            <button type="submit" className="bw-button bw-button-primary" disabled={loading}>
              {loading ? "Signing in..." : "Sign in to tenant workspace"}
            </button>
          </form>
        ) : mfaEnrollmentRequired ? (
          <div className="bw-panel" style={{ maxInlineSize: "36rem" }}>
            <h2 style={{ marginBlockStart: 0, fontSize: "1.125rem" }}>Mandatory MFA Enrollment</h2>
            <p style={{ color: "var(--bw-color-text-secondary)" }}>
              Your privileged role requires TOTP multi-factor authentication before accessing operational records.
            </p>
            {!mfaSetupSecret ? (
              <button type="button" className="bw-button bw-button-primary" onClick={() => void handleStartMfaSetup()}>
                Generate TOTP Secret
              </button>
            ) : (
              <form onSubmit={handleConfirmMfa}>
                <p>
                  Authenticator Secret: <code className="bw-mono">{mfaSetupSecret}</code>
                </p>
                <div className="bw-field">
                  <label htmlFor="mfa-confirm-code">Enter 6-digit TOTP code</label>
                  <input id="mfa-confirm-code" type="text" inputMode="numeric" required maxLength={6} className="bw-input" value={mfaConfirmCode} onChange={(e) => setMfaConfirmCode(e.target.value)} />
                </div>
                <button type="submit" className="bw-button bw-button-primary">
                  Verify and enable MFA
                </button>
              </form>
            )}
          </div>
        ) : (
          <>
            {summary ? (
              <div style={{ display: "grid", gap: "0.5rem" }}>
                <div style={{ display: "flex", flexWrap: "wrap", gap: "0.5rem", alignItems: "center" }}>
                  <span style={{ fontSize: "0.8125rem", fontWeight: 600, color: "var(--bw-color-text-secondary)" }}>
                    {summary.scope === "org_unit"
                      ? `Authorised Unit Scope (${summary.org_node?.name ?? "Assigned Unit"}):`
                      : "Tenant-Wide Scope:"}
                  </span>
                  <StatusBadge
                    tone="info"
                    label={`${summary.scope === "org_unit" ? "Unit" : "Tenant"} Incidents: ${summary.totals.incidents}`}
                  />
                  <StatusBadge
                    tone="info"
                    label={`${summary.scope === "org_unit" ? "Unit" : "Tenant"} Evidence Items: ${summary.totals.evidence_items}`}
                  />
                  <StatusBadge
                    tone="neutral"
                    label={`${summary.scope === "org_unit" ? "Unit" : "Tenant"} Active Legal Holds: ${summary.totals.active_legal_holds}`}
                  />
                  {summary.totals.unverified_community_submissions !== null ? (
                    <StatusBadge
                      tone="unverified"
                      label={`Unverified Community Queue: ${summary.totals.unverified_community_submissions}`}
                    />
                  ) : null}
                </div>
                {summary.scope === "tenant" && summary.unit_totals ? (
                  <div style={{ display: "flex", flexWrap: "wrap", gap: "0.5rem", alignItems: "center" }}>
                    <span style={{ fontSize: "0.8125rem", fontWeight: 600, color: "var(--bw-color-text-secondary)" }}>
                      Authorised Unit ({summary.org_node?.name ?? "Assigned Unit"}):
                    </span>
                    <StatusBadge tone="neutral" label={`Unit Incidents: ${summary.unit_totals.incidents}`} />
                    <StatusBadge tone="neutral" label={`Unit Evidence Items: ${summary.unit_totals.evidence_items}`} />
                  </div>
                ) : null}
              </div>
            ) : null}

            <form className="bw-panel" onSubmit={handleCreateIncident} aria-labelledby="new-inc-heading">
              <h2 id="new-inc-heading" style={{ marginBlockStart: 0, fontSize: "1.125rem" }}>
                Create Officer Incident Report
              </h2>
              <div style={{ display: "grid", gap: "0.75rem", gridTemplateColumns: "repeat(auto-fit, minmax(220px, 1fr))" }}>
                <div className="bw-field">
                  <label htmlFor="inc-title">Title</label>
                  <input id="inc-title" required className="bw-input" value={incTitle} onChange={(e) => setIncTitle(e.target.value)} />
                </div>
                <div className="bw-field">
                  <label htmlFor="inc-cat">Category</label>
                  <select id="inc-cat" className="bw-select" value={incCategory} onChange={(e) => setIncCategory(e.target.value)}>
                    <option value="suspicious_activity">Suspicious Border-Related Activity</option>
                    <option value="suspected_trafficking">Suspected Trafficking or Smuggling</option>
                    <option value="irregular_crossing">Suspected Irregular Border Crossing</option>
                    <option value="infrastructure_damage">Damage to Border Infrastructure</option>
                    <option value="abandoned_items">Abandoned or Suspicious Items</option>
                    <option value="officer_patrol_log">Officer Patrol Observation</option>
                  </select>
                </div>
                <div className="bw-field">
                  <label htmlFor="inc-area">Border Area / Post</label>
                  <input id="inc-area" className="bw-input" value={incArea} onChange={(e) => setIncArea(e.target.value)} />
                </div>
                <div className="bw-field">
                  <label htmlFor="inc-lat">Latitude (optional, -90 to 90)</label>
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
                </div>
                <div className="bw-field">
                  <label htmlFor="inc-lng">Longitude (optional, -180 to 180)</label>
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
                </div>
              </div>
              <div className="bw-field">
                <label htmlFor="inc-desc">Observation Details</label>
                <textarea id="inc-desc" required rows={3} className="bw-textarea" value={incDescription} onChange={(e) => setIncDescription(e.target.value)} />
              </div>
              <button type="submit" className="bw-button bw-button-primary">
                Submit incident report
              </button>
            </form>

            {selected ? (
              <div style={{ display: "grid", gap: "1rem", gridTemplateColumns: "repeat(auto-fit, minmax(300px, 1fr))" }}>
                <form className="bw-panel" onSubmit={handleAmendIncident}>
                  <h2 style={{ marginBlockStart: 0, fontSize: "1.0625rem" }}>
                    Amend {selected.reference_number} (v{selected.version})
                  </h2>
                  <div className="bw-field">
                    <label htmlFor="amend-desc">Updated description</label>
                    <textarea id="amend-desc" required rows={3} className="bw-textarea" value={amendDescription} onChange={(e) => setAmendDescription(e.target.value)} />
                  </div>
                  <div className="bw-field">
                    <label htmlFor="amend-reason">Change reason (required for audit)</label>
                    <input id="amend-reason" required className="bw-input" value={amendReason} onChange={(e) => setAmendReason(e.target.value)} />
                  </div>
                  <button type="submit" className="bw-button bw-button-primary">
                    Save controlled amendment
                  </button>
                </form>

                <form className="bw-panel" onSubmit={handleReviewTransition}>
                  <h2 style={{ marginBlockStart: 0, fontSize: "1.0625rem" }}>
                    Supervisory Review — {selected.reference_number}
                  </h2>
                  <div className="bw-field">
                    <label htmlFor="review-stage">Target Workflow Stage</label>
                    <select id="review-stage" className="bw-select" value={targetStage} onChange={(e) => setTargetStage(e.target.value)}>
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
                    <label htmlFor="review-notes">Review decision notes</label>
                    <textarea id="review-notes" rows={3} className="bw-textarea" value={reviewNotes} onChange={(e) => setReviewNotes(e.target.value)} />
                  </div>
                  <button type="submit" className="bw-button bw-button-primary">
                    Record review decision
                  </button>
                </form>
              </div>
            ) : null}
          </>
        )}

        <DataTable
          caption={`${theme.terminology.incidentReport} Queue`}
          columns={columns}
          rows={incidents}
          rowKey={(row) => row.uuid}
          emptyMessage={t("empty.noRecords")}
        />
      </section>
    </AppShell>
  );
}
