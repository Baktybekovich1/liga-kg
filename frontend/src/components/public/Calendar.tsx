import Link from "next/link";
import type { Dict } from "@/lib/i18n";
import type { Game } from "@/lib/types";
import { roundLabel } from "@/lib/format";
import { currentRound, groupByRound } from "@/lib/schedule";
import { ScrollNav } from "@/components/ui/ScrollNav";
import { RoundCard } from "./RoundCard";

type Props = { games: Game[]; t: Dict; lang: string; base: string; selected?: string; matchHref: (id: number) => string };

// One round at a time, the current one by default; a postponed game stays in its round ("game in reserve")
export function Calendar({ games, t, lang, base, selected, matchHref }: Props) {
  const rounds = groupByRound(games);
  if (rounds.length === 0) {
    return <p className="card p-6 text-center text-sm text-muted">{t.noGames}</p>;
  }
  const active = selected === "all" ? null : (rounds.find((r) => String(r.id) === selected) ?? currentRound(rounds) ?? rounds[0]);
  const chips = [{ key: "all", label: t.allRounds }, ...rounds.map((r) => ({ key: String(r.id), label: roundLabel(r.round, t.round) }))];
  const activeKey = active ? String(active.id) : "all";

  return (
    <div className="space-y-4">
      <ScrollNav active={activeKey} label={t.calendar} className="-mx-3 flex gap-2 px-3">
        {chips.map((c) => (
          <Link
            key={c.key}
            href={`${base}?tab=calendar&round=${c.key}`}
            scroll={false}
            aria-current={c.key === activeKey ? "true" : undefined}
            className={`flex min-h-10 shrink-0 items-center rounded-full border px-4 text-sm font-medium ${
              c.key === activeKey ? "border-brand bg-brand text-brand-contrast" : "border-line bg-card text-muted"
            }`}
          >
            {c.label}
          </Link>
        ))}
      </ScrollNav>
      {(active ? [active] : rounds).map((r) => (
        <RoundCard key={r.id} title={roundLabel(r.round, t.round)} games={r.games} t={t} lang={lang} matchHref={matchHref} />
      ))}
    </div>
  );
}
