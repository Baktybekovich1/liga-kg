import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGet, apiGetOrNull } from "@/lib/api-server";
import { formatDate, roundLabel } from "@/lib/format";
import { getDict } from "@/lib/i18n";
import { sortGames } from "@/lib/schedule";
import type { Competition, CompetitionTeam, Game, StageStandings } from "@/lib/types";
import { CardTitle } from "@/components/public/CardTitle";
import { FormBadges } from "@/components/public/FormBadges";
import { GameRow } from "@/components/public/GameRow";
import type { Leader } from "@/components/public/Leaders";
import { StatTiles } from "@/components/public/StatTiles";
import { BackLink } from "@/components/ui/BackLink";
import { Logo } from "@/components/ui/Logo";

type Params = PageProps<"/[lang]/[league]/team/[id]">;
type RosterEntry = { id: number; shirtNumber: number | null; player: { id: number; displayName: string; publicPhotoUrl: string | null } };

async function loadTeam(id: string) {
  return apiGetOrNull<CompetitionTeam & { competition: string }>(`/api/competition_teams/${encodeURIComponent(id)}`);
}

export async function generateMetadata(props: Params): Promise<Metadata> {
  return { title: (await loadTeam((await props.params).id))?.name };
}

// Team within one competition: place, squad with goals, all games
export default async function TeamPage(props: Params) {
  const { lang, league, id } = await props.params;
  const t = getDict(lang);
  const team = await loadTeam(id);
  if (!team) notFound();
  const competition = await apiGetOrNull<Competition>(team.competition);
  if (!competition || competition.league.slug !== league) notFound();

  const [allGames, standings, leaders, roster] = await Promise.all([
    apiGet<Game[]>(`/api/games?stage.competition=${competition.id}&itemsPerPage=200`),
    apiGet<{ stages: StageStandings[] }>(`/api/competitions/${competition.id}/standings`),
    apiGet<{ goals: Leader[] }>(`/api/competitions/${competition.id}/leaders`),
    apiGet<RosterEntry[]>(`/api/roster_entries?competitionTeam=${team.id}&itemsPerPage=100`),
  ]);
  const games = sortGames(allGames.filter((g) => g.team1?.id === team.id || g.team2?.id === team.id));
  const row = standings.stages.flatMap((s) => s.groups.flatMap((g) => g.rows)).findLast((r) => r.competitionTeamId === team.id);
  const goals = new Map(leaders.goals.filter((l) => l.teamId === team.id).map((l) => [l.playerId, l.count]));
  const squad = [...roster].sort((a, b) => (a.shirtNumber ?? 999) - (b.shirtNumber ?? 999));
  const next = games.find((g) => g.status === "live") ?? games.find((g) => g.status === "scheduled");
  const facts: [string, string | number][] = row
    ? [
        [t.place, row.position],
        [t.pointsFull, row.points],
        [t.gamesCount, row.played],
        [t.goals, `${row.goalsFor}:${row.goalsAgainst}`],
      ]
    : [];

  return (
    <main className="mx-auto max-w-6xl space-y-4 px-3 pb-safe pt-4 lg:px-4 lg:pt-6">
      <BackLink href={`/${lang}/${league}/${competition.slug}`}>{competition.name}</BackLink>

      <section className="hero">
        <div className="flex items-center gap-4 p-4">
          <span className="rounded-full ring-4 ring-accent">
            <Logo src={team.team.logoUrl} name={team.name} size={72} color={team.team.kitColor} />
          </span>
          <div className="min-w-0 space-y-2">
            <h1 className="font-display text-2xl font-bold leading-tight sm:text-3xl">{team.name}</h1>
            {row && row.form.length > 0 && <FormBadges form={row.form} t={t} />}
          </div>
        </div>
        {facts.length > 0 && <StatTiles items={facts} />}
      </section>

      {next && (
        <section className="card">
          <CardTitle
            title={next.status === "live" ? t.liveNow : t.nextMatch}
            meta={[formatDate(next.date, lang) ?? t.tba, next.effectiveVenue?.name].filter(Boolean).join(" · ")}
          />
          <Link href={`/${lang}/${league}/match/${next.id}`} className="block border-t border-hair active:bg-hair">
            <GameRow game={next} t={t} />
          </Link>
        </section>
      )}

      <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_400px] lg:items-start">
        <section className="card order-2 lg:order-1">
          <CardTitle title={t.games} />
          {games.length === 0 && <p className="border-t border-hair p-6 text-center text-sm text-muted">{t.noGames}</p>}
          <ul>
            {games.map((g) => (
              <li key={g.id} className="border-t border-hair">
                <Link href={`/${lang}/${league}/match/${g.id}`} className="block active:bg-hair">
                  <span className="block px-4 pt-2 text-xs text-muted">{[roundLabel(g.round, t.round), formatDate(g.date, lang) ?? t.tba].join(" · ")}</span>
                  <GameRow game={g} t={t} />
                </Link>
              </li>
            ))}
          </ul>
        </section>

        <section className="card order-1 lg:order-2">
          <CardTitle title={t.squad} />
          {squad.length === 0 && <p className="border-t border-hair p-6 text-center text-sm text-muted">{t.noSquad}</p>}
          <ul>
            {squad.map((e) => (
              <li key={e.id} className="border-t border-hair">
                <Link href={`/${lang}/p/${e.player.id}`} className="flex min-h-12 items-center gap-3 px-4 active:bg-hair">
                  <span className="w-7 text-center font-display font-bold tabular-nums text-brand-ink">{e.shirtNumber ?? "–"}</span>
                  {e.player.publicPhotoUrl && <Logo src={e.player.publicPhotoUrl} name={e.player.displayName} size={32} />}
                  <span className="min-w-0 flex-1 truncate text-sm font-medium">{e.player.displayName}</span>
                  {goals.has(e.player.id) && <span className="text-sm tabular-nums text-muted">⚽ {goals.get(e.player.id)}</span>}
                </Link>
              </li>
            ))}
          </ul>
        </section>
      </div>
    </main>
  );
}
