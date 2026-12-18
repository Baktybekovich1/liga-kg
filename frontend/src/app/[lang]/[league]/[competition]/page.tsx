import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { apiGet } from "@/lib/api-server";
import { getDict } from "@/lib/i18n";
import type { Competition, Game, StageStandings } from "@/lib/types";
import { Tabs } from "@/components/ui/Tabs";
import { StandingsTable } from "@/components/public/StandingsTable";
import { Calendar } from "@/components/public/Calendar";
import { Bracket } from "@/components/public/Bracket";
import { RegulationView } from "@/components/public/RegulationView";
import { Leaders } from "@/components/public/Leaders";
import { LiveRefresh } from "@/components/public/LiveRefresh";

type Params = { lang: string; league: string; competition: string };

async function loadCompetition({ league, competition }: Params): Promise<Competition | null> {
  const list = await apiGet<Competition[]>(
    `/api/competitions?league.slug=${encodeURIComponent(league)}&slug=${encodeURIComponent(competition)}`,
  );
  return list[0] ?? null;
}

export async function generateMetadata(props: PageProps<"/[lang]/[league]/[competition]">): Promise<Metadata> {
  const competition = await loadCompetition(await props.params);
  return { title: competition ? `${competition.name} — ${competition.league.name}` : undefined };
}

export default async function CompetitionPage(props: PageProps<"/[lang]/[league]/[competition]">) {
  const params = await props.params;
  const { lang, league } = params;
  const tab = String((await props.searchParams).tab ?? "table");
  const t = getDict(lang);
  const competition = await loadCompetition(params);
  if (!competition) notFound();

  const base = `/${lang}/${league}/${competition.slug}`;
  const hasTable = competition.stages.some((s) => s.type !== "playoff");
  const playoff = competition.stages.find((s) => s.type === "playoff");
  const items = [
    ...(hasTable ? [{ key: "table", label: t.table, href: `${base}?tab=table` }] : []),
    { key: "calendar", label: t.calendar, href: `${base}?tab=calendar` },
    ...(playoff ? [{ key: "bracket", label: t.bracket, href: `${base}?tab=bracket` }] : []),
    ...(competition.regulation.trackGoals ? [{ key: "leaders", label: "Бомбардиры", href: `${base}?tab=leaders` }] : []),
    { key: "rules", label: t.rules, href: `${base}?tab=rules` },
  ];
  const active = items.some((i) => i.key === tab) ? tab : items[0].key;

  let content: React.ReactNode = null;
  if (active === "table") {
    const standings = await apiGet<{ stages: StageStandings[] }>(`/api/competitions/${competition.id}/standings`);
    content = (
      <div className="space-y-6">
        {standings.stages.map((stage) => (
          <div key={stage.stageId} className="space-y-2">
            {standings.stages.length > 1 && <h2 className="px-1 font-semibold">{stage.stageName}</h2>}
            <StandingsTable stage={stage} t={t} />
          </div>
        ))}
      </div>
    );
  } else if (active === "calendar") {
    const games = await apiGet<Game[]>(`/api/games?stage.competition=${competition.id}&itemsPerPage=200`);
    content = <Calendar games={games} t={t} lang={lang} matchHref={(id) => `/${lang}/${league}/match/${id}`} />;
  } else if (active === "bracket" && playoff) {
    const games = await apiGet<Game[]>(`/api/games?stage=${playoff.id}&itemsPerPage=200`);
    content = <Bracket games={games} t={t} matchHref={(id) => `/${lang}/${league}/match/${id}`} />;
  } else if (active === "leaders") {
    const leaders = await apiGet<{ goals: never[]; assists: never[] }>(`/api/competitions/${competition.id}/leaders`);
    content = <Leaders goals={leaders.goals} assists={leaders.assists} lang={lang} />;
  } else {
    content = <RegulationView competition={competition} t={t} lang={lang} />;
  }

  return (
    <main className="pb-safe">
      <div className="bg-white px-4 pb-1 pt-4">
        <h1 className="text-xl font-bold leading-tight">{competition.name}</h1>
        <p className="text-xs text-neutral-500">{[competition.division?.name, competition.seasonLabel].filter(Boolean).join(" · ")}</p>
      </div>
      <Tabs items={items} active={active} />
      {competition.status === "active" && competition.regulation.liveScore && <LiveRefresh topics={[`/competitions/${competition.id}`]} />}
      <div className="p-3">{content}</div>
    </main>
  );
}
