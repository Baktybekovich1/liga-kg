import Link from "next/link";
import { notFound } from "next/navigation";
import { trFor } from "@/lib/admin-i18n-server";
import { apiGet, apiGetOrNull } from "@/lib/api-server";
import type { Competition, League } from "@/lib/types";

const STATUS_LABEL: Record<Competition["status"], string> = {
  draft: "Черновик",
  active: "Идёт",
  finished: "Завершён",
  archived: "Архив",
};

export default async function AdminLeaguePage(props: PageProps<"/[lang]/admin/[league]">) {
  const { lang, league: slug } = await props.params;
  const tr = trFor(lang);
  const league = await apiGetOrNull<League>(`/api/leagues/${encodeURIComponent(slug)}`);
  if (!league) notFound();
  const competitions = await apiGet<Competition[]>(`/api/competitions?league.slug=${encodeURIComponent(slug)}&itemsPerPage=100`);

  return (
    <main className="space-y-4">
      <div className="flex items-center justify-between">
        <h1 className="text-xl font-bold">{league.name}</h1>
        <span className="flex gap-3 text-sm">
          <Link href={`/${lang}/admin/${slug}/news`} className="text-neutral-700 underline">
            {tr("новости")}
          </Link>
          <Link href={`/${lang}/admin/${slug}/settings`} className="text-neutral-700 underline">
            {tr("настройки")}
          </Link>
          <Link href={`/${lang}/${slug}`} className="text-neutral-500 underline">
            {tr("на сайте")}
          </Link>
        </span>
      </div>
      <Link
        href={`/${lang}/admin/${slug}/new`}
        className="flex min-h-14 items-center justify-center rounded-2xl bg-neutral-900 text-base font-semibold text-white"
      >
        {tr("+ Новый турнир")}
      </Link>
      <ul className="space-y-2">
        {competitions.map((c) => (
          <li key={c.id}>
            <Link href={`/${lang}/admin/${slug}/c/${c.id}`} className="flex min-h-16 items-center justify-between rounded-2xl bg-white px-4 py-3 shadow-sm">
              <span className="min-w-0">
                <span className="block truncate font-semibold">{c.name}</span>
                <span className="text-xs text-neutral-500">{[c.division?.name, c.seasonLabel].filter(Boolean).join(" · ")}</span>
              </span>
              <span className="shrink-0 rounded-full bg-neutral-100 px-2 py-1 text-xs">{tr(STATUS_LABEL[c.status])}</span>
            </Link>
          </li>
        ))}
      </ul>
    </main>
  );
}
