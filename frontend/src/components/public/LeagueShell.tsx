import Link from "next/link";
import { brandInk, textOn } from "@/lib/format";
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
    ? ({
        "--brand": league.primaryColor,
        "--brand-contrast": textOn(league.primaryColor),
        "--brand-ink": brandInk(league.primaryColor),
        "--brand-deep": `color-mix(in srgb, ${brandInk(league.primaryColor)} 62%, black)`,
      } as React.CSSProperties)
    : undefined;

  return (
    <div style={brand} className="flex min-h-screen flex-col bg-page text-ink">
      <header className="border-b-4 border-accent bg-brand text-brand-contrast">
        <div className="mx-auto flex max-w-6xl items-center gap-2 px-4 py-3">
          {league ? (
            <Link href={`/${lang}/${league.slug}`} className="flex min-h-10 min-w-0 flex-1 items-center gap-3">
              <Logo src={league.logoUrl} name={league.name} size={38} color="#f4c04a" />
              <span className="truncate font-display text-lg font-bold">{league.name}</span>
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
        <div className="bg-brand-deep">
          <div className="pulse" aria-hidden />
        </div>
      </header>
      <div className="flex-1 pb-4">{children}</div>
      <footer className="border-t-4 border-accent bg-brand-deep text-white">
        <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-4 text-sm">
          <span className="min-w-0 truncate font-display font-bold">{league?.name ?? t.siteTitle}</span>
          <Link href={`/${lang}`} className="shrink-0 py-2 text-white/85 underline underline-offset-4">
            {t.allLeagues}
          </Link>
        </div>
      </footer>
    </div>
  );
}
