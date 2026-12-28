"use client";

import React, { useCallback, useEffect, useState } from "react";
import { AppShell } from "@/components/AppShell";
import { useAuthSession } from "@/components/AuthSessionProvider";
import { useTenantTheme } from "@/components/TenantThemeProvider";
import { AlertBanner } from "@/components/ui/AlertBanner";
import { DataTable, type DataTableColumn } from "@/components/ui/DataTable";
import { StatusBadge } from "@/components/ui/StatusBadge";
import { ApiClientError, apiRequest } from "@/lib/api/client";

interface CommunityQueueItem {
  uuid: string;
  reference_number: string;
  category_name: string | null;
  verification_status: string;
  reporting_mode: string;
  description: string;
  community_name: string | null;
  received_at: string;
}

export default function CommunityReviewQueuePage() {
  const { theme } = useTenantTheme();
  const { token, activeTenantCode } = useAuthSession();
  const tenantCode = activeTenantCode ?? theme.tenantCode;

  const [items, setItems] = useState<CommunityQueueItem[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  const loadQueue = useCallback(async () => {
    if (!token) return;
    setError(null);
    try {
      const res = await apiRequest<{ data: CommunityQueueItem[] }>("/community/queue", {
        token,
        tenantCode,
      });
      setItems(res.data);
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "Could not load community queue.");
    }
  }, [token, tenantCode]);

  useEffect(() => {
    void loadQueue();
  }, [loadQueue]);

  async function handleReview(uuid: string, action: "acknowledge" | "accept" | "close") {
    if (!token) return;
    setError(null);
    setMessage(null);
    try {
      await apiRequest(`/community/queue/${uuid}/review`, {
        method: "POST",
        token,
        tenantCode,
        body: {
          action,
          reason: action === "close" ? "Closed after supervisory assessment." : null,
        },
      });
      setMessage(`Applied "${action}" to submission.`);
      await loadQueue();
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "Review action failed.");
    }
  }

  const columns: Array<DataTableColumn<CommunityQueueItem>> = [
    { key: "ref", header: "Reference", render: (r) => <span className="bw-mono">{r.reference_number}</span> },
    {
      key: "status",
      header: "Status",
      render: (r) => (
        <StatusBadge
          tone={r.verification_status === "UNVERIFIED" ? "unverified" : "info"}
          label={r.verification_status}
        />
      ),
    },
    { key: "mode", header: "Privacy Mode", render: (r) => r.reporting_mode },
    { key: "desc", header: "Report Summary", render: (r) => r.description },
    {
      key: "actions",
      header: "Officer Review",
      render: (r) => (
        <div style={{ display: "flex", gap: "0.375rem", flexWrap: "wrap" }}>
          <button type="button" className="bw-button bw-button-secondary" onClick={() => void handleReview(r.uuid, "acknowledge")}>
            Acknowledge
          </button>
          <button type="button" className="bw-button bw-button-primary" onClick={() => void handleReview(r.uuid, "accept")}>
            Accept to Review
          </button>
          <button type="button" className="bw-button bw-button-secondary" onClick={() => void handleReview(r.uuid, "close")}>
            Close
          </button>
        </div>
      ),
    },
  ];

  return (
    <AppShell mode="operations">
      <section aria-labelledby="cq-heading" style={{ display: "grid", gap: "1.25rem" }}>
        <h1 id="cq-heading" style={{ margin: 0, fontSize: "1.5rem" }}>
          Isolated Community Submissions Review Queue
        </h1>
        <p style={{ margin: 0, color: "var(--bw-color-text-secondary)" }}>
          All community submissions arrive marked UNVERIFIED. Reporter contact details are encrypted and excluded from queue listings. Accepting a submission creates an official incident in Initial Review (never auto-verified).
        </p>

        {!token ? <AlertBanner tone="info" title="Sign-In Required">Sign in with a reviewer role on the Operations page to review community submissions.</AlertBanner> : null}
        {error ? <AlertBanner tone="alert" title="Queue Error" urgent>{error}</AlertBanner> : null}
        {message ? <AlertBanner tone="verified" title="Review Recorded">{message}</AlertBanner> : null}

        <DataTable
          caption="Community Submissions Queue"
          columns={columns}
          rows={items}
          rowKey={(r) => r.uuid}
          emptyMessage="No community submissions currently in the tenant queue."
        />
      </section>
    </AppShell>
  );
}
