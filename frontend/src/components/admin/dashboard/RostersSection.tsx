"use client";

import { useState } from "react";
import { api, errorText } from "@/lib/api-client";
import type { Competition, CompetitionTeam } from "@/lib/types";
import { BottomSheet, Button, ErrorBox, TextInput } from "@/components/ui/controls";
import { useResource } from "./useResource";
import { RosterImport } from "./RosterImport";

type Entry = { id: number; shirtNumber: number | null; competitionTeam: string; player: { id: number; displayName: string } };

// Squads by team. After the start rosters are frozen: only typo fixes (number), with a reason for the journal.
export function RostersSection({ competition, teams, onTeamsChanged }: { competition: Competition; teams: CompetitionTeam[]; onTeamsChanged: () => void }) {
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
        <p className="rounded-xl bg-neutral-200 p-3 text-sm">Турнир идёт: составы заморожены. Можно только исправить опечатку в номере.</p>
      )}
      {teams.map((t) => {
        const list = (entries.data ?? []).filter((e) => e.competitionTeam === `/api/competition_teams/${t.id}`);
        return (
          <section key={t.id} className="overflow-hidden rounded-2xl bg-white shadow-sm">
            <h3 className="border-b border-neutral-100 px-4 py-2 font-semibold">
              {t.name} <span className="font-normal text-neutral-500">· {list.length}</span>
            </h3>
            <ul className="divide-y divide-neutral-100">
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
                    <span className="flex-1 truncate">{e.player.displayName}</span>
                  </button>
                </li>
              ))}
              {list.length === 0 && <li className="px-4 py-3 text-sm text-neutral-500">Состав пуст</li>}
            </ul>
          </section>
        );
      })}
      {edit && (
        <BottomSheet open onClose={() => setEdit(null)} title={edit.player.displayName}>
          <div className="space-y-3">
            <TextInput inputMode="numeric" placeholder="Номер" value={number} onChange={(e) => setNumber(e.target.value.replace(/\D/g, ""))} />
            {!draft && <TextInput placeholder="Причина (в журнал)" value={reason} onChange={(e) => setReason(e.target.value)} />}
            <ErrorBox message={error} />
            <Button className="w-full" disabled={!draft && !reason.trim()} onClick={save}>
              Сохранить
            </Button>
          </div>
        </BottomSheet>
      )}
    </div>
  );
}
