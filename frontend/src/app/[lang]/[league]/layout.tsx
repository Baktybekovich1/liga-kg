import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { apiGetOrNull } from "@/lib/api-server";
import { getDict, isLocale } from "@/lib/i18n";
import type { League } from "@/lib/types";
import { LeagueShell } from "@/components/public/LeagueShell";

async function loadLeague(slug: string) {
  return apiGetOrNull<League>(`/api/leagues/${encodeURIComponent(slug)}`);
}

// League name in every title below; the league page itself uses the default
export async function generateMetadata(props: LayoutProps<"/[lang]/[league]">): Promise<Metadata> {
  const { lang, league: slug } = await props.params;
  const league = await loadLeague(slug);
  if (!league) return {};
  const description = (lang === "ky" ? league.descriptionKy : null) ?? league.description;
  return {
    title: { default: league.name, template: `%s · ${league.name}` },
    ...(description ? { description } : {}),
  };
}

export default async function LeagueLayout(props: LayoutProps<"/[lang]/[league]">) {
  const { lang, league: slug } = await props.params;
  if (!isLocale(lang)) notFound();
  const league = await loadLeague(slug);
  if (!league) notFound();

  return (
    <LeagueShell league={league} lang={lang} t={getDict(lang)}>
      {props.children}
    </LeagueShell>
  );
}
