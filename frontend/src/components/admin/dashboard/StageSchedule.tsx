"use client";

import { useState } from "react";
import { useTr } from "@/lib/admin-i18n";
import { api, errorText } from "@/lib/api-client";
import { formatDate, formatTime, roundLabel } from "@/lib/format";
import type { Dict } from "@/lib/i18n";
import type { CompetitionTeam, Game, Round, StageSummary, VenueRef } from "@/lib/types";
import { BottomSheet, Button, ErrorBox, Field, Select } from "@/components/ui/controls";
import { useResource } from "./useResource";
import { GameSheet } from "./GameSheet";
import { SocialImageSheet } from "@/components/admin/social/SocialImageSheet";

/**
 * Rounds and games of one stage. Generator output arrives as a draft: the admin fixes dates
 * (tap a game), then publishes round by round. Games can be added by hand (replays, postponements).
 */
export function StageSchedule({
  stage,
  teams,
  venues,
  lang,
  t,
  onAddVenue,
  version,
  leagueSlug,
}: {
  stage: StageSummary;
  teams: CompetitionTeam[];
  venues: VenueRef[];
  lang: string;
  t: Dict;
  onAddVenue: (name: string) => Promise<VenueRef>;
  version: number;
  leagueSlug: string;
}) {
  const tr = useTr();
  const rounds = useResource<Round[]>(`/api/rounds?stage=${stage.id}&itemsPerPage=200&v=${version}`);
  const games = useResource<Game[]>(`/api/games?stage=${stage.id}&itemsPerPage=500&v=${version}`);
  const [editing, setEditing] = useState<Game | null>(null);
  const [adding, setAdding] = useState<Round | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [socialRound, setSocialRound] = useState<number | null>(null);

  async function publish(round: Round) {
    try {
      await api(`/api/rounds/${round.id}/publish`, { method: "POST", body: {} });
      rounds.reload();
      games.reload();
    } catch (e) {
      setError(errorText(e));
    }
  }

  if (!rounds.data || !games.data) return <p className="p-4 text-sm text-neutral-500">{tr("Загрузка…")}</p>;
  if (rounds.data.length === 0) return null;

  const byRound = new Map<number, Game[]>();
  for (const g of games.data) {
    byRound.set(g.round.id, [...(byRound.get(g.round.id) ?? []), g]);
  }

  return (
    <div className="space-y-3">
      <ErrorBox message={error} />
      {rounds.data.map((round) => (
        <section key={round.id} className="overflow-hidden rounded-2xl bg-white shadow-sm">
          <header className="flex items-center justify-between gap-2 border-b border-neutral-100 px-4 py-2">
            <div>
              <h3 className="font-semibold">{roundLabel(round, t.round)}</h3>
              {round.date && <p className="text-xs text-neutral-500">{formatDate(round.date, lang)}</p>}
            </div>
            {stage.type === "playoff" && (
              <Button variant="secondary" className="min-h-10 text-sm" onClick={() => setSocialRound(round.id)}>
                IG
              </Button>
            )}
            {round.published ? (
              <span className="rounded-full bg-green-50 px-2 py-1 text-xs text-green-700">{tr("опубликован")}</span>
            ) : (
              <Button className="min-h-10 text-sm" onClick={() => publish(round)}>
                {tr("Опубликовать")}
              </Button>
            )}
          </header>
          <ul className="divide-y divide-neutral-100">
            {(byRound.get(round.id) ?? []).map((g) => (
              <li key={g.id}>
                <button type="button" onClick={() => setEditing(g)} className="flex min-h-16 w-full items-center gap-3 px-4 py-2 text-left active:bg-neutral-50">
                  <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-medium">
                      {g.team1?.name ?? g.placeholder1 ?? "?"} — {g.team2?.name ?? g.placeholder2 ?? "?"}
                    </span>
                    <span className="block text-xs text-neutral-500">
                      {[formatDate(g.date, lang) ?? tr("без даты"), formatTime(g.time), g.effectiveVenue?.name].filter(Boolean).join(" · ")}
                      {g.leg === 2 ? ` · ${tr("ответный")}` : ""}
                    </span>
                  </span>
                  <span className="shrink-0 text-right text-sm">
                    {g.score1 !== null && g.score2 !== null ? (
                      <b className="tabular-nums">
                        {g.score1}:{g.score2}
                      </b>
                    ) : (
                      <span className="text-xs text-neutral-500">{t.status[g.status]}</span>
                    )}
                  </span>
                </button>
              </li>
            ))}
          </ul>
          {stage.type !== "playoff" && (
            <button type="button" onClick={() => setAdding(round)} className="min-h-12 w-full border-t border-neutral-100 text-sm text-neutral-600">
              {tr("+ матч в этот тур")}
            </button>
          )}
        </section>
      ))}

      {socialRound && <SocialImageSheet kinds={["playoff_stage"]} targetId={socialRound} onClose={() => setSocialRound(null)} />}
      {editing && (
        <GameSheet
          game={editing}
          venues={venues}
          t={t}
          onAddVenue={onAddVenue}
          protocolHref={`/${lang}/admin/${leagueSlug}/game/${editing.id}`}
          onClose={() => setEditing(null)}
          onSaved={() => games.reload()}
        />
      )}
      {adding && (
        <AddGameSheet
          round={adding}
          teams={teams}
          onClose={() => setAdding(null)}
          onSaved={() => {
            setAdding(null);
            games.reload();
          }}
        />
      )}
    </div>
  );
}

function AddGameSheet({ round, teams, onClose, onSaved }: { round: Round; teams: CompetitionTeam[]; onClose: () => void; onSaved: () => void }) {
  const tr = useTr();
  const [a, setA] = useState("");
  const [b, setB] = useState("");
  const [error, setError] = useState<string | null>(null);

  async function save() {
    try {
      await api("/api/games", {
        method: "POST",
        body: { round: `/api/rounds/${round.id}`, team1: `/api/competition_teams/${a}`, team2: `/api/competition_teams/${b}` },
      });
      onSaved();
    } catch (e) {
      setError(errorText(e));
    }
  }

  return (
    <BottomSheet open onClose={onClose} title={tr("Новый матч")}>
      <div className="space-y-3">
        {[
          [a, setA],
          [b, setB],
        ].map(([value, set], i) => (
          <Field key={i} label={`${tr("Команда")} ${i + 1}`}>
            <Select value={value as string} onChange={(e) => (set as (v: string) => void)(e.target.value)}>
              <option value="">—</option>
              {teams.map((t) => (
                <option key={t.id} value={t.id}>
                  {t.name}
                </option>
              ))}
            </Select>
          </Field>
        ))}
        <ErrorBox message={error} />
        <Button className="w-full" disabled={!a || !b || a === b} onClick={save}>
          {tr("Добавить")}
        </Button>
      </div>
    </BottomSheet>
  );
}
