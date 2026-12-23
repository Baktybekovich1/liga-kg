import Link from "next/link";
import { textOn } from "@/lib/format";
import type { Dict } from "@/lib/i18n";
import type { LeagueRef } from "@/lib/types";
import { Logo } from "@/components/ui/Logo";
import { LangSwitch } from "./LangSwitch";

/**
 * Header and brand colors shared by league pages and pages that live outside a league (player profile).
 * Each league has its own colors: injected as CSS variables for the whole subtree.
 */
export function LeagueShell({ league, lang, t, children }: { league: LeagueRef | null; lang: string; t: Dict; children: React.ReactNode }) {
  const brand = league
    ? ({ "--brand": league.primaryColor, "--brand-contrast": textOn(league.primaryColor) } as React.CSSProperties)
    : undefined;

  return (
    <div style={brand} className="min-h-screen">
      <header className="bg-brand text-brand-contrast">
        <div className="mx-auto flex max-w-xl items-center gap-2 px-4 py-3">
          {league ? (
            <Link href={`/${lang}/${league.slug}`} className="flex min-h-10 min-w-0 flex-1 items-center gap-3">
              <Logo src={league.logoUrl} name={league.name} size={36} />
              <span className="truncate text-lg font-bold">{league.name}</span>
            </Link>
          ) : (
            <span className="flex-1" />
          )}
          <Link href={`/${lang}`} aria-label={t.allLeagues} className="flex min-h-10 shrink-0 items-center rounded-lg bg-black/15 px-3 text-xs font-medium">
            {/* Short label on phones leaves room for the league name */}
            <span className="sm:hidden">{t.leagues}</span>
            <span className="hidden sm:inline">{t.allLeagues}</span>
          </Link>
          <LangSwitch lang={lang} />
        </div>
      </header>
      <div className="mx-auto max-w-xl">{children}</div>
    </div>
  );
}
