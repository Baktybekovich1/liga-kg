"use client";

import { useState } from "react";
import { useTr } from "@/lib/admin-i18n";
import { useRouter } from "next/navigation";
import { api, errorText } from "@/lib/api-client";
import { slugify } from "@/lib/slug";
import { Button, ErrorBox, Field, TextInput } from "@/components/ui/controls";

export function NewLeagueForm({ lang }: { lang: string }) {
  const tr = useTr();
  const router = useRouter();
  const [name, setName] = useState("");
  const [slug, setSlug] = useState("");
  const [touched, setTouched] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function create() {
    try {
      await api("/api/leagues", { method: "POST", body: { name: name.trim(), slug } });
      router.push(`/${lang}/admin/${slug}/settings`);
    } catch (e) {
      setError(errorText(e));
    }
  }

  return (
    <main className="mx-auto max-w-xl space-y-4">
      <h1 className="font-display text-xl font-bold">{tr("Новая лига")}</h1>
      <p className="text-sm text-muted">{tr("Лига создаётся черновиком: её видят только админы, пока вы её не опубликуете.")}</p>
      <Field label={tr("Название")}>
        <TextInput value={name} onChange={(e) => (setName(e.target.value), !touched && setSlug(slugify(e.target.value)))} placeholder={tr("Кемин-лига")} />
      </Field>
      <Field label={tr("Адрес")} hint={`/${lang}/${slug || "…"}`}>
        <TextInput value={slug} onChange={(e) => (setSlug(slugify(e.target.value)), setTouched(true))} />
      </Field>
      <ErrorBox message={error} />
      <Button className="w-full" disabled={!name.trim() || slug.length < 2} onClick={create}>
        {tr("Создать")}
      </Button>
    </main>
  );
}
