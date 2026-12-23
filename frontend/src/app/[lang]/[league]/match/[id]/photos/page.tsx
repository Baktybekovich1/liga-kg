import { notFound } from "next/navigation";
import { apiGet } from "@/lib/api-server";
import { getDict } from "@/lib/i18n";
import { loadMatch, matchTitle } from "@/lib/match";
import type { GalleryPhoto } from "@/lib/types";
import { GalleryGrid } from "@/components/public/Gallery";
import { BackLink } from "@/components/ui/BackLink";

export default async function MatchPhotosPage(props: PageProps<"/[lang]/[league]/match/[id]/photos">) {
  const { lang, league, id } = await props.params;
  const t = getDict(lang);
  const game = await loadMatch(id);
  if (!game) notFound();
  const photos = await apiGet<GalleryPhoto[]>(`/api/gallery_photos?game=${game.id}&itemsPerPage=500`);
  return (
    <main className="mx-auto w-full max-w-6xl space-y-4 px-3 pb-safe pt-4 lg:px-4 lg:pt-6">
      <BackLink href={`/${lang}/${league}/match/${game.id}`}>{matchTitle(game)}</BackLink>
      <h1 className="font-display text-xl font-bold">
        {t.photos} <span className="text-base font-medium text-muted">{photos.length}</span>
      </h1>
      <GalleryGrid photos={photos} t={t} />
    </main>
  );
}
