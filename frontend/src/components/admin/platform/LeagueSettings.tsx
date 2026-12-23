"use client";

import { useTr } from "@/lib/admin-i18n";
import { useState } from "react";
import { api, errorText } from "@/lib/api-client";
import { textOn } from "@/lib/format";
import type { League, VenueRef } from "@/lib/types";
import { Logo } from "@/components/ui/Logo";
import { PhotoInput } from "@/components/ui/PhotoInput";
import { BottomSheet, Button, ErrorBox, Field, TextInput, Toggle } from "@/components/ui/controls";
import { useResource } from "@/components/admin/dashboard/useResource";

type Division = { id: number; name: string; slug: string; sortOrder: number };

/**
 * League branding (with live preview), divisions, venues directory, publishing.
 * Each league has its own logo and colors; there is no shared design.
 */
export function LeagueSettings({ initial }: { initial: League }) {
  const tr = useTr();
  const [league, setLeague] = useState(initial);
  const [form, setForm] = useState({
    name: initial.name,
    primaryColor: initial.primaryColor,
    logoUrl: initial.logoUrl ?? "",
    coverUrl: initial.coverUrl ?? "",
    description: initial.description ?? "",
    descriptionKy: initial.descriptionKy ?? "",
  });
  const [error, setError] = useState<string | null>(null);
  const [saved, setSaved] = useState(false);
  const divisions = useResource<Division[]>(`/api/divisions?league.slug=${league.slug}`);
  const venues = useResource<(VenueRef & { latitude: string | null; longitude: string | null })[]>(`/api/venues?league.slug=${league.slug}&itemsPerPage=200`);
  const [sheet, setSheet] = useState<"division" | "venue" | null>(null);
  const [newName, setNewName] = useState("");
  const [newAddress, setNewAddress] = useState("");

  async function save(patch: Record<string, unknown>) {
    setError(null);
    try {
      setLeague(await api<League>(`/api/leagues/${league.slug}`, { method: "PATCH", body: patch }));
      setSaved(true);
      setTimeout(() => setSaved(false), 1500);
    } catch (e) {
      setError(errorText(e));
    }
  }

  async function addItem() {
    setError(null);
    try {
      if (sheet === "division") {
        const slug =
          newName
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, "-")
            .replace(/^-|-$/g, "") || `d${Date.now() % 10000}`;
        await api("/api/divisions", {
          method: "POST",
          body: { league: `/api/leagues/${league.slug}`, name: newName, slug, sortOrder: divisions.data?.length ?? 0 },
        });
        divisions.reload();
      } else {
        await api("/api/venues", { method: "POST", body: { league: `/api/leagues/${league.slug}`, name: newName, address: newAddress || null } });
        venues.reload();
      }
      setSheet(null);
      setNewName("");
      setNewAddress("");
    } catch (e) {
      setError(errorText(e));
    }
  }

  const color = /^#[0-9a-fA-F]{6}$/.test(form.primaryColor) ? form.primaryColor : "#a01922";

  return (
    <main className="space-y-6">
      <h1 className="font-display text-xl font-bold">{tr("Настройки лиги")}</h1>

      <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,24rem)] lg:items-start">
        <div className="space-y-5">
          {/* Live preview of the public header */}
          <div className="card">
            <div className="flex items-center gap-3 border-b-4 border-accent px-4 py-3" style={{ background: color, color: textOn(color) }}>
              <Logo src={form.logoUrl || null} name={form.name} size={36} color="#f4c04a" />
              <span className="truncate font-display text-lg font-bold">{form.name}</span>
            </div>
            <div className="px-4 py-2 text-xs text-muted">{tr("Так шапка выглядит на сайте")}</div>
          </div>

          <section className="space-y-3">
            <Field label={tr("Название")}>
              <TextInput value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
            </Field>
            <Field label={tr("Основной цвет")}>
              <div className="flex gap-2">
                <input
                  type="color"
                  value={color}
                  onChange={(e) => setForm({ ...form, primaryColor: e.target.value })}
                  className="h-12 w-16 rounded-xl"
                  aria-label={tr("Цвет")}
                />
                <TextInput value={form.primaryColor} onChange={(e) => setForm({ ...form, primaryColor: e.target.value })} />
              </div>
            </Field>
            <PhotoInput
              endpoint={`/api/leagues/${league.slug}/logo`}
              label={tr("Логотип")}
              capture={false}
              onUploaded={(url) => setForm((f) => ({ ...f, logoUrl: url }))}
            />
            <PhotoInput
              endpoint={`/api/leagues/${league.slug}/cover`}
              label={tr("Обложка")}
              capture={false}
              onUploaded={(url) => setForm((f) => ({ ...f, coverUrl: url }))}
            />
            <Field label={tr("Логотип (ссылка)")}>
              <TextInput type="url" value={form.logoUrl} onChange={(e) => setForm({ ...form, logoUrl: e.target.value })} placeholder="https://" />
            </Field>
            <Field label={tr("Обложка (ссылка)")}>
              <TextInput type="url" value={form.coverUrl} onChange={(e) => setForm({ ...form, coverUrl: e.target.value })} placeholder="https://" />
            </Field>
            <Field label={tr("Описание")}>
              <textarea
                className="block min-h-24 w-full rounded-xl bg-white p-3 ring-1 ring-line"
                value={form.description}
                onChange={(e) => setForm({ ...form, description: e.target.value })}
              />
            </Field>
            <Field label={tr("Описание на кыргызском (необязательно)")} hint={tr("Если пусто — показываем русский текст")}>
              <textarea
                className="block min-h-24 w-full rounded-xl bg-white p-3 ring-1 ring-line"
                value={form.descriptionKy}
                onChange={(e) => setForm({ ...form, descriptionKy: e.target.value })}
              />
            </Field>
            <ErrorBox message={error} />
            <Button
              className="w-full"
              onClick={() =>
                save({
                  name: form.name,
                  primaryColor: color,
                  logoUrl: form.logoUrl || null,
                  coverUrl: form.coverUrl || null,
                  description: form.description || null,
                  descriptionKy: form.descriptionKy || null,
                })
              }
            >
              {saved ? tr("Сохранено ✓") : tr("Сохранить")}
            </Button>
            <Toggle
              label={tr("Лига опубликована")}
              hint={tr("Черновик видят только админы. После публикации лига появится в общем списке.")}
              checked={league.status === "published"}
              onChange={(on) => save({ status: on ? "published" : "draft" })}
            />
          </section>
        </div>

        <div className="space-y-6">
          <section className="space-y-2">
            <div className="flex items-center justify-between">
              <h2 className="font-display text-lg font-bold">{tr("Дивизионы")}</h2>
              <Button variant="secondary" className="min-h-10 text-sm" onClick={() => setSheet("division")}>
                {tr("+ Дивизион")}
              </Button>
            </div>
            <ul className="divide-y divide-hair card">
              {(divisions.data ?? []).map((d) => (
                <li key={d.id} className="flex min-h-12 items-center px-4">
                  {d.name}
                </li>
              ))}
              {divisions.data?.length === 0 && <li className="p-4 text-sm text-muted">{tr("Без дивизионов — все турниры в одной лиге")}</li>}
            </ul>
          </section>

          <section className="space-y-2">
            <div className="flex items-center justify-between">
              <h2 className="font-display text-lg font-bold">{tr("Площадки")}</h2>
              <Button variant="secondary" className="min-h-10 text-sm" onClick={() => setSheet("venue")}>
                {tr("+ Площадка")}
              </Button>
            </div>
            <ul className="divide-y divide-hair card">
              {(venues.data ?? []).map((v) => (
                <li key={v.id} className="flex min-h-14 items-center justify-between gap-2 px-4 py-2">
                  <span>
                    <span className="block font-medium">{v.name}</span>
                    {v.address && <span className="text-xs text-muted">{v.address}</span>}
                  </span>
                  <button
                    type="button"
                    className="min-h-11 px-2 text-sm text-red-600"
                    onClick={() => confirm(`${tr("Удалить")} «${v.name}»?`) && api(`/api/venues/${v.id}`, { method: "DELETE" }).then(venues.reload)}
                  >
                    {tr("Удалить")}
                  </button>
                </li>
              ))}
            </ul>
          </section>
        </div>
      </div>

      <BottomSheet open={sheet !== null} onClose={() => setSheet(null)} title={sheet === "division" ? tr("Новый дивизион") : tr("Новая площадка")}>
        <div className="space-y-3">
          <TextInput placeholder={sheet === "division" ? tr("Например, 30+") : tr("Название")} value={newName} onChange={(e) => setNewName(e.target.value)} />
          {sheet === "venue" && <TextInput placeholder={tr("Адрес")} value={newAddress} onChange={(e) => setNewAddress(e.target.value)} />}
          <ErrorBox message={error} />
          <Button className="w-full" disabled={!newName.trim()} onClick={addItem}>
            {tr("Добавить")}
          </Button>
        </div>
      </BottomSheet>
    </main>
  );
}
