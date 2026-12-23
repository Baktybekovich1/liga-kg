import Link from "next/link";
import { apiGet } from "@/lib/api-server";
import { getDict } from "@/lib/i18n";
import type { Competition, League, NewsPost } from "@/lib/types";
import { NewsFeed } from "@/components/public/NewsFeed";

const STATUS_ORDER = { active: 0, draft: 1, finished: 2, archived: 3 } as const;

// League home: current competitions first, past seasons below (season archive)
export default async function LeaguePage(props: PageProps<"/[lang]/[league]">) {
  const { lang, league: slug } = await props.params;
  const t = getDict(lang);
  const [league, competitions, news] = await Promise.all([
    apiGet<League>(`/api/leagues/${encodeURIComponent(slug)}`),
    apiGet<Competition[]>(`/api/competitions?league.slug=${encodeURIComponent(slug)}&itemsPerPage=100`),
    apiGet<NewsPost[]>(`/api/news_posts?league.slug=${encodeURIComponent(slug)}&itemsPerPage=10`),
  ]);
  const sorted = [...competitions].sort((a, b) => STATUS_ORDER[a.status] - STATUS_ORDER[b.status]);
  const description = (lang === "ky" ? league.descriptionKy : null) ?? league.description;

  return (
    <main className="space-y-4 px-4 pb-safe pt-4">
      {description && <p className="text-sm text-neutral-600">{description}</p>}
      <h2 className="text-lg font-bold">{t.competitions}</h2>
      {sorted.length === 0 ? (
        <p className="rounded-2xl bg-white p-6 text-center text-neutral-500">{t.noCompetitions}</p>
      ) : (
        <ul className="space-y-2">
          {sorted.map((c) => (
            <li key={c.id}>
              <Link
                href={`/${lang}/${slug}/${c.slug}`}
                className="flex items-center justify-between rounded-2xl bg-white px-4 py-4 shadow-sm active:bg-neutral-50"
              >
                <div className="min-w-0">
                  <div className="truncate font-semibold">{c.name}</div>
                  <div className="text-xs text-neutral-500">
                    {[c.division?.name, c.seasonLabel].filter(Boolean).join(" · ")}
                  </div>
                </div>
                {c.status === "active" && <span className="h-2.5 w-2.5 shrink-0 rounded-full bg-brand" />}
              </Link>
            </li>
          ))}
        </ul>
      )}
      <NewsFeed posts={news.filter((n) => !n.hidden)} t={t} lang={lang} league={slug} />
    </main>
  );
}
