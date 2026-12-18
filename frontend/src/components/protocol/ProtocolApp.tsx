"use client";

import { useCallback, useEffect, useState } from "react";
import { textOn } from "@/lib/format";
import { Button, ErrorBox, TextInput } from "@/components/ui/controls";
import type { Protocol, ProtocolEvent, ProtocolPlayer, ProtocolTeam } from "./types";

type Flow =
  | { step: "idle" }
  | { step: "team"; type: ProtocolEvent["type"] }
  | { step: "player"; type: ProtocolEvent["type"]; side: 1 | 2 }
  | { step: "assist"; side: 1 | 2; scorerId: number | null };

const TYPE_LABEL: Record<string, string> = { goal: "Гол", yellow: "Жёлтая", red: "Красная", assist: "Ассист" };

function uuid(): string {
  return typeof crypto !== "undefined" && "randomUUID" in crypto
    ? crypto.randomUUID()
    : "10000000-1000-4000-8000-100000000000".replace(/[018]/g, (c) => (Number(c) ^ (Math.random() * 16) >> (Number(c) / 4)).toString(16));
}

/**
 * Match protocol for the phone: goal → team → number → assistant (optional), at most three taps.
 * Online only in v1: every event goes straight to the API; client UUIDs make retries safe.
 * Used by the referee (one-time link) and by admins (apiBase = /api/games/{id}/protocol).
 */
export function ProtocolApp({ apiBase, admin = false }: { apiBase: string; admin?: boolean }) {
  const [data, setData] = useState<Protocol | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [flow, setFlow] = useState<Flow>({ step: "idle" });
  const [screen, setScreen] = useState<"lineup" | "live" | "review">("live");
  const [busy, setBusy] = useState(false);
  const [reason, setReason] = useState("");

  const call = useCallback(
    async (path: string, method = "GET", body?: unknown) => {
      setBusy(true);
      setError(null);
      try {
        const headers: Record<string, string> = { Accept: "application/json" };
        if (body !== undefined) headers["Content-Type"] = "application/json";
        if (admin && reason) headers["X-Audit-Reason"] = encodeURIComponent(reason);
        const res = await fetch(apiBase + path, { method, headers, body: body === undefined ? undefined : JSON.stringify(body), credentials: "same-origin" });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(json.detail ?? `Ошибка ${res.status}`);
        setData(json as Protocol);
        return json as Protocol;
      } catch (e) {
        setError(e instanceof Error ? e.message : String(e));
        return null;
      } finally {
        setBusy(false);
      }
    },
    [apiBase, admin, reason],
  );

  // Initial load: state is only set asynchronously, after the response
  useEffect(() => {
    let cancelled = false;
    fetch(apiBase, { headers: { Accept: "application/json" }, credentials: "same-origin" })
      .then(async (res) => {
        const json = await res.json().catch(() => ({}));
        if (cancelled) return;
        if (!res.ok) return setError(json.detail ?? `Ошибка ${res.status}`);
        setData(json as Protocol);
        if (json.game.status === "scheduled" && !json.game.closed) setScreen("lineup");
      })
      .catch((e) => !cancelled && setError(String(e)));
    return () => {
      cancelled = true;
    };
  }, [apiBase]);

  if (!data) {
    return <main className="flex min-h-screen items-center justify-center p-6 text-center">{error ? <ErrorBox message={error} /> : "Загрузка…"}</main>;
  }

  const team = (side: 1 | 2) => data.teams.find((t) => t.side === side)!;
  const readOnly = data.game.closed && !admin;

  async function addEvent(type: ProtocolEvent["type"], side: 1 | 2, playerId: number | null, assistPlayerId: number | null = null) {
    setFlow({ step: "idle" });
    if (navigator.vibrate) navigator.vibrate(30);
    await call("/events", "POST", { id: uuid(), type, side, playerId, assistPlayerId });
  }

  function pickPlayer(side: 1 | 2, playerId: number | null) {
    if (flow.step !== "player") return;
    if (flow.type === "goal" && data!.rules.trackAssists && playerId) {
      setFlow({ step: "assist", side, scorerId: playerId });
    } else {
      addEvent(flow.type, side, data!.rules.trackGoals || flow.type !== "goal" ? playerId : null);
    }
  }

  // ---------- Lineup before kick-off ----------
  if (screen === "lineup") {
    return <Lineup data={data} busy={busy} error={error} onSave={async (side, ids) => call("/lineup", "PUT", { side, playerIds: ids })} onDone={async () => {
      if (!admin) await call("/start", "POST", {});
      setScreen("live");
    }} />;
  }

  // ---------- Review & close ----------
  if (screen === "review") {
    return (
      <main className="mx-auto max-w-lg space-y-4 p-4 pb-safe">
        <h1 className="text-xl font-bold">Проверка протокола</h1>
        <Scoreboard data={data} />
        <EventList data={data} onRemove={null} />
        {admin && data.game.closed && (
          <TextInput placeholder="Причина исправления (в журнал)" value={reason} onChange={(e) => setReason(e.target.value)} />
        )}
        <ErrorBox message={error} />
        <div className="flex gap-2">
          <Button variant="secondary" className="flex-1" onClick={() => setScreen("live")}>
            Назад
          </Button>
          <Button className="flex-[2]" disabled={busy || data.game.closed} onClick={async () => (await call("/close", "POST", {})) && setScreen("live")}>
            {data.game.closed ? "Матч закрыт" : "Закрыть матч"}
          </Button>
        </div>
      </main>
    );
  }

  // ---------- Live protocol ----------
  return (
    <main className="mx-auto flex min-h-screen max-w-lg flex-col gap-3 p-3 pb-safe">
      <p className="text-center text-xs text-neutral-500">
        {[data.game.competition, data.game.venue, data.game.time].filter(Boolean).join(" · ")}
        {data.referee ? ` · судья: ${data.referee}` : ""}
      </p>
      <Scoreboard data={data} />
      {readOnly && <p className="rounded-xl bg-neutral-200 p-3 text-center text-sm">Матч закрыт. Исправления вносит админ лиги.</p>}
      {admin && data.game.closed && (
        <TextInput placeholder="Причина исправления закрытого протокола" value={reason} onChange={(e) => setReason(e.target.value)} />
      )}
      <ErrorBox message={error} />

      {!readOnly && flow.step === "idle" && (
        <div className="grid grid-cols-3 gap-2">
          <BigButton label="⚽ Гол" onClick={() => setFlow({ step: "team", type: "goal" })} />
          {data.rules.trackCards && <BigButton label="🟨 ЖК" onClick={() => setFlow({ step: "team", type: "yellow" })} />}
          {data.rules.trackCards && <BigButton label="🟥 КК" onClick={() => setFlow({ step: "team", type: "red" })} />}
        </div>
      )}

      {flow.step === "team" && (
        <Picker title={`${TYPE_LABEL[flow.type]}: чья команда?`} onCancel={() => setFlow({ step: "idle" })}>
          <div className="grid grid-cols-2 gap-2">
            {data.teams.map((t) => (
              <TeamButton key={t.side} team={t} onClick={() => setFlow({ step: "player", type: flow.type, side: t.side })} />
            ))}
          </div>
        </Picker>
      )}

      {flow.step === "player" && (
        <Picker title={`${TYPE_LABEL[flow.type]} · ${team(flow.side).name}: номер`} onCancel={() => setFlow({ step: "idle" })}>
          <NumberGrid
            players={team(flow.side).players}
            onPick={(id) => pickPlayer(flow.side, id)}
            allowUnknown={flow.type === "goal"}
          />
        </Picker>
      )}

      {flow.step === "assist" && (
        <Picker title="Ассистент (необязательно)" onCancel={() => setFlow({ step: "idle" })}>
          <NumberGrid
            players={team(flow.side).players.filter((p) => p.id !== flow.scorerId)}
            onPick={(id) => addEvent("goal", flow.side, flow.scorerId, id)}
            allowUnknown
            unknownLabel="Без ассиста"
          />
        </Picker>
      )}

      <EventList data={data} onRemove={readOnly ? null : (id) => call(`/events/${id}`, "DELETE")} />

      {!readOnly && flow.step === "idle" && (
        <div className="mt-auto grid grid-cols-2 gap-2 pt-2">
          <Button variant="secondary" onClick={() => setScreen("lineup")}>
            Заявка
          </Button>
          <Button onClick={() => setScreen("review")}>Финальный свисток</Button>
        </div>
      )}
      {busy && <div className="fixed inset-x-0 top-0 h-1 animate-pulse bg-neutral-900" />}
    </main>
  );
}

function Scoreboard({ data }: { data: Protocol }) {
  return (
    <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-2 rounded-2xl bg-white p-3 shadow-sm">
      {data.teams.map((t, i) => (
        <div key={t.side} className={`flex items-center gap-2 ${i === 1 ? "order-3 flex-row-reverse text-right" : ""}`}>
          <span className="h-4 w-4 shrink-0 rounded-full ring-1 ring-neutral-300" style={{ background: t.color ?? "#fff" }} />
          <span className="truncate text-sm font-semibold">{t.name}</span>
        </div>
      ))}
      <div className="order-2 text-center">
        <div className="text-4xl font-black tabular-nums">
          {data.game.score1 ?? 0}:{data.game.score2 ?? 0}
        </div>
        <div className="text-[11px] uppercase text-neutral-500">{data.game.closed ? "закрыт" : data.game.status === "live" ? "идёт" : "до начала"}</div>
      </div>
    </div>
  );
}

function BigButton({ label, onClick }: { label: string; onClick: () => void }) {
  return (
    <button type="button" onClick={onClick} className="min-h-20 rounded-2xl bg-neutral-900 text-lg font-bold text-white active:scale-95">
      {label}
    </button>
  );
}

function TeamButton({ team, onClick }: { team: ProtocolTeam; onClick: () => void }) {
  const bg = team.color ?? "#e5e5e5";
  return (
    <button type="button" onClick={onClick} className="min-h-24 rounded-2xl p-3 text-lg font-bold shadow-sm ring-1 ring-black/10 active:scale-95" style={{ background: bg, color: textOn(bg) }}>
      {team.name}
    </button>
  );
}

function Picker({ title, children, onCancel }: { title: string; children: React.ReactNode; onCancel: () => void }) {
  return (
    <section className="space-y-3 rounded-2xl bg-white p-3 shadow-sm">
      <div className="flex items-center justify-between">
        <h2 className="font-bold">{title}</h2>
        <button type="button" onClick={onCancel} className="min-h-11 px-3 text-sm text-neutral-500">
          Отмена
        </button>
      </div>
      {children}
    </section>
  );
}

function NumberGrid({ players, onPick, allowUnknown, unknownLabel = "Не знаю кто" }: { players: ProtocolPlayer[]; onPick: (id: number | null) => void; allowUnknown?: boolean; unknownLabel?: string }) {
  // Declared players first; suspended ones are hidden entirely
  const available = players.filter((p) => !p.suspended);
  const declared = available.some((p) => p.inLineup) ? available.filter((p) => p.inLineup) : available;
  return (
    <div className="grid grid-cols-4 gap-2">
      {declared.map((p) => (
        <button key={p.id} type="button" onClick={() => onPick(p.id)} className="flex min-h-16 flex-col items-center justify-center rounded-xl bg-neutral-100 active:bg-neutral-300">
          <span className="text-xl font-bold tabular-nums">{p.number ?? "—"}</span>
          <span className="w-full truncate px-1 text-center text-[10px] text-neutral-500">{p.name}</span>
        </button>
      ))}
      {allowUnknown && (
        <button type="button" onClick={() => onPick(null)} className="col-span-4 min-h-12 rounded-xl ring-1 ring-neutral-300">
          {unknownLabel}
        </button>
      )}
    </div>
  );
}

function EventList({ data, onRemove }: { data: Protocol; onRemove: ((id: string) => void) | null }) {
  const visible = data.events.filter((e) => e.type !== "assist");
  const assistOf = (id: string) => data.events.find((e) => e.relatedTo === id);
  if (visible.length === 0) return <p className="py-4 text-center text-sm text-neutral-400">Событий пока нет</p>;
  return (
    <ul className="divide-y divide-neutral-100 rounded-2xl bg-white shadow-sm">
      {[...visible].reverse().map((e) => {
        const team = data.teams.find((t) => t.side === e.side);
        const assist = assistOf(e.id);
        return (
          <li key={e.id} className="flex min-h-14 items-center gap-3 px-3">
            <span className="text-lg">{e.type === "goal" ? "⚽" : e.type === "yellow" ? "🟨" : "🟥"}</span>
            <span className="min-w-0 flex-1">
              <span className="block truncate text-sm font-medium">{e.playerName ?? "Игрок не указан"}</span>
              <span className="block truncate text-xs text-neutral-500">
                {team?.name}
                {assist ? ` · пас: ${assist.playerName}` : ""}
                {e.source === "admin" ? " · админ" : ""}
              </span>
            </span>
            {onRemove && (
              <button type="button" onClick={() => confirm("Удалить событие?") && onRemove(e.id)} className="min-h-11 px-2 text-sm text-red-600">
                Отменить
              </button>
            )}
          </li>
        );
      })}
    </ul>
  );
}

function Lineup({
  data,
  busy,
  error,
  onSave,
  onDone,
}: {
  data: Protocol;
  busy: boolean;
  error: string | null;
  onSave: (side: 1 | 2, ids: number[]) => Promise<unknown>;
  onDone: () => Promise<void>;
}) {
  // Default: everyone who may play
  const [selected, setSelected] = useState<Record<number, Set<number>>>(() =>
    Object.fromEntries(
      data.teams.map((t) => [
        t.side,
        new Set(t.players.filter((p) => !p.suspended && (p.inLineup || !t.players.some((x) => x.inLineup))).map((p) => p.id)),
      ]),
    ),
  );

  async function save() {
    for (const t of data.teams) {
      await onSave(t.side, [...selected[t.side]]);
    }
    await onDone();
  }

  return (
    <main className="mx-auto max-w-lg space-y-4 p-3 pb-safe">
      <h1 className="text-xl font-bold">Заявка на матч</h1>
      {data.teams.map((t) => (
        <section key={t.side} className="space-y-2">
          <h2 className="font-semibold">{t.name}</h2>
          <ul className="divide-y divide-neutral-100 rounded-2xl bg-white shadow-sm">
            {t.players.map((p) => {
              const on = selected[t.side].has(p.id);
              return (
                <li key={p.id}>
                  <button
                    type="button"
                    disabled={p.suspended}
                    onClick={() =>
                      setSelected((s) => {
                        const next = new Set(s[t.side]);
                        if (on) next.delete(p.id);
                        else next.add(p.id);
                        return { ...s, [t.side]: next };
                      })
                    }
                    className="flex min-h-14 w-full items-center gap-3 px-3 text-left disabled:opacity-50"
                  >
                    <span className={`flex h-7 w-7 items-center justify-center rounded-md ${on ? "bg-green-600 text-white" : "ring-1 ring-neutral-300"}`}>{on ? "✓" : ""}</span>
                    <span className="w-8 text-center font-bold tabular-nums">{p.number ?? "—"}</span>
                    <span className="flex-1 truncate">{p.name}</span>
                    {p.suspended && <span className="text-xs font-semibold text-red-600">дисквалифицирован</span>}
                  </button>
                </li>
              );
            })}
          </ul>
        </section>
      ))}
      <ErrorBox message={error} />
      <Button className="w-full" disabled={busy} onClick={save}>
        Сохранить заявку и начать
      </Button>
    </main>
  );
}
