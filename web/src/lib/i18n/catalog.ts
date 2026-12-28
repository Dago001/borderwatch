export type SupportedLocale = "en" | "fr" | "ar" | "ha";

const RTL_LOCALES = new Set<SupportedLocale>(["ar"]);

export function getTextDirection(locale: SupportedLocale): "ltr" | "rtl" {
  return RTL_LOCALES.has(locale) ? "rtl" : "ltr";
}

export const LOCALE_LABELS: Record<SupportedLocale, string> = {
  en: "English",
  fr: "Français",
  ar: "العربية",
  ha: "Hausa",
};

const MESSAGES: Record<SupportedLocale, Record<string, string>> = {
  en: {
    "app.tagline": "Connecting Communities. Supporting Safer Borders.",
    "nav.skip": "Skip to main content",
    "nav.operations": "Operations",
    "nav.incidents": "Incidents",
    "nav.communityQueue": "Community Queue",
    "nav.evidence": "Evidence Custody",
    "nav.map": "Geospatial Map",
    "nav.communityPortal": "Community Reporting",
    "nav.admin": "Administration",
    "controls.tenantTheme": "Tenant Theme",
    "controls.language": "Language",
    "status.verified": "Verified",
    "status.unverified": "Unverified",
    "status.queued": "Queued Offline",
    "status.alert": "Integrity Alert",
    "status.draft": "Draft",
    "community.safetyWarning":
      "For your safety, do not confront, follow, detain, or investigate suspected persons. BORDERWATCH is not an emergency dispatch service.",
    "empty.noRecords":
      "No operational records are available yet. Records appear only from authenticated, tenant-scoped database queries.",
    "footer.notice":
      "BORDERWATCH — Independent International Border Incident Reporting and Intelligence Support Platform.",
  },
  fr: {
    "app.tagline": "Connecter les communautés. Soutenir des frontières plus sûres.",
    "nav.skip": "Aller au contenu principal",
    "nav.operations": "Opérations",
    "nav.incidents": "Incidents",
    "nav.communityQueue": "File communautaire",
    "nav.evidence": "Preuves numériques",
    "nav.map": "Carte géospatiale",
    "nav.communityPortal": "Signalement communautaire",
    "nav.admin": "Administration",
    "controls.tenantTheme": "Thème locataire",
    "controls.language": "Langue",
    "status.verified": "Vérifié",
    "status.unverified": "Non vérifié",
    "status.queued": "En file hors ligne",
    "status.alert": "Alerte d'intégrité",
    "status.draft": "Brouillon",
    "community.safetyWarning":
      "Pour votre sécurité, ne confrontez pas, ne suivez pas et n'arrêtez pas de personnes suspectes. BORDERWATCH n'est pas un service d'urgence.",
    "empty.noRecords":
      "Aucun dossier opérationnel disponible pour le moment. Les données proviennent uniquement de requêtes authentifiées par locataire.",
    "footer.notice":
      "BORDERWATCH — Plateforme internationale indépendante de signalement d'incidents frontaliers.",
  },
  ar: {
    "app.tagline": "ربط المجتمعات. دعم حدود أكثر أماناً.",
    "nav.skip": "انتقل إلى المحتوى الرئيسي",
    "nav.operations": "العمليات",
    "nav.incidents": "الحوادث",
    "nav.communityQueue": "قائمة بلاغات المجتمع",
    "nav.evidence": "عهدة الأدلة",
    "nav.map": "الخريطة الجغرافية",
    "nav.communityPortal": "بلاغ مجتمعي",
    "nav.admin": "الإدارة",
    "controls.tenantTheme": "سمة الجهة",
    "controls.language": "اللغة",
    "status.verified": "تم التحقق",
    "status.unverified": "غير متحقق",
    "status.queued": "في قائمة الانتظار",
    "status.alert": "تنبيه سلامة",
    "status.draft": "مسودة",
    "community.safetyWarning":
      "لسلامتك، لا تواجه أو تتبع أو تحتجز أي أشخاص مشتبه بهم. هذه المنصة ليست خدمة طوارئ.",
    "empty.noRecords":
      "لا توجد سجلات تشغيلية بعد. تظهر السجلات فقط من استعلامات قاعدة البيانات المعزولة لكل جهة.",
    "footer.notice":
      "BORDERWATCH — منصة دولية مستقلة للإبلاغ عن حوادث الحدود ودعم المعلومات.",
  },
  ha: {
    "app.tagline": "Haɗa Al'ummomi. Tallafa wa Iyakoki Masu Tsaro.",
    "nav.skip": "Tsallaka zuwa babban abun ciki",
    "nav.operations": "Ayyuka",
    "nav.incidents": "Rahotannin Al'amura",
    "nav.communityQueue": "Jerin Rahotannin Al'umma",
    "nav.evidence": "Ajiyar Shaidu",
    "nav.map": "Taswirar Yanki",
    "nav.communityPortal": "Rahoton Al'umma",
    "nav.admin": "Gudanarwa",
    "controls.tenantTheme": "Tsarin Hukuma",
    "controls.language": "Harshe",
    "status.verified": "An Tabbatar",
    "status.unverified": "Ba a Tabbatar Ba",
    "status.queued": "A Cikin Jeri (Babu Intanet)",
    "status.alert": "Gargaɗin Inganci",
    "status.draft": "Daftari",
    "community.safetyWarning":
      "Don tsaron lafiyarka, kada ka tunkari, ka bi, ko ka kama duk wanda ake zargi. BORDERWATCH ba sabis ɗin gaggawa ba ne.",
    "empty.noRecords":
      "Babu bayanan ayyuka tukuna. Bayanai suna fitowa ne kawai daga ma'ajiyar bayanai mai tsaro ta hukuma.",
    "footer.notice":
      "BORDERWATCH — Dandali Mai Zaman Kansa na Rahoton Al'amuran Iyakoki na Duniya.",
  },
};

export function translate(locale: SupportedLocale, key: string): string {
  return MESSAGES[locale]?.[key] ?? MESSAGES.en[key] ?? key;
}

/**
 * Formats a UTC ISO-8601 timestamp into the active user/tenant timezone and locale.
 */
export function formatUtcTimestamp(
  isoUtc: string,
  locale: SupportedLocale,
  timeZone: string,
): string {
  const date = new Date(isoUtc);
  if (Number.isNaN(date.getTime())) {
    return isoUtc;
  }
  return new Intl.DateTimeFormat(locale, {
    dateStyle: "medium",
    timeStyle: "short",
    timeZone,
  }).format(date);
}
