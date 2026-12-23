"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { useTr } from "@/lib/admin-i18n";
import { offlineQueue } from "@/lib/offline-queue";
import { textOn } from "@/lib/format";
import { Logo } from "@/components/ui/Logo";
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
    : "10000000-1000-4000-8000-100000000000".replace(/[018]/g, (c) => (Number(c) ^ ((Math.random() * 16) >> (Number(c) / 4))).toString(16));
}

/**
 * Match protocol for the phone: goal → team → number → assistant (optional), at most three taps.
 * Online only in v1: every event goes straight to the API; client UUIDs make retries safe.
 * Used by the referee (one-time link) and by admins (apiBase = /api/games/{id}/protocol).
 */
export function ProtocolApp({ apiBase, admin = false }: { apiBase: string; admin?: boolean }) {
  const tr = useTr();
  const [data, setData] = useState<Protocol | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [flow, setFlow] = useState<Flow>({ step: "idle" });
  const [screen, setScreen] = useState<"lineup" | "live" | "review">("live");
  const [busy, setBusy] = useState(false);
  // Re-render after the referee switches the language (stored in localStorage)
  const [, setLangTick] = useState(0);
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

  // ---- Offline queue (referee only). Admins work online through the direct endpoints. ----
  const scope = apiBase;
  const [pending, setPending] = useState<Record<string, unknown>[]>([]);
  const [online, setOnline] = useState(true);
  const flushing = useRef(false);

  const flush = useCallback(async () => {
    if (admin || flushing.current) return;
    flushing.current = true;
    try {
      const queued = await offlineQueue.all(scope);
      if (queued.length === 0) return;
      const res = await fetch(apiBase + "/sync", {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({ ops: queued.map((q) => q.op) }),
        credentials: "same-origin",
      });
      const json = await res.json().catch(() => ({}));
      if (!res.ok) {
        // Rejected by the server (e.g. closed protocol): drop the batch so it doesn't loop forever
        setError(json.detail ?? `Ошибка ${res.status}`);
      } else {
        setData(json as Protocol);
        await offlineQueue.saveSnapshot(scope, json);
      }
      await offlineQueue.remove(queued.map((q) => q.key!));
      setPending((await offlineQueue.all(scope)).map((q) => q.op));
      setOnline(true);
    } catch {
      setOnline(false);
    } finally {
      flushing.current = false;
    }
  }, [admin, apiBase, scope]);

  /** One protocol operation: queued + sent in the background for the referee, direct call for admins. */
  const send = useCallback(
    async (op: Record<string, unknown>) => {
      if (admin) {
        const map: Record<string, [string, string, unknown?]> = {
          lineup: ["/lineup", "PUT", { side: op.side, playerIds: op.playerIds }],
          add: ["/events", "POST", op.event],
          remove: [`/events/${op.id}`, "DELETE"],
          close: ["/close", "POST", {}],
        };
        const target = map[op.op as string];
        return target ? call(target[0], target[1], target[2]) : null;
      }
      await offlineQueue.add(scope, op);
      setPending((p) => [...p, op]);
      void flush();
      return null;
    },
    [admin, call, flush, scope],
  );

  // Initial load: cached snapshot + queued ops first (works offline), then the network
  useEffect(() => {
    let cancelled = false;
    (async () => {
      if (!admin) {
        const [cached, queued] = await Promise.all([
          offlineQueue.loadSnapshot<Protocol>(scope).catch(() => undefined),
          offlineQueue.all(scope).catch(() => []),
        ]);
        if (cancelled) return;
        if (cached) setData(cached);
        setPending(queued.map((q) => q.op));
        if ("serviceWorker" in navigator) navigator.serviceWorker.register("/sw.js").catch(() => undefined);
      }
      try {
        const res = await fetch(apiBase, { headers: { Accept: "application/json" }, credentials: "same-origin" });
        const json = await res.json().catch(() => ({}));
        if (cancelled) return;
        if (!res.ok) return setError(json.detail ?? `Ошибка ${res.status}`);
        setData(json as Protocol);
        if (!admin) await offlineQueue.saveSnapshot(scope, json);
        if (json.game.status === "scheduled" && !json.game.closed) setScreen("lineup");
        void flush();
      } catch {
        if (!cancelled) setOnline(false);
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [admin, apiBase, flush, scope]);

  // Retry when the network comes back and every 15 s while something is pending
  useEffect(() => {
    if (admin) return;
    const onOnline = () => void flush();
    window.addEventListener("online", onOnline);
    const timer = setInterval(() => void flush(), 15000);
    return () => {
      window.removeEventListener("online", onOnline);
      clearInterval(timer);
    };
  }, [admin, flush]);

  if (!data) {
    return <main className="flex min-h-screen items-center justify-center p-6 text-center">{error ? <ErrorBox message={error} /> : tr("Загрузка…")}</main>;
  }

  const view = applyPending(data, pending);
  const team = (side: 1 | 2) => view.teams.find((t) => t.side === side)!;
  const readOnly = view.game.closed && !admin;

  async function addEvent(type: ProtocolEvent["type"], side: 1 | 2, playerId: number | null, assistPlayerId: number | null = null) {
    setFlow({ step: "idle" });
    if (navigator.vibrate) navigator.vibrate(30);
    await send({ op: "add", event: { id: uuid(), type, side, playerId, assistPlayerId } });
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
    return (
      <Lineup
        data={data}
        busy={busy}
        error={error}
        onSave={async (side, ids) => send({ op: "lineup", side, playerIds: ids })}
        onDone={async () => {
          if (!admin) await send({ op: "start" });
          setScreen("live");
        }}
      />
    );
  }

  // ---------- Review & close ----------
  if (screen === "review") {
    return (
      <main className="mx-auto max-w-lg space-y-4 p-4 pb-safe">
        <h1 className="font-display text-xl font-bold">{tr("Проверка протокола")}</h1>
        <Scoreboard data={view} />
        <EventList data={view} onRemove={null} />
        {admin && data.game.closed && (
          <TextInput placeholder={tr("Причина исправления (в журнал)")} value={reason} onChange={(e) => setReason(e.target.value)} />
        )}
        <ErrorBox message={error} />
        <div className="flex gap-2">
          <Button variant="secondary" className="flex-1" onClick={() => setScreen("live")}>
            {tr("Назад")}
          </Button>
          <Button
            className="flex-[2]"
            disabled={busy || data.game.closed}
            onClick={async () => {
              await send({ op: "close" });
              setScreen("live");
            }}
          >
            {tr(data.game.closed ? "Матч закрыт" : "Закрыть матч")}
          </Button>
        </div>
      </main>
    );
  }

  // ---------- Live protocol ----------
  return (
    <main className="mx-auto flex min-h-screen max-w-lg flex-col gap-3 p-3 pb-safe">
      {!admin && (
        <button
          type="button"
          className="self-end rounded-lg bg-hair px-2 py-1 text-xs font-semibold uppercase"
          onClick={() => {
            localStorage.setItem("lang", localStorage.getItem("lang") === "ky" ? "ru" : "ky");
            setLangTick((n) => n + 1);
          }}
        >
          {typeof window !== "undefined" && localStorage.getItem("lang") === "ky" ? "ru" : "ky"}
        </button>
      )}
      <Scoreboard data={view} />
      {!admin && (!online || pending.length > 0) && (
        <p className={`rounded-xl p-2 text-center text-xs ${online ? "border border-accent bg-amber-50 text-[#7a4b00]" : "bg-red-50 text-red-700"}`}>
          {tr(online ? "Отправляем…" : "Нет сети — события сохранены в телефоне")} · {tr("не отправлено")}: {pending.length}
        </p>
      )}
      {readOnly && <p className="rounded-xl bg-hair p-3 text-center text-sm">{tr("Матч закрыт. Исправления вносит админ лиги.")}</p>}
      {admin && data.game.closed && (
        <TextInput placeholder={tr("Причина исправления закрытого протокола")} value={reason} onChange={(e) => setReason(e.target.value)} />
      )}
      <ErrorBox message={error} />

      {!readOnly && flow.step === "idle" && (
        <div className="grid grid-cols-4 gap-2">
          <BigButton
            className={`bg-brand text-xl text-white ${data.rules.trackCards ? "col-span-2" : "col-span-4"}`}
            label={tr("⚽ Гол")}
            onClick={() => setFlow({ step: "team", type: "goal" })}
          />
          {data.rules.trackCards && (
            <BigButton className="bg-accent text-base text-accent-ink" label={tr("🟨 ЖК")} onClick={() => setFlow({ step: "team", type: "yellow" })} />
          )}
          {data.rules.trackCards && (
            <BigButton
              className="border-2 border-red-600 bg-card text-base text-red-700"
              label={tr("🟥 КК")}
              onClick={() => setFlow({ step: "team", type: "red" })}
            />
          )}
        </div>
      )}

      {flow.step === "team" && (
        <Picker title={`${tr(TYPE_LABEL[flow.type])}: ${tr("чья команда?")}`} onCancel={() => setFlow({ step: "idle" })}>
          <div className="grid grid-cols-2 gap-2">
            {data.teams.map((t) => (
              <TeamButton key={t.side} team={t} onClick={() => setFlow({ step: "player", type: flow.type, side: t.side })} />
            ))}
          </div>
        </Picker>
      )}

      {flow.step === "player" && (
        <Picker title={`${tr(TYPE_LABEL[flow.type])} · ${team(flow.side).name}: ${tr("номер")}`} onCancel={() => setFlow({ step: "idle" })}>
          <NumberGrid players={team(flow.side).players} onPick={(id) => pickPlayer(flow.side, id)} allowUnknown={flow.type === "goal"} />
        </Picker>
      )}

      {flow.step === "assist" && (
        <Picker title={tr("Ассистент (необязательно)")} onCancel={() => setFlow({ step: "idle" })}>
          <NumberGrid
            players={team(flow.side).players.filter((p) => p.id !== flow.scorerId)}
            onPick={(id) => addEvent("goal", flow.side, flow.scorerId, id)}
            allowUnknown
            unknownLabel={tr("Без ассиста")}
          />
        </Picker>
      )}

      <EventList data={view} onRemove={readOnly ? null : (id) => send({ op: "remove", id })} />

      {!readOnly && flow.step === "idle" && (
        <div className="mt-auto grid grid-cols-2 gap-2 pt-2">
          <Button variant="secondary" onClick={() => setScreen("lineup")}>
            {tr("Заявка")}
          </Button>
          <Button onClick={() => setScreen("review")}>{tr("Финальный свисток")}</Button>
        </div>
      )}
      {busy && <div className="fixed inset-x-0 top-0 h-1 animate-pulse bg-accent" />}
    </main>
  );
}

/**
 * Applies operations that are not on the server yet, so the referee sees the protocol as entered.
 */
function applyPending(data: Protocol, ops: Record<string, unknown>[]): Protocol {
  if (ops.length === 0) return data;
  const view: Protocol = { ...data, game: { ...data.game }, events: [...data.events] };
  const nameOf = (side: number, id: unknown) => data.teams.find((t) => t.side === side)?.players.find((p) => p.id === id)?.name ?? null;
  for (const op of ops) {
    if (op.op === "start" && view.game.status === "scheduled") view.game.status = "live";
    if (op.op === "close") {
      view.game.closed = true;
      view.game.status = "finished";
    }
    if (op.op === "add") {
      const e = op.event as { id: string; type: ProtocolEvent["type"]; side: 1 | 2; playerId: number | null; assistPlayerId: number | null };
      if (view.events.some((x) => x.id === e.id)) continue;
      view.events.push({
        id: e.id,
        type: e.type,
        side: e.side,
        playerId: e.playerId,
        playerName: nameOf(e.side, e.playerId),
        relatedTo: null,
        source: "referee",
      });
      if (e.type === "goal" && e.assistPlayerId) {
        view.events.push({
          id: `${e.id}-a`,
          type: "assist",
          side: e.side,
          playerId: e.assistPlayerId,
          playerName: nameOf(e.side, e.assistPlayerId),
          relatedTo: e.id,
          source: "referee",
        });
      }
      if (view.game.status === "scheduled") view.game.status = "live";
    }
    if (op.op === "remove") {
      view.events = view.events.filter((x) => x.id !== op.id && x.relatedTo !== op.id);
    }
  }
  const goals = (side: number) => view.events.filter((e) => e.type === "goal" && e.side === side).length;
  view.game.score1 = goals(1);
  view.game.score2 = goals(2);
  return view;
}

function Scoreboard({ data }: { data: Protocol }) {
  const tr = useTr();
  const side = (t: ProtocolTeam) => (
    <div className="flex min-w-0 flex-col items-center gap-2">
      <span className="rounded-full ring-3 ring-accent">
        <Logo src={null} name={t.name} size={44} color={t.color} />
      </span>
      <span className="w-full truncate font-display text-sm font-bold">{t.name}</span>
    </div>
  );
  return (
    <div className="hero text-center">
      <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-2 px-3 py-4">
        {side(data.teams.find((t) => t.side === 1)!)}
        <div>
          <div className="font-display text-5xl font-extrabold tabular-nums text-accent">
            {data.game.score1 ?? 0}:{data.game.score2 ?? 0}
          </div>
          <div className="mt-1 text-xs font-semibold text-white/85">
            {tr(data.game.closed ? "Матч закрыт" : data.game.status === "live" ? "Идёт матч" : "До начала")}
          </div>
        </div>
        {side(data.teams.find((t) => t.side === 2)!)}
      </div>
      <p className="border-t border-white/15 bg-black/15 px-3 py-2 text-xs text-white/85">
        {[data.game.competition, data.game.venue, data.game.time, data.referee && `${tr("судья")}: ${data.referee}`].filter(Boolean).join(" · ")}
      </p>
    </div>
  );
}

function BigButton({ label, onClick, className }: { label: string; onClick: () => void; className: string }) {
  return (
    <button type="button" onClick={onClick} className={`min-h-20 rounded-2xl font-display font-bold active:scale-95 ${className}`}>
      {label}
    </button>
  );
}

function TeamButton({ team, onClick }: { team: ProtocolTeam; onClick: () => void }) {
  const bg = team.color ?? "#e5e5e5";
  return (
    <button
      type="button"
      onClick={onClick}
      className="min-h-24 rounded-2xl p-3 text-lg font-bold ring-1 ring-black/10 active:scale-95"
      style={{ background: bg, color: textOn(bg) }}
    >
      {team.name}
    </button>
  );
}

function Picker({ title, children, onCancel }: { title: string; children: React.ReactNode; onCancel: () => void }) {
  const tr = useTr();
  return (
    <section className="space-y-3 card p-3">
      <div className="flex items-center justify-between">
        <h2 className="font-display font-bold">{title}</h2>
        <button type="button" onClick={onCancel} className="min-h-11 px-3 text-sm text-muted">
          {tr("Отмена")}
        </button>
      </div>
      {children}
    </section>
  );
}

function NumberGrid({
  players,
  onPick,
  allowUnknown,
  unknownLabel,
}: {
  players: ProtocolPlayer[];
  onPick: (id: number | null) => void;
  allowUnknown?: boolean;
  unknownLabel?: string;
}) {
  const tr = useTr();
  // Declared players first; suspended ones are hidden entirely
  const available = players.filter((p) => !p.suspended);
  const declared = available.some((p) => p.inLineup) ? available.filter((p) => p.inLineup) : available;
  return (
    <div className="grid grid-cols-4 gap-2">
      {declared.map((p) => (
        <button
          key={p.id}
          type="button"
          onClick={() => onPick(p.id)}
          className="flex min-h-16 flex-col items-center justify-center rounded-xl border border-line bg-white active:bg-line"
        >
          <span className="font-display text-2xl font-bold tabular-nums">{p.number ?? "—"}</span>
          <span className="w-full truncate px-1 text-center text-[11px] text-muted">{p.name}</span>
        </button>
      ))}
      {allowUnknown && (
        <button type="button" onClick={() => onPick(null)} className="col-span-4 min-h-12 rounded-xl ring-1 ring-line">
          {unknownLabel ?? tr("Не знаю кто")}
        </button>
      )}
    </div>
  );
}

function EventList({ data, onRemove }: { data: Protocol; onRemove: ((id: string) => void) | null }) {
  const tr = useTr();
  const visible = data.events.filter((e) => e.type !== "assist");
  const assistOf = (id: string) => data.events.find((e) => e.relatedTo === id);
  if (visible.length === 0) return <p className="py-4 text-center text-sm text-muted">{tr("Событий пока нет")}</p>;
  return (
    <ul className="divide-y divide-hair card">
      {[...visible].reverse().map((e) => {
        const team = data.teams.find((t) => t.side === e.side);
        const assist = assistOf(e.id);
        return (
          <li key={e.id} className="flex min-h-14 items-center gap-3 px-3">
            <span className="text-lg">{e.type === "goal" ? "⚽" : e.type === "yellow" ? "🟨" : "🟥"}</span>
            <span className="min-w-0 flex-1">
              <span className="block truncate text-sm font-medium">{e.playerName ?? tr("Игрок не указан")}</span>
              <span className="block truncate text-xs text-muted">
                {team?.name}
                {assist ? ` · ${tr("пас")}: ${assist.playerName}` : ""}
                {e.source === "admin" ? ` · ${tr("админ")}` : ""}
              </span>
            </span>
            {onRemove && (
              <button type="button" onClick={() => confirm(tr("Удалить событие?")) && onRemove(e.id)} className="min-h-11 px-2 text-sm text-red-600">
                {tr("Отменить")}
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
  const tr = useTr();
  // Default: everyone who may play
  const [selected, setSelected] = useState<Record<number, Set<number>>>(() =>
    Object.fromEntries(
      data.teams.map((t) => [t.side, new Set(t.players.filter((p) => !p.suspended && (p.inLineup || !t.players.some((x) => x.inLineup))).map((p) => p.id))]),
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
      <h1 className="font-display text-xl font-bold">{tr("Заявка на матч")}</h1>
      {data.teams.map((t) => (
        <section key={t.side} className="space-y-2">
          <h2 className="flex items-center gap-2 font-display font-semibold">
            <Logo src={null} name={t.name} size={28} color={t.color} />
            <span className="min-w-0 flex-1 truncate">{t.name}</span>
            <span className="text-sm font-medium text-muted">
              {selected[t.side].size} / {t.players.length}
            </span>
          </h2>
          <ul className="divide-y divide-hair card">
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
                    <span className={`flex h-7 w-7 items-center justify-center rounded-md ${on ? "bg-green-600 text-white" : "ring-1 ring-line"}`}>
                      {on ? "✓" : ""}
                    </span>
                    <span className="w-8 text-center font-bold tabular-nums">{p.number ?? "—"}</span>
                    <span className="flex-1 truncate">{p.name}</span>
                    {p.suspended && <span className="text-xs font-semibold text-red-600">{tr("дисквалифицирован")}</span>}
                  </button>
                </li>
              );
            })}
          </ul>
        </section>
      ))}
      <ErrorBox message={error} />
      <div className="sticky bottom-0 -mx-3 bg-page/95 px-3 py-3 pb-safe">
        <Button className="w-full" disabled={busy} onClick={save}>
          {tr("Сохранить заявку и начать")}
        </Button>
      </div>
    </main>
  );
}
