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
}: {
  title: string;
  rows: Leader[];
  colors: KitColors;
  lang: string;
  href?: string;
  link?: string;
}) {
  if (rows.length === 0) return null;
  return (
    <section className="card">
      <CardTitle title={title} href={href} link={link} />
      <ol>
        {rows.map((r, i) => (
          <li key={`${r.playerId}-${r.teamId}`} className="border-t border-hair">
            <Link href={`/${lang}/p/${r.playerId}`} className="flex min-h-14 items-center gap-3 px-4 active:bg-hair">
              <span className="w-5 text-center text-xs text-muted">{i + 1}</span>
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
      <LeadersCard title={t.scorers} rows={goals} colors={colors} lang={lang} />
      <LeadersCard title={t.assistants} rows={assists} colors={colors} lang={lang} />
    </div>
  );
}
