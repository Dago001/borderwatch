import React from "react";

export type StatusTone = "verified" | "unverified" | "alert" | "info" | "neutral";

const STATUS_SYMBOLS: Record<StatusTone, string> = {
  verified: "✓",
  unverified: "!",
  alert: "✕",
  info: "i",
  neutral: "•",
};

interface StatusBadgeProps {
  tone: StatusTone;
  label: string;
}

/**
 * Operational status indicator. Always combines a non-colour symbol and text label
 * so status is never conveyed by colour alone (WCAG 1.4.1).
 */
export function StatusBadge({ tone, label }: StatusBadgeProps) {
  return (
    <span className={`bw-status-badge bw-status-${tone}`}>
      <span aria-hidden="true">{STATUS_SYMBOLS[tone]}</span>
      <span>{label}</span>
    </span>
  );
}
