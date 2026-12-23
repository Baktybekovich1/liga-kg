"use client";

import { useState } from "react";
import { useTr } from "@/lib/admin-i18n";
import { api, errorText } from "@/lib/api-client";
import type { Competition, CompetitionTeam } from "@/lib/types";
import { BottomSheet, Button, ErrorBox, TextInput } from "@/components/ui/controls";
import { useResource } from "./useResource";
import { RosterImport } from "./RosterImport";
import { PhotoInput } from "@/components/ui/PhotoInput";
import { Logo } from "@/components/ui/Logo";

type Entry = { id: number; shirtNumber: number | null; competitionTeam: string; player: { id: number; displayName: string; publicPhotoUrl: string | null } };

// Many photos at once: file name = shirt number ("7.jpg"); unmatched files are listed for manual assignment
function BulkPhotos({ competitionId, teamId, onDone }: { competitionId: number; teamId: number; onDone: () => void }) {
  const tr = useTr();
  const [busy, setBusy] = useState(false);
  async function upload(files: FileList) {
    setBusy(true);
    const form = new FormData();
    form.append("competitionTeamId", String(teamId));
    Array.from(files).forEach((f) => form.append("files[]", f));
    const res = await fetch(`/api/competitions/${competitionId}/photos/bulk`, { method: "POST", body: form, credentials: "same-origin" });
    const json = await res.json().catch(() => ({}));
    setBusy(false);
    if (!res.ok) return alert(json.detail ?? tr("Ошибка"));
    alert(
      `Привязано: ${json.matched.length}` + (json.unmatched.length ? `\nНе найдены номера: ${json.unmatched.join(", ")} — загрузите их в карточке игрока` : ""),
    );
    onDone();
  }
  return (
    <label className="cursor-pointer rounded-lg bg-hair px-3 py-2 text-xs font-medium">
      {busy ? "Загрузка…" : "Фото пачкой"}
      <input type="file" accept="image/*" multiple className="hidden" onChange={(e) => e.target.files?.length && upload(e.target.files)} />
    </label>
  );
}

// Squads by team. After the start rosters are frozen: only typo fixes (number), with a reason for the journal.
export function RostersSection({ competition, teams, onTeamsChanged }: { competition: Competition; teams: CompetitionTeam[]; onTeamsChanged: () => void }) {
  const tr = useTr();
  const entries = useResource<Entry[]>(`/api/roster_entries?competition=${competition.id}&itemsPerPage=1000`);
  const [edit, setEdit] = useState<Entry | null>(null);
  const [number, setNumber] = useState("");
  const [reason, setReason] = useState("");
  const [error, setError] = useState<string | null>(null);
  const draft = competition.status === "draft";

  async function save() {
    try {
      await api(`/api/roster_entries/${edit!.id}`, { method: "PATCH", body: { shirtNumber: number ? Number(number) : null }, reason: reason || undefined });
      setEdit(null);
      entries.reload();
    } catch (e) {
      setError(errorText(e));
    }
  }

  return (
    <div className="space-y-4">
      {draft ? (
        <RosterImport
          competitionId={competition.id}
          onDone={() => {
            entries.reload();
            onTeamsChanged();
          }}
        />
      ) : (
        <p className="rounded-xl bg-hair p-3 text-sm">{tr("Турнир идёт: составы заморожены. Можно только исправить опечатку в номере.")}</p>
      )}
      <div className="grid gap-4 lg:grid-cols-2 lg:items-start">
        {teams.map((t) => {
          const list = (entries.data ?? []).filter((e) => e.competitionTeam === `/api/competition_teams/${t.id}`);
          return (
            <section key={t.id} className="card">
              <h3 className="font-display flex items-center justify-between border-b border-hair px-4 py-2 font-semibold">
                <span>
                  {t.name} <span className="font-normal text-muted">· {list.length}</span>
                </span>
                <BulkPhotos competitionId={competition.id} teamId={t.id} onDone={entries.reload} />
              </h3>
              <ul className="divide-y divide-hair">
                {list.map((e) => (
                  <li key={e.id}>
                    <button
                      type="button"
                      className="flex min-h-12 w-full items-center gap-3 px-4 text-left"
                      onClick={() => {
                        setEdit(e);
                        setNumber(String(e.shirtNumber ?? ""));
                        setReason("");
                        setError(null);
                      }}
                    >
                      <span className="w-8 text-center font-bold tabular-nums">{e.shirtNumber ?? "—"}</span>
                      <Logo src={e.player.publicPhotoUrl} name={e.player.displayName} size={28} />
                      <span className="flex-1 truncate">{e.player.displayName}</span>
                    </button>
                  </li>
                ))}
                {list.length === 0 && <li className="px-4 py-3 text-sm text-muted">{tr("Состав пуст")}</li>}
              </ul>
            </section>
          );
        })}
      </div>
      {edit && (
        <BottomSheet open onClose={() => setEdit(null)} title={edit.player.displayName}>
          <div className="space-y-3">
            <TextInput inputMode="numeric" placeholder={tr("Номер")} value={number} onChange={(e) => setNumber(e.target.value.replace(/\D/g, ""))} />
            {!draft && <TextInput placeholder={tr("Причина (в журнал)")} value={reason} onChange={(e) => setReason(e.target.value)} />}
            <ErrorBox message={error} />
            <Button className="w-full" disabled={!draft && !reason.trim()} onClick={save}>
              {tr("Сохранить")}
            </Button>
            <PhotoInput endpoint={`/api/players/${edit.player.id}/photo`} onUploaded={() => (setEdit(null), entries.reload())} />
          </div>
        </BottomSheet>
      )}
    </div>
  );
}
