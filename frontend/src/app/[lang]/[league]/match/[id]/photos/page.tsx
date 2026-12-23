import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGet } from "@/lib/api-server";
import { loadMatch, matchTitle } from "@/lib/match";
import type { GalleryPhoto } from "@/lib/types";
import { GalleryGrid } from "@/components/public/Gallery";

export default async function MatchPhotosPage(props: PageProps<"/[lang]/[league]/match/[id]/photos">) {
  const { lang, league, id } = await props.params;
  const game = await loadMatch(id);
  if (!game) notFound();
  const photos = await apiGet<GalleryPhoto[]>(`/api/gallery_photos?game=${game.id}&itemsPerPage=500`);
  return (
    <main className="mx-auto max-w-6xl space-y-3 px-1 pb-safe pt-4">
      <Link href={`/${lang}/${league}/match/${game.id}`} className="px-2 text-sm text-muted">
        ← {matchTitle(game)}
      </Link>
      <GalleryGrid photos={photos} />
    </main>
  );
}
