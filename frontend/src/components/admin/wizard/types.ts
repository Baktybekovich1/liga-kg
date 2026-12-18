import type { Regulation, StageType } from "@/lib/types";

export type StageDraft = {
  key: string;
  name: string;
  type: StageType;
  roundRobinCycles: number;
  groupsCount: number | null;
  qualifiersPerGroup: number | null;
  playoffSeeding: "classic" | "manual";
  playoffLegs: number;
  drawResolution: "penalties" | "extra_time_penalties";
  thirdPlaceGame: boolean;
  resetYellowCards: boolean;
};

export type WizardState = {
  name: string;
  slug: string;
  slugTouched: boolean;
  seasonLabel: string;
  divisionId: number | null;
  type: "season" | "tournament";
  regulation: Regulation;
  stages: StageDraft[];
  // Only for the live preview
  previewTeams: number;
};

export const defaultRegulation: Regulation = {
  pointsWin: 3,
  pointsDraw: 1,
  pointsLoss: 0,
  tiebreakers: ["head_to_head", "goal_difference", "goals_scored", "lots"],
  forfeitGoalsWinner: 3,
  forfeitGoalsLoser: 0,
  noShowsBeforeWithdrawal: null,
  withdrawalPolicy: "keep_forfeits",
  playersOnField: null,
  periodsCount: 2,
  periodMinutes: null,
  liveScore: true,
  trackGoals: true,
  trackAssists: false,
  trackCards: true,
  yellowCardsThreshold: 3,
  redCardSuspensionMatches: 1,
};

let counter = 0;
export function newStage(partial: Partial<StageDraft> = {}): StageDraft {
  return {
    key: `s${++counter}`,
    name: "Регулярный чемпионат",
    type: "round_robin",
    roundRobinCycles: 1,
    groupsCount: null,
    qualifiersPerGroup: null,
    playoffSeeding: "classic",
    playoffLegs: 1,
    drawResolution: "penalties",
    thirdPlaceGame: false,
    resetYellowCards: false,
    ...Object.fromEntries(Object.entries(partial).filter(([, v]) => v !== undefined)),
  } as StageDraft;
}
