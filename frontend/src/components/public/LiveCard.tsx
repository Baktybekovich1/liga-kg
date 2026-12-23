import Link from "next/link";
import type { Dict } from "@/lib/i18n";
import type { Game } from "@/lib/types";
import { roundLabel } from "@/lib/format";
import { MatchScore } from "./MatchHero";

export function LiveCard({ game, t, href }: { game: Game; t: Dict; href: string }) {
  return (
    <Link href={href} className="hero block pb-1.5">
      <div className="flex items-center justify-between gap-3 px-4 pt-3 text-sm">
        <span className="flex items-center gap-2 font-bold">
          <span className="h-2 w-2 rounded-full bg-accent" />
          {t.liveNow}
        </span>
        <span className="text-right text-xs opacity-85">{[roundLabel(game.round, t.round), game.effectiveVenue?.name].filter(Boolean).join(" · ")}</span>
      </div>
      <MatchScore game={game} t={t} />
      <div className="pulse-live" aria-hidden />
    </Link>
  );
}
