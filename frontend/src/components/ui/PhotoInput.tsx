"use client";

import { useState } from "react";

/**
 * Photo from the phone: camera or gallery. Uploads as multipart to `endpoint`, returns the stored URL.
 */
export function PhotoInput({
  endpoint,
  label = "Фото",
  onUploaded,
  capture = true,
}: {
  endpoint: string;
  label?: string;
  onUploaded: (url: string) => void;
  capture?: boolean;
}) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function upload(file: File) {
    setBusy(true);
    setError(null);
    const form = new FormData();
    form.append("file", file);
    const res = await fetch(endpoint, { method: "POST", body: form, credentials: "same-origin" });
    const json = await res.json().catch(() => ({}));
    setBusy(false);
    if (!res.ok) return setError(json.detail ?? `Не удалось загрузить (ошибка ${res.status})`);
    onUploaded(json.url);
  }

  const input = (cap: boolean, text: string) => (
    <label className="flex min-h-12 flex-1 cursor-pointer items-center justify-center rounded-xl bg-card text-sm font-semibold ring-1 ring-line">
      {busy ? "Загрузка…" : text}
      <input
        type="file"
        accept="image/*"
        {...(cap ? { capture: "environment" as const } : {})}
        className="hidden"
        onChange={(e) => e.target.files?.[0] && upload(e.target.files[0])}
      />
    </label>
  );

  return (
    <div className="space-y-1">
      <div className="flex gap-2">
        {capture && input(true, `📷 ${label}: камера`)}
        {input(false, capture ? "Из галереи" : label)}
      </div>
      {error && <p className="text-sm text-red-600">{error}</p>}
    </div>
  );
}
