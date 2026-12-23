import Link from "next/link";
import { apiGet } from "@/lib/api-server";
import { roundLabel } from "@/lib/format";
import { getDict } from "@/lib/i18n";
import { currentRound, groupByRound, latestResults } from "@/lib/schedule";
import { loadKitColors } from "@/lib/teams";
import type { Competition, Game, League, NewsPost, StageStandings } from "@/lib/types";
import { CardTitle } from "@/components/public/CardTitle";
import { LeadersCard, type Leader } from "@/components/public/Leaders";
import { LiveCard } from "@/components/public/LiveCard";
import { LiveRefresh } from "@/components/public/LiveRefresh";
import { NewsFeed } from "@/components/public/NewsFeed";
import { RoundCard } from "@/components/public/RoundCard";
import { StandingsTable } from "@/components/public/StandingsTable";

const STATUS_ORDER = { active: 0, draft: 1, finished: 2, archived: 3 } as const;

async function loadCompetitionData(c: Competition) {
  const [games, standings, leaders, colors] = await Promise.all([
    apiGet<Game[]>(`/api/games?stage.competition=${c.id}&itemsPerPage=200`),
    apiGet<{ stages: StageStandings[] }>(`/api/competitions/${c.id}/standings`),
    apiGet<{ goals: Leader[] }>(`/api/competitions/${c.id}/leaders`),
    loadKitColors(c.id),
  ]);
  return { games, stages: standings.stages, goals: leaders.goals, colors };
}

// League home: what is on now in the current competition, then all competitions (season archive) and news
export default async function LeaguePage(props: PageProps<"/[lang]/[league]">) {
  const { lang, league: slug } = await props.params;
  const picked = (await props.searchParams).c;
  const t = getDict(lang);
  const [league, competitions, news] = await Promise.all([
    apiGet<League>(`/api/leagues/${encodeURIComponent(slug)}`),
    apiGet<Competition[]>(`/api/competitions?league.slug=${encodeURIComponent(slug)}&itemsPerPage=100`),
    apiGet<NewsPost[]>(`/api/news_posts?league.slug=${encodeURIComponent(slug)}&itemsPerPage=10`),
  ]);
  const sorted = [...competitions].sort((a, b) => STATUS_ORDER[a.status] - STATUS_ORDER[b.status]);
  const active = sorted.filter((c) => c.status === "active");
  // Of several running competitions the one with a live game opens first
  const liveStages = active.length > 1 && !picked ? (await apiGet<Game[]>("/api/games?status=live&itemsPerPage=100")).map((g) => g.stage) : [];
  const withLive = active.find((c) => c.stages.some((s) => liveStages.includes(`/api/stages/${s.id}`)));
  const main = active.find((c) => c.slug === picked) ?? withLive ?? active[0] ?? sorted.find((c) => c.status === "finished");
  const description = (lang === "ky" ? league.descriptionKy : null) ?? league.description;

  const data = main ? await loadCompetitionData(main) : null;
  const base = main ? `/${lang}/${slug}/${main.slug}` : "";
  const matchHref = (id: number) => `/${lang}/${slug}/match/${id}`;
  const games = data?.games ?? [];
  const live = games.filter((g) => g.status === "live");
  const round = currentRound(groupByRound(games));
  const upcoming = (round?.games ?? []).filter((g) => ["scheduled", "postponed"].includes(g.status));
  const results = latestResults(games, 4);
  const sameRound = results.every((g) => g.round.id === results[0].round.id);
  // Table of the running stage; in the playoffs the last group stage stays
  const stage = data?.stages.find((s) => main?.stages.find((m) => m.id === s.stageId)?.status === "active") ?? data?.stages.at(-1);

  return (
    <main className="mx-auto max-w-6xl space-y-4 px-4 pb-safe pt-4 lg:pt-6">
      {description && <p className="text-sm text-muted">{description}</p>}
      {active.length > 1 && (
        <nav className="flex flex-wrap gap-2">
          {active.map((c) => (
            <Link
              key={c.id}
              href={`/${lang}/${slug}?c=${encodeURIComponent(c.slug)}`}
              aria-current={c.id === main?.id ? "true" : undefined}
              className={`flex min-h-10 items-center rounded-full border px-4 text-sm font-medium ${
                c.id === main?.id ? "border-brand bg-brand text-brand-contrast" : "border-line bg-card text-muted"
              }`}
            >
              {c.name}
            </Link>
          ))}
        </nav>
      )}
      {main?.status === "active" && main.regulation.liveScore && <LiveRefresh topics={[`/competitions/${main.id}`]} />}

      <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_400px] lg:items-start">
        <div className="min-w-0 space-y-4">
          {live.map((g) => (
            <LiveCard key={g.id} game={g} t={t} href={matchHref(g.id)} />
          ))}
          {round && upcoming.length > 0 && (
            <RoundCard
              title={roundLabel(round.round, t.round)}
              games={upcoming}
              t={t}
              lang={lang}
              matchHref={matchHref}
              href={`${base}?tab=calendar`}
              link={t.calendar}
            />
          )}
          {results.length > 0 && (
            <RoundCard
              title={t.lastResults}
              games={results}
              t={t}
              lang={lang}
              matchHref={matchHref}
              href={`${base}?tab=calendar&round=${sameRound ? results[0].round.id : "all"}`}
              link={t.allMatches}
            />
          )}
          <NewsFeed posts={news.filter((n) => !n.hidden)} t={t} lang={lang} league={slug} />
        </div>

        <div className="min-w-0 space-y-4">
          {data && stage && (
            <StandingsTable
              stage={stage}
              t={t}
              colors={data.colors}
              teamHref={(id) => `/${lang}/${slug}/team/${id}`}
              compact
              limit={stage.groups.length > 1 ? 3 : 5}
              header={<CardTitle title={t.table} href={`${base}?tab=table`} link={t.fullTable} />}
            />
          )}
          {data && <LeadersCard title={t.scorers} rows={data.goals.slice(0, 3)} colors={data.colors} lang={lang} href={`${base}?tab=leaders`} link={t.all} />}
          <section className="card">
            <CardTitle title={t.competitions} />
            {sorted.length === 0 ? (
              <p className="border-t border-hair p-6 text-center text-sm text-muted">{t.noCompetitions}</p>
            ) : (
              <ul>
                {sorted.map((c) => (
                  <li key={c.id} className="border-t border-hair">
                    <Link href={`/${lang}/${slug}/${c.slug}`} className="flex min-h-14 items-center justify-between gap-3 px-4 py-2 active:bg-hair">
                      <span className="min-w-0">
                        <span className="block truncate font-medium">{c.name}</span>
                        <span className="block text-xs text-muted">
                          {[t.competitionStatus[c.status], c.division?.name, c.seasonLabel].filter(Boolean).join(" · ")}
                        </span>
                      </span>
                      <span className="text-xl text-brand-ink" aria-hidden>
                        ›
                      </span>
                    </Link>
                  </li>
                ))}
              </ul>
            )}
          </section>
        </div>
      </div>
    </main>
  );
}
