"use client";

import { useState } from "react";
import { api, errorText } from "@/lib/api-client";
import type { SocialTemplate } from "@/lib/types";
import { BottomSheet, Button, ErrorBox, Field, Select, TextInput } from "@/components/ui/controls";
import { useResource } from "@/components/admin/dashboard/useResource";

const TYPES: Record<SocialTemplate["type"], string> = {
  announcement: "Анонс матча",
  result: "Результат",
  playoff_stage: "Стадия плей-офф",
  champion: "Чемпион",
};

const HELP =
  "Twig-разметка. Переменные: league.name/logo/color, teams[].name/logo, score1, score2, penalties, round, competition, date, time, venue, scorers[], pairs[], champion.name/logo, background, format (story|post). Цвета: var(--brand), var(--fg).";

export function TemplatesManager() {
  const templates = useResource<SocialTemplate[]>("/api/social_templates?itemsPerPage=100");
  const [edit, setEdit] = useState<Partial<SocialTemplate> | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function save() {
    setError(null);
    const body = { name: edit!.name, type: edit!.type, markup: edit!.markup, css: edit!.css || null };
    try {
      if (edit!.id) await api(`/api/social_templates/${edit!.id}`, { method: "PATCH", body });
      else await api("/api/social_templates", { method: "POST", body });
      setEdit(null);
      templates.reload();
    } catch (e) {
      setError(errorText(e));
    }
  }

  return (
    <main className="space-y-3">
      <div className="flex items-center justify-between">
        <h1 className="text-xl font-bold">Шаблоны Instagram</h1>
        <Button className="min-h-10 text-sm" onClick={() => setEdit({ type: "result", name: "", markup: "<div class=\"canvas {{ format }}\">\n</div>" })}>
          + Шаблон
        </Button>
      </div>
      <ul className="divide-y divide-neutral-100 rounded-2xl bg-white shadow-sm">
        {(templates.data ?? []).map((t) => (
          <li key={t.id}>
            <button type="button" className="flex min-h-14 w-full flex-col justify-center px-4 text-left" onClick={() => setEdit(t)}>
              <span className="font-medium">{t.name}</span>
              <span className="text-xs text-neutral-500">{TYPES[t.type]}</span>
            </button>
          </li>
        ))}
      </ul>
      {edit && (
        <BottomSheet open onClose={() => setEdit(null)} title={edit.id ? "Шаблон" : "Новый шаблон"}>
          <div className="space-y-3">
            <Field label="Название">
              <TextInput value={edit.name ?? ""} onChange={(e) => setEdit({ ...edit, name: e.target.value })} />
            </Field>
            <Field label="Тип">
              <Select value={edit.type} onChange={(e) => setEdit({ ...edit, type: e.target.value as SocialTemplate["type"] })}>
                {Object.entries(TYPES).map(([k, v]) => (
                  <option key={k} value={k}>
                    {v}
                  </option>
                ))}
              </Select>
            </Field>
            <Field label="Разметка" hint={HELP}>
              <textarea className="block min-h-48 w-full rounded-xl bg-white p-3 font-mono text-xs ring-1 ring-neutral-300" value={edit.markup ?? ""} onChange={(e) => setEdit({ ...edit, markup: e.target.value })} />
            </Field>
            <Field label="CSS (необязательно)">
              <textarea className="block min-h-24 w-full rounded-xl bg-white p-3 font-mono text-xs ring-1 ring-neutral-300" value={edit.css ?? ""} onChange={(e) => setEdit({ ...edit, css: e.target.value })} />
            </Field>
            <ErrorBox message={error} />
            <Button className="w-full" onClick={save}>
              Сохранить
            </Button>
            {edit.id && (
              <Button variant="ghost" className="w-full text-red-600" onClick={() => confirm("Удалить шаблон?") && api(`/api/social_templates/${edit.id}`, { method: "DELETE" }).then(() => (setEdit(null), templates.reload()))}>
                Удалить
              </Button>
            )}
          </div>
        </BottomSheet>
      )}
    </main>
  );
}
