"use client";

import { useState } from "react";
import { useTr } from "@/lib/admin-i18n";
import { api, errorText } from "@/lib/api-client";
import type { Competition, CompetitionTeam, TeamRef } from "@/lib/types";
import { BottomSheet, Button, ErrorBox, Field, TextInput } from "@/components/ui/controls";
import { Logo } from "@/components/ui/Logo";

// Participants of the competition. Teams are global: search an existing one first, create only if missing.
export function TeamsSection({
  competition,
  teams,
  onChange,
}: {
  competition: Competition;
  teams: CompetitionTeam[];
  onChange: () => void;
}) {
  const tr = useTr();
  const editable = competition.status === "draft";
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  const [found, setFound] = useState<TeamRef[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function search(q: string) {
    setQuery(q);
    if (q.trim().length < 2) return setFound([]);
    setFound(await api<TeamRef[]>(`/api/teams?name=${encodeURIComponent(q.trim())}&itemsPerPage=10`));
  }

  async function add(teamIri: string) {
    setBusy(true);
    setError(null);
    try {
      await api("/api/competition_teams", { method: "POST", body: { competition: `/api/competitions/${competition.id}`, team: teamIri } });
      setQuery("");
      setFound([]);
      onChange();
    } catch (e) {
      setError(errorText(e));
    } finally {
      setBusy(false);
    }
  }

  async function createAndAdd() {
    setBusy(true);
    setError(null);
    try {
      const team = await api<TeamRef>("/api/teams", { method: "POST", body: { name: query.trim() } });
      await add(`/api/teams/${team.id}`);
    } catch (e) {
      setError(errorText(e));
      setBusy(false);
    }
  }

  async function remove(ct: CompetitionTeam) {
    if (!confirm(`${tr("Удалить из турнира")}: «${ct.name}»?`)) return;
    await api(`/api/competition_teams/${ct.id}`, { method: "DELETE" });
    onChange();
  }

  const taken = new Set(teams.map((t) => t.team.id));

  return (
    <section className="space-y-2">
      <div className="flex items-center justify-between">
        <h2 className="text-lg font-bold">Команды · {teams.length}</h2>
        {editable && (
          <Button variant="secondary" className="min-h-10 text-sm" onClick={() => setOpen(true)}>
            {tr("+ Добавить")}
          </Button>
        )}
      </div>
      <ul className="divide-y divide-neutral-100 rounded-2xl bg-white shadow-sm">
        {teams.map((ct) => (
          <li key={ct.id} className="flex min-h-14 items-center gap-3 px-4">
            <Logo src={ct.team.logoUrl} name={ct.name} size={28} />
            <span className="flex-1 truncate font-medium">{ct.name}</span>
            <span className="h-4 w-4 rounded-full ring-1 ring-neutral-300" style={{ background: ct.team.kitColor }} title={tr("Цвет формы")} />
            {editable && (
              <button type="button" onClick={() => remove(ct)} className="h-11 px-2 text-sm text-red-600">
                {tr("Удалить")}
              </button>
            )}
          </li>
        ))}
        {teams.length === 0 && <li className="p-4 text-sm text-neutral-500">{tr("Пока никого")}</li>}
      </ul>
      {!editable && <p className="text-xs text-neutral-500">{tr("Турнир начался: составы заморожены.")}</p>}

      <BottomSheet open={open} onClose={() => setOpen(false)} title={tr("Добавить команду")}>
        <div className="space-y-3">
          <Field label={tr("Название")} hint={tr("Ищем среди всех команд платформы")}>
            <TextInput autoFocus value={query} onChange={(e) => search(e.target.value)} placeholder={tr("Например, Кемин")} />
          </Field>
          <ul className="space-y-2">
            {found.map((team) => (
              <li key={team.id}>
                <button
                  type="button"
                  disabled={busy || taken.has(team.id)}
                  onClick={() => add(`/api/teams/${team.id}`)}
                  className="flex min-h-14 w-full items-center gap-3 rounded-xl bg-white px-4 text-left ring-1 ring-neutral-300 disabled:opacity-50"
                >
                  <Logo src={team.logoUrl} name={team.name} size={28} />
                  <span className="flex-1">{team.name}</span>
                  {taken.has(team.id) ? tr("уже в турнире") : "+"}
                </button>
              </li>
            ))}
          </ul>
          {query.trim().length >= 2 && (
            <Button variant="secondary" disabled={busy} className="w-full" onClick={createAndAdd}>
              {tr("Создать")} «{query.trim()}»
            </Button>
          )}
          <ErrorBox message={error} />
        </div>
      </BottomSheet>
    </section>
  );
}
