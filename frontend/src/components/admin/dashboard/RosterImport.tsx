"use client";

import { useState } from "react";
import { useTr } from "@/lib/admin-i18n";
import { api, errorText } from "@/lib/api-client";
import { BottomSheet, Button, ErrorBox, TextInput } from "@/components/ui/controls";

type Match = { playerId: number; name: string; birthDate: string | null; lastTeam: string | null; sure: boolean };
type Row = {
  row: number;
  team: string;
  lastName: string | null;
  firstName: string;
  middleName: string | null;
  number: number | string | null;
  birthDate: string | null;
  playerId: number | null;
  errors: string[];
  warnings: string[];
  matches: Match[];
};

/**
 * Excel → preview → fix on the phone → save. File comes from the phone's files or a messenger download.
 */
export function RosterImport({ competitionId, onDone }: { competitionId: number; onDone: () => void }) {
  const tr = useTr();
  const [rows, setRows] = useState<Row[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [editing, setEditing] = useState<number | null>(null);

  async function upload(file: File) {
    setBusy(true);
    setError(null);
    const form = new FormData();
    form.append("file", file);
    const res = await fetch(`/api/competitions/${competitionId}/roster-import/preview`, { method: "POST", body: form, credentials: "same-origin" });
    const json = await res.json().catch(() => ({}));
    setBusy(false);
    if (!res.ok) return setError(json.detail ?? tr("Ошибка загрузки"));
    // Confident matches (same name + birth date) are pre-selected; the admin can still choose "new"
    setRows((json.rows as Row[]).map((r) => ({ ...r, playerId: r.matches.find((m) => m.sure)?.playerId ?? null })));
  }

  function update(i: number, patch: Partial<Row>) {
    setRows((rs) => rs!.map((r, j) => (j === i ? { ...r, ...patch, errors: [] } : r)));
  }

  async function commit() {
    setBusy(true);
    setError(null);
    try {
      const res = await api<{ created: number; linked: number; teams: number }>(`/api/competitions/${competitionId}/roster-import/commit`, {
        method: "POST",
        body: { rows },
      });
      alert(`Готово: новых игроков ${res.created}, найдено в базе ${res.linked}, новых команд ${res.teams}`);
      setRows(null);
      onDone();
    } catch (e) {
      setError(errorText(e));
    } finally {
      setBusy(false);
    }
  }

  const withErrors = rows?.filter((r) => r.errors.length > 0).length ?? 0;
  const current = editing !== null && rows ? rows[editing] : null;

  return (
    <section className="space-y-3">
      <div className="grid grid-cols-2 gap-2">
        {/* File download from the API, not a page: plain anchor with download on purpose */}
        <a href="/api/roster-import/template" download className="flex min-h-12 items-center justify-center rounded-xl bg-white text-sm font-semibold ring-1 ring-neutral-300">
          {tr("Шаблон Excel")}
        </a>
        <label className="flex min-h-12 cursor-pointer items-center justify-center rounded-xl bg-neutral-900 text-sm font-semibold text-white">
          {busy ? tr("Читаем…") : tr("Загрузить Excel")}
          <input
            type="file"
            accept=".xlsx,.xls,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
            className="hidden"
            onChange={(e) => e.target.files?.[0] && upload(e.target.files[0])}
          />
        </label>
      </div>
      <ErrorBox message={error} />

      {rows && (
        <>
          <p className="text-sm text-neutral-600">
            Строк: {rows.length}
            {withErrors > 0 && <span className="text-red-600"> · с ошибками: {withErrors} (нажмите, чтобы исправить)</span>}
          </p>
          <ul className="space-y-2">
            {rows.map((r, i) => (
              <li key={r.row} className={`rounded-2xl bg-white p-3 shadow-sm ${r.errors.length ? "ring-2 ring-red-400" : ""}`}>
                <button type="button" className="w-full text-left" onClick={() => setEditing(i)}>
                  <span className="flex items-center justify-between gap-2">
                    <span className="truncate font-medium">
                      {[r.lastName, r.firstName, r.middleName].filter(Boolean).join(" ") || "—"}
                    </span>
                    <span className="shrink-0 font-bold tabular-nums">№ {r.number ?? "—"}</span>
                  </span>
                  <span className="block text-xs text-neutral-500">
                    {r.team} · строка {r.row}
                    {r.birthDate ? ` · ${r.birthDate}` : ""}
                  </span>
                  {r.errors.map((e) => (
                    <span key={e} className="block text-xs text-red-600">
                      {e}
                    </span>
                  ))}
                </button>
                {r.matches.length > 0 && (
                  <div className="mt-2 space-y-1">
                    <p className="text-xs font-semibold text-amber-700">{tr("Это тот же игрок?")}</p>
                    {r.matches.map((m) => (
                      <button
                        key={m.playerId}
                        type="button"
                        onClick={() => update(i, { playerId: m.playerId })}
                        className={`block min-h-11 w-full rounded-lg px-3 text-left text-sm ring-1 ${r.playerId === m.playerId ? "bg-green-50 ring-green-600" : "ring-neutral-300"}`}
                      >
                        {m.name}
                        <span className="text-xs text-neutral-500"> {[m.birthDate, m.lastTeam].filter(Boolean).join(" · ")}</span>
                      </button>
                    ))}
                    <button
                      type="button"
                      onClick={() => update(i, { playerId: null })}
                      className={`block min-h-11 w-full rounded-lg px-3 text-left text-sm ring-1 ${r.playerId === null ? "bg-neutral-100 ring-neutral-900" : "ring-neutral-300"}`}
                    >
                      {tr("Нет, это новый игрок")}
                    </button>
                  </div>
                )}
              </li>
            ))}
          </ul>
          <div className="sticky bottom-0 -mx-4 flex gap-2 bg-neutral-100/95 px-4 py-3 pb-safe">
            <Button variant="secondary" className="flex-1" onClick={() => setRows(null)}>
              {tr("Отмена")}
            </Button>
            <Button className="flex-[2]" disabled={busy || rows.length === 0} onClick={commit}>
              {tr("Сохранить составы")}
            </Button>
          </div>
        </>
      )}

      {current && editing !== null && (
        <BottomSheet open onClose={() => setEditing(null)} title={`${tr("Строка")} ${current.row}`}>
          <div className="space-y-3">
            <TextInput placeholder={tr("Команда")} value={current.team} onChange={(e) => update(editing, { team: e.target.value })} />
            <TextInput placeholder={tr("Фамилия")} value={current.lastName ?? ""} onChange={(e) => update(editing, { lastName: e.target.value })} />
            <TextInput placeholder={tr("Имя")} value={current.firstName} onChange={(e) => update(editing, { firstName: e.target.value })} />
            <TextInput placeholder={tr("Отчество")} value={current.middleName ?? ""} onChange={(e) => update(editing, { middleName: e.target.value })} />
            <TextInput
              placeholder={tr("Номер")}
              inputMode="numeric"
              value={String(current.number ?? "")}
              onChange={(e) => update(editing, { number: e.target.value.replace(/\D/g, "") ? Number(e.target.value.replace(/\D/g, "")) : null })}
            />
            <TextInput type="date" value={current.birthDate ?? ""} onChange={(e) => update(editing, { birthDate: e.target.value || null })} />
            <div className="flex gap-2">
              <Button variant="danger" className="flex-1" onClick={() => (setRows((rs) => rs!.filter((_, j) => j !== editing)), setEditing(null))}>
                {tr("Убрать строку")}
              </Button>
              <Button className="flex-1" onClick={() => setEditing(null)}>
                {tr("Готово")}
              </Button>
            </div>
          </div>
        </BottomSheet>
      )}
    </section>
  );
}
