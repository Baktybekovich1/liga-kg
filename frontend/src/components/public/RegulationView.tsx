import type { Dict } from "@/lib/i18n";
import type { Competition } from "@/lib/types";
import { CardTitle } from "./CardTitle";

// Auto-generated part comes from the same settings the table is computed with, so they never diverge
export function RegulationView({ competition, t, lang }: { competition: Competition; t: Dict; lang: string }) {
  const r = competition.regulation;
  const text = (lang === "ky" ? competition.rulesTextKy : null) ?? competition.rulesText;
  const points: [string, number][] = [
    [t.points3.win, r.pointsWin],
    [t.points3.draw, r.pointsDraw],
    [t.points3.loss, r.pointsLoss],
  ];
  const facts: [string, string][] = [[t.forfeit, `${r.forfeitGoalsWinner}:${r.forfeitGoalsLoser}. ${t.forfeitNote}`]];
  if (r.trackCards && r.yellowCardsThreshold) facts.push([t.yellowThreshold, `${r.yellowCardsThreshold} → 1 ${t.matches}`]);
  if (r.trackCards) facts.push([t.redSuspension, `${r.redCardSuspensionMatches} ${t.matches}`]);
  if (r.playersOnField) facts.push([t.playersOnField, String(r.playersOnField)]);
  if (r.periodsCount && r.periodMinutes) facts.push([t.periods, `${r.periodsCount} × ${r.periodMinutes} ${t.minutes}`]);

  return (
    <div className="space-y-4">
      <section className="card">
        <CardTitle title={t.stages} />
        <Steps
          items={competition.stages.map((s) => [
            s.name,
            // The type is often the stage name itself
            [s.name === t.stageType[s.type] ? null : t.stageType[s.type], s.qualifiersPerGroup ? `${s.qualifiersPerGroup} ${t.qualifiers}` : null]
              .filter(Boolean)
              .join(" · "),
          ])}
        />
      </section>

      <section className="card">
        <CardTitle title={t.pointsFull} />
        <dl className="grid grid-cols-3 border-t border-hair text-center">
          {points.map(([label, value]) => (
            <div key={label} className="flex flex-col-reverse py-4">
              <dt className="text-xs text-muted">{label}</dt>
              <dd className="font-display text-3xl font-extrabold tabular-nums text-brand-ink">{value}</dd>
            </div>
          ))}
        </dl>
      </section>

      <section className="card">
        <CardTitle title={t.tiebreakers} />
        <Steps items={r.tiebreakers.map((k) => [t.tiebreaker[k] ?? k, ""])} />
      </section>

      <dl className="card divide-y divide-hair">
        {facts.map(([label, value]) => (
          <div key={label} className="px-4 py-3 sm:flex sm:justify-between sm:gap-4">
            <dt className="text-sm text-muted">{label}</dt>
            <dd className="text-sm font-semibold sm:text-right">{value}</dd>
          </div>
        ))}
      </dl>
      {text && <article className="card whitespace-pre-line p-4 leading-relaxed">{text}</article>}
    </div>
  );
}

function Steps({ items }: { items: [string, string][] }) {
  return (
    <ol>
      {items.map(([title, note], i) => (
        <li key={i} className="flex items-center gap-3 border-t border-hair px-4 py-3">
          <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-accent font-display text-sm font-bold text-accent-ink">
            {i + 1}
          </span>
          <span>
            <span className="block text-sm font-semibold">{title}</span>
            {note && <span className="block text-xs text-muted">{note}</span>}
          </span>
        </li>
      ))}
    </ol>
  );
}
