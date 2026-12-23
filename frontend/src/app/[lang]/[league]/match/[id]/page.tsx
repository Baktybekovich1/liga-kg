import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGet, apiGetOrNull } from "@/lib/api-server";
import { getDict } from "@/lib/i18n";
import { formatDate, roundLabel, youtubeId } from "@/lib/format";
import { loadMatch, matchTitle, type PublicEvent } from "@/lib/match";
import type { Competition, Game, GalleryPhoto, StageStandings, StandingsRow } from "@/lib/types";
import { GalleryPreview } from "@/components/public/Gallery";
import { BackLink } from "@/components/ui/BackLink";
import { FormBadges } from "@/components/public/FormBadges";
import { MatchScore } from "@/components/public/MatchHero";
import { LiveRefresh } from "@/components/public/LiveRefresh";
import { CardTitle } from "@/components/public/CardTitle";
import { GameRow } from "@/components/public/GameRow";

const ICON: Record<string, string> = { goal: "⚽", yellow: "🟨", red: "🟥" };
const COMPARE = [
  ["place", (r) => r.position],
  ["pointsFull", (r) => r.points],
  ["goals", (r) => `${r.goalsFor}:${r.goalsAgainst}`],
] satisfies ["place" | "pointsFull" | "goals", (r: StandingsRow) => string | number][];

type Suspension = { playerName: string | null; teamId: number; teamName: string };

export async function generateMetadata(props: PageProps<"/[lang]/[league]/match/[id]">): Promise<Metadata> {
  const { id } = await props.params;
  const game = await loadMatch(id);
  if (!game) return {};
  const title = matchTitle(game);
  // The opengraph-image.tsx next to this page renders the preview card (score + logos)
  return { title, openGraph: { title, description: [formatDate(game.date), game.effectiveVenue?.name].filter(Boolean).join(" · ") } };
}

// Match page / preview: teams, time, address with map, both teams' recent results, who is out
export default async function MatchPage(props: PageProps<"/[lang]/[league]/match/[id]">) {
  const { lang, league, id } = await props.params;
  const t = getDict(lang);
  const game = await loadMatch(id);
  if (!game) notFound();
  const stage = await apiGet<{ id: number; competition: string; name: string }>(game.stage);
  const competition = await apiGet<Competition>(stage.competition);
  const [events, suspensions, allGames, photos, standings] = await Promise.all([
    apiGet<PublicEvent[]>(`/api/game_events?game=${game.id}`),
    apiGetOrNull<Suspension[]>(`/api/competitions/${competition.id}/suspensions`),
    apiGet<Game[]>(`/api/games?stage.competition=${competition.id}&status=finished&itemsPerPage=200&order[date]=desc`),
    apiGet<GalleryPhoto[]>(`/api/gallery_photos?game=${game.id}&itemsPerPage=500`),
    apiGet<{ stages: StageStandings[] }>(`/api/competitions/${competition.id}/standings`),
  ]);

  const teams = [game.team1, game.team2];
  const venue = game.effectiveVenue as (Game["effectiveVenue"] & { latitude?: string | null; longitude?: string | null }) | null;
  const mapUrl = venue
    ? venue.latitude && venue.longitude
      ? `https://maps.google.com/?q=${venue.latitude},${venue.longitude}`
      : venue.address
        ? `https://maps.google.com/?q=${encodeURIComponent(venue.address)}`
        : null
    : null;
  const yt = youtubeId(game.videoUrl);
  const recentGames = (teamId: number) =>
    allGames
      .filter((g) => g.id !== game.id && (!game.date || !g.date || g.date <= game.date) && (g.team1?.id === teamId || g.team2?.id === teamId))
      .slice(0, 3);
  const timeline = events.filter((e) => e.type !== "assist");
  const teamHref = (id: number) => `/${lang}/${league}/team/${id}`;
  // Where both teams stand now, in the order of the match
  const rows = standings.stages.flatMap((s) => s.groups.flatMap((g) => g.rows));
  const places = teams.map((team) => rows.findLast((r) => r.competitionTeamId === team?.id));

  return (
    <main className="mx-auto max-w-6xl space-y-4 px-3 pb-safe pt-4 lg:px-4 lg:pt-6">
      {game.status === "live" && <LiveRefresh topics={[`/games/${game.id}`]} />}
      <BackLink href={`/${lang}/${league}/${competition.slug}?tab=calendar&round=${game.round.id}`}>
        {competition.name} · {roundLabel(game.round, t.round)}
      </BackLink>

      <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_400px] lg:items-start">
        <div className="min-w-0 space-y-4">
          <section className="hero">
            <div className="flex items-center justify-between gap-3 px-4 pt-3 text-sm">
              <span className="flex items-center gap-2 font-bold">
                {game.status === "live" && <span className="h-2 w-2 rounded-full bg-accent" />}
                {game.status === "live" ? t.liveNow : t.status[game.status]}
              </span>
              <span className="text-right text-xs opacity-85">{formatDate(game.date, lang) ?? t.tba}</span>
            </div>
            <h1 className="sr-only">{matchTitle(game)}</h1>
            <MatchScore game={game} t={t} teamHref={teamHref} />
            {game.status === "live" && <div className="pulse-live" aria-hidden />}
            {venue && (
              <p className="border-t border-white/15 bg-black/15 px-4 py-2.5 text-center text-sm">
                {[venue.name, venue.address].filter(Boolean).join(" · ")}
                {mapUrl && (
                  <>
                    {" · "}
                    <a href={mapUrl} target="_blank" rel="noopener" className="font-semibold text-accent underline underline-offset-2">
                      {t.onMap}
                    </a>
                  </>
                )}
              </p>
            )}
          </section>

          {timeline.length > 0 && (
            <section className="card">
              <CardTitle title={t.events} />
              <ul className="border-t border-hair py-2">
                {timeline.map((e) => {
                  const left = e.competitionTeam === `/api/competition_teams/${game.team1?.id}`;
                  const name = e.player ? (
                    <Link href={`/${lang}/p/${e.player.id}`} className="py-2 font-medium">
                      {e.player.displayName}
                    </Link>
                  ) : (
                    <span className="py-2 text-muted">—</span>
                  );
                  return (
                    <li key={e.id} className="grid grid-cols-[1fr_auto_1fr] items-center gap-3 px-4 text-sm leading-tight">
                      <span className="flex justify-end text-right">{left && name}</span>
                      <span className="flex h-8 w-8 items-center justify-center rounded-full bg-hair">{ICON[e.type]}</span>
                      <span className="flex">{!left && name}</span>
                    </li>
                  );
                })}
              </ul>
            </section>
          )}

          <GalleryPreview photos={photos} t={t} allHref={`/${lang}/${league}/match/${game.id}/photos`} />

          {yt ? (
            <div className="aspect-video overflow-hidden rounded-2xl bg-black">
              <iframe
                className="h-full w-full"
                src={`https://www.youtube-nocookie.com/embed/${yt}`}
                title={t.matchVideo}
                loading="lazy"
                allow="accelerometer; encrypted-media; gyroscope; picture-in-picture"
                allowFullScreen
              />
            </div>
          ) : (
            game.videoUrl && (
              <a href={game.videoUrl} target="_blank" rel="noopener" className="block min-h-12 card py-3 text-center font-semibold">
                {t.watchVideo}
              </a>
            )
          )}
        </div>

        <div className="min-w-0 space-y-4">
          {places[0] && places[1] && (
            <section className="card">
              <CardTitle title={t.inTable} />
              <dl>
                {COMPARE.map(([label, value]) => (
                  <div key={label} className="grid grid-cols-[1fr_auto_1fr] items-center gap-3 border-t border-hair px-4 py-2.5 text-center">
                    <dd className="font-display text-lg font-bold tabular-nums text-brand-ink">{value(places[0]!)}</dd>
                    <dt className="order-first col-start-2 row-start-1 w-20 text-xs text-muted">{t[label]}</dt>
                    <dd className="font-display text-lg font-bold tabular-nums text-brand-ink">{value(places[1]!)}</dd>
                  </div>
                ))}
                <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-3 border-t border-hair px-2 py-3 text-center">
                  <dd>
                    <FormBadges form={places[0].form} t={t} />
                  </dd>
                  <dt className="order-first col-start-2 row-start-1 text-xs text-muted">{t.form}</dt>
                  <dd>
                    <FormBadges form={places[1].form} t={t} />
                  </dd>
                </div>
              </dl>
            </section>
          )}

          {/* Preview: recent form and who is out */}
          {teams.map(
            (team) =>
              team && (
                <section key={team.id} className="card">
                  <CardTitle title={team.name} meta={t.recentGames} href={`/${lang}/${league}/team/${team.id}`} link={t.squad} />
                  <ul className="divide-y divide-hair border-t border-hair">
                    {recentGames(team.id).map((g) => (
                      <li key={g.id}>
                        <Link href={`/${lang}/${league}/match/${g.id}`} className="block active:bg-hair">
                          <GameRow game={g} t={t} />
                        </Link>
                      </li>
                    ))}
                    {recentGames(team.id).length === 0 && <li className="p-4 text-center text-sm text-muted">{t.noGames}</li>}
                  </ul>
                  {(suspensions ?? []).filter((s) => s.teamId === team.id).length > 0 && (
                    <p className="border-t border-hair px-4 py-2 text-xs text-red-700">
                      {t.willMiss}:{" "}
                      {(suspensions ?? [])
                        .filter((s) => s.teamId === team.id)
                        .map((s) => s.playerName ?? t.wholeTeam)
                        .join(", ")}
                    </p>
                  )}
                </section>
              ),
          )}
        </div>
      </div>
    </main>
  );
}
