"use client";

// Browser-side API access through the same-origin /api rewrite (cookies are httpOnly)

export class ClientApiError extends Error {
  constructor(
    public status: number,
    public detail: string,
    public violations: { propertyPath: string; message: string }[] = [],
  ) {
    super(detail);
  }
}

type Options = { method?: string; body?: unknown; reason?: string };

async function raw(path: string, { method = "GET", body, reason }: Options): Promise<Response> {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (body !== undefined) {
    headers["Content-Type"] = method === "PATCH" ? "application/merge-patch+json" : "application/json";
  }
  if (reason) {
    // URL-encoded so Cyrillic survives HTTP headers; decoded by the backend
    headers["X-Audit-Reason"] = encodeURIComponent(reason);
  }
  return fetch(path, {
    method,
    headers,
    body: body === undefined ? undefined : JSON.stringify(body),
    credentials: "same-origin",
  });
}

export async function api<T = unknown>(path: string, options: Options = {}): Promise<T> {
  let res = await raw(path, options);
  // Access token is short-lived: refresh once via the httpOnly refresh cookie and retry
  if (res.status === 401 && !path.startsWith("/api/auth/")) {
    const refreshed = await fetch("/api/auth/refresh", { method: "POST", credentials: "same-origin" });
    if (refreshed.ok) {
      res = await raw(path, options);
    }
  }
  if (res.status === 204) {
    return undefined as T;
  }
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    throw new ClientApiError(res.status, data.detail ?? data.message ?? res.statusText, data.violations ?? []);
  }
  return data as T;
}

export function errorText(e: unknown): string {
  if (e instanceof ClientApiError) {
    if (e.violations.length) {
      return e.violations.map((v) => (v.propertyPath ? `${v.propertyPath}: ${v.message}` : v.message)).join("\n");
    }
    return e.detail;
  }
  return String(e);
}
