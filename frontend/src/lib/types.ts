// Shapes of the Symfony API responses used by the frontend (application/json format)

export type LeagueRef = { slug: string; name: string; logoUrl: string | null; primaryColor: string };

export type League = LeagueRef & {
  id: number;
  description: string | null;
  descriptionKy: string | null;
  coverUrl: string | null;
  status: "draft" | "published";
  divisions: { id: number; name: string; slug: string }[];
};

export type Regulation = {
  pointsWin: number;
  pointsDraw: number;
  pointsLoss: number;
  tiebreakers: string[];
  forfeitGoalsWinner: number;
  forfeitGoalsLoser: number;
  noShowsBeforeWithdrawal: number | null;
  withdrawalPolicy: "annul" | "keep_forfeits";
  playersOnField: number | null;
  periodsCount: number | null;
  periodMinutes: number | null;
  liveScore: boolean;
  trackGoals: boolean;
  trackAssists: boolean;
  trackCards: boolean;
  yellowCardsThreshold: number | null;
  redCardSuspensionMatches: number;
};

export type StageType = "round_robin" | "groups" | "playoff";

export type StageSummary = {
  id: number;
  name: string;
  type: StageType;
  sortOrder: number;
  status: "pending" | "active" | "finished";
  roundRobinCycles: number;
  groupsCount: number | null;
  qualifiersPerGroup: number | null;
  playoffSeeding: "classic" | "manual";
  playoffLegs: number;
  drawResolution: "penalties" | "extra_time_penalties";
  thirdPlaceGame: boolean;
  resetYellowCards: boolean;
};

export type Competition = {
  id: number;
  league: LeagueRef;
  division: { id: number; name: string; slug: string } | null;
  name: string;
  slug: string;
  seasonLabel: string | null;
  type: "season" | "tournament";
  status: "draft" | "active" | "finished" | "archived";
  regulation: Regulation;
  rulesText: string | null;
  rulesTextKy: string | null;
  startsOn: string | null;
  stages: StageSummary[];
};

export type TeamRef = { id: number; name: string; logoUrl: string | null; kitColor: string; altKitColor: string };
export type CompetitionTeam = { id: number; name: string; team: TeamRef; status?: string };
export type VenueRef = { id: number; name: string; address: string | null };

export type Game = {
  id: number;
  round: { id: number; number: number; name: string | null };
  stage: string;
  group: string | null;
  team1: CompetitionTeam | null;
  team2: CompetitionTeam | null;
  placeholder1: string | null;
  placeholder2: string | null;
  date: string | null;
  time: string | null;
  venue: VenueRef | null;
  effectiveVenue: VenueRef | null;
  status: "scheduled" | "live" | "finished" | "postponed" | "cancelled" | "forfeit";
  score1: number | null;
  score2: number | null;
  penalties1: number | null;
  penalties2: number | null;
  forfeitLoserSide: number | null;
  bracketSlot: number | null;
  leg: number;
  published: boolean;
  videoUrl: string | null;
  warnings: string[];
};

export type Round = {
  id: number;
  number: number;
  name: string | null;
  date: string | null;
  published: boolean;
  defaultVenue: VenueRef | null;
};

export type StandingsRow = {
  position: number;
  competitionTeamId: number;
  teamName: string;
  logoUrl: string | null;
  played: number;
  won: number;
  drawn: number;
  lost: number;
  goalsFor: number;
  goalsAgainst: number;
  goalDifference: number;
  points: number;
  live: boolean;
  qualified: boolean;
  needsLots: boolean;
  withdrawn: boolean;
  form: string[];
};

export type StageStandings = {
  stageId: number;
  stageName: string;
  type: StageType;
  groups: { groupId: number; name: string; rows: StandingsRow[] }[];
};

export type Template = {
  id: number;
  name: string;
  description: string | null;
  builtIn: boolean;
  regulation: Regulation;
  stages: Partial<StageSummary>[];
};

export type Me = {
  id: number;
  username: string;
  displayName: string | null;
  superAdmin: boolean;
  leagues: { id: number; slug: string; name: string }[];
};

export type NewsPost = {
  id: number;
  kind: "manual" | "result" | "champion";
  title: string;
  titleKy: string | null;
  body: string | null;
  bodyKy: string | null;
  imageUrl: string | null;
  game: string | null;
  hidden: boolean;
  publishedAt: string;
};

export type GalleryPhoto = { id: number; url: string; caption: string | null; game: string | null; round: string | null };
export type SocialTemplate = { id: number; name: string; type: "announcement" | "result" | "playoff_stage" | "champion"; markup: string; css: string | null };
