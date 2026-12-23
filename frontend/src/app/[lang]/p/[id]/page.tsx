import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { cookies } from "next/headers";
import { apiGetOrNull } from "@/lib/api-server";
import { formatAge } from "@/lib/format";
import { getDict, isLocale } from "@/lib/i18n";
import type { League } from "@/lib/types";
import { CardTitle } from "@/components/public/CardTitle";
import { LeagueShell } from "@/components/public/LeagueShell";
import { StatTiles } from "@/components/public/StatTiles";
import { BackLink } from "@/components/ui/BackLink";
import { Logo } from "@/components/ui/Logo";

type Profile = {
  id: number;
  name: string;
  photoUrl: string | null;
  birthDate: string | null;
  age: number | null;
  currentTeam: string | null;
  currentNumber: number | null;
  competitions: {
    competitionId: number;
    competition: string;
    competitionSlug: string;
    season: string | null;
    league: string;
    leagueSlug: string;
    team: string;
    teamId: number;
    number: number | null;
    games: number;
    goals: number;
    assists: number;
    yellow: number;
    red: number;
  }[];
  teams: { team: string; seasons: string[]; games: number; goals: number }[];
  awards: { name: string; competition: string; season: string | null }[];
};

async function load(id: string) {
  return apiGetOrNull<Profile>(`/api/players/${encodeURIComponent(id)}/profile`);
}

export async function generateMetadata(props: PageProps<"/[lang]/p/[id]">): Promise<Metadata> {
  const p = await load((await props.params).id);
  return { title: p?.name };
}

// Player card: history, stats and trophies across all leagues at once
export default async function PlayerPage(props: PageProps<"/[lang]/p/[id]">) {
  const { lang, id } = await props.params;
  if (!isLocale(lang)) notFound();
  const t = getDict(lang);
  const p = await load(id);
  if (!p) notFound();

  // The profile spans leagues: keep the header of the league the visitor came from (cookie set in proxy.ts)
  const lastLeague = (await cookies()).get("last_league")?.value;
  const from = p.competitions.find((c) => c.leagueSlug === lastLeague) ?? p.competitions[0];
  const league = from ? await apiGetOrNull<League>(`/api/leagues/${encodeURIComponent(from.leagueSlug)}`) : null;

  const current = p.competitions.find((c) => c.team === p.currentTeam);
  const total = (key: "games" | "goals" | "assists" | "yellow" | "red") => p.competitions.reduce((sum, c) => sum + c[key], 0);

  return (
    <LeagueShell league={league} lang={lang} t={t}>
      <main className="mx-auto max-w-3xl space-y-4 px-3 pb-safe pt-4 lg:pt-6">
        {from && <BackLink href={`/${lang}/${from.leagueSlug}/${from.competitionSlug}`}>{from.competition}</BackLink>}
        <section className="hero">
          <div className="flex items-center gap-4 p-4">
            <span className="rounded-full ring-4 ring-accent">
              <Logo src={p.photoUrl} name={p.name} size={80} color="#fbf1dc" />
            </span>
            <div className="min-w-0 flex-1">
              <h1 className="font-display text-xl font-bold leading-tight sm:text-2xl">{p.name}</h1>
              {p.currentTeam && (
                <p className="mt-1 text-sm">
                  {current ? (
                    <Link
                      href={`/${lang}/${current.leagueSlug}/team/${current.teamId}`}
                      className="py-1 font-semibold text-accent underline underline-offset-2"
                    >
                      {p.currentTeam}
                    </Link>
                  ) : (
                    p.currentTeam
                  )}
                </p>
              )}
              {p.birthDate && (
                <p className="mt-1 text-xs text-white/80">
                  {new Date(p.birthDate).toLocaleDateString("ru-RU")}
                  {p.age !== null && ` · ${formatAge(p.age, lang)}`}
                </p>
              )}
            </div>
            {p.currentNumber !== null && (
              <span className="font-display text-5xl font-extrabold tabular-nums text-accent" aria-label={`№ ${p.currentNumber}`}>
                {p.currentNumber}
              </span>
            )}
          </div>
          {p.competitions.length > 0 && (
            <StatTiles
              items={[
                [t.gamesCount, total("games")],
                [t.goalsCount, total("goals")],
                [t.assists, total("assists")],
                [t.yellowCards, total("yellow")],
                [t.redCards, total("red")],
              ]}
            />
          )}
        </section>

        {p.awards.length > 0 && (
          <section className="card">
            <CardTitle title={t.awards} />
            <ul className="text-sm">
              {p.awards.map((a, i) => (
                <li key={i} className="border-t border-hair px-4 py-3">
                  🏆 {a.name} <span className="text-muted">· {[a.competition, a.season].filter(Boolean).join(" ")}</span>
                </li>
              ))}
            </ul>
          </section>
        )}

        <section className="card">
          <CardTitle title={t.byCompetition} />
          <div className="scroll-x">
            <table className="w-full min-w-[320px] text-sm">
              <thead className="text-xs text-muted">
                <tr>
                  <th className="py-2 pl-4 text-left font-medium">{t.competition}</th>
                  <th className="px-1.5 font-medium">{t.played}</th>
                  <th className="px-1.5 font-medium">⚽</th>
                  <th className="px-1.5 font-medium">{t.assistsShort}</th>
                  <th className="px-1.5 font-medium">🟨</th>
                  <th className="px-1.5 pr-4 font-medium">🟥</th>
                </tr>
              </thead>
              <tbody>
                {p.competitions.map((c) => (
                  <tr key={c.competitionId} className="border-t border-hair">
                    <td className="py-2 pl-4">
                      <Link href={`/${lang}/${c.leagueSlug}/${c.competitionSlug}`} className="block font-medium">
                        {c.competition}
                      </Link>
                      <span className="text-xs text-muted">
                        {c.team} · {c.league}
                      </span>
                    </td>
                    <td className="px-1.5 text-center tabular-nums">{c.games}</td>
                    <td className="px-1.5 text-center font-semibold tabular-nums">{c.goals}</td>
                    <td className="px-1.5 text-center tabular-nums">{c.assists}</td>
                    <td className="px-1.5 text-center tabular-nums">{c.yellow}</td>
                    <td className="px-1.5 pr-4 text-center tabular-nums">{c.red}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>

        <section className="card">
          <CardTitle title={t.teams} />
          <ul className="text-sm">
            {p.teams.map((team) => (
              <li key={team.team} className="flex items-center justify-between gap-2 border-t border-hair px-4 py-3">
                <span>
                  <span className="font-medium">{team.team}</span>
                  <span className="block text-xs text-muted">{team.seasons.join(", ")}</span>
                </span>
                <span className="shrink-0 text-muted">
                  {t.gamesCount}: {team.games} · {t.goalsCount}: {team.goals}
                </span>
              </li>
            ))}
          </ul>
        </section>
      </main>
    </LeagueShell>
  );
}
