"use client";

import React, { useState } from "react";
import { AppShell } from "@/components/AppShell";
import { useAuthSession } from "@/components/AuthSessionProvider";
import { useTenantTheme } from "@/components/TenantThemeProvider";
import { AlertBanner } from "@/components/ui/AlertBanner";
import { DataTable, type DataTableColumn } from "@/components/ui/DataTable";
import { StatusBadge } from "@/components/ui/StatusBadge";
import {
  ApiClientError,
  apiDownloadBlob,
  apiRequest,
  apiUploadFile,
} from "@/lib/api/client";

interface EvidenceDetail {
  uuid: string;
  evidence_reference: string;
  original_filename: string;
  detected_mime_type: string;
  file_size_bytes: number;
  server_sha256: string;
  review_status: string;
  hashes?: Array<{
    uuid: string;
    algorithm: string;
    hash_value: string;
    verification_result: string;
    calculated_at: string;
  }>;
  custody_events?: Array<{
    uuid: string;
    event_type: string;
    notes: string;
    recorded_at: string;
  }>;
}

export default function EvidenceCustodyPage() {
  const { theme } = useTenantTheme();
  const { token, activeTenantCode } = useAuthSession();
  const tenantCode = activeTenantCode ?? theme.tenantCode;

  const [incidentUuid, setIncidentUuid] = useState("");
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [lookupUuid, setLookupUuid] = useState("");
  const [detail, setDetail] = useState<EvidenceDetail | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [statusMsg, setStatusMsg] = useState<string | null>(null);

  async function handleUpload(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!token || !selectedFile || !incidentUuid.trim()) return;
    setError(null);
    setStatusMsg(null);
    try {
      const formData = new FormData();
      formData.append("file", selectedFile);
      formData.append("source_declaration", "officer_web_upload");
      const res = await apiUploadFile<{ data: EvidenceDetail }>(
        `/incidents/${incidentUuid.trim()}/evidence`,
        formData,
        { token, tenantCode },
      );
      setLookupUuid(res.data.uuid);
      setStatusMsg(`Uploaded ${res.data.evidence_reference} (SHA-256: ${res.data.server_sha256}).`);
      await fetchEvidence(res.data.uuid);
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "Upload failed.");
    }
  }

  async function fetchEvidence(uuid: string) {
    if (!token || !uuid.trim()) return;
    setError(null);
    try {
      const res = await apiRequest<{ data: EvidenceDetail }>(`/evidence/${uuid.trim()}`, {
        token,
        tenantCode,
      });
      setDetail(res.data);
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "Lookup failed.");
    }
  }

  async function handleVerify() {
    if (!token || !detail) return;
    setError(null);
    setStatusMsg(null);
    try {
      const res = await apiRequest<{ data: { integrity_status: string; verified_sha256: string } }>(
        `/evidence/${detail.uuid}/verify`,
        { method: "POST", token, tenantCode },
      );
      setStatusMsg(`Integrity ${res.data.integrity_status}: ${res.data.verified_sha256}`);
      await fetchEvidence(detail.uuid);
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "Verification failed.");
    }
  }

  async function handleDownload() {
    if (!token || !detail) return;
    setError(null);
    try {
      const { blob, sha256 } = await apiDownloadBlob(`/evidence/${detail.uuid}/download`, {
        token,
        tenantCode,
      });
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = detail.original_filename;
      a.click();
      URL.revokeObjectURL(url);
      setStatusMsg(`Authorised download verified (SHA-256: ${sha256 ?? detail.server_sha256}).`);
      await fetchEvidence(detail.uuid);
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "Download denied.");
    }
  }

  const custodyCols: Array<DataTableColumn<{ uuid: string; event_type: string; notes: string; recorded_at: string }>> = [
    { key: "event", header: "Custody Event", render: (r) => <StatusBadge tone={r.event_type === "tamper_detected" ? "alert" : "info"} label={r.event_type} /> },
    { key: "notes", header: "Notes", render: (r) => r.notes },
    { key: "time", header: "Recorded (UTC)", render: (r) => <span className="bw-mono">{r.recorded_at}</span> },
  ];

  return (
    <AppShell mode="operations">
      <section aria-labelledby="ev-heading" style={{ display: "grid", gap: "1.25rem" }}>
        <h1 id="ev-heading" style={{ margin: 0, fontSize: "1.5rem" }}>
          Digital Evidence Custody &amp; Integrity Verification
        </h1>

        {!token ? (
          <AlertBanner tone="info" title="Sign-In Required">
            Sign in on the Operations workspace first to upload, inspect, verify, or download tenant evidence.
          </AlertBanner>
        ) : null}

        {error ? <AlertBanner tone="alert" title="Evidence Error" urgent>{error}</AlertBanner> : null}
        {statusMsg ? <AlertBanner tone="verified" title="Evidence Status">{statusMsg}</AlertBanner> : null}

        <div style={{ display: "grid", gap: "1rem", gridTemplateColumns: "repeat(auto-fit, minmax(300px, 1fr))" }}>
          <form className="bw-panel" onSubmit={handleUpload}>
            <h2 style={{ marginBlockStart: 0, fontSize: "1.0625rem" }}>Upload Evidence to Incident</h2>
            <div className="bw-field">
              <label htmlFor="ev-incident-uuid">Incident UUID</label>
              <input id="ev-incident-uuid" required className="bw-input bw-mono" value={incidentUuid} onChange={(e) => setIncidentUuid(e.target.value)} />
            </div>
            <div className="bw-field">
              <label htmlFor="ev-file">Evidence file (JPEG, PNG, WebP, PDF, MP4, TXT)</label>
              <input id="ev-file" type="file" required className="bw-input" onChange={(e) => setSelectedFile(e.target.files?.[0] ?? null)} />
            </div>
            <button type="submit" className="bw-button bw-button-primary" disabled={!token}>
              Upload &amp; compute SHA-256
            </button>
          </form>

          <form
            className="bw-panel"
            onSubmit={(e) => {
              e.preventDefault();
              void fetchEvidence(lookupUuid);
            }}
          >
            <h2 style={{ marginBlockStart: 0, fontSize: "1.0625rem" }}>Inspect Evidence Record</h2>
            <div className="bw-field">
              <label htmlFor="ev-lookup-uuid">Evidence UUID</label>
              <input id="ev-lookup-uuid" required className="bw-input bw-mono" value={lookupUuid} onChange={(e) => setLookupUuid(e.target.value)} />
            </div>
            <button type="submit" className="bw-button bw-button-secondary" disabled={!token}>
              Load custody timeline
            </button>
          </form>
        </div>

        {detail ? (
          <div className="bw-panel" style={{ display: "grid", gap: "1rem" }}>
            <div style={{ display: "flex", justifyContent: "space-between", flexWrap: "wrap", gap: "0.75rem", alignItems: "center" }}>
              <div>
                <h2 style={{ margin: 0, fontSize: "1.125rem" }}>
                  {detail.evidence_reference} — {detail.original_filename}
                </h2>
                <p className="bw-mono" style={{ marginBlockStart: "0.25rem", marginBlockEnd: 0 }}>
                  SHA-256: {detail.server_sha256} ({detail.detected_mime_type}, {detail.file_size_bytes} bytes)
                </p>
              </div>
              <div style={{ display: "flex", gap: "0.5rem" }}>
                <button type="button" className="bw-button bw-button-secondary" onClick={() => void handleVerify()}>
                  Verify SHA-256
                </button>
                <button type="button" className="bw-button bw-button-primary" onClick={() => void handleDownload()}>
                  Authorised Download
                </button>
              </div>
            </div>

            <DataTable
              caption="Append-Only Chain of Custody"
              columns={custodyCols}
              rows={detail.custody_events ?? []}
              rowKey={(r) => r.uuid}
              emptyMessage="No custody events recorded."
            />
          </div>
        ) : null}
      </section>
    </AppShell>
  );
}
