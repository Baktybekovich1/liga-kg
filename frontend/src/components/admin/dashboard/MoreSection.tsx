"use client";

import { useState } from "react";
import { useTr } from "@/lib/admin-i18n";
import { api, errorText } from "@/lib/api-client";
import type { Competition, CompetitionTeam } from "@/lib/types";
import { BottomSheet, Button, Choice, ErrorBox, Field, Select, Stepper, TextInput } from "@/components/ui/controls";
import { useResource } from "./useResource";
import { SocialImageSheet } from "@/components/admin/social/SocialImageSheet";

type Suspension = {
  id: number;
  kind: string;
  playerName: string | null;
  teamName: string;
  gamesLeft: number | null;
  untilEnd: boolean;
  reason?: string | null;
};
type Award = { id: number; name: string; kind: string; suggested: boolean; player: { id: number; displayName: string } | null };
type Entry = { id: number; shirtNumber: number | null; competitionTeam: string; player: { id: number; displayName: string } };

const KIND: Record<string, string> = { yellow_cards: "жёлтые", red_card: "красная", manual: "вручную" };

// Disqualifications, awards and the competition lifecycle (finish → archive)
export function MoreSection({ competition, teams, onChanged }: { competition: Competition; teams: CompetitionTeam[]; onChanged: (c: Competition) => void }) {
  const tr = useTr();
  const suspensions = useResource<Suspension[]>(`/api/competitions/${competition.id}/suspensions`);
  const awards = useResource<Award[]>(`/api/awards?competition=${competition.id}`);
  const roster = useResource<Entry[]>(`/api/roster_entries?competition=${competition.id}&itemsPerPage=1000`);
  const [open, setOpen] = useState<"suspension" | "award" | null>(null);
  const [teamId, setTeamId] = useState("");
  const [playerId, setPlayerId] = useState("");
  const [untilEnd, setUntilEnd] = useState(false);
  const [games, setGames] = useState(1);
  const [reason, setReason] = useState("");
  const [awardName, setAwardName] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [championImage, setChampionImage] = useState(false);

  async function run(fn: () => Promise<unknown>) {
    setError(null);
    try {
      await fn();
      setOpen(null);
      suspensions.reload();
      awards.reload();
    } catch (e) {
      setError(errorText(e));
    }
  }

  const teamPlayers = (roster.data ?? []).filter((e) => e.competitionTeam === `/api/competition_teams/${teamId}`);

  return (
    <div className="grid gap-5 lg:grid-cols-2 lg:items-start">
      <section className="space-y-2">
        <div className="flex items-center justify-between">
          <h2 className="font-display text-lg font-bold">{tr("Дисквалификации")}</h2>
          <Button variant="secondary" className="min-h-10 text-sm" onClick={() => setOpen("suspension")}>
            {tr("+ Вручную")}
          </Button>
        </div>
        <ul className="divide-y divide-hair card">
          {(suspensions.data ?? []).map((s) => (
            <li key={s.id} className="flex min-h-14 items-center gap-3 px-4 py-2">
              <span className="min-w-0 flex-1">
                <span className="block truncate font-medium">{s.playerName ?? `${tr("Команда")} ${s.teamName}`}</span>
                <span className="block text-xs text-muted">
                  {s.teamName} · {tr(KIND[s.kind])} · {s.untilEnd ? tr("до конца турнира") : `${tr("осталось матчей")}: ${s.gamesLeft}`}
                  {s.reason ? ` · ${s.reason}` : ""}
                </span>
              </span>
              <button
                type="button"
                className="min-h-11 px-2 text-sm text-red-600"
                onClick={() =>
                  confirm(tr("Снять дисквалификацию?")) && run(() => api(`/api/competitions/${competition.id}/suspensions/${s.id}`, { method: "DELETE" }))
                }
              >
                {tr("Снять")}
              </button>
            </li>
          ))}
          {suspensions.data?.length === 0 && <li className="p-4 text-sm text-muted">{tr("Никто не дисквалифицирован")}</li>}
        </ul>
      </section>

      <section className="space-y-2">
        <div className="flex items-center justify-between">
          <h2 className="font-display text-lg font-bold">{tr("Награды")}</h2>
          <Button variant="secondary" className="min-h-10 text-sm" onClick={() => setOpen("award")}>
            {tr("+ Награда")}
          </Button>
        </div>
        <ul className="divide-y divide-hair card">
          {(awards.data ?? []).map((a) => (
            <li key={a.id} className="px-4 py-3">
              <div className="font-medium">{a.name}</div>
              <Select
                value={a.player?.id ?? ""}
                onChange={(e) =>
                  run(() => api(`/api/awards/${a.id}`, { method: "PATCH", body: { player: e.target.value ? `/api/players/${e.target.value}` : null } }))
                }
              >
                <option value="">{tr("— не выбран —")}</option>
                {(roster.data ?? []).map((r) => (
                  <option key={r.id} value={r.player.id}>
                    {r.player.displayName}
                  </option>
                ))}
              </Select>
              {a.suggested && <p className="mt-1 text-xs text-[#8a5a00]">{tr("Предложено системой по статистике")}</p>}
            </li>
          ))}
          {awards.data?.length === 0 && <li className="p-4 text-sm text-muted">{tr("Пока нет. Бомбардир и ассистент предложатся при завершении.")}</li>}
        </ul>
      </section>

      <section className="space-y-2 lg:col-span-2">
        {competition.status === "active" && (
          <Button
            variant="secondary"
            className="w-full"
            onClick={() =>
              confirm(tr("Завершить турнир? Система предложит бомбардира и ассистента.")) &&
              run(async () => {
                await api(`/api/competitions/${competition.id}/finish`, { method: "POST", body: {} });
                onChanged(await api<Competition>(`/api/competitions/${competition.id}`));
              })
            }
          >
            {tr("Завершить турнир")}
          </Button>
        )}
        {(competition.status === "finished" || competition.status === "archived") && (
          <Button variant="secondary" className="w-full" onClick={() => setChampionImage(true)}>
            {tr("Картинка «Чемпион» для Instagram")}
          </Button>
        )}
        {championImage && <SocialImageSheet kinds={["champion"]} targetId={competition.id} onClose={() => setChampionImage(false)} />}
        {competition.status === "finished" && (
          <Button
            variant="secondary"
            className="w-full"
            onClick={() =>
              confirm(tr("Отправить сезон в архив? Править его сможет только суперадмин.")) &&
              run(async () => {
                await api(`/api/competitions/${competition.id}/archive`, { method: "POST", body: {} });
                onChanged(await api<Competition>(`/api/competitions/${competition.id}`));
              })
            }
          >
            {tr("В архив")}
          </Button>
        )}
        <ErrorBox message={error} />
      </section>

      <BottomSheet open={open === "suspension"} onClose={() => setOpen(null)} title={tr("Дисквалификация")}>
        <div className="space-y-3">
          <Field label={tr("Команда")}>
            <Select value={teamId} onChange={(e) => (setTeamId(e.target.value), setPlayerId(""))}>
              <option value="">—</option>
              {teams.map((t) => (
                <option key={t.id} value={t.id}>
                  {t.name}
                </option>
              ))}
            </Select>
          </Field>
          <Field label={tr("Игрок")} hint={tr("Пусто — дисквалифицирована вся команда")}>
            <Select value={playerId} onChange={(e) => setPlayerId(e.target.value)}>
              <option value="">{tr("Вся команда")}</option>
              {teamPlayers.map((r) => (
                <option key={r.id} value={r.player.id}>
                  {r.shirtNumber ?? "—"} · {r.player.displayName}
                </option>
              ))}
            </Select>
          </Field>
          <Choice
            value={untilEnd ? 1 : 0}
            onChange={(v) => setUntilEnd(v === 1)}
            options={[
              { value: 0, label: tr("На N матчей") },
              { value: 1, label: tr("До конца турнира") },
            ]}
          />
          {!untilEnd && <Stepper label={tr("Матчей")} value={games} min={1} max={50} onChange={setGames} />}
          <Field label={tr("Причина")} hint={tr("Видна только админам; публично — статус «дисквалифицирован»")}>
            <TextInput value={reason} onChange={(e) => setReason(e.target.value)} />
          </Field>
          <ErrorBox message={error} />
          <Button
            className="w-full"
            disabled={!teamId || !reason.trim()}
            onClick={() =>
              run(() =>
                api(`/api/competitions/${competition.id}/suspensions`, {
                  method: "POST",
                  body: { competitionTeamId: Number(teamId), playerId: playerId ? Number(playerId) : null, untilEnd, games, reason },
                }),
              )
            }
          >
            {tr("Дисквалифицировать")}
          </Button>
        </div>
      </BottomSheet>

      <BottomSheet open={open === "award"} onClose={() => setOpen(null)} title={tr("Новая награда")}>
        <div className="space-y-3">
          <TextInput placeholder={tr("Например, «Самый спокойный»")} value={awardName} onChange={(e) => setAwardName(e.target.value)} />
          <ErrorBox message={error} />
          <Button
            className="w-full"
            disabled={!awardName.trim()}
            onClick={() =>
              run(() => api("/api/awards", { method: "POST", body: { competition: `/api/competitions/${competition.id}`, name: awardName.trim() } }))
            }
          >
            {tr("Добавить")}
          </Button>
        </div>
      </BottomSheet>
    </div>
  );
}
