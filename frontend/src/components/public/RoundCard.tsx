import Link from "next/link";
import type { Dict } from "@/lib/i18n";
import type { Game } from "@/lib/types";
import { formatDate } from "@/lib/format";
import { CardTitle } from "./CardTitle";
import { GameRow } from "./GameRow";

type Props = { title: string; games: Game[]; t: Dict; lang: string; matchHref: (id: number) => string; href?: string; link?: string };

// Date and venue are written once per run of games that share them
export function RoundCard({ title, games, t, lang, matchHref, href, link }: Props) {
  const meta = (g: Game) => [formatDate(g.date, lang) ?? t.tba, g.effectiveVenue?.name].filter(Boolean).join(" · ");
  const shared = games.length > 0 && games.every((g) => meta(g) === meta(games[0])) ? meta(games[0]) : null;
  return (
    <section className="card">
      <CardTitle title={title} meta={shared} href={href} link={link} />
      <ul>
        {games.map((g, i) => (
          <li key={g.id} className="border-t border-hair">
            {!shared && (i === 0 || meta(g) !== meta(games[i - 1])) && <div className="px-4 pt-2 text-xs text-muted">{meta(g)}</div>}
            <Link href={matchHref(g.id)} className="block active:bg-hair">
              <GameRow game={g} t={t} />
            </Link>
          </li>
        ))}
      </ul>
    </section>
  );
}
