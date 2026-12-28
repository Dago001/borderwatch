# BORDERWATCH — Design Foundations & Multi-Tenant Theming

**Document Version:** 0.1.0 (Stage 2 Foundation)

---

## 1. Design Philosophy

BORDERWATCH is an operational government-grade platform, not a decorative SaaS template.

- **Operational clarity over ornament:** Structured tables, dense yet scannable incident views, clear status badges, keyboard navigation, and unmistakable error/warning/confirmation states.
- **No decorative clutter:** No glassmorphism, decorative gradients, gratuitous animations, excessive rounded cards, or fake operational statistics.
- **Accessibility by design:** WCAG 2.2 AA minimum contrast (4.5:1 normal text, 3:1 large text/UI components), semantic landmarks, full keyboard focus rings, screen-reader labels, and `prefers-reduced-motion` compliance.
- **Internationalisation & RTL readiness:** Logical CSS properties (`margin-inline`, `padding-inline`, `text-align: start`) and externalised translation catalogs (`en`, `fr`, `ar`, `ha`, `yo`, `ig`, etc., configurable per tenant).

---

## 2. Neutral Global Product Theme (Default)

The global BORDERWATCH product theme is neutral, authoritative, and country-agnostic:

| Token | Value | Role |
|---|---|---|
| `--bw-color-primary` | `#1B365D` | Primary actions, header accents, focus states |
| `--bw-color-primary-hover` | `#132744` | Interactive hover |
| `--bw-color-surface` | `#FFFFFF` | Primary workspace surface |
| `--bw-color-surface-subtle` | `#F4F6F8` | Table headers, secondary panels |
| `--bw-color-border` | `#D0D7DE` | Structural dividers and input borders |
| `--bw-color-text-primary` | `#111827` | Body copy and primary data |
| `--bw-color-text-secondary` | `#4B5563` | Metadata, labels, timestamps |
| `--bw-color-status-verified` | `#166534` | Verified / approved operational state |
| `--bw-color-status-unverified` | `#92400E` | Unverified community submission / review needed |
| `--bw-color-status-alert` | `#991B1B` | Critical error, tamper failure, high-priority alert |
| `--bw-color-status-info` | `#1E40AF` | Informational / referred / synced |

### Typography & Spacing Scale
- **Font family (default):** System/Inter/Noto Sans stack with full Unicode & diacritic support; monospace (`JetBrains Mono` / `ui-monospace`) for incident references, SHA-256 hashes, coordinates, and timestamps.
- **Spacing scale:** 4px base grid (`4, 8, 12, 16, 24, 32, 48px`).
- **Border radius:** Restrained (`2px`–`6px`) for structured operational components.

---

## 3. Tenant Theme Configuration Contract

Each tenant configures its visual identity via `tenant_configs.branding` (stored in MySQL, never hardcoded into core components):

```json
{
  "theme_key": "default",
  "institution_name": "BorderWatch Operations",
  "primary_color": "#1B365D",
  "secondary_color": "#2B547E",
  "accent_color": "#0F766E",
  "logo_asset_ref": null,
  "rtl": false,
  "default_locale": "en",
  "supported_locales": ["en", "fr"],
  "timezone": "UTC",
  "terminology": {
    "operational_unit": "Border Post",
    "incident": "Incident Report",
    "community_submission": "Community Report"
  }
}
```

---

## 4. Nigeria Pilot Configuration (Nigerian Design System — NDS)

When the opt-in **Nigeria Pilot** tenant is active, BORDERWATCH loads the **Nigerian Design System** (`https://www.design.gov.ng/`) theme profile:

- **Primary brand colour:** Official Nigerian government green `#007345` (`--nds-green-primary: #007345`, hover `#005A36`, tint `#E6F2ED`).
- **Typography & spacing:** Follows NDS foundations for clean government legibility, accessible contrast ratios, and clear form hierarchy.
- **Institutional assets:** Never redraws or fabricates official coats of arms or agency crests; displays a configurable institutional wordmark placeholder until an authorised agency supplies official assets with written permission.
- **Strict scoping:** NDS tokens apply **only** when the authenticated or selected tenant specifies `theme_key: "ng-nds"`. Other country deployments use the neutral global theme or their own configured theme.
