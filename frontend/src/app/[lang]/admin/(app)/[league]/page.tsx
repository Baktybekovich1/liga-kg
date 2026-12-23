import Link from "next/link";
import { trFor } from "@/lib/admin-i18n-server";
import { apiGet } from "@/lib/api-server";
import type { Competition } from "@/lib/types";

const STATUS_LABEL: Record<Competition["status"], string> = {
  draft: "Черновик",
  active: "Идёт",
  finished: "Завершён",
  archived: "Архив",
};

const STATUS_STYLE: Record<Competition["status"], string> = {
  draft: "bg-hair text-muted",
  active: "bg-accent text-accent-ink",
  finished: "bg-green-50 text-green-800",
  archived: "bg-hair text-muted",
};

export default async function AdminLeaguePage(props: PageProps<"/[lang]/admin/[league]">) {
  const { lang, league: slug } = await props.params;
  const tr = trFor(lang);
  const competitions = await apiGet<Competition[]>(`/api/competitions?league.slug=${encodeURIComponent(slug)}&itemsPerPage=100`);

  return (
    <main className="space-y-4">
      <div className="flex items-center justify-between gap-3">
        <h1 className="font-display text-xl font-bold">{tr("Турниры")}</h1>
        <Link href={`/${lang}/admin/${slug}/new`} className="flex min-h-12 items-center rounded-xl bg-brand px-4 font-semibold text-white">
          {tr("+ Новый турнир")}
        </Link>
      </div>
      {competitions.length === 0 && (
        <p className="card p-6 text-center text-sm text-muted">{tr("Турниров пока нет. Создайте первый: мастер проведёт по шагам.")}</p>
      )}
      <ul className="grid gap-3 sm:grid-cols-2">
        {competitions.map((c) => (
          <li key={c.id}>
            <Link href={`/${lang}/admin/${slug}/c/${c.id}`} className="flex min-h-16 items-center justify-between gap-3 card active:bg-hair px-4 py-3">
              <span className="min-w-0">
                <span className="block truncate font-semibold">{c.name}</span>
                <span className="text-xs text-muted">{[c.division?.name, c.seasonLabel].filter(Boolean).join(" · ")}</span>
              </span>
              <span className={`shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold ${STATUS_STYLE[c.status]}`}>{tr(STATUS_LABEL[c.status])}</span>
            </Link>
          </li>
        ))}
      </ul>
    </main>
  );
}
