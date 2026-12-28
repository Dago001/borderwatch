"use client";

import React, { useCallback, useEffect, useState } from "react";
import { AppShell } from "@/components/AppShell";
import { useAuthSession } from "@/components/AuthSessionProvider";
import { useTenantTheme } from "@/components/TenantThemeProvider";
import { AlertBanner } from "@/components/ui/AlertBanner";
import { DataTable, type DataTableColumn } from "@/components/ui/DataTable";
import { StatusBadge } from "@/components/ui/StatusBadge";
import { ApiClientError, apiRequest } from "@/lib/api/client";

interface OrgNodeRow {
  uuid: string;
  node_type: string;
  code: string;
  name: string;
  status: string;
}

interface AdminUserRow {
  user_uuid: string;
  name: string;
  email: string;
  user_status: string;
  role_slug: string | null;
  mfa_enabled: boolean;
}

interface AuditRow {
  uuid: string;
  action: string;
  outcome: string;
  target_type: string | null;
  occurred_at: string;
}

export default function AdministrationPage() {
  const { theme } = useTenantTheme();
  const { token, activeTenantCode } = useAuthSession();
  const tenantCode = activeTenantCode ?? theme.tenantCode;

  const [orgNodes, setOrgNodes] = useState<OrgNodeRow[]>([]);
  const [users, setUsers] = useState<AdminUserRow[]>([]);
  const [audits, setAudits] = useState<AuditRow[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const [nodeType, setNodeType] = useState("border_post");
  const [nodeCode, setNodeCode] = useState("");
  const [nodeName, setNodeName] = useState("");

  const [newUserName, setNewUserName] = useState("");
  const [newUserEmail, setNewUserEmail] = useState("");
  const [newUserPass, setNewUserPass] = useState("");
  const [newUserRole, setNewUserRole] = useState("field_officer");

  const loadAdminData = useCallback(async () => {
    if (!token) return;
    setError(null);
    try {
      const [orgRes, usrRes, audRes] = await Promise.all([
        apiRequest<{ data: OrgNodeRow[] }>("/tenancy/org-nodes", { token, tenantCode }),
        apiRequest<{ data: AdminUserRow[] }>("/admin/users", { token, tenantCode }),
        apiRequest<{ data: AuditRow[] }>("/audit/events", { token, tenantCode }),
      ]);
      setOrgNodes(orgRes.data);
      setUsers(usrRes.data);
      setAudits(audRes.data);
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "Could not load administration data.");
    }
  }, [token, tenantCode]);

  useEffect(() => {
    void loadAdminData();
  }, [loadAdminData]);

  async function handleCreateOrgNode(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!token) return;
    setError(null);
    setNotice(null);
    try {
      await apiRequest("/tenancy/org-nodes", {
        method: "POST",
        token,
        tenantCode,
        body: { node_type: nodeType, code: nodeCode.trim(), name: nodeName.trim() },
      });
      setNodeCode("");
      setNodeName("");
      setNotice("Organisational unit created and audited.");
      await loadAdminData();
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "Unit creation failed.");
    }
  }

  async function handleProvisionUser(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!token) return;
    setError(null);
    setNotice(null);
    try {
      await apiRequest("/admin/users", {
        method: "POST",
        token,
        tenantCode,
        body: {
          name: newUserName.trim(),
          email: newUserEmail.trim(),
          password: newUserPass,
          role_slug: newUserRole,
        },
      });
      setNewUserName("");
      setNewUserEmail("");
      setNewUserPass("");
      setNotice("User provisioned and audited.");
      await loadAdminData();
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "User provisioning failed.");
    }
  }

  async function handleSuspend(userUuid: string, currentStatus: string) {
    if (!token) return;
    const nextStatus = currentStatus === "active" ? "suspended" : "active";
    try {
      await apiRequest(`/admin/users/${userUuid}/status`, {
        method: "PATCH",
        token,
        tenantCode,
        body: { status: nextStatus, reason: `Admin toggled status to ${nextStatus}` },
      });
      setNotice(`Updated user status to ${nextStatus}.`);
      await loadAdminData();
    } catch (err) {
      setError(err instanceof ApiClientError ? `${err.problem.title}: ${err.problem.detail}` : "Status update failed.");
    }
  }

  const orgCols: Array<DataTableColumn<OrgNodeRow>> = [
    { key: "code", header: "Code", render: (r) => <span className="bw-mono">{r.code}</span> },
    { key: "name", header: "Name", render: (r) => r.name },
    { key: "type", header: "Type", render: (r) => r.node_type },
    { key: "status", header: "Status", render: (r) => <StatusBadge tone="verified" label={r.status} /> },
  ];

  const userCols: Array<DataTableColumn<AdminUserRow>> = [
    { key: "name", header: "Name", render: (r) => r.name },
    { key: "email", header: "Email", render: (r) => <span className="bw-mono">{r.email}</span> },
    { key: "role", header: "Role", render: (r) => r.role_slug ?? "-" },
    { key: "mfa", header: "MFA", render: (r) => <StatusBadge tone={r.mfa_enabled ? "verified" : "unverified"} label={r.mfa_enabled ? "Enabled" : "Not Set"} /> },
    {
      key: "action",
      header: "Status",
      render: (r) => (
        <button type="button" className="bw-button bw-button-secondary" onClick={() => void handleSuspend(r.user_uuid, r.user_status)}>
          {r.user_status === "active" ? "Suspend" : "Activate"}
        </button>
      ),
    },
  ];

  const auditCols: Array<DataTableColumn<AuditRow>> = [
    { key: "action", header: "Action", render: (r) => <span className="bw-mono">{r.action}</span> },
    { key: "outcome", header: "Outcome", render: (r) => <StatusBadge tone={r.outcome === "success" ? "verified" : "alert"} label={r.outcome} /> },
    { key: "target", header: "Target", render: (r) => r.target_type ?? "-" },
    { key: "time", header: "Occurred (UTC)", render: (r) => <span className="bw-mono">{r.occurred_at}</span> },
  ];

  return (
    <AppShell mode="operations">
      <section aria-labelledby="admin-heading" style={{ display: "grid", gap: "1.25rem" }}>
        <h1 id="admin-heading" style={{ margin: 0, fontSize: "1.5rem" }}>
          Tenant Administration, User Provisioning &amp; Audit Log
        </h1>

        {!token ? <AlertBanner tone="info" title="Sign-In Required">Sign in as a Tenant Administrator or Auditor on the Operations page to manage units, users, and audit events.</AlertBanner> : null}
        {error ? <AlertBanner tone="alert" title="Administration Error" urgent>{error}</AlertBanner> : null}
        {notice ? <AlertBanner tone="verified" title="Updated">{notice}</AlertBanner> : null}

        <div style={{ display: "grid", gap: "1rem", gridTemplateColumns: "repeat(auto-fit, minmax(300px, 1fr))" }}>
          <form className="bw-panel" onSubmit={handleCreateOrgNode}>
            <h2 style={{ marginBlockStart: 0, fontSize: "1.0625rem" }}>Add Organisational Unit</h2>
            <div className="bw-field">
              <label htmlFor="org-type">Unit Type</label>
              <select id="org-type" className="bw-select" value={nodeType} onChange={(e) => setNodeType(e.target.value)}>
                <option value="organisation">Organisation</option>
                <option value="agency">Agency</option>
                <option value="department">Department</option>
                <option value="command">Command</option>
                <option value="unit">Unit</option>
                <option value="border_post">Border Post</option>
              </select>
            </div>
            <div className="bw-field">
              <label htmlFor="org-code">Unit Code</label>
              <input id="org-code" required className="bw-input" value={nodeCode} onChange={(e) => setNodeCode(e.target.value)} />
            </div>
            <div className="bw-field">
              <label htmlFor="org-name">Unit Name</label>
              <input id="org-name" required className="bw-input" value={nodeName} onChange={(e) => setNodeName(e.target.value)} />
            </div>
            <button type="submit" className="bw-button bw-button-primary" disabled={!token}>
              Create unit
            </button>
          </form>

          <form className="bw-panel" onSubmit={handleProvisionUser}>
            <h2 style={{ marginBlockStart: 0, fontSize: "1.0625rem" }}>Provision Tenant User</h2>
            <div className="bw-field">
              <label htmlFor="usr-name">Full name</label>
              <input id="usr-name" required className="bw-input" value={newUserName} onChange={(e) => setNewUserName(e.target.value)} />
            </div>
            <div className="bw-field">
              <label htmlFor="usr-email">Email</label>
              <input id="usr-email" type="email" required className="bw-input" value={newUserEmail} onChange={(e) => setNewUserEmail(e.target.value)} />
            </div>
            <div className="bw-field">
              <label htmlFor="usr-pass">Initial password (min 12 chars)</label>
              <input id="usr-pass" type="password" required minLength={12} className="bw-input" value={newUserPass} onChange={(e) => setNewUserPass(e.target.value)} />
            </div>
            <div className="bw-field">
              <label htmlFor="usr-role">Role</label>
              <select id="usr-role" className="bw-select" value={newUserRole} onChange={(e) => setNewUserRole(e.target.value)}>
                <option value="field_officer">Field Reporting Officer</option>
                <option value="supervisory_officer">Supervisory Officer (MFA)</option>
                <option value="intelligence_officer">Intelligence Officer (MFA)</option>
                <option value="evidence_custodian">Evidence Custodian (MFA)</option>
                <option value="auditor">Auditor (MFA)</option>
                <option value="tenant_admin">Tenant Administrator (MFA)</option>
              </select>
            </div>
            <button type="submit" className="bw-button bw-button-primary" disabled={!token}>
              Provision user
            </button>
          </form>
        </div>

        <DataTable caption="Organisational Hierarchy" columns={orgCols} rows={orgNodes} rowKey={(r) => r.uuid} emptyMessage="No organisational units loaded." />
        <DataTable caption="Tenant Users & Memberships" columns={userCols} rows={users} rowKey={(r) => r.user_uuid} emptyMessage="No users loaded." />
        <DataTable caption="Append-Only Audit Log (Latest 100)" columns={auditCols} rows={audits} rowKey={(r) => r.uuid} emptyMessage="No audit events loaded." />
      </section>
    </AppShell>
  );
}
