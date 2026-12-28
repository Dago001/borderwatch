import type { Metadata } from "next";
import React from "react";
import "@/styles/tokens.css";
import { TenantThemeProvider } from "@/components/TenantThemeProvider";
import { AuthSessionProvider } from "@/components/AuthSessionProvider";

export const metadata: Metadata = {
  title: "BORDERWATCH — International Border Incident Reporting Platform",
  description:
    "Connecting Communities. Supporting Safer Borders. Offline-first border incident reporting, traceable digital evidence management, and human-led intelligence support.",
};

export default function RootLayout({
  children,
}: Readonly<{ children: React.ReactNode }>) {
  return (
    <html lang="en" dir="ltr" data-tenant-theme="default">
      <body>
        <TenantThemeProvider>
          <AuthSessionProvider>{children}</AuthSessionProvider>
        </TenantThemeProvider>
      </body>
    </html>
  );
}
