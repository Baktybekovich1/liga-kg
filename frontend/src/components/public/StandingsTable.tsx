import type { Dict } from "@/lib/i18n";
import type { StageStandings } from "@/lib/types";
import Link from "next/link";
import { FormBadges } from "./FormBadges";
import { Logo } from "@/components/ui/Logo";

type Props = {
  stage: StageStandings;
  t: Dict;
  colors: Record<number, string>;
  teamHref: (id: number) => string;
  /** Show only the top of each group */
  limit?: number;
  /** Side column and league page: no W/D/L */
  compact?: boolean;
  header?: React.ReactNode;
};

// Mobile table: sticky team column, numbers scroll horizontally
export function StandingsTable({ stage, t, colors, teamHref, limit, compact, header }: Props) {
  return (
    <div className="space-y-4">
      {stage.groups.map((group, gi) => (
        <section key={group.groupId} className="card">
          {gi === 0 && header}
          {stage.groups.length > 1 && <h3 className="px-4 pt-3 text-sm font-semibold text-muted">{group.name}</h3>}
          <div className="scroll-x">
            <table className={`w-full text-sm ${compact ? "" : "min-w-[320px]"}`}>
              <thead className="text-xs text-muted">
                <tr>
                  <th className="sticky left-0 bg-card py-2 pl-3 text-left font-medium">{t.team}</th>
                  <th className="px-1 sm:px-1.5 font-medium">{t.played}</th>
                  {!compact && <th className="px-1 sm:px-1.5 font-medium">{t.won}</th>}
                  {!compact && <th className="px-1 sm:px-1.5 font-medium">{t.drawn}</th>}
                  {!compact && <th className="px-1 sm:px-1.5 font-medium">{t.lost}</th>}
                  <th className="px-1 sm:px-1.5 font-medium">{t.goals}</th>
                  {!compact && <th className="hidden px-2 font-medium sm:table-cell">{t.form}</th>}
                  <th className="px-2 font-semibold text-ink">{t.points}</th>
                </tr>
              </thead>
              <tbody>
                {group.rows.slice(0, limit).map((row) => (
                  <tr key={row.competitionTeamId} className={`border-t border-hair ${row.withdrawn ? "opacity-50" : ""}`}>
                    <td className="sticky left-0 bg-card py-2.5 pl-1">
                      <div className="flex items-center gap-2">
                        <span
                          className={`w-6 shrink-0 rounded text-center text-xs font-semibold ${row.qualified ? "bg-brand text-brand-contrast" : "text-muted"}`}
                          title={row.qualified ? t.qualified : undefined}
                        >
                          {row.position}
                        </span>
                        <Logo src={row.logoUrl} name={row.teamName} size={24} color={colors[row.competitionTeamId]} />
                        <Link href={teamHref(row.competitionTeamId)} className="max-w-[6.5rem] truncate py-1 font-medium sm:max-w-[12rem]">
                          {row.teamName}
                        </Link>
                        {row.live && (
                          <span
                            className="inline-flex items-center gap-1 rounded-full bg-red-50 p-1 text-[10px] font-semibold text-red-600 sm:px-1.5 sm:py-0"
                            title={t.live}
                          >
                            <span className="h-1.5 w-1.5 animate-pulse rounded-full bg-red-600" />
                            {/* Dot only on phones: the label pushed the points column off a 360px screen */}
                            <span className="hidden sm:inline">LIVE</span>
                          </span>
                        )}
                      </div>
                    </td>
                    <td className="px-1 sm:px-1.5 text-center tabular-nums">{row.played}</td>
                    {!compact && <td className="px-1 sm:px-1.5 text-center tabular-nums">{row.won}</td>}
                    {!compact && <td className="px-1 sm:px-1.5 text-center tabular-nums">{row.drawn}</td>}
                    {!compact && <td className="px-1 sm:px-1.5 text-center tabular-nums">{row.lost}</td>}
                    <td className="whitespace-nowrap px-1 text-center sm:px-1.5 tabular-nums">
                      {row.goalsFor}:{row.goalsAgainst}
                    </td>
                    {!compact && (
                      <td className="hidden px-2 text-center sm:table-cell">
                        <FormBadges form={row.form} t={t} />
                      </td>
                    )}
                    <td className="px-2 text-center font-display text-base font-bold tabular-nums text-brand-ink">{row.points}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {!compact && group.rows.some((r) => r.qualified) && (
            <p className="flex items-center gap-2 border-t border-hair px-4 py-3 text-xs text-muted">
              <span className="h-3 w-3 rounded-sm bg-brand" aria-hidden />
              {t.qualified}
            </p>
          )}
        </section>
      ))}
    </div>
  );
}
