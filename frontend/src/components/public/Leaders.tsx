import Link from "next/link";
import type { Dict } from "@/lib/i18n";

type Leader = { playerId: number; name: string; team: string; count: number };

export function Leaders({ goals, assists, t, lang }: { goals: Leader[]; assists: Leader[]; t: Dict; lang: string }) {
  const block = (title: string, rows: Leader[]) =>
    rows.length > 0 && (
      <section className="overflow-hidden rounded-2xl bg-white shadow-sm">
        <h3 className="border-b border-neutral-100 px-4 py-2 text-sm font-semibold">{title}</h3>
        <ol className="divide-y divide-neutral-100">
          {rows.map((r, i) => (
            <li key={`${r.playerId}-${r.team}`}>
              <Link href={`/${lang}/p/${r.playerId}`} className="flex min-h-12 items-center gap-3 px-4">
                <span className="w-5 text-center text-xs text-neutral-500">{i + 1}</span>
                <span className="min-w-0 flex-1">
                  <span className="block truncate text-sm font-medium">{r.name}</span>
                  <span className="block truncate text-xs text-neutral-500">{r.team}</span>
                </span>
                <span className="text-lg font-bold tabular-nums">{r.count}</span>
              </Link>
            </li>
          ))}
        </ol>
      </section>
    );
  if (goals.length === 0 && assists.length === 0) return <p className="p-6 text-center text-sm text-neutral-500">{t.noStats}</p>;
  return (
    <div className="space-y-4">
      {block(t.scorers, goals)}
      {block(t.assistants, assists)}
    </div>
  );
}
