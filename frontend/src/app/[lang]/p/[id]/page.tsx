import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGetOrNull } from "@/lib/api-server";
import { Logo } from "@/components/ui/Logo";

type Profile = {
  id: number;
  name: string;
  photoUrl: string | null;
  birthDate: string | null;
  age: number | null;
  currentTeam: string | null;
  currentNumber: number | null;
  competitions: { competitionId: number; competition: string; competitionSlug: string; season: string | null; league: string; leagueSlug: string; team: string; number: number | null; games: number; goals: number; assists: number; yellow: number; red: number }[];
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
  const p = await load(id);
  if (!p) notFound();

  return (
    <main className="mx-auto max-w-xl space-y-4 px-3 pb-safe pt-4">
      <section className="flex items-center gap-4 rounded-2xl bg-white p-4 shadow-sm">
        <Logo src={p.photoUrl} name={p.name} size={72} />
        <div className="min-w-0">
          <h1 className="text-xl font-bold leading-tight">{p.name}</h1>
          <p className="text-sm text-neutral-600">{[p.currentTeam, p.currentNumber !== null ? `№ ${p.currentNumber}` : null].filter(Boolean).join(" · ")}</p>
          {p.birthDate && (
            <p className="text-xs text-neutral-500">
              {new Date(p.birthDate).toLocaleDateString("ru-RU")} · {p.age} лет
            </p>
          )}
        </div>
      </section>

      {p.awards.length > 0 && (
        <section className="rounded-2xl bg-white p-4 shadow-sm">
          <h2 className="mb-2 font-semibold">Награды</h2>
          <ul className="space-y-1 text-sm">
            {p.awards.map((a, i) => (
              <li key={i}>
                🏆 {a.name} <span className="text-neutral-500">· {[a.competition, a.season].filter(Boolean).join(" ")}</span>
              </li>
            ))}
          </ul>
        </section>
      )}

      <section className="overflow-hidden rounded-2xl bg-white shadow-sm">
        <h2 className="border-b border-neutral-100 px-4 py-2 font-semibold">По турнирам</h2>
        <div className="scroll-x">
          <table className="w-full min-w-[360px] text-sm">
            <thead className="text-xs text-neutral-500">
              <tr>
                <th className="py-2 pl-4 text-left font-medium">Турнир</th>
                <th className="px-1.5 font-medium">И</th>
                <th className="px-1.5 font-medium">⚽</th>
                <th className="px-1.5 font-medium">А</th>
                <th className="px-1.5 font-medium">🟨</th>
                <th className="px-1.5 pr-4 font-medium">🟥</th>
              </tr>
            </thead>
            <tbody>
              {p.competitions.map((c) => (
                <tr key={c.competitionId} className="border-t border-neutral-100">
                  <td className="py-2 pl-4">
                    <Link href={`/${lang}/${c.leagueSlug}/${c.competitionSlug}`} className="block font-medium">
                      {c.competition}
                    </Link>
                    <span className="text-xs text-neutral-500">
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

      <section className="rounded-2xl bg-white p-4 shadow-sm">
        <h2 className="mb-2 font-semibold">Команды</h2>
        <ul className="space-y-2 text-sm">
          {p.teams.map((t) => (
            <li key={t.team} className="flex justify-between gap-2">
              <span>
                <span className="font-medium">{t.team}</span>
                <span className="block text-xs text-neutral-500">{t.seasons.join(", ")}</span>
              </span>
              <span className="shrink-0 text-neutral-600">
                {t.games} игр · {t.goals} голов
              </span>
            </li>
          ))}
        </ul>
      </section>
    </main>
  );
}
