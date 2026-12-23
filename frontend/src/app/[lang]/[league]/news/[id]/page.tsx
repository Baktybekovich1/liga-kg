import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGetOrNull } from "@/lib/api-server";
import { getDict } from "@/lib/i18n";
import type { NewsPost } from "@/lib/types";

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
  const title = (lang === "ky" ? post.titleKy : null) ?? post.title;
  const body = (lang === "ky" ? post.bodyKy : null) ?? post.body;

  return (
    <main className="space-y-3 px-3 pb-safe pt-4">
      <Link href={`/${lang}/${league}`} className="text-sm text-neutral-500">
        ← {t.news}
      </Link>
      <article className="overflow-hidden rounded-2xl bg-white shadow-sm">
        {/* eslint-disable-next-line @next/next/no-img-element */}
        {post.imageUrl && <img src={post.imageUrl} alt="" className="aspect-video w-full object-cover" loading="lazy" />}
        <div className="space-y-2 p-4">
          <p className="text-xs text-neutral-500">{new Date(post.publishedAt).toLocaleDateString("ru-RU")}</p>
          <h1 className="text-xl font-bold leading-tight">{title}</h1>
          {body && <p className="whitespace-pre-line text-sm leading-relaxed">{body}</p>}
          {post.game && (
            <Link href={`/${lang}/${league}/match/${post.game.split("/").pop()}`} className="inline-block text-sm underline">
              {t.matchPage}
            </Link>
          )}
        </div>
      </article>
    </main>
  );
}
