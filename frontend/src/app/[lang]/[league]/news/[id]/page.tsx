import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGet, apiGetOrNull } from "@/lib/api-server";
import { getDict } from "@/lib/i18n";
import { loadMatch } from "@/lib/match";
import type { NewsPost } from "@/lib/types";
import { CardTitle } from "@/components/public/CardTitle";
import { GameRow } from "@/components/public/GameRow";
import { NewsFeed } from "@/components/public/NewsFeed";
import { BackLink } from "@/components/ui/BackLink";

async function load(id: string) {
  return apiGetOrNull<NewsPost>(`/api/news_posts/${encodeURIComponent(id)}`);
}

export async function generateMetadata(props: PageProps<"/[lang]/[league]/news/[id]">): Promise<Metadata> {
  const post = await load((await props.params).id);
  return post ? { title: post.title, openGraph: { title: post.title, images: post.imageUrl ? [post.imageUrl] : undefined } } : {};
}

export default async function NewsPage(props: PageProps<"/[lang]/[league]/news/[id]">) {
  const { lang, league, id } = await props.params;
  const t = getDict(lang);
  const post = await load(id);
  if (!post) notFound();
  const gameId = post.game?.split("/").pop();
  const [game, feed] = await Promise.all([
    gameId ? loadMatch(gameId) : null,
    apiGet<NewsPost[]>(`/api/news_posts?league.slug=${encodeURIComponent(league)}&itemsPerPage=10`),
  ]);
  const title = (lang === "ky" ? post.titleKy : null) ?? post.title;
  const body = (lang === "ky" ? post.bodyKy : null) ?? post.body;
  const others = feed.filter((n) => n.id !== post.id && !n.hidden).slice(0, 5);

  return (
    <main className={`mx-auto space-y-4 px-3 pb-safe pt-4 lg:px-4 lg:pt-6 ${others.length > 0 ? "max-w-6xl" : "max-w-3xl"}`}>
      <BackLink href={`/${lang}/${league}`}>{t.news}</BackLink>
      <div className={others.length > 0 ? "grid gap-4 lg:grid-cols-[minmax(0,1fr)_400px] lg:items-start" : ""}>
        <div className="min-w-0 space-y-4">
          <article className="card">
            {/* eslint-disable-next-line @next/next/no-img-element */}
            {post.imageUrl && <img src={post.imageUrl} alt="" className="aspect-video w-full object-cover" loading="lazy" />}
            <div className="space-y-3 p-4 sm:p-6">
              <p className="text-xs text-muted">
                {t.newsKind[post.kind]} · {new Date(post.publishedAt).toLocaleDateString("ru-RU")}
              </p>
              <h1 className="font-display text-2xl font-bold leading-tight">{title}</h1>
              {body && <p className="whitespace-pre-line leading-relaxed">{body}</p>}
            </div>
          </article>
          {game && (
            <section className="card">
              <CardTitle title={t.matchPage} />
              <Link href={`/${lang}/${league}/match/${game.id}`} className="block border-t border-hair active:bg-hair">
                <GameRow game={game} t={t} />
              </Link>
            </section>
          )}
        </div>
        <NewsFeed posts={others} t={t} lang={lang} league={league} title={t.otherNews} />
      </div>
    </main>
  );
}
