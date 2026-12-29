import type { Metadata } from "next";
import React from "react";
import { Inter, JetBrains_Mono } from "next/font/google";
import "@/styles/tokens.css";
import { TenantThemeProvider } from "@/components/TenantThemeProvider";
import { AuthSessionProvider } from "@/components/AuthSessionProvider";

const inter = Inter({
  subsets: ["latin"],
  variable: "--font-inter",
  display: "swap",
});

const jetbrainsMono = JetBrains_Mono({
  subsets: ["latin"],
  variable: "--font-jetbrains-mono",
  display: "swap",
});

export const metadata: Metadata = {
  title: "BORDERWATCH — International Border Incident Reporting Platform",
  description:
    "Connecting Communities. Supporting Safer Borders. Offline-first border incident reporting, traceable digital evidence management, and human-led intelligence support.",
};

export default function RootLayout({
  children,
}: Readonly<{ children: React.ReactNode }>) {
  return (
    <html
      lang="en"
      dir="ltr"
      data-tenant-theme="default"
      className={`${inter.variable} ${jetbrainsMono.variable}`}
    >
      <body>
        <TenantThemeProvider>
          <AuthSessionProvider>{children}</AuthSessionProvider>
        </TenantThemeProvider>
      </body>
    </html>
  );
}
