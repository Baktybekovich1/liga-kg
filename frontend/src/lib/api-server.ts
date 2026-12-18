import "server-only";
import { cookies } from "next/headers";

// Server-side API access: talks to Symfony directly and forwards the visitor's auth cookie
const API_URL = process.env.API_INTERNAL_URL ?? "http://127.0.0.1:8000";

export class ApiError extends Error {
  constructor(
    public status: number,
    message: string,
  ) {
    super(message);
  }
}

export async function apiGet<T>(path: string): Promise<T> {
  const jar = await cookies();
  const bearer = jar.get("BEARER")?.value;
  const res = await fetch(`${API_URL}${path}`, {
    headers: {
      Accept: "application/json",
      ...(bearer ? { Cookie: `BEARER=${bearer}` } : {}),
    },
    cache: "no-store",
  });
  if (!res.ok) {
    throw new ApiError(res.status, `${res.status} ${path}`);
  }
  return (await res.json()) as T;
}

// Returns null on 404 so pages can call notFound()
export async function apiGetOrNull<T>(path: string): Promise<T | null> {
  try {
    return await apiGet<T>(path);
  } catch (e) {
    if (e instanceof ApiError && (e.status === 404 || e.status === 401 || e.status === 403)) {
      return null;
    }
    throw e;
  }
}
