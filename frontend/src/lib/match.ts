import "server-only";
import { apiGetOrNull } from "@/lib/api-server";
import type { Game } from "@/lib/types";

export type PublicEvent = { id: number; type: "goal" | "assist" | "yellow" | "red"; competitionTeam: string; player: { id: number; displayName: string } | null };

export async function loadMatch(id: string) {
  return apiGetOrNull<Game & { stage: string }>(`/api/games/${encodeURIComponent(id)}`);
}

export function matchTitle(g: Game): string {
  const a = g.team1?.name ?? g.placeholder1 ?? "?";
  const b = g.team2?.name ?? g.placeholder2 ?? "?";
  const score = g.score1 !== null && g.score2 !== null && g.status !== "scheduled" ? ` ${g.score1}:${g.score2} ` : " — ";
  return `${a}${score}${b}`;
}
