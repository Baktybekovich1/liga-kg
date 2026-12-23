import Link from "next/link";
import type { Dict } from "@/lib/i18n";
import type { NewsPost } from "@/lib/types";
import { CardTitle } from "./CardTitle";

export function NewsFeed({ posts, t, lang, league, title }: { posts: NewsPost[]; t: Dict; lang: string; league: string; title?: string }) {
  if (posts.length === 0) return null;
  return (
    <section className="card">
      <CardTitle title={title ?? t.news} />
      <ul>
        {posts.map((p) => (
          <li key={p.id} className="border-t border-hair">
            <Link href={`/${lang}/${league}/news/${p.id}`} className="flex items-center gap-3 px-4 py-3 active:bg-hair">
              {/* eslint-disable-next-line @next/next/no-img-element */}
              {p.imageUrl && <img src={p.imageUrl} alt="" className="h-16 w-16 shrink-0 rounded-xl object-cover" loading="lazy" />}
              <span className="min-w-0">
                <span className="block text-xs text-muted">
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
