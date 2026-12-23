import Link from "next/link";
import type { Dict } from "@/lib/i18n";
import { Logo } from "@/components/ui/Logo";
import { CardTitle } from "./CardTitle";

export type Leader = { playerId: number; name: string; teamId: number; team: string; count: number };
export type KitColors = Record<number, string>;

export function LeadersCard({
  title,
  rows,
  colors,
  lang,
  href,
  link,
  podium,
}: {
  title: string;
  rows: Leader[];
  colors: KitColors;
  lang: string;
  href?: string;
  link?: string;
  /** Top three as big cards above the list */
  podium?: boolean;
}) {
  if (rows.length === 0) return null;
  const top = podium && rows.length >= 3 ? 3 : 0;
  return (
    <section className="card">
      <CardTitle title={title} href={href} link={link} />
      {top > 0 && (
        <ol className="grid grid-cols-3 items-end gap-1 bg-linear-120 from-brand-ink to-brand-deep px-2 pt-5 text-center text-white">
          {rows.slice(0, top).map((r, i) => (
            <li key={`${r.playerId}-${r.teamId}`} className={["order-2", "order-1", "order-3"][i]}>
              <Link href={`/${lang}/p/${r.playerId}`} className="flex flex-col items-center gap-1.5">
                <Logo src={null} name={r.team} size={i === 0 ? 60 : 46} color={colors[r.teamId]} />
                <span className="line-clamp-2 min-h-[2.5em] text-xs font-semibold leading-tight sm:text-sm">{r.name}</span>
                <span className="w-full truncate text-[11px] text-white/75">{r.team}</span>
                <span className={`flex w-full flex-col justify-center rounded-t-lg bg-accent text-accent-ink ${["h-20", "h-16", "h-12"][i]}`}>
                  <span className="font-display text-2xl font-extrabold leading-none tabular-nums">{r.count}</span>
                </span>
              </Link>
            </li>
          ))}
        </ol>
      )}
      <ol start={top + 1}>
        {rows.slice(top).map((r, i) => (
          <li key={`${r.playerId}-${r.teamId}`} className="border-t border-hair">
            <Link href={`/${lang}/p/${r.playerId}`} className="flex min-h-14 items-center gap-3 px-4 active:bg-hair">
              <span className="w-5 text-center text-xs text-muted">{top + i + 1}</span>
              <Logo src={null} name={r.team} size={28} color={colors[r.teamId]} />
              <span className="min-w-0 flex-1">
                <span className="block truncate text-sm font-medium">{r.name}</span>
                <span className="block truncate text-xs text-muted">{r.team}</span>
              </span>
              <span className="font-display text-xl font-bold tabular-nums text-brand-ink">{r.count}</span>
            </Link>
          </li>
        ))}
      </ol>
    </section>
  );
}

export function Leaders({ goals, assists, colors, t, lang }: { goals: Leader[]; assists: Leader[]; colors: KitColors; t: Dict; lang: string }) {
  if (goals.length === 0 && assists.length === 0) return <p className="card p-6 text-center text-sm text-muted">{t.noStats}</p>;
  return (
    <div className="space-y-4">
      <LeadersCard title={t.scorers} rows={goals} colors={colors} lang={lang} podium />
      <LeadersCard title={t.assistants} rows={assists} colors={colors} lang={lang} podium />
    </div>
  );
}
