"use client";

import { usePathname, useSearchParams } from "next/navigation";

const LABELS = { ru: "Русский", ky: "Кыргызча" } as const;

// Opens the same page (and tab) in the other language.
// Plain <a>: a full load is needed to update <html lang>, which the root layout sets only once.
export function LangSwitch({ lang }: { lang: string }) {
  const pathname = usePathname();
  const query = useSearchParams().toString();
  const other = lang === "ky" ? "ru" : "ky";
  const path = pathname.replace(/^\/[^/]+/, `/${other}`);

  return (
    <a
      href={query ? `${path}?${query}` : path}
      hrefLang={other}
      lang={other}
      aria-label={LABELS[other]}
      className="flex min-h-10 min-w-10 shrink-0 items-center justify-center rounded-lg bg-black/15 px-2 text-xs font-semibold"
    >
      {other.toUpperCase()}
    </a>
  );
}
