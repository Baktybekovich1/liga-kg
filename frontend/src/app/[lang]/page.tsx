import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { apiGet } from "@/lib/api-server";
import { textOn } from "@/lib/format";
import { getDict, isLocale } from "@/lib/i18n";
import type { Competition, League } from "@/lib/types";
import { LangSwitch } from "@/components/public/LangSwitch";
import { Logo } from "@/components/ui/Logo";

// Platform home: all published leagues as cards
export default async function LeaguesPage(props: PageProps<"/[lang]">) {
  const { lang } = await props.params;
  if (!isLocale(lang)) notFound();
  const t = getDict(lang);
  const [leagues, active] = await Promise.all([
    apiGet<League[]>("/api/leagues?status=published"),
    apiGet<Competition[]>("/api/competitions?status=active&itemsPerPage=200"),
  ]);

  return (
    <main className="min-h-screen bg-page pb-safe text-ink">
      <header className="border-b-4 border-accent bg-brand text-white">
        <div className="mx-auto flex max-w-6xl items-start justify-between gap-4 px-4 pb-5 pt-5 lg:pt-8">
          <div className="min-w-0 wrap-anywhere">
            <h1 className="font-display text-2xl font-extrabold leading-tight sm:text-4xl">{t.siteTitle}</h1>
            <p className="mt-1 text-sm text-white/85 sm:text-base">{t.siteText}</p>
          </div>
          <Suspense>
            <LangSwitch lang={lang} />
          </Suspense>
        </div>
        <div className="bg-brand-deep">
          <div className="pulse" aria-hidden />
        </div>
      </header>
      <div className="mx-auto max-w-6xl px-4 pt-5 lg:pt-8">
        {leagues.length === 0 ? (
          <p className="card p-6 text-center text-muted">{t.noLeagues}</p>
        ) : (
          <ul className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {leagues.map((league) => {
              const description = (lang === "ky" ? league.descriptionKy : null) ?? league.description;
              const current = active.filter((c) => c.league.slug === league.slug);
              return (
                <li key={league.slug}>
                  <Link href={`/${lang}/${league.slug}`} className="card flex h-full flex-col active:scale-[0.99]">
                    <span
                      className="flex items-center gap-3 bg-cover bg-center p-4"
                      style={{ backgroundColor: league.primaryColor, color: textOn(league.primaryColor) }}
                    >
                      <Logo src={league.logoUrl} name={league.name} size={52} color="#f4c04a" />
                      <span className="font-display text-xl font-bold leading-tight">{league.name}</span>
                    </span>
                    {description && <span className="line-clamp-3 px-4 pt-3 text-sm text-muted">{description}</span>}
                    <span className="mt-auto flex items-center justify-between gap-3 px-4 py-3 text-sm font-semibold">
                      <span className="min-w-0 truncate">
                        {current.length > 0 ? `${t.competitionStatus.active}: ${current.map((c) => c.name).join(", ")}` : t.noCompetitions}
                      </span>
                      <span className="text-xl text-brand-ink" aria-hidden>
                        ›
                      </span>
                    </span>
                  </Link>
                </li>
              );
            })}
          </ul>
        )}
      </div>
    </main>
  );
}
