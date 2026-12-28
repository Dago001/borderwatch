"use client";

import React, { createContext, useContext, useMemo, useState } from "react";
import { apiRequest } from "@/lib/api/client";

export interface AuthMembership {
  uuid: string;
  tenant_code: string | null;
  tenant_name: string | null;
  role: string | null;
  org_node_uuid: string | null;
  org_node_name: string | null;
}

export interface AuthenticatedUser {
  uuid: string;
  name: string;
  email: string;
  status: string;
  mfa_enabled: boolean;
  memberships: AuthMembership[];
}

interface AuthSessionContextValue {
  token: string | null;
  user: AuthenticatedUser | null;
  mfaEnrollmentRequired: boolean;
  activeTenantCode: string | null;
  signIn: (email: string, password: string, mfaCode?: string) => Promise<void>;
  setupMfa: () => Promise<{ secret: string; provisioning_uri: string }>;
  confirmMfa: (code: string) => Promise<void>;
  signOut: () => Promise<void>;
}

const AuthSessionContext = createContext<AuthSessionContextValue | null>(null);

export function AuthSessionProvider({ children }: { children: React.ReactNode }) {
  const [token, setToken] = useState<string | null>(null);
  const [user, setUser] = useState<AuthenticatedUser | null>(null);
  const [mfaEnrollmentRequired, setMfaEnrollmentRequired] = useState(false);

  const activeTenantCode = user?.memberships?.[0]?.tenant_code ?? null;

  async function signIn(email: string, password: string, mfaCode?: string) {
    const res = await apiRequest<{
      access_token: string;
      mfa_enrollment_required?: boolean;
      user: AuthenticatedUser;
    }>("/auth/login", {
      method: "POST",
      body: {
        email: email.trim(),
        password,
        device_name: "borderwatch-web",
        mfa_code: mfaCode?.trim() || null,
      },
    });

    setToken(res.access_token);
    setUser(res.user);
    setMfaEnrollmentRequired(Boolean(res.mfa_enrollment_required));
  }

  async function setupMfa() {
    if (!token) throw new Error("Not authenticated.");
    return apiRequest<{ secret: string; provisioning_uri: string }>("/auth/mfa/setup", {
      method: "POST",
      token,
    });
  }

  async function confirmMfa(code: string) {
    if (!token) throw new Error("Not authenticated.");
    const res = await apiRequest<{
      mfa_enabled: boolean;
      access_token?: string;
    }>("/auth/mfa/confirm", {
      method: "POST",
      token,
      body: { code: code.trim() },
    });
    if (res.access_token) {
      setToken(res.access_token);
    }
    setMfaEnrollmentRequired(false);
    if (user) {
      setUser({ ...user, mfa_enabled: true });
    }
  }

  async function signOut() {
    if (token) {
      try {
        await apiRequest("/auth/logout", { method: "POST", token });
      } catch {
        // Clear local session regardless of network state
      }
    }
    setToken(null);
    setUser(null);
    setMfaEnrollmentRequired(false);
  }

  const value = useMemo<AuthSessionContextValue>(
    () => ({
      token,
      user,
      mfaEnrollmentRequired,
      activeTenantCode,
      signIn,
      setupMfa,
      confirmMfa,
      signOut,
    }),
    [token, user, mfaEnrollmentRequired, activeTenantCode],
  );

  return (
    <AuthSessionContext.Provider value={value}>
      {children}
    </AuthSessionContext.Provider>
  );
}

export function useAuthSession(): AuthSessionContextValue {
  const ctx = useContext(AuthSessionContext);
  if (!ctx) {
    return {
      token: null,
      user: null,
      mfaEnrollmentRequired: false,
      activeTenantCode: null,
      signIn: async () => {},
      setupMfa: async () => ({ secret: "", provisioning_uri: "" }),
      confirmMfa: async () => {},
      signOut: async () => {},
    };
  }
  return ctx;
}
