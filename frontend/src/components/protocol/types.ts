export type ProtocolPlayer = { id: number; name: string; number: number | null; suspended: boolean; inLineup: boolean };
export type ProtocolTeam = { side: 1 | 2; id: number; name: string; logoUrl: string | null; color: string | null; players: ProtocolPlayer[] };
export type ProtocolEvent = {
  id: string;
  type: "goal" | "assist" | "yellow" | "red";
  side: 1 | 2;
  playerId: number | null;
  playerName: string | null;
  relatedTo: string | null;
  source: "referee" | "admin";
};
export type Protocol = {
  game: {
    id: number;
    status: string;
    score1: number | null;
    score2: number | null;
    penalties1: number | null;
    penalties2: number | null;
    date: string | null;
    time: string | null;
    venue: string | null;
    closed: boolean;
    playoff: boolean;
    competition: string;
  };
  rules: { trackGoals: boolean; trackAssists: boolean; trackCards: boolean };
  teams: ProtocolTeam[];
  events: ProtocolEvent[];
  referee?: string | null;
};
