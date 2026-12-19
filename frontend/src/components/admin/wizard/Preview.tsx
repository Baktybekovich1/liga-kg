"use client";

import type { Dict } from "@/lib/i18n";
import { useTr } from "@/lib/admin-i18n";
import type { StageDraft, WizardState } from "./types";

function roundRobinNumbers(teams: number, cycles: number) {
  const rounds = (teams % 2 ? teams : teams - 1) * cycles;
  const games = ((teams * (teams - 1)) / 2) * cycles;
  return { rounds, games };
}

function playoffRounds(teams: number): string[] {
  const size = 2 ** Math.ceil(Math.log2(Math.max(2, teams)));
  const names: string[] = [];
  for (let games = size / 2; games >= 1; games /= 2) {
    names.push(games === 1 ? "Финал" : `1/${games} финала`);
  }
  return names;
}

/**
 * Live preview of the configured format with sample teams:
 * table with qualifier zone + tie-break order, and the playoff outline.
 */
export function Preview({ state, t }: { state: WizardState; t: Dict }) {
  const tr = useTr();
  let teamsIn = state.previewTeams;
  const blocks: React.ReactNode[] = [];

  state.stages.forEach((stage: StageDraft) => {
    if (stage.type === "playoff") {
      const rounds = playoffRounds(teamsIn);
      blocks.push(
        <section key={stage.key} className="rounded-2xl bg-white p-4 shadow-sm">
          <h3 className="font-semibold">
            {stage.name} · {teamsIn} команд
          </h3>
          <ol className="mt-2 flex flex-wrap gap-2 text-sm">
            {rounds.map((r) => (
              <li key={r} className="rounded-lg bg-neutral-100 px-2 py-1">
                {r}
                {stage.playoffLegs === 2 && r !== "Финал" ? " (2 матча)" : ""}
              </li>
            ))}
            {stage.thirdPlaceGame && <li className="rounded-lg bg-neutral-100 px-2 py-1">{tr("за 3-е место")}</li>}
          </ol>
          <p className="mt-2 text-xs text-neutral-500">
            {stage.playoffSeeding === "classic" ? "Посев: 1–4, 2–3 (из групп: A1–B2, B1–A2)" : "Пары задаются вручную"} · ничья:{" "}
            {stage.drawResolution === "penalties" ? "сразу пенальти" : "доп. время, затем пенальти"}
          </p>
        </section>,
      );
      teamsIn = 1;
      return;
    }

    const groups = stage.type === "groups" ? Math.max(2, stage.groupsCount ?? 2) : 1;
    const perGroup = Math.max(2, Math.ceil(teamsIn / groups));
    const { rounds, games } = roundRobinNumbers(perGroup, stage.roundRobinCycles);
    const q = stage.qualifiersPerGroup ?? 0;
    blocks.push(
      <section key={stage.key} className="rounded-2xl bg-white p-4 shadow-sm">
        <h3 className="font-semibold">{stage.name}</h3>
        <p className="text-xs text-neutral-500">
          {groups > 1 ? `${groups} группы по ~${perGroup}` : `${perGroup} команд`} · {rounds} туров · {games * groups} матчей
        </p>
        <table className="mt-3 w-full text-sm">
          <thead className="text-xs text-neutral-500">
            <tr>
              <th className="text-left font-medium">{t.team}</th>
              <th className="font-medium">{t.played}</th>
              <th className="font-medium">{t.points}</th>
            </tr>
          </thead>
          <tbody>
            {Array.from({ length: Math.min(perGroup, 6) }, (_, i) => (
              <tr key={i} className="border-t border-neutral-100">
                <td className="py-1.5">
                  <span className={`mr-2 inline-block w-5 rounded text-center text-xs ${i < q ? "bg-green-600 text-white" : "text-neutral-500"}`}>{i + 1}</span>
                  {groups > 1 ? `${String.fromCharCode(65)}${i + 1}` : `Команда ${i + 1}`}
                </td>
                <td className="text-center text-neutral-400">0</td>
                <td className="text-center font-semibold">0</td>
              </tr>
            ))}
          </tbody>
        </table>
        <p className="mt-2 text-xs text-neutral-500">
          Победа/ничья/поражение: {state.regulation.pointsWin}/{state.regulation.pointsDraw}/{state.regulation.pointsLoss} · при равенстве:{" "}
          {state.regulation.tiebreakers.map((k) => t.tiebreaker[k]).join(" → ")}
        </p>
        {q > 0 && <p className="mt-1 text-xs text-green-700">Дальше выходят: {q * groups}</p>}
      </section>,
    );
    teamsIn = q > 0 ? q * groups : teamsIn;
  });

  return <div className="space-y-3">{blocks}</div>;
}
