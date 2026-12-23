import type { Dict } from "@/lib/i18n";
import type { GalleryPhoto } from "@/lib/types";
import { CardTitle } from "./CardTitle";
import { PhotoGrid } from "./PhotoGrid";

const labels = (t: Dict) => ({ close: t.close, previous: t.previous, next: t.next });

// Match page shows a few photos; the rest are behind "All photos"
export function GalleryPreview({ photos, t, allHref, limit = 4 }: { photos: GalleryPhoto[]; t: Dict; allHref: string; limit?: number }) {
  if (photos.length === 0) return null;
  const more = photos.length > limit;
  return (
    <section className="card">
      <CardTitle title={t.photos} href={more ? allHref : undefined} link={more ? `${t.allPhotos} (${photos.length})` : undefined} />
      <PhotoGrid photos={photos} labels={labels(t)} limit={limit} className="grid grid-cols-2 gap-0.5 sm:grid-cols-4" />
    </section>
  );
}

export function GalleryGrid({ photos, t }: { photos: GalleryPhoto[]; t: Dict }) {
  return <PhotoGrid photos={photos} labels={labels(t)} className="card grid grid-cols-2 gap-0.5 sm:grid-cols-3 lg:grid-cols-5" />;
}
