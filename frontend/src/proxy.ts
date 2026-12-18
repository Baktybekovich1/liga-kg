import { NextResponse, type NextRequest } from "next/server";
import { defaultLocale, isLocale } from "@/lib/i18n";

const LAST_LEAGUE_COOKIE = "last_league";
const RESERVED = new Set(["admin", "api", "_next"]);

/**
 * - "/" → the league the visitor opened last time (or the league list)
 * - remembers the last opened league in a cookie
 * - passes the locale to the root layout for <html lang>
 */
export function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl;
  const segments = pathname.split("/").filter(Boolean);

  if (segments.length === 0) {
    const last = request.cookies.get(LAST_LEAGUE_COOKIE)?.value;
    const target = last ? `/${defaultLocale}/${last}` : `/${defaultLocale}`;
    return NextResponse.redirect(new URL(target, request.url));
  }

  const [lang, league] = segments;
  if (!isLocale(lang)) {
    return NextResponse.next();
  }

  const headers = new Headers(request.headers);
  headers.set("x-locale", lang);
  const response = NextResponse.next({ request: { headers } });

  if (league && !RESERVED.has(league)) {
    response.cookies.set(LAST_LEAGUE_COOKIE, league, { path: "/", maxAge: 60 * 60 * 24 * 365, sameSite: "lax" });
  }
  return response;
}

export const config = {
  // Skip API, static files and Next internals
  matcher: ["/((?!api|_next/static|_next/image|favicon.ico|.*\\..*).*)"],
};
