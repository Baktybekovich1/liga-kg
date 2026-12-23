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
import { Leaders, type Leader } from "@/components/public/Leaders";
import { CardTitle } from "@/components/public/CardTitle";
import { RoundCard } from "@/components/public/RoundCard";
import { roundLabel } from "@/lib/format";
import { currentRound, groupByRound } from "@/lib/schedule";
import { loadKitColors } from "@/lib/teams";
import { LiveRefresh } from "@/components/public/LiveRefresh";

type Params = { lang: string; league: string; competition: string };

async function loadCompetition({ league, competition }: Params): Promise<Competition | null> {
  const list = await apiGet<Competition[]>(`/api/competitions?league.slug=${encodeURIComponent(league)}&slug=${encodeURIComponent(competition)}`);
  return list[0] ?? null;
}

export async function generateMetadata(props: PageProps<"/[lang]/[league]/[competition]">): Promise<Metadata> {
  const competition = await loadCompetition(await props.params);
  return { title: competition?.name };
}

export default async function CompetitionPage(props: PageProps<"/[lang]/[league]/[competition]">) {
  const params = await props.params;
  const { lang, league } = params;
  const search = await props.searchParams;
  const tab = String(search.tab ?? "table");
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
    ...(competition.regulation.trackGoals ? [{ key: "leaders", label: t.scorers, href: `${base}?tab=leaders` }] : []),
    { key: "rules", label: t.rules, href: `${base}?tab=rules` },
  ];
  const active = items.some((i) => i.key === tab) ? tab : items[0].key;

  const matchHref = (id: number) => `/${lang}/${league}/match/${id}`;
  const teamHref = (id: number) => `/${lang}/${league}/team/${id}`;
  const loadStandings = () => apiGet<{ stages: StageStandings[] }>(`/api/competitions/${competition.id}/standings`);
  const [colors, games] = await Promise.all([loadKitColors(competition.id), apiGet<Game[]>(`/api/games?stage.competition=${competition.id}&itemsPerPage=200`)]);
  const played = games.filter((g) => ["finished", "forfeit"].includes(g.status)).length;

  let content: React.ReactNode = null;
  // Second column on wide screens only: the current round next to the table, the table next to everything else
  let aside: React.ReactNode = null;
  // The drawn bracket takes the whole width instead
  let wide = false;
  if (active === "table") {
    const standings = await loadStandings();
    const round = currentRound(groupByRound(games));
    content = (
      <div className="space-y-6">
        {standings.stages.map((stage) => (
          <div key={stage.stageId} className="space-y-2">
            {standings.stages.length > 1 && <h2 className="px-1 font-semibold">{stage.stageName}</h2>}
            <StandingsTable stage={stage} t={t} colors={colors} teamHref={teamHref} />
          </div>
        ))}
      </div>
    );
    aside = round && (
      <RoundCard
        title={roundLabel(round.round, t.round)}
        games={round.games}
        t={t}
        lang={lang}
        matchHref={matchHref}
        href={`${base}?tab=calendar`}
        link={t.calendar}
      />
    );
  } else if (active === "calendar") {
    content = <Calendar games={games} t={t} lang={lang} base={base} selected={search.round ? String(search.round) : undefined} matchHref={matchHref} />;
  } else if (active === "bracket" && playoff) {
    const stageGames = await apiGet<Game[]>(`/api/games?stage=${playoff.id}&itemsPerPage=200`);
    wide = stageGames.length > 0;
    content = <Bracket games={stageGames} t={t} lang={lang} matchHref={matchHref} />;
  } else if (active === "leaders") {
    const leaders = await apiGet<{ goals: Leader[]; assists: Leader[] }>(`/api/competitions/${competition.id}/leaders`);
    content = <Leaders goals={leaders.goals} assists={leaders.assists} colors={colors} t={t} lang={lang} />;
  } else {
    content = <RegulationView competition={competition} t={t} lang={lang} />;
  }

  if (active !== "table" && hasTable && !wide) {
    const stage = (await loadStandings()).stages.at(-1);
    aside = stage && (
      <StandingsTable
        stage={stage}
        t={t}
        colors={colors}
        teamHref={teamHref}
        compact
        header={<CardTitle title={t.table} href={`${base}?tab=table`} link={t.fullTable} />}
      />
    );
  }

  return (
    <main className="pb-safe">
      <div className="bg-card">
        <div className="mx-auto max-w-6xl px-4 pb-1 pt-4">
          <h1 className="font-display text-2xl font-bold leading-tight">{competition.name}</h1>
          <p className="text-xs text-muted">
            {[t.competitionStatus[competition.status], competition.division?.name, competition.seasonLabel].filter(Boolean).join(" · ")}
          </p>
          {games.length > 0 && (
            <div className="mt-3 max-w-md pb-2">
              <div className="flex justify-between text-xs">
                <span className="text-muted">{t.playedOf}</span>
                <span className="font-semibold tabular-nums">
                  {played} / {games.length}
                </span>
              </div>
              <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-hair">
                <div className="h-full rounded-full bg-accent" style={{ width: `${(played / games.length) * 100}%` }} />
              </div>
            </div>
          )}
        </div>
      </div>
      <Tabs items={items} active={active} />
      {competition.status === "active" && competition.regulation.liveScore && <LiveRefresh topics={[`/competitions/${competition.id}`]} />}
      <div className={`mx-auto grid max-w-6xl gap-4 p-3 lg:items-start lg:px-4 lg:pt-6 ${wide ? "" : "lg:grid-cols-[minmax(0,1fr)_400px]"}`}>
        <div className="min-w-0">{content}</div>
        {aside && <aside className="hidden lg:block">{aside}</aside>}
      </div>
    </main>
  );
}
