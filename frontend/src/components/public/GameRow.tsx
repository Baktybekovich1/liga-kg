import type { Dict } from "@/lib/i18n";
import type { Game, TeamRef } from "@/lib/types";
import { formatTime } from "@/lib/format";
import { Logo } from "@/components/ui/Logo";

function Side({ name, team, align }: { name: string; team: TeamRef | undefined; align: "left" | "right" }) {
  return (
    <div className={`flex min-w-0 flex-1 items-center gap-2 ${align === "right" ? "flex-row-reverse text-right" : ""}`}>
      <Logo src={team?.logoUrl} name={name} size={28} color={team?.kitColor} />
      <span className="truncate text-sm font-medium">{name}</span>
    </div>
  );
}

// One game line in calendars: teams are equal, no home/away
export function GameRow({ game, t }: { game: Game; t: Dict }) {
  const name1 = game.team1?.name ?? game.placeholder1 ?? "?";
  const name2 = game.team2?.name ?? game.placeholder2 ?? "?";
  const hasScore = game.score1 !== null && game.score2 !== null && ["live", "finished", "forfeit"].includes(game.status);

  let center: React.ReactNode;
  if (hasScore) {
    center = (
      <div className="text-center">
        <div className={`font-display text-lg font-bold tabular-nums ${game.status === "live" ? "text-red-600" : ""}`}>
          {game.score1}:{game.score2}
        </div>
        {game.penalties1 !== null && game.penalties2 !== null && (
          <div className="text-[10px] text-muted">
            {t.penaltiesShort} {game.penalties1}:{game.penalties2}
          </div>
        )}
        {game.status === "forfeit" && <div className="text-[10px] text-muted">{t.status.forfeit}</div>}
      </div>
    );
  } else if (game.status === "postponed" && !game.date) {
    center = <span className="text-center text-xs text-muted">{t.tba}</span>;
  } else if (game.status === "cancelled" || game.status === "postponed") {
    center = <span className="text-center text-xs text-muted">{t.status[game.status]}</span>;
  } else {
    center = <span className="rounded-md bg-accent px-2 py-0.5 font-display text-[13px] font-bold tabular-nums text-accent-ink">{formatTime(game.time) ?? t.vs}</span>;
  }

  return (
    <div className="flex items-center gap-2 px-3 py-3">
      <Side name={name1} team={game.team1?.team} align="left" />
      <div className="flex w-16 shrink-0 flex-col items-center">
        {center}
        {game.status === "live" && <span className="text-[10px] font-semibold text-red-600">LIVE</span>}
      </div>
      <Side name={name2} team={game.team2?.team} align="right" />
    </div>
  );
}
