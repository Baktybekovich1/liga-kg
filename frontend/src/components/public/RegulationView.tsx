import type { Dict } from "@/lib/i18n";
import type { Competition } from "@/lib/types";

// Auto-generated part comes from the same settings the table is computed with, so they never diverge
export function RegulationView({ competition, t, lang }: { competition: Competition; t: Dict; lang: string }) {
  const r = competition.regulation;
  const text = (lang === "ky" ? competition.rulesTextKy : null) ?? competition.rulesText;
  const items: [string, string][] = [
    [t.pointsWin, `${r.pointsWin} / ${r.pointsDraw} / ${r.pointsLoss}`],
    [t.tiebreakers, r.tiebreakers.map((k) => t.tiebreaker[k] ?? k).join(" → ")],
    [t.forfeit, `${r.forfeitGoalsWinner}:${r.forfeitGoalsLoser}. ${t.forfeitNote}`],
  ];
  if (r.trackCards && r.yellowCardsThreshold) {
    items.push([t.yellowThreshold, `${r.yellowCardsThreshold} → 1 ${t.matches}`]);
  }
  if (r.trackCards) {
    items.push([t.redSuspension, `${r.redCardSuspensionMatches} ${t.matches}`]);
  }
  if (r.playersOnField) items.push([t.playersOnField, String(r.playersOnField)]);
  if (r.periodsCount && r.periodMinutes) items.push([t.periods, `${r.periodsCount} × ${r.periodMinutes} ${t.minutes}`]);

  return (
    <div className="space-y-4">
      <dl className="divide-y divide-neutral-100 rounded-2xl bg-white shadow-sm">
        {items.map(([label, value]) => (
          <div key={label} className="px-4 py-3">
            <dt className="text-xs text-neutral-500">{label}</dt>
            <dd className="text-sm font-medium">{value}</dd>
          </div>
        ))}
        {competition.stages.map((s) => (
          <div key={s.id} className="px-4 py-3">
            <dt className="text-xs text-neutral-500">{t.stageType[s.type]}</dt>
            <dd className="text-sm font-medium">{s.name}</dd>
          </div>
        ))}
      </dl>
      {text && <article className="whitespace-pre-line rounded-2xl bg-white p-4 text-sm leading-relaxed shadow-sm">{text}</article>}
    </div>
  );
}
