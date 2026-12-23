import Link from "next/link";
import type { Dict } from "@/lib/i18n";
import type { CompetitionTeam, Game } from "@/lib/types";
import { formatTime } from "@/lib/format";
import { Logo } from "@/components/ui/Logo";

export const showsScore = (g: Game) => g.score1 !== null && g.score2 !== null && ["live", "finished", "forfeit"].includes(g.status);

function Side({ team, name, href }: { team: CompetitionTeam | null; name: string; href?: string }) {
  const label = <span className="font-display font-bold leading-tight sm:text-lg">{name}</span>;
  return (
    <div className="flex min-w-0 flex-col items-center gap-2">
      <span className="rounded-full ring-4 ring-accent">
        <Logo src={team?.team.logoUrl} name={name} size={60} color={team?.team.kitColor} />
      </span>
      {href ? <Link href={href}>{label}</Link> : label}
    </div>
  );
}

// Both teams and the score (or kick-off time) on the dark panel
export function MatchScore({ game, t, teamHref }: { game: Game; t: Dict; teamHref?: (id: number) => string }) {
  const side = (team: CompetitionTeam | null, placeholder: string | null) => (
    <Side team={team} name={team?.name ?? placeholder ?? "?"} href={team && teamHref ? teamHref(team.id) : undefined} />
  );
  return (
    <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-2 px-3 pb-3 pt-4 text-center">
      {side(game.team1, game.placeholder1)}
      <div>
        <div className={`font-display font-extrabold tabular-nums text-accent ${showsScore(game) ? "text-5xl lg:text-7xl" : "text-3xl lg:text-5xl"}`}>
          {showsScore(game) ? `${game.score1}:${game.score2}` : (formatTime(game.time) ?? t.vs)}
        </div>
        {game.penalties1 !== null && game.penalties2 !== null && (
          <div className="text-sm text-white/85">
            {t.penaltiesShort} {game.penalties1}:{game.penalties2}
          </div>
        )}
      </div>
      {side(game.team2, game.placeholder2)}
    </div>
  );
}
