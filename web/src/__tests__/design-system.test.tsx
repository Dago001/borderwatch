import React from "react";
import { describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { TenantThemeProvider } from "@/components/TenantThemeProvider";
import { AppShell } from "@/components/AppShell";
import { StatusBadge } from "@/components/ui/StatusBadge";
import { DataTable } from "@/components/ui/DataTable";
import {
  DEFAULT_TENANT_THEME,
  NIGERIA_PILOT_THEME,
  resolveTenantTheme,
} from "@/lib/theme/tenant-theme";
import {
  formatUtcTimestamp,
  getTextDirection,
  translate,
} from "@/lib/i18n/catalog";

vi.mock("next/navigation", () => ({
  usePathname: () => "/",
}));

describe("BORDERWATCH Design System & Multi-Tenant Theming", () => {
  it("defaults to neutral global theme with zero country-specific branding", () => {
    const theme = resolveTenantTheme(undefined);
    expect(theme).toEqual(DEFAULT_TENANT_THEME);
    expect(theme.countryCode).toBeNull();
    expect(theme.primaryColorHex).toBe("#1B365D");
    expect(theme.institutionName).toBe("BORDERWATCH");
  });

  it("resolves opt-in Nigeria Pilot theme with official NDS #007345 green and non-official notice", () => {
    const theme = resolveTenantTheme("ng-nds");
    expect(theme).toEqual(NIGERIA_PILOT_THEME);
    expect(theme.primaryColorHex).toBe("#007345");
    expect(theme.isOfficialGovernmentDeployment).toBe(false);
    expect(theme.pilotNotice).toContain("#007345");
  });

  it("supports LTR and RTL text directions and UTC-to-timezone formatting", () => {
    expect(getTextDirection("en")).toBe("ltr");
    expect(getTextDirection("fr")).toBe("ltr");
    expect(getTextDirection("ha")).toBe("ltr");
    expect(getTextDirection("ar")).toBe("rtl");

    const formatted = formatUtcTimestamp("2026-12-28T12:00:00.000Z", "en", "UTC");
    expect(formatted).toContain("2026");
    expect(translate("ha", "status.verified")).toBe("An Tabbatar");
  });

  it("renders accessible AppShell landmarks, skip link, and switches tenant theme and RTL live", async () => {
    const user = userEvent.setup();

    render(
      <TenantThemeProvider>
        <AppShell mode="operations">
          <h1>Operations</h1>
        </AppShell>
      </TenantThemeProvider>,
    );

    // Skip link must point to #main-content
    const skipLink = screen.getByRole("link", { name: /skip to main content/i });
    expect(skipLink).toHaveAttribute("href", "#main-content");

    // Landmarks present
    expect(screen.getByRole("banner")).toBeInTheDocument();
    expect(screen.getByRole("navigation", { name: "Primary" })).toBeInTheDocument();
    expect(screen.getByRole("main")).toBeInTheDocument();
    expect(screen.getByRole("contentinfo")).toBeInTheDocument();

    // Switch to Nigeria Pilot NDS theme
    const themeSelect = screen.getByLabelText("Tenant Theme");
    await user.selectOptions(themeSelect, "ng-nds");
    expect(document.documentElement.dataset.tenantTheme).toBe("ng-nds");
    expect(screen.getByRole("note")).toHaveTextContent("#007345");

    // Switch to Arabic (RTL)
    const localeSelect = screen.getByLabelText("Language");
    await user.selectOptions(localeSelect, "ar");
    expect(document.documentElement.dir).toBe("rtl");
    expect(document.documentElement.lang).toBe("ar");
  });

  it("renders StatusBadge with non-colour text label and semantic DataTable caption/headers", () => {
    render(
      <>
        <StatusBadge tone="unverified" label="Unverified" />
        <DataTable
          caption="Incident Queue"
          columns={[{ key: "ref", header: "Reference", render: (r: { ref: string }) => r.ref }]}
          rows={[]}
          rowKey={(r) => r.ref}
          emptyMessage="No records available"
        />
      </>,
    );

    expect(screen.getByText("Unverified")).toBeInTheDocument();
    expect(screen.getByRole("table", { name: "Incident Queue" })).toBeInTheDocument();
    expect(screen.getByRole("columnheader", { name: "Reference" })).toBeInTheDocument();
    expect(screen.getByText("No records available")).toBeInTheDocument();
  });

  it("persists selected tenant theme and locale across full remounts without storing auth tokens", async () => {
    window.sessionStorage.clear();
    const user = userEvent.setup();

    const first = render(
      <TenantThemeProvider>
        <AppShell mode="operations">
          <h1>Route A</h1>
        </AppShell>
      </TenantThemeProvider>,
    );

    await user.selectOptions(screen.getByLabelText("Tenant Theme"), "ng-nds");
    await user.selectOptions(screen.getByLabelText("Language"), "fr");
    first.unmount();

    // Simulate full-page navigation to a new route mounting a fresh TenantThemeProvider
    render(
      <TenantThemeProvider>
        <AppShell mode="community">
          <h1>Route B</h1>
        </AppShell>
      </TenantThemeProvider>,
    );

    expect(document.documentElement.dataset.tenantTheme).toBe("ng-nds");
    expect(document.documentElement.lang).toBe("fr");

    // Verify only non-sensitive UI keys are stored (never auth tokens)
    const keys = Object.keys(window.sessionStorage);
    expect(keys.sort()).toEqual(["bw_ui_locale", "bw_ui_theme_key"]);
  });
});
