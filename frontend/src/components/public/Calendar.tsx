import type { Dict } from "@/lib/i18n";
import type { Game } from "@/lib/types";
import { formatDate, roundLabel } from "@/lib/format";
import Link from "next/link";
import { GameRow } from "./GameRow";

// Games grouped by round; a postponed game stays in its round ("game in reserve")
export function Calendar({ games, t, lang, matchHref }: { games: Game[]; t: Dict; lang: string; matchHref: (id: number) => string }) {
  const rounds = new Map<number, { label: string; games: Game[] }>();
  for (const g of games) {
    const key = g.round.id;
    if (!rounds.has(key)) rounds.set(key, { label: roundLabel(g.round, t.round), games: [] });
    rounds.get(key)!.games.push(g);
  }
  if (rounds.size === 0) {
    return <p className="rounded-2xl bg-white p-6 text-center text-sm text-neutral-500 shadow-sm">{t.noGames}</p>;
  }
  return (
    <div className="space-y-4">
      {[...rounds.entries()].map(([id, round]) => (
        <section key={id} className="overflow-hidden rounded-2xl bg-white shadow-sm">
          <h3 className="border-b border-neutral-100 px-4 py-2 text-sm font-semibold">{round.label}</h3>
          <ul className="divide-y divide-neutral-100">
            {round.games.map((g) => (
              <li key={g.id}>
                <div className="px-4 pt-2 text-[11px] text-neutral-500">
                  {[formatDate(g.date, lang) ?? t.tba, g.effectiveVenue?.name].filter(Boolean).join(" · ")}
                </div>
                <Link href={matchHref(g.id)} className="block active:bg-neutral-50">
                  <GameRow game={g} t={t} />
                </Link>
              </li>
            ))}
          </ul>
        </section>
      ))}
    </div>
  );
}
