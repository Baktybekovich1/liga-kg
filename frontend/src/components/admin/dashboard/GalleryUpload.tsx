"use client";

import { useState } from "react";
import { useTr } from "@/lib/admin-i18n";

// Many photos of a game or a round at once (from the phone gallery)
export function GalleryUpload({ endpoint }: { endpoint: string }) {
  const tr = useTr();
  const [state, setState] = useState<string | null>(null);

  async function upload(files: FileList) {
    setState("Загрузка…");
    const form = new FormData();
    Array.from(files).forEach((f) => form.append("files[]", f));
    const res = await fetch(endpoint, { method: "POST", body: form, credentials: "same-origin" });
    const json = await res.json().catch(() => ({}));
    setState(res.ok ? `Добавлено фото: ${json.added}` : json.detail ?? `Ошибка ${res.status}`);
  }

  return (
    <label className="flex min-h-12 cursor-pointer items-center justify-center rounded-xl bg-white px-2 text-center text-sm font-semibold ring-1 ring-neutral-300">
      {state ?? tr("Фото матча")}
      <input type="file" accept="image/*" multiple className="hidden" onChange={(e) => e.target.files?.length && upload(e.target.files)} />
    </label>
  );
}
