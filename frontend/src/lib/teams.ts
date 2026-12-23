import "server-only";
import { apiGet } from "@/lib/api-server";
import type { CompetitionTeam } from "@/lib/types";

// Standings and leaders carry only team ids: kit colors for the initials badge come from here
export async function loadKitColors(competitionId: number): Promise<Record<number, string>> {
  const teams = await apiGet<CompetitionTeam[]>(`/api/competition_teams?competition=${competitionId}&itemsPerPage=200`);
  return Object.fromEntries(teams.map((ct) => [ct.id, ct.team.kitColor]));
}
