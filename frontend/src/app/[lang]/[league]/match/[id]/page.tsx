import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGet, apiGetOrNull } from "@/lib/api-server";
import { getDict } from "@/lib/i18n";
import { formatDate, formatTime, roundLabel, youtubeId } from "@/lib/format";
import { loadMatch, matchTitle, type PublicEvent } from "@/lib/match";
import type { Competition, Game, GalleryPhoto } from "@/lib/types";
import { GalleryPreview } from "@/components/public/Gallery";
import { Logo } from "@/components/ui/Logo";
import { LiveRefresh } from "@/components/public/LiveRefresh";
import { GameRow } from "@/components/public/GameRow";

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
  const [events, suspensions, allGames, photos] = await Promise.all([
    apiGet<PublicEvent[]>(`/api/game_events?game=${game.id}`),
    apiGetOrNull<Suspension[]>(`/api/competitions/${competition.id}/suspensions`),
    apiGet<Game[]>(`/api/games?stage.competition=${competition.id}&status=finished&itemsPerPage=200&order[date]=desc`),
    apiGet<GalleryPhoto[]>(`/api/gallery_photos?game=${game.id}&itemsPerPage=500`),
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
  const showScore = game.score1 !== null && game.score2 !== null && ["live", "finished", "forfeit"].includes(game.status);

  return (
    <main className="space-y-4 px-3 pb-safe pt-4">
      {game.status === "live" && <LiveRefresh topics={[`/games/${game.id}`]} />}
      <Link href={`/${lang}/${league}/${competition.slug}?tab=calendar`} className="text-sm text-neutral-500">
        ← {competition.name} · {roundLabel(game.round, t.round)}
      </Link>

      <section className="rounded-2xl bg-white p-4 shadow-sm">
        <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-2 text-center">
          {[0, 1].map((i) => (
            <div key={i} className={`flex flex-col items-center gap-2 ${i === 1 ? "order-3" : ""}`}>
              <Logo src={teams[i]?.team?.logoUrl} name={teams[i]?.name ?? "?"} size={56} />
              <span className="text-sm font-semibold leading-tight">{teams[i]?.name ?? (i ? game.placeholder2 : game.placeholder1) ?? "?"}</span>
            </div>
          ))}
          <div className="order-2 min-w-20">
            {showScore ? (
              <div className={`text-4xl font-black tabular-nums ${game.status === "live" ? "text-red-600" : ""}`}>
                {game.score1}:{game.score2}
              </div>
            ) : (
              <div className="text-2xl font-bold">{formatTime(game.time) ?? "—"}</div>
            )}
            {game.penalties1 !== null && game.penalties2 !== null && <div className="text-xs text-neutral-500">пен. {game.penalties1}:{game.penalties2}</div>}
            <div className="text-xs font-semibold uppercase text-neutral-500">{game.status === "live" ? "LIVE" : t.status[game.status]}</div>
          </div>
        </div>
        <p className="mt-3 text-center text-sm text-neutral-600">
          {formatDate(game.date, lang) ?? t.tba}
          {venue && ` · ${venue.name}`}
        </p>
        {venue?.address && (
          <p className="text-center text-xs text-neutral-500">
            {venue.address}
            {mapUrl && (
              <>
                {" · "}
                <a href={mapUrl} target="_blank" rel="noopener" className="underline">
                  на карте
                </a>
              </>
            )}
          </p>
        )}
      </section>

      {events.filter((e) => e.type !== "assist").length > 0 && (
        <section className="rounded-2xl bg-white p-2 shadow-sm">
          <ul>
            {events
              .filter((e) => e.type !== "assist")
              .map((e) => {
                const left = e.competitionTeam === `/api/competition_teams/${game.team1?.id}`;
                const icon = e.type === "goal" ? "⚽" : e.type === "yellow" ? "🟨" : "🟥";
                return (
                  <li key={e.id} className={`flex items-center gap-2 px-2 py-1.5 text-sm ${left ? "" : "flex-row-reverse text-right"}`}>
                    <span>{icon}</span>
                    {e.player ? (
                      <Link href={`/${lang}/p/${e.player.id}`}>{e.player.displayName}</Link>
                    ) : (
                      <span className="text-neutral-400">—</span>
                    )}
                  </li>
                );
              })}
          </ul>
        </section>
      )}

      <GalleryPreview photos={photos} allHref={`/${lang}/${league}/match/${game.id}/photos`} />

      {yt ? (
        <div className="aspect-video overflow-hidden rounded-2xl bg-black">
          <iframe
            className="h-full w-full"
            src={`https://www.youtube-nocookie.com/embed/${yt}`}
            title="Видео матча"
            loading="lazy"
            allow="accelerometer; encrypted-media; gyroscope; picture-in-picture"
            allowFullScreen
          />
        </div>
      ) : (
        game.videoUrl && (
          <a href={game.videoUrl} target="_blank" rel="noopener" className="block min-h-12 rounded-xl bg-white py-3 text-center font-semibold shadow-sm">
            Смотреть видео / трансляцию
          </a>
        )
      )}

      {/* Preview: recent form and who is out */}
      {teams.map(
        (team) =>
          team && (
            <section key={team.id} className="overflow-hidden rounded-2xl bg-white shadow-sm">
              <h2 className="border-b border-neutral-100 px-4 py-2 text-sm font-semibold">{team.name}: последние матчи</h2>
              <ul className="divide-y divide-neutral-100">
                {allGames
                  .filter((g) => g.id !== game.id && (g.team1?.id === team.id || g.team2?.id === team.id))
                  .slice(0, 3)
                  .map((g) => (
                    <li key={g.id}>
                      <Link href={`/${lang}/${league}/match/${g.id}`}>
                        <GameRow game={g} t={t} />
                      </Link>
                    </li>
                  ))}
              </ul>
              {(suspensions ?? []).filter((s) => s.teamId === team.id).length > 0 && (
                <p className="border-t border-neutral-100 px-4 py-2 text-xs text-red-700">
                  Не сыграют:{" "}
                  {(suspensions ?? [])
                    .filter((s) => s.teamId === team.id)
                    .map((s) => s.playerName ?? "вся команда (дисквалификация)")
                    .join(", ")}
                </p>
              )}
            </section>
          ),
      )}
    </main>
  );
}
