import Link from "next/link";
import type { Dict } from "@/lib/i18n";
import type { Game } from "@/lib/types";
import { formatDate, roundLabel } from "@/lib/format";
import { CardTitle } from "./CardTitle";
import { GameRow } from "./GameRow";

// Rounds are stacked on a phone and stand side by side on a wide screen
export function Bracket({ games, t, lang, matchHref }: { games: Game[]; t: Dict; lang: string; matchHref: (id: number) => string }) {
  const rounds = new Map<number, { id: number; label: string; number: number; games: Game[] }>();
  for (const g of games) {
    if (!rounds.has(g.round.id)) rounds.set(g.round.id, { id: g.round.id, label: roundLabel(g.round, t.round), number: g.round.number, games: [] });
    rounds.get(g.round.id)!.games.push(g);
  }
  if (rounds.size === 0) {
    return <p className="card p-6 text-center text-sm text-muted">{t.bracketEmpty}</p>;
  }
  const ordered = [...rounds.values()].sort((a, b) => a.number - b.number);
  return (
    <div className="scroll-x">
      <div className="grid gap-4 lg:auto-cols-[minmax(300px,1fr)] lg:grid-flow-col">
        {ordered.map((round, i) => {
          const last = i === ordered.length - 1;
          return (
            <section key={round.id} className="flex flex-col gap-3">
              <div className={last ? "hero" : "card"}>
                <CardTitle title={round.label} />
              </div>
              <div className="flex flex-1 flex-col justify-around gap-3">
                {ties(round.games).map((tie) => (
                  <div key={tie[0].id} className="card divide-y divide-hair">
                    {/* The final round also holds the third place game in slot 1 */}
                    {last && ordered.length > 1 && tie[0].bracketSlot === 1 && (
                      <div className="bg-hair px-4 py-1.5 text-xs font-semibold text-muted">{t.thirdPlace}</div>
                    )}
                    {tie.map((g) => (
                      <Link key={g.id} href={matchHref(g.id)} className="block active:bg-hair">
                        <span className="block px-4 pt-2 text-xs text-muted">{formatDate(g.date, lang) ?? t.tba}</span>
                        <GameRow game={g} t={t} />
                      </Link>
                    ))}
                  </div>
                ))}
              </div>
            </section>
          );
        })}
      </div>
    </div>
  );
}

// Two-leg pairs share a bracket slot and are shown together
function ties(games: Game[]): Game[][] {
  const slots = new Map<number, Game[]>();
  for (const g of [...games].sort((a, b) => (a.bracketSlot ?? 0) - (b.bracketSlot ?? 0) || a.leg - b.leg)) {
    slots.set(g.bracketSlot ?? 0, [...(slots.get(g.bracketSlot ?? 0) ?? []), g]);
  }
  return [...slots.values()];
}
