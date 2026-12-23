import Link from "next/link";
import type { Dict } from "@/lib/i18n";
import type { NewsPost } from "@/lib/types";

export function NewsFeed({ posts, t, lang, league }: { posts: NewsPost[]; t: Dict; lang: string; league: string }) {
  if (posts.length === 0) return null;
  return (
    <section className="space-y-2">
      <h2 className="text-lg font-bold">{t.news}</h2>
      <ul className="space-y-2">
        {posts.map((p) => (
          <li key={p.id}>
            <Link href={`/${lang}/${league}/news/${p.id}`} className="flex gap-3 rounded-2xl bg-white p-3 shadow-sm">
              {/* eslint-disable-next-line @next/next/no-img-element */}
              {p.imageUrl && <img src={p.imageUrl} alt="" className="h-16 w-16 shrink-0 rounded-xl object-cover" loading="lazy" />}
              <span className="min-w-0">
                <span className="block text-xs text-neutral-500">
                  {t.newsKind[p.kind]} · {new Date(p.publishedAt).toLocaleDateString("ru-RU")}
                </span>
                <span className="line-clamp-2 font-semibold leading-tight">{(lang === "ky" ? p.titleKy : null) ?? p.title}</span>
              </span>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  );
}
