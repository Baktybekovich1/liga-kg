import type { Game } from "@/lib/types";

export type RoundGames = { id: number; round: Game["round"]; games: Game[] };

const PLAYED = ["finished", "forfeit"];

// Undated (postponed) games go last
const sortKey = (g: Game) => `${g.date?.slice(0, 10) ?? "9999"} ${g.time?.slice(11, 16) ?? "99:99"}`;

export function sortGames(games: Game[]): Game[] {
  return [...games].sort((a, b) => sortKey(a).localeCompare(sortKey(b)) || a.id - b.id);
}

export function groupByRound(games: Game[]): RoundGames[] {
  const rounds = new Map<number, RoundGames>();
  // Keep the API order of rounds, sort games inside
  for (const g of games) {
    if (!rounds.has(g.round.id)) rounds.set(g.round.id, { id: g.round.id, round: g.round, games: [] });
    rounds.get(g.round.id)!.games.push(g);
  }
  return [...rounds.values()].map((r) => ({ ...r, games: sortGames(r.games) }));
}

/** Round to open by default: live now → next scheduled → last played → first */
export function currentRound(rounds: RoundGames[]): RoundGames | undefined {
  const byRound = (g: Game | undefined) => g && rounds.find((r) => r.id === g.round.id);
  const games = sortGames(rounds.flatMap((r) => r.games));
  const today = new Date().toLocaleDateString("sv-SE", { timeZone: "Asia/Bishkek" });
  return (
    byRound(games.find((g) => g.status === "live")) ??
    byRound(games.find((g) => g.status === "scheduled" && g.date && g.date.slice(0, 10) >= today)) ??
    byRound(games.findLast((g) => PLAYED.includes(g.status))) ??
    rounds[0]
  );
}

export function latestResults(games: Game[], limit: number): Game[] {
  return sortGames(games.filter((g) => PLAYED.includes(g.status))).slice(-limit).reverse();
}
