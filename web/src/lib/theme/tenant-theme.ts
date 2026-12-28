export type TenantThemeKey = "default" | "ng-nds";

export interface TenantTerminology {
  operationalUnit: string;
  incidentReport: string;
  communitySubmission: string;
}

export interface TenantThemeConfig {
  themeKey: TenantThemeKey;
  tenantCode: string;
  institutionName: string;
  countryCode: string | null;
  primaryColorHex: string;
  isOfficialGovernmentDeployment: boolean;
  pilotNotice: string | null;
  defaultLocale: "en" | "fr" | "ar" | "ha";
  supportedLocales: Array<"en" | "fr" | "ar" | "ha">;
  timeZone: string;
  terminology: TenantTerminology;
}

/**
 * Neutral international product theme (default).
 * Contains zero country-specific or national agency branding.
 */
export const DEFAULT_TENANT_THEME: TenantThemeConfig = {
  themeKey: "default",
  tenantCode: "global-default",
  institutionName: "BORDERWATCH",
  countryCode: null,
  primaryColorHex: "#1B365D",
  isOfficialGovernmentDeployment: false,
  pilotNotice: null,
  defaultLocale: "en",
  supportedLocales: ["en", "fr", "ar"],
  timeZone: "UTC",
  terminology: {
    operationalUnit: "Operational Unit",
    incidentReport: "Incident Report",
    communitySubmission: "Community Submission",
  },
};

/**
 * Opt-in Nigeria Pilot tenant configuration.
 * Applies official Nigerian Design System primary green (#007345) while
 * strictly omitting fabricated government emblems and displaying a clear
 * pilot/non-official notice unless authorised by an official MDA.
 */
export const NIGERIA_PILOT_THEME: TenantThemeConfig = {
  themeKey: "ng-nds",
  tenantCode: "ng-pilot",
  institutionName: "BORDERWATCH — Nigeria Pilot Configuration",
  countryCode: "NG",
  primaryColorHex: "#007345",
  isOfficialGovernmentDeployment: false,
  pilotNotice:
    "Pilot configuration (Nigerian Design System #007345). Not an official government portal unless formally deployed and authorised.",
  defaultLocale: "en",
  supportedLocales: ["en", "ha", "fr"],
  timeZone: "Africa/Lagos",
  terminology: {
    operationalUnit: "Border Formation / Control Post",
    incidentReport: "Border Incident Report",
    communitySubmission: "Border Community Report",
  },
};

export const TENANT_THEME_REGISTRY: Record<TenantThemeKey, TenantThemeConfig> = {
  default: DEFAULT_TENANT_THEME,
  "ng-nds": NIGERIA_PILOT_THEME,
};

export function resolveTenantTheme(themeKey?: string | null): TenantThemeConfig {
  if (themeKey === "ng-nds") {
    return NIGERIA_PILOT_THEME;
  }
  return DEFAULT_TENANT_THEME;
}
