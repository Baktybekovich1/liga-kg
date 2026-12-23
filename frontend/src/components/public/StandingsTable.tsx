import type { Dict } from "@/lib/i18n";
import type { StageStandings } from "@/lib/types";
import { Logo } from "@/components/ui/Logo";

// Mobile table: sticky team column, numbers scroll horizontally
export function StandingsTable({ stage, t }: { stage: StageStandings; t: Dict }) {
  return (
    <div className="space-y-4">
      {stage.groups.map((group) => (
        <section key={group.groupId} className="overflow-hidden rounded-2xl bg-white shadow-sm">
          {stage.groups.length > 1 && <h3 className="px-4 pt-3 text-sm font-semibold text-neutral-500">{group.name}</h3>}
          <div className="scroll-x">
            <table className="w-full min-w-[320px] text-sm">
              <thead className="text-xs text-neutral-500">
                <tr>
                  <th className="sticky left-0 bg-white py-2 pl-3 text-left font-medium">{t.team}</th>
                  <th className="px-1 sm:px-1.5 font-medium">{t.played}</th>
                  <th className="px-1 sm:px-1.5 font-medium">{t.won}</th>
                  <th className="px-1 sm:px-1.5 font-medium">{t.drawn}</th>
                  <th className="px-1 sm:px-1.5 font-medium">{t.lost}</th>
                  <th className="px-1 sm:px-1.5 font-medium">{t.goals}</th>
                  <th className="px-2 font-semibold text-neutral-900">{t.points}</th>
                </tr>
              </thead>
              <tbody>
                {group.rows.map((row) => (
                  <tr key={row.competitionTeamId} className={`border-t border-neutral-100 ${row.withdrawn ? "opacity-50" : ""}`}>
                    <td className="sticky left-0 bg-white py-2.5 pl-1">
                      <div className="flex items-center gap-2">
                        <span
                          className={`w-6 shrink-0 rounded text-center text-xs font-semibold ${
                            row.qualified ? "bg-brand text-brand-contrast" : "text-neutral-500"
                          }`}
                          title={row.qualified ? t.qualified : undefined}
                        >
                          {row.position}
                        </span>
                        <Logo src={row.logoUrl} name={row.teamName} size={22} />
                        <span className="max-w-[7rem] truncate font-medium sm:max-w-[12rem]">{row.teamName}</span>
                        {row.live && (
                          <span className="inline-flex items-center gap-1 rounded-full bg-red-50 p-1 text-[10px] font-semibold text-red-600 sm:px-1.5 sm:py-0" title={t.live}>
                            <span className="h-1.5 w-1.5 animate-pulse rounded-full bg-red-600" />
                            {/* Dot only on phones: the label pushed the points column off a 360px screen */}
                            <span className="hidden sm:inline">LIVE</span>
                          </span>
                        )}
                      </div>
                    </td>
                    <td className="px-1 sm:px-1.5 text-center tabular-nums">{row.played}</td>
                    <td className="px-1 sm:px-1.5 text-center tabular-nums">{row.won}</td>
                    <td className="px-1 sm:px-1.5 text-center tabular-nums">{row.drawn}</td>
                    <td className="px-1 sm:px-1.5 text-center tabular-nums">{row.lost}</td>
                    <td className="whitespace-nowrap px-1 text-center sm:px-1.5 tabular-nums">
                      {row.goalsFor}:{row.goalsAgainst}
                    </td>
                    <td className="px-2 text-center font-bold tabular-nums">{row.points}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>
      ))}
    </div>
  );
}
