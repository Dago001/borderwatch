"use client";

import React from "react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useTenantTheme } from "@/components/TenantThemeProvider";
import { useAuthSession } from "@/components/AuthSessionProvider";
import { LOCALE_LABELS, type SupportedLocale } from "@/lib/i18n/catalog";
import type { TenantThemeKey } from "@/lib/theme/tenant-theme";

interface AppShellProps {
  mode: "operations" | "community";
  children: React.ReactNode;
}

function NavIcon({ kind }: { kind: string }) {
  switch (kind) {
    case "operations":
      return (
        <svg className="bw-nav-icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true">
          <rect x="3" y="3" width="6" height="6" rx="1" />
          <rect x="11" y="3" width="6" height="6" rx="1" />
          <rect x="3" y="11" width="6" height="6" rx="1" />
          <rect x="11" y="11" width="6" height="6" rx="1" />
        </svg>
      );
    case "evidence":
      return (
        <svg className="bw-nav-icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true">
          <path d="M10 2.5L4 5v4.5c0 4 2.55 6.9 6 8 3.45-1.1 6-4 6-8V5l-6-2.5z" />
          <path d="M7.5 10l1.75 1.75L12.75 8.25" />
        </svg>
      );
    case "queue":
      return (
        <svg className="bw-nav-icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true">
          <path d="M3 5h14M3 10h10M3 15h7" strokeLinecap="round" />
        </svg>
      );
    case "map":
      return (
        <svg className="bw-nav-icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true">
          <path d="M10 17s5.5-4.7 5.5-9a5.5 5.5 0 10-11 0c0 4.3 5.5 9 5.5 9z" />
          <circle cx="10" cy="8" r="2" />
        </svg>
      );
    case "admin":
      return (
        <svg className="bw-nav-icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true">
          <circle cx="10" cy="10" r="3" />
          <path d="M10 2.5v2M10 15.5v2M2.5 10h2M15.5 10h2M4.7 4.7l1.4 1.4M13.9 13.9l1.4 1.4M15.3 4.7l-1.4 1.4M6.1 13.9l-1.4 1.4" strokeLinecap="round" />
        </svg>
      );
    default:
      return (
        <svg className="bw-nav-icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true">
          <path d="M4 5.5A1.5 1.5 0 015.5 4h9A1.5 1.5 0 0116 5.5v6A1.5 1.5 0 0114.5 13H9l-3.5 3v-3H5.5A1.5 1.5 0 014 11.5v-6z" />
        </svg>
      );
  }
}

export function AppShell({ mode, children }: AppShellProps) {
  const pathname = usePathname();
  const { theme, locale, setLocale, setThemeKey, t } = useTenantTheme();
  const { token, user, mfaEnrollmentRequired, signOut } = useAuthSession();

  const primaryNavItems =
    mode === "operations"
      ? [
          { href: "/", label: t("nav.operations"), icon: "operations" },
          { href: "/evidence", label: t("nav.evidence"), icon: "evidence" },
          { href: "/community-queue", label: t("nav.communityQueue"), icon: "queue" },
          { href: "/map", label: t("nav.map"), icon: "map" },
          { href: "/admin", label: t("nav.admin"), icon: "admin" },
        ]
      : [
          { href: "/community", label: t("nav.communityPortal"), icon: "community" },
          { href: "/", label: t("nav.operations"), icon: "operations" },
          { href: "/map", label: t("nav.map"), icon: "map" },
        ];

  const portalSwitchItem =
    mode === "operations"
      ? { href: "/community", label: t("nav.communityPortal"), icon: "community" }
      : null;

  return (
    <div className="bw-shell">
      <a href="#main-content" className="bw-skip-link bw-visually-hidden">
        {t("nav.skip")}
      </a>

      <aside className="bw-sidebar" aria-label="Workspace Sidebar">
        <div className="bw-sidebar-brand">
          <span className="bw-brand-mark" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2">
              <path d="M12 2L4 5.5v6c0 5 3.4 9.5 8 10.5 4.6-1 8-5.5 8-10.5v-6L12 2z" />
              <path d="M9 12l2 2 4-4" strokeLinecap="round" strokeLinejoin="round" />
            </svg>
          </span>
          <div>
            <div className="bw-brand-title">{theme.institutionName}</div>
            <div className="bw-brand-subtitle">{t("app.tagline")}</div>
          </div>
        </div>

        <nav className="bw-sidebar-nav" aria-label="Primary">
          <div className="bw-nav-section-label">
            {mode === "operations" ? "Command & Operations" : "Public Participation"}
          </div>
          <ul className="bw-nav-list">
            {primaryNavItems.map((item) => {
              const isCurrent = pathname === item.href;
              return (
                <li key={item.href}>
                  <Link
                    href={item.href}
                    className="bw-nav-link"
                    aria-current={isCurrent ? "page" : undefined}
                  >
                    <NavIcon kind={item.icon} />
                    <span>{item.label}</span>
                  </Link>
                </li>
              );
            })}
          </ul>

          {portalSwitchItem ? (
            <>
              <div className="bw-nav-section-label">Community Interface</div>
              <ul className="bw-nav-list">
                <li>
                  <Link
                    href={portalSwitchItem.href}
                    className="bw-nav-link"
                    aria-current={pathname === portalSwitchItem.href ? "page" : undefined}
                  >
                    <NavIcon kind={portalSwitchItem.icon} />
                    <span>{portalSwitchItem.label}</span>
                  </Link>
                </li>
              </ul>
            </>
          ) : null}
        </nav>

        <div className="bw-sidebar-footer">
          <div style={{ fontWeight: 600, color: "#cbd5e1" }}>
            Tenant: <span className="bw-mono">{theme.tenantCode}</span>
          </div>
          <div>Time Zone: {theme.timeZone}</div>
        </div>
      </aside>

      <div className="bw-workspace-col">
        {theme.pilotNotice ? (
          <div className="bw-pilot-banner" role="note">
            {theme.pilotNotice}
          </div>
        ) : null}

        <header className="bw-header">
          <div className="bw-header-inner">
            <div className="bw-header-context">
              <span className="bw-tenant-chip">
                {theme.themeKey === "ng-nds" ? "Nigeria Pilot (NDS)" : "Global Neutral"}
              </span>
              <span className="bw-mono" style={{ color: "var(--bw-color-text-muted)" }}>
                {theme.tenantCode} · {theme.timeZone}
              </span>
            </div>

            <div className="bw-header-controls">
              <label htmlFor="bw-tenant-theme-select" className="bw-visually-hidden">
                {t("controls.tenantTheme")}
              </label>
              <select
                id="bw-tenant-theme-select"
                className="bw-select-compact"
                value={theme.themeKey}
                onChange={(e) => setThemeKey(e.target.value as TenantThemeKey)}
              >
                <option value="default">Global Neutral Theme</option>
                <option value="ng-nds">Nigeria Pilot (NDS #007345)</option>
              </select>

              <label htmlFor="bw-locale-select" className="bw-visually-hidden">
                {t("controls.language")}
              </label>
              <select
                id="bw-locale-select"
                className="bw-select-compact"
                value={locale}
                onChange={(e) => setLocale(e.target.value as SupportedLocale)}
              >
                {(Object.keys(LOCALE_LABELS) as SupportedLocale[]).map((code) => (
                  <option key={code} value={code}>
                    {LOCALE_LABELS[code]}
                  </option>
                ))}
              </select>

              {token ? (
                <>
                  <span
                    className={`bw-status-badge ${mfaEnrollmentRequired ? "bw-status-unverified" : "bw-status-verified"}`}
                  >
                    {mfaEnrollmentRequired ? "MFA Required" : user?.email ?? "Signed in"}
                  </span>
                  <button
                    type="button"
                    className="bw-button bw-button-secondary bw-button-sm"
                    onClick={() => void signOut()}
                  >
                    Sign out
                  </button>
                </>
              ) : null}
            </div>
          </div>
        </header>

        <main id="main-content" className="bw-main" tabIndex={-1}>
          {children}
        </main>

        <footer className="bw-footer">
          <div
            style={{
              maxInlineSize: "84rem",
              marginInline: "auto",
              display: "flex",
              flexWrap: "wrap",
              justifyContent: "space-between",
              gap: "0.5rem",
            }}
          >
            <span>{t("footer.notice")}</span>
            <span className="bw-mono">
              Tenant: {theme.tenantCode} · TZ: {theme.timeZone}
            </span>
          </div>
        </footer>
      </div>
    </div>
  );
}
