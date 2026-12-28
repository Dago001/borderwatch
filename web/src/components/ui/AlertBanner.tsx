import React from "react";

export type AlertTone = "alert" | "unverified" | "info" | "verified";

interface AlertBannerProps {
  tone: AlertTone;
  title: string;
  children: React.ReactNode;
  urgent?: boolean;
}

export function AlertBanner({
  tone,
  title,
  children,
  urgent = false,
}: AlertBannerProps) {
  return (
    <div
      role={urgent ? "alert" : "status"}
      className={`bw-panel bw-status-${tone}`}
      style={{ borderWidth: "1px", borderStyle: "solid" }}
    >
      <strong style={{ display: "block", marginBlockEnd: "0.25rem" }}>
        {title}
      </strong>
      <div>{children}</div>
    </div>
  );
}
