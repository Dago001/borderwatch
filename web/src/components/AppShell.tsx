"use client";

import React from "react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useTenantTheme } from "@/components/TenantThemeProvider";
import { LOCALE_LABELS, type SupportedLocale } from "@/lib/i18n/catalog";
import type { TenantThemeKey } from "@/lib/theme/tenant-theme";

interface AppShellProps {
  mode: "operations" | "community";
  children: React.ReactNode;
}

export function AppShell({ mode, children }: AppShellProps) {
  const pathname = usePathname();
  const { theme, locale, setLocale, setThemeKey, t } = useTenantTheme();

  const navItems =
    mode === "operations"
      ? [
          { href: "/", label: t("nav.operations") },
          { href: "/evidence", label: t("nav.evidence") },
          { href: "/community-queue", label: t("nav.communityQueue") },
          { href: "/map", label: t("nav.map") },
          { href: "/admin", label: t("nav.admin") },
          { href: "/community", label: t("nav.communityPortal") },
        ]
      : [
          { href: "/community", label: t("nav.communityPortal") },
          { href: "/", label: t("nav.operations") },
          { href: "/map", label: t("nav.map") },
        ];

  return (
    <>
      <a href="#main-content" className="bw-skip-link bw-visually-hidden">
        {t("nav.skip")}
      </a>

      {theme.pilotNotice ? (
        <div className="bw-pilot-banner" role="note">
          {theme.pilotNotice}
        </div>
      ) : null}

      <header className="bw-header">
        <div className="bw-header-inner">
          <div className="bw-brand">
            <span className="bw-brand-mark" aria-hidden="true">
              BW
            </span>
            <div>
              <div style={{ fontWeight: 700, fontSize: "1.0625rem" }}>
                {theme.institutionName}
              </div>
              <div
                style={{
                  fontSize: "0.8125rem",
                  color: "var(--bw-color-text-secondary)",
                }}
              >
                {t("app.tagline")}
              </div>
            </div>
          </div>

          <nav aria-label="Primary">
            <ul className="bw-nav-list">
              {navItems.map((item) => {
                const isCurrent = pathname === item.href;
                return (
                  <li key={item.href}>
                    <Link
                      href={item.href}
                      className="bw-nav-link"
                      aria-current={isCurrent ? "page" : undefined}
                    >
                      {item.label}
                    </Link>
                  </li>
                );
              })}
            </ul>
          </nav>

          <div
            style={{
              display: "flex",
              flexWrap: "wrap",
              alignItems: "center",
              gap: "0.75rem",
            }}
          >
            <label htmlFor="bw-tenant-theme-select" className="bw-visually-hidden">
              {t("controls.tenantTheme")}
            </label>
            <select
              id="bw-tenant-theme-select"
              className="bw-select"
              style={{ minBlockSize: "44px", fontSize: "0.875rem" }}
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
              className="bw-select"
              style={{ minBlockSize: "44px", fontSize: "0.875rem" }}
              value={locale}
              onChange={(e) => setLocale(e.target.value as SupportedLocale)}
            >
              {(Object.keys(LOCALE_LABELS) as SupportedLocale[]).map((code) => (
                <option key={code} value={code}>
                  {LOCALE_LABELS[code]}
                </option>
              ))}
            </select>
          </div>
        </div>
      </header>

      <main id="main-content" className="bw-main" tabIndex={-1}>
        {children}
      </main>

      <footer className="bw-footer">
        <div
          style={{
            maxInlineSize: "80rem",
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
    </>
  );
}
