/* eslint-disable @next/next/no-img-element */
"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import type { GalleryPhoto } from "@/lib/types";

type Labels = { close: string; previous: string; next: string };
type Props = { photos: GalleryPhoto[]; labels: Labels; limit?: number; className: string };

const control = "absolute flex h-12 w-12 items-center justify-center rounded-full bg-black/50 text-2xl text-white";

// Thumbnails open a full-screen viewer; without JavaScript they stay plain links to the photo
export function PhotoGrid({ photos, labels, limit, className }: Props) {
  const [open, setOpen] = useState<number | null>(null);
  const dialog = useRef<HTMLDialogElement>(null);
  const touchX = useRef(0);
  const move = useCallback((step: number) => setOpen((i) => (i === null ? null : (i + step + photos.length) % photos.length)), [photos.length]);
  const visible = open !== null;

  useEffect(() => {
    if (visible && !dialog.current?.open) dialog.current?.showModal();
  }, [visible]);

  const photo = open === null ? null : photos[open];
  return (
    <>
      <div className={className}>
        {photos.slice(0, limit).map((p, i) => (
          <a
            key={p.id}
            href={p.url}
            onClick={(e) => {
              if (e.metaKey || e.ctrlKey) return;
              e.preventDefault();
              setOpen(i);
            }}
          >
            <img src={p.url} alt={p.caption ?? ""} loading="lazy" className="aspect-square w-full object-cover" />
          </a>
        ))}
      </div>
      {photo && (
        <dialog
          ref={dialog}
          onClose={() => setOpen(null)}
          onKeyDown={(e) => {
            if (e.key === "ArrowLeft") move(-1);
            if (e.key === "ArrowRight") move(1);
          }}
          onTouchStart={(e) => (touchX.current = e.touches[0].clientX)}
          onTouchEnd={(e) => {
            const dx = e.changedTouches[0].clientX - touchX.current;
            if (Math.abs(dx) > 50) move(dx > 0 ? -1 : 1);
          }}
          className="fixed inset-0 m-0 h-dvh max-h-none w-screen max-w-none bg-black/95 text-white"
        >
          <div className="flex h-full flex-col items-center justify-center gap-3 p-2">
            <img src={photo.url} alt={photo.caption ?? ""} className="max-h-[85dvh] max-w-full object-contain" />
            <p className="text-center text-sm">{[photo.caption, `${open! + 1} / ${photos.length}`].filter(Boolean).join(" · ")}</p>
          </div>
          <button type="button" aria-label={labels.close} onClick={() => dialog.current?.close()} className={`${control} right-3 top-3`}>
            ✕
          </button>
          {photos.length > 1 && (
            <>
              <button type="button" aria-label={labels.previous} onClick={() => move(-1)} className={`${control} left-3 top-1/2 -translate-y-1/2`}>
                ‹
              </button>
              <button type="button" aria-label={labels.next} onClick={() => move(1)} className={`${control} right-3 top-1/2 -translate-y-1/2`}>
                ›
              </button>
            </>
          )}
        </dialog>
      )}
    </>
  );
}
