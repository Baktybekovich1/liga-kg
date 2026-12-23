import Link from "next/link";
import type { Dict } from "@/lib/i18n";
import type { CompetitionTeam, Game } from "@/lib/types";
import { roundLabel } from "@/lib/format";
import { Logo } from "@/components/ui/Logo";

function Side({ team }: { team: CompetitionTeam | null }) {
  return (
    <div className="flex min-w-0 flex-col items-center gap-2">
      <span className="rounded-full ring-4 ring-accent">
        <Logo src={team?.team.logoUrl} name={team?.name ?? "?"} size={60} color={team?.team.kitColor} />
      </span>
      <span className="font-display font-bold leading-tight">{team?.name ?? "?"}</span>
    </div>
  );
}

export function LiveCard({ game, t, href }: { game: Game; t: Dict; href: string }) {
  return (
    <Link href={href} className="block overflow-hidden rounded-2xl bg-linear-120 from-brand-ink to-brand-deep pb-1.5 text-white">
      <div className="flex items-center justify-between gap-3 px-4 pt-3 text-sm">
        <span className="flex items-center gap-2 font-bold">
          <span className="h-2 w-2 rounded-full bg-accent" />
          {t.liveNow}
        </span>
        <span className="text-right text-xs opacity-85">{[roundLabel(game.round, t.round), game.effectiveVenue?.name].filter(Boolean).join(" · ")}</span>
      </div>
      <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-2 px-3 pb-3 pt-4 text-center">
        <Side team={game.team1} />
        <span className="font-display text-5xl font-extrabold tabular-nums text-accent lg:text-7xl">
          {game.score1 ?? 0}:{game.score2 ?? 0}
        </span>
        <Side team={game.team2} />
      </div>
      <div className="pulse-live" aria-hidden />
    </Link>
  );
}
