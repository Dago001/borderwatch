export interface ProblemDetailsError {
  type: string;
  title: string;
  status: number;
  detail: string;
  instance?: string;
  correlation_id?: string;
  errors?: Record<string, string[]>;
}

export class ApiClientError extends Error {
  constructor(
    public readonly status: number,
    public readonly problem: ProblemDetailsError,
  ) {
    super(problem.detail || problem.title);
    this.name = "ApiClientError";
  }
}

export function getApiBaseUrl(): string {
  return (
    process.env.NEXT_PUBLIC_API_BASE_URL?.replace(/\/$/, "") ||
    "/api/v1"
  );
}

export async function apiRequest<T>(
  path: string,
  options: {
    method?: "GET" | "POST" | "PATCH" | "DELETE";
    token?: string | null;
    body?: unknown;
    idempotencyKey?: string;
    tenantCode?: string;
  } = {},
): Promise<T> {
  const headers: Record<string, string> = {
    Accept: "application/json",
  };

  if (options.body !== undefined) {
    headers["Content-Type"] = "application/json";
  }
  if (options.token) {
    headers.Authorization = `Bearer ${options.token}`;
  }
  if (options.idempotencyKey) {
    headers["Idempotency-Key"] = options.idempotencyKey;
  }
  if (options.tenantCode) {
    headers["X-Tenant-Code"] = options.tenantCode;
  }

  const response = await fetch(`${getApiBaseUrl()}${path}`, {
    method: options.method ?? "GET",
    headers,
    body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
  });

  const payload = await response.json().catch(() => ({
    type: "about:blank",
    title: response.statusText || "Request Error",
    status: response.status,
    detail: "The server returned a non-JSON response.",
  }));

  if (!response.ok) {
    throw new ApiClientError(response.status, payload as ProblemDetailsError);
  }

  return payload as T;
}

export async function apiUploadFile<T>(
  path: string,
  formData: FormData,
  options: { token?: string | null; tenantCode?: string } = {},
): Promise<T> {
  const headers: Record<string, string> = {
    Accept: "application/json",
  };
  if (options.token) {
    headers.Authorization = `Bearer ${options.token}`;
  }
  if (options.tenantCode) {
    headers["X-Tenant-Code"] = options.tenantCode;
  }

  const response = await fetch(`${getApiBaseUrl()}${path}`, {
    method: "POST",
    headers,
    body: formData,
  });

  const payload = await response.json().catch(() => ({
    type: "about:blank",
    title: response.statusText || "Upload Error",
    status: response.status,
    detail: "The server returned a non-JSON response.",
  }));

  if (!response.ok) {
    throw new ApiClientError(response.status, payload as ProblemDetailsError);
  }

  return payload as T;
}

export async function apiDownloadBlob(
  path: string,
  options: { token?: string | null; tenantCode?: string } = {},
): Promise<{ blob: Blob; sha256: string | null }> {
  const headers: Record<string, string> = {};
  if (options.token) {
    headers.Authorization = `Bearer ${options.token}`;
  }
  if (options.tenantCode) {
    headers["X-Tenant-Code"] = options.tenantCode;
  }

  const response = await fetch(`${getApiBaseUrl()}${path}`, {
    method: "GET",
    headers,
  });

  if (!response.ok) {
    const payload = await response.json().catch(() => ({
      type: "about:blank",
      title: response.statusText || "Download Error",
      status: response.status,
      detail: "Unable to download evidence file.",
    }));
    throw new ApiClientError(response.status, payload as ProblemDetailsError);
  }

  const blob = await response.blob();
  return { blob, sha256: response.headers.get("X-Evidence-SHA256") };
}
