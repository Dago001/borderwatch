"use client";

import React, { useState } from "react";
import { AppShell } from "@/components/AppShell";
import { useTenantTheme } from "@/components/TenantThemeProvider";
import { AlertBanner } from "@/components/ui/AlertBanner";
import { StatusBadge } from "@/components/ui/StatusBadge";
import { ApiClientError, apiRequest } from "@/lib/api/client";

type ReportingMode = "anonymous" | "confidential";

interface SubmissionReceipt {
  reference_number: string;
  verification_status: string;
  public_status_message: string;
}

export default function CommunityPortalPage() {
  const { theme, locale, t } = useTenantTheme();

  const [reportingMode, setReportingMode] = useState<ReportingMode>("anonymous");
  const [categoryCode, setCategoryCode] = useState("suspicious_activity");
  const [description, setDescription] = useState("");
  const [communityName, setCommunityName] = useState("");
  const [contactName, setContactName] = useState("");
  const [contactPhone, setContactPhone] = useState("");
  const [honeypot, setHoneypot] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [receipt, setReceipt] = useState<SubmissionReceipt | null>(null);

  const [trackRef, setTrackRef] = useState("");
  const [trackResult, setTrackResult] = useState<SubmissionReceipt | null>(null);

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setErrorMessage(null);

    if (description.trim().length < 10) {
      setErrorMessage("Enter at least 10 characters describing what you observed.");
      return;
    }

    setSubmitting(true);
    try {
      const response = await apiRequest<{ data: SubmissionReceipt }>(
        `/public/${encodeURIComponent(theme.tenantCode)}/community/submissions`,
        {
          method: "POST",
          body: {
            category_code: categoryCode,
            reporting_mode: reportingMode,
            description: description.trim(),
            community_name: communityName.trim() || null,
            preferred_language: locale,
            contact_name: reportingMode === "confidential" ? contactName.trim() || null : null,
            contact_phone: reportingMode === "confidential" ? contactPhone.trim() || null : null,
            website: honeypot,
          },
        },
      );
      setReceipt(response.data);
      setDescription("");
    } catch (err) {
      if (err instanceof ApiClientError) {
        setErrorMessage(`${err.problem.title}: ${err.problem.detail}`);
      } else {
        setErrorMessage("Could not reach the tenant reporting portal. Check your connection and try again.");
      }
    } finally {
      setSubmitting(false);
    }
  }

  async function handleTrackStatus(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setErrorMessage(null);
    if (!trackRef.trim()) return;
    try {
      const res = await apiRequest<{ data: SubmissionReceipt }>(
        `/public/${encodeURIComponent(theme.tenantCode)}/community/status/${encodeURIComponent(trackRef.trim())}`,
      );
      setTrackResult(res.data);
    } catch (err) {
      setTrackResult(null);
      setErrorMessage(err instanceof ApiClientError ? err.problem.detail : "Reference lookup failed.");
    }
  }

  return (
    <AppShell mode="community">
      <section aria-labelledby="community-heading" style={{ maxInlineSize: "48rem", display: "grid", gap: "1.25rem" }}>
        <h1 id="community-heading" style={{ margin: 0, fontSize: "1.5rem" }}>
          {theme.terminology.communitySubmission} Portal
        </h1>

        <AlertBanner tone="unverified" title="Resident Safety Notice">
          {t("community.safetyWarning")}
        </AlertBanner>

        {receipt ? (
          <AlertBanner tone="verified" title="Submission Received">
            <p style={{ marginBlockStart: 0 }}>
              Reference: <strong className="bw-mono">{receipt.reference_number}</strong> · Status:{" "}
              <StatusBadge tone="unverified" label={receipt.verification_status} />
            </p>
            <p style={{ marginBlockEnd: 0 }}>{receipt.public_status_message}</p>
          </AlertBanner>
        ) : null}

        {errorMessage ? (
          <AlertBanner tone="alert" title="Submission Notice" urgent>
            {errorMessage}
          </AlertBanner>
        ) : null}

        <form className="bw-panel" onSubmit={handleSubmit} aria-labelledby="intake-heading" noValidate>
          <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", marginBlockEnd: "1rem", flexWrap: "wrap", gap: "0.5rem" }}>
            <h2 id="intake-heading" style={{ margin: 0, fontSize: "1.125rem" }}>
              Submit a Border Community Report
            </h2>
            <StatusBadge tone="unverified" label={t("status.unverified")} />
          </div>

          <p style={{ marginBlockStart: 0, color: "var(--bw-color-text-secondary)", fontSize: "0.9375rem" }}>
            No account is required for public anonymous reporting where enabled by the tenant. All submissions begin as UNVERIFIED in an isolated review queue.
          </p>

          {/* Honeypot field hidden from human users and assistive technology */}
          <div style={{ display: "none" }} aria-hidden="true">
            <label htmlFor="comm-website">Website</label>
            <input id="comm-website" name="website" tabIndex={-1} autoComplete="off" value={honeypot} onChange={(e) => setHoneypot(e.target.value)} />
          </div>

          <fieldset style={{ border: "1px solid var(--bw-color-border)", borderRadius: "4px", padding: "0.75rem 1rem", marginBlockEnd: "1rem" }}>
            <legend style={{ fontWeight: 600, paddingInline: "0.25rem" }}>Reporting privacy mode</legend>
            <div style={{ display: "flex", flexWrap: "wrap", gap: "1rem", marginBlockStart: "0.25rem" }}>
              {(["anonymous", "confidential"] as ReportingMode[]).map((mode) => (
                <label key={mode} style={{ display: "inline-flex", alignItems: "center", gap: "0.375rem", minBlockSize: "44px" }}>
                  <input type="radio" name="reporting_mode" value={mode} checked={reportingMode === mode} onChange={() => setReportingMode(mode)} />
                  <span>{mode === "anonymous" ? "Anonymous (no contact details)" : "Confidential (optional encrypted contact)"}</span>
                </label>
              ))}
            </div>
          </fieldset>

          <div className="bw-field">
            <label htmlFor="comm-category">Category</label>
            <select id="comm-category" name="category_code" className="bw-select" value={categoryCode} onChange={(e) => setCategoryCode(e.target.value)}>
              <option value="suspicious_activity">Suspicious Border-Related Activity</option>
              <option value="suspected_trafficking">Suspected Trafficking or Smuggling</option>
              <option value="irregular_crossing">Suspected Irregular Border Crossing</option>
              <option value="infrastructure_damage">Damage to Border Infrastructure</option>
              <option value="abandoned_items">Abandoned or Suspicious Items</option>
            </select>
          </div>

          <div className="bw-field">
            <label htmlFor="comm-community">Community or nearest landmark (optional)</label>
            <input id="comm-community" name="community_name" type="text" className="bw-input" value={communityName} onChange={(e) => setCommunityName(e.target.value)} />
          </div>

          <div className="bw-field">
            <label htmlFor="comm-description">What did you observe? (required)</label>
            <span id="comm-desc-hint" style={{ fontSize: "0.875rem", color: "var(--bw-color-text-secondary)" }}>
              Provide factual details (minimum 10 characters). Do not include national ID numbers or bank details.
            </span>
            <textarea id="comm-description" name="description" className="bw-textarea" rows={4} required minLength={10} aria-describedby="comm-desc-hint" value={description} onChange={(e) => setDescription(e.target.value)} />
          </div>

          {reportingMode === "confidential" ? (
            <>
              <div className="bw-field">
                <label htmlFor="comm-contact-name">Your name (optional, encrypted at rest)</label>
                <input id="comm-contact-name" name="contact_name" type="text" autoComplete="name" className="bw-input" value={contactName} onChange={(e) => setContactName(e.target.value)} />
              </div>
              <div className="bw-field">
                <label htmlFor="comm-contact-phone">Contact phone (optional, encrypted at rest)</label>
                <input id="comm-contact-phone" name="contact_phone" type="tel" autoComplete="tel" className="bw-input" value={contactPhone} onChange={(e) => setContactPhone(e.target.value)} />
              </div>
            </>
          ) : null}

          <button type="submit" className="bw-button bw-button-primary" disabled={submitting}>
            {submitting ? "Sending report..." : "Send community report"}
          </button>
        </form>

        <form className="bw-panel" onSubmit={handleTrackStatus} aria-labelledby="track-heading">
          <h2 id="track-heading" style={{ marginBlockStart: 0, fontSize: "1.0625rem" }}>
            Track Submission Status
          </h2>
          <div className="bw-field">
            <label htmlFor="track-ref">Reference number (e.g. BWC-20261228-XXXXXX)</label>
            <input id="track-ref" className="bw-input bw-mono" value={trackRef} onChange={(e) => setTrackRef(e.target.value)} />
          </div>
          <button type="submit" className="bw-button bw-button-secondary">
            Check status
          </button>
          {trackResult ? (
            <p style={{ marginBlockEnd: 0, marginBlockStart: "0.75rem" }}>
              <strong className="bw-mono">{trackResult.reference_number}</strong>:{" "}
              <StatusBadge tone="info" label={trackResult.verification_status} /> — {trackResult.public_status_message}
            </p>
          ) : null}
        </form>
      </section>
    </AppShell>
  );
}
