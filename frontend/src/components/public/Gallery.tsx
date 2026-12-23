/* eslint-disable @next/next/no-img-element */
import Link from "next/link";
import type { Dict } from "@/lib/i18n";
import type { GalleryPhoto } from "@/lib/types";

// Match page shows a few photos; the rest are behind "All photos"
export function GalleryPreview({ photos, t, allHref, limit = 4 }: { photos: GalleryPhoto[]; t: Dict; allHref: string; limit?: number }) {
  if (photos.length === 0) return null;
  return (
    <section className="space-y-2">
      <div className="grid grid-cols-2 gap-1 overflow-hidden rounded-2xl">
        {photos.slice(0, limit).map((p) => (
          <a key={p.id} href={p.url} target="_blank" rel="noopener">
            <img src={p.url} alt={p.caption ?? ""} loading="lazy" className="aspect-square w-full object-cover" />
          </a>
        ))}
      </div>
      {photos.length > limit && (
        <Link href={allHref} className="block min-h-12 rounded-xl bg-white py-3 text-center text-sm font-semibold shadow-sm">
          {t.allPhotos} ({photos.length})
        </Link>
      )}
    </section>
  );
}

export function GalleryGrid({ photos }: { photos: GalleryPhoto[] }) {
  return (
    <div className="grid grid-cols-2 gap-1 sm:grid-cols-3">
      {photos.map((p) => (
        <a key={p.id} href={p.url} target="_blank" rel="noopener">
          <img src={p.url} alt={p.caption ?? ""} loading="lazy" className="aspect-square w-full object-cover" />
        </a>
      ))}
    </div>
  );
}
