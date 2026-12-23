"use client";

import { useState } from "react";
import { useTr } from "@/lib/admin-i18n";
import { api, errorText } from "@/lib/api-client";
import type { League, NewsPost } from "@/lib/types";
import { BottomSheet, Button, ErrorBox, Field, TextInput, Toggle } from "@/components/ui/controls";
import { PhotoInput } from "@/components/ui/PhotoInput";
import { useResource } from "@/components/admin/dashboard/useResource";

const KIND = { manual: "Новость", result: "Авто: результат", champion: "Авто: чемпион" } as const;

// Manual news (photo + text) and auto cards from results, which the admin may edit or hide
export function NewsManager({ league }: { league: League }) {
  const tr = useTr();
  const posts = useResource<NewsPost[]>(`/api/news_posts?league.slug=${league.slug}&itemsPerPage=50`);
  const [edit, setEdit] = useState<Partial<NewsPost> | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function save() {
    if (!edit) return;
    setError(null);
    const body = {
      title: edit.title,
      titleKy: edit.titleKy || null,
      body: edit.body || null,
      bodyKy: edit.bodyKy || null,
      imageUrl: edit.imageUrl || null,
      hidden: edit.hidden ?? false,
    };
    try {
      if (edit.id) await api(`/api/news_posts/${edit.id}`, { method: "PATCH", body });
      else await api("/api/news_posts", { method: "POST", body: { ...body, league: `/api/leagues/${league.slug}` } });
      setEdit(null);
      posts.reload();
    } catch (e) {
      setError(errorText(e));
    }
  }

  return (
    <main className="space-y-3">
      <div className="flex items-center justify-between">
        <h1 className="font-display text-xl font-bold">{tr("Новости")}</h1>
        <Button className="min-h-10 text-sm" onClick={() => setEdit({ title: "" })}>
          {tr("+ Новость")}
        </Button>
      </div>
      <ul className="grid gap-3 sm:grid-cols-2">
        {(posts.data ?? []).map((p) => (
          <li key={p.id}>
            <button
              type="button"
              onClick={() => setEdit(p)}
              className={`flex h-full w-full items-center gap-3 card p-3 text-left ${p.hidden ? "opacity-50" : ""}`}
            >
              {/* eslint-disable-next-line @next/next/no-img-element */}
              {p.imageUrl && <img src={p.imageUrl} alt="" className="h-14 w-14 shrink-0 rounded-lg object-cover" loading="lazy" />}
              <span className="min-w-0">
                <span className="block text-xs text-muted">
                  {tr(KIND[p.kind])} · {new Date(p.publishedAt).toLocaleDateString("ru-RU")}
                  {p.hidden ? ` · ${tr("скрыта")}` : ""}
                </span>
                <span className="font-semibold">{p.title}</span>
              </span>
            </button>
          </li>
        ))}
      </ul>
      {posts.data?.length === 0 && <p className="card p-6 text-center text-sm text-muted">{tr("Новостей пока нет")}</p>}
      {edit && (
        <BottomSheet open onClose={() => setEdit(null)} title={edit.id ? tr("Редактировать") : tr("Новая новость")}>
          <div className="space-y-3">
            <Field label={tr("Заголовок")}>
              <TextInput value={edit.title ?? ""} onChange={(e) => setEdit({ ...edit, title: e.target.value })} />
            </Field>
            <Field label={tr("Текст")}>
              <textarea
                className="block min-h-32 w-full rounded-xl bg-white p-3 ring-1 ring-line"
                value={edit.body ?? ""}
                onChange={(e) => setEdit({ ...edit, body: e.target.value })}
              />
            </Field>
            <Field label={tr("Заголовок на кыргызском (необязательно)")}>
              <TextInput value={edit.titleKy ?? ""} onChange={(e) => setEdit({ ...edit, titleKy: e.target.value })} />
            </Field>
            <Field label={tr("Текст на кыргызском (необязательно)")}>
              <textarea
                className="block min-h-24 w-full rounded-xl bg-white p-3 ring-1 ring-line"
                value={edit.bodyKy ?? ""}
                onChange={(e) => setEdit({ ...edit, bodyKy: e.target.value })}
              />
            </Field>
            {/* eslint-disable-next-line @next/next/no-img-element */}
            {edit.imageUrl && <img src={edit.imageUrl} alt="" className="aspect-video w-full rounded-xl object-cover" />}
            <PhotoUpload onUploaded={(url) => setEdit({ ...edit, imageUrl: url })} />
            {edit.id && <Toggle label={tr("Скрыть с сайта")} checked={edit.hidden ?? false} onChange={(hidden) => setEdit({ ...edit, hidden })} />}
            <ErrorBox message={error} />
            <Button className="w-full" disabled={!edit.title?.trim()} onClick={save}>
              {tr("Сохранить")}
            </Button>
            {edit.id && (
              <Button
                variant="ghost"
                className="w-full text-red-600"
                onClick={() =>
                  confirm(tr("Удалить новость?")) && api(`/api/news_posts/${edit.id}`, { method: "DELETE" }).then(() => (setEdit(null), posts.reload()))
                }
              >
                {tr("Удалить")}
              </Button>
            )}
          </div>
        </BottomSheet>
      )}
    </main>
  );
}

// News images go through the league cover endpoint pipeline (resize + WebP) without touching the league
function PhotoUpload({ onUploaded }: { onUploaded: (url: string) => void }) {
  const tr = useTr();
  return <PhotoInput endpoint="/api/media/news" label={tr("Фото")} onUploaded={onUploaded} />;
}
