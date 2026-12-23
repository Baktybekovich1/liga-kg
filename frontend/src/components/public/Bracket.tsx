import type { Dict } from "@/lib/i18n";
import type { Game } from "@/lib/types";
import { roundLabel } from "@/lib/format";
import Link from "next/link";
import { CardTitle } from "./CardTitle";
import { GameRow } from "./GameRow";

// Playoff as stacked rounds: readable on a phone, no wide canvas
export function Bracket({ games, t, matchHref }: { games: Game[]; t: Dict; matchHref: (id: number) => string }) {
  const rounds = new Map<number, { label: string; number: number; games: Game[] }>();
  for (const g of games) {
    if (!rounds.has(g.round.id)) rounds.set(g.round.id, { label: roundLabel(g.round, t.round), number: g.round.number, games: [] });
    rounds.get(g.round.id)!.games.push(g);
  }
  if (rounds.size === 0) {
    return <p className="card p-6 text-center text-sm text-muted">{t.bracketEmpty}</p>;
  }
  const ordered = [...rounds.values()].sort((a, b) => a.number - b.number);
  return (
    <div className="space-y-4">
      {ordered.map((round) => (
        <section key={round.label} className="card">
          <CardTitle title={round.label} />
          <ul className="divide-y divide-hair border-t border-hair">
            {round.games
              .sort((a, b) => (a.bracketSlot ?? 0) - (b.bracketSlot ?? 0) || a.leg - b.leg)
              .map((g) => (
                <li key={g.id}>
                  {round.games.length > 1 && g.bracketSlot === 1 && round.label === "Финал" && (
                    <div className="px-4 pt-2 text-[11px] text-muted">{t.thirdPlace}</div>
                  )}
                  <Link href={matchHref(g.id)} className="block active:bg-hair">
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
