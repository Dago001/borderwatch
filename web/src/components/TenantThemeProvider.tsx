"use client";

import React, { createContext, useContext, useEffect, useMemo, useState } from "react";
import {
  DEFAULT_TENANT_THEME,
  resolveTenantTheme,
  type TenantThemeConfig,
  type TenantThemeKey,
} from "@/lib/theme/tenant-theme";
import {
  getTextDirection,
  translate,
  type SupportedLocale,
} from "@/lib/i18n/catalog";

interface TenantThemeContextValue {
  theme: TenantThemeConfig;
  locale: SupportedLocale;
  dir: "ltr" | "rtl";
  setThemeKey: (key: TenantThemeKey) => void;
  setLocale: (locale: SupportedLocale) => void;
  t: (key: string) => string;
}

const TenantThemeContext = createContext<TenantThemeContextValue | null>(null);

interface TenantThemeProviderProps {
  initialThemeKey?: TenantThemeKey;
  initialLocale?: SupportedLocale;
  children: React.ReactNode;
}

const THEME_STORAGE_KEY = "bw_ui_theme_key";
const LOCALE_STORAGE_KEY = "bw_ui_locale";
const ALLOWED_THEME_KEYS: ReadonlySet<TenantThemeKey> = new Set(["default", "ng-nds"]);
const ALLOWED_LOCALES: ReadonlySet<SupportedLocale> = new Set(["en", "fr", "ar", "ha"]);

function readStoredThemeKey(): TenantThemeKey | null {
  if (typeof window === "undefined") return null;
  try {
    const raw = window.sessionStorage.getItem(THEME_STORAGE_KEY);
    return raw && ALLOWED_THEME_KEYS.has(raw as TenantThemeKey) ? (raw as TenantThemeKey) : null;
  } catch {
    return null;
  }
}

function readStoredLocale(): SupportedLocale | null {
  if (typeof window === "undefined") return null;
  try {
    const raw = window.sessionStorage.getItem(LOCALE_STORAGE_KEY);
    return raw && ALLOWED_LOCALES.has(raw as SupportedLocale) ? (raw as SupportedLocale) : null;
  } catch {
    return null;
  }
}

export function TenantThemeProvider({
  initialThemeKey = "default",
  initialLocale = "en",
  children,
}: TenantThemeProviderProps) {
  const [themeKey, setThemeKeyState] = useState<TenantThemeKey>(initialThemeKey);
  const [locale, setLocaleState] = useState<SupportedLocale>(initialLocale);

  // Hydrate non-sensitive UI preferences (theme key & locale only — never tokens or user data)
  // after mount so SSR markup stays deterministic while full-page navigation preserves selection.
  useEffect(() => {
    const storedTheme = readStoredThemeKey();
    if (storedTheme && storedTheme !== initialThemeKey) {
      setThemeKeyState(storedTheme);
    }
    const storedLocale = readStoredLocale();
    if (storedLocale && storedLocale !== initialLocale) {
      setLocaleState(storedLocale);
    }
  }, [initialThemeKey, initialLocale]);

  const setThemeKey = (key: TenantThemeKey) => {
    setThemeKeyState(key);
    try {
      window.sessionStorage.setItem(THEME_STORAGE_KEY, key);
    } catch {
      // Ignore storage failures in restricted/private browser contexts
    }
  };

  const setLocale = (nextLocale: SupportedLocale) => {
    setLocaleState(nextLocale);
    try {
      window.sessionStorage.setItem(LOCALE_STORAGE_KEY, nextLocale);
    } catch {
      // Ignore storage failures in restricted/private browser contexts
    }
  };

  const theme = useMemo(() => resolveTenantTheme(themeKey), [themeKey]);
  const dir = useMemo(() => getTextDirection(locale), [locale]);

  useEffect(() => {
    document.documentElement.dataset.tenantTheme = theme.themeKey;
    document.documentElement.lang = locale;
    document.documentElement.dir = dir;
  }, [theme.themeKey, locale, dir]);

  const value = useMemo<TenantThemeContextValue>(
    () => ({
      theme,
      locale,
      dir,
      setThemeKey,
      setLocale,
      t: (key: string) => translate(locale, key),
    }),
    [theme, locale, dir],
  );

  return (
    <TenantThemeContext.Provider value={value}>
      <div data-tenant-theme={theme.themeKey} dir={dir} lang={locale}>
        {children}
      </div>
    </TenantThemeContext.Provider>
  );
}

export function useTenantTheme(): TenantThemeContextValue {
  const ctx = useContext(TenantThemeContext);
  if (!ctx) {
    return {
      theme: DEFAULT_TENANT_THEME,
      locale: "en",
      dir: "ltr",
      setThemeKey: () => {},
      setLocale: () => {},
      t: (key: string) => translate("en", key),
    };
  }
  return ctx;
}
