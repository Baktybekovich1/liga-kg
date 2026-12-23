"use client";

import { useEffect, useState } from "react";
import { useTr } from "@/lib/admin-i18n";
import type { SocialTemplate } from "@/lib/types";
import { BottomSheet, Button, Choice, ErrorBox, Select } from "@/components/ui/controls";
import { PhotoInput } from "@/components/ui/PhotoInput";

type Kind = SocialTemplate["type"];

/**
 * Instagram image: pick a template (uploaded by the super admin), story or post, optional background photo.
 * Live preview is the template's HTML scaled into the sheet; the PNG is rendered server-side and downloaded/shared.
 */
export function SocialImageSheet({ kinds, targetId, onClose }: { kinds: Kind[]; targetId: number; onClose: () => void }) {
  const tr = useTr();
  const [templates, setTemplates] = useState<SocialTemplate[]>([]);
  const [templateId, setTemplateId] = useState<number | null>(null);
  const [format, setFormat] = useState<"story" | "post">("story");
  const [background, setBackground] = useState<string | null>(null);
  const [preview, setPreview] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    fetch("/api/social_templates?itemsPerPage=100", { headers: { Accept: "application/json" }, credentials: "same-origin" })
      .then((r) => r.json())
      .then((list: SocialTemplate[]) => {
        const usable = list.filter((t) => kinds.includes(t.type));
        setTemplates(usable);
        setTemplateId(usable[0]?.id ?? null);
      });
  }, [kinds]);

  useEffect(() => {
    if (!templateId) return;
    let cancelled = false;
    fetch("/api/social-images/preview", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      credentials: "same-origin",
      body: JSON.stringify({ templateId, targetId, format, background }),
    }).then(async (r) => {
      if (cancelled) return;
      if (r.ok) {
        setPreview(await r.text());
        setError(null);
      } else {
        setPreview(null);
        setError((await r.json().catch(() => ({}))).detail ?? tr("Ошибка превью"));
      }
    });
    return () => {
      cancelled = true;
    };
  }, [templateId, targetId, format, background, tr]);

  async function download() {
    setBusy(true);
    setError(null);
    const r = await fetch("/api/social-images", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      credentials: "same-origin",
      body: JSON.stringify({ templateId, targetId, format, background }),
    });
    setBusy(false);
    if (!r.ok) return setError((await r.json().catch(() => ({}))).detail ?? tr("Ошибка"));
    const blob = await r.blob();
    const file = new File([blob], `instagram-${format}.png`, { type: "image/png" });
    // On phones: straight to the share sheet (Instagram, WhatsApp...); otherwise a download
    if (navigator.canShare?.({ files: [file] })) {
      await navigator.share({ files: [file] }).catch(() => undefined);
    } else {
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = file.name;
      a.click();
      URL.revokeObjectURL(url);
    }
  }

  const [w, h] = format === "story" ? [1080, 1920] : [1080, 1080];
  const scale = 300 / w;

  return (
    <BottomSheet open onClose={onClose} title={tr("Картинка для Instagram")}>
      <div className="space-y-3">
        {templates.length === 0 ? (
          <p className="text-sm text-muted">{tr("Нет подходящих шаблонов. Их загружает суперадмин.")}</p>
        ) : (
          <Select value={templateId ?? ""} onChange={(e) => setTemplateId(Number(e.target.value))}>
            {templates.map((t) => (
              <option key={t.id} value={t.id}>
                {t.name}
              </option>
            ))}
          </Select>
        )}
        <Choice
          value={format}
          onChange={setFormat}
          options={[
            { value: "story", label: tr("Сторис") },
            { value: "post", label: tr("Пост") },
          ]}
        />
        <PhotoInput endpoint="/api/media/news" label={tr("Фон")} onUploaded={setBackground} />
        {preview && (
          <div className="mx-auto overflow-hidden rounded-xl shadow" style={{ width: w * scale, height: h * scale }}>
            <iframe
              title={tr("Превью")}
              sandbox=""
              srcDoc={preview}
              style={{ width: w, height: h, transform: `scale(${scale})`, transformOrigin: "0 0", border: 0 }}
            />
          </div>
        )}
        <ErrorBox message={error} />
        <Button className="w-full" disabled={!templateId || busy} onClick={download}>
          {busy ? tr("Готовим картинку…") : tr("Скачать / поделиться")}
        </Button>
      </div>
    </BottomSheet>
  );
}
