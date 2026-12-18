"use client";

import { useState } from "react";
import { useTr } from "@/lib/admin-i18n";
import Link from "next/link";
import { api, errorText } from "@/lib/api-client";
import { Button, ErrorBox, TextInput } from "@/components/ui/controls";

// One-time referee link: the admin sends it personally (WhatsApp/Telegram), there is no referee directory
export function RefereeLinkBox({ gameId, protocolHref }: { gameId: number; protocolHref: string }) {
  const tr = useTr();
  const [label, setLabel] = useState("");
  const [url, setUrl] = useState<string | null>(null);
  const [until, setUntil] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function create() {
    try {
      const res = await api<{ token: string; validUntil: string }>(`/api/games/${gameId}/referee-links`, { method: "POST", body: { label: label || null } });
      setUrl(`${window.location.origin}/ref/${res.token}`);
      setUntil(res.validUntil);
    } catch (e) {
      setError(errorText(e));
    }
  }

  async function share() {
    if (!url) return;
    if (navigator.share) {
      await navigator.share({ title: "Протокол матча", url }).catch(() => undefined);
    } else {
      await navigator.clipboard.writeText(url);
      alert(tr("Ссылка скопирована"));
    }
  }

  return (
    <div className="space-y-2 rounded-2xl bg-white p-3 ring-1 ring-neutral-200">
      {url ? (
        <>
          <p className="break-all text-sm">{url}</p>
          <p className="text-xs text-neutral-500">Действует до {until && new Date(until).toLocaleString("ru-RU")}</p>
          <Button className="w-full" onClick={share}>
            {tr("Отправить судье")}
          </Button>
        </>
      ) : (
        <div className="flex gap-2">
          <TextInput placeholder={tr("Имя судьи (для журнала)")} value={label} onChange={(e) => setLabel(e.target.value)} />
          <Button className="shrink-0" onClick={create}>
            {tr("Ссылка")}
          </Button>
        </div>
      )}
      <Link href={protocolHref} className="block min-h-11 rounded-xl bg-neutral-100 py-3 text-center text-sm font-semibold">
        {tr("Открыть протокол (админ)")}
      </Link>
      <ErrorBox message={error} />
    </div>
  );
}
