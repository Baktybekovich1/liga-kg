"use client";

import { useState } from "react";
import { useTr } from "@/lib/admin-i18n";
import { api, errorText } from "@/lib/api-client";
import type { Dict } from "@/lib/i18n";
import type { CompetitionTeam, StageSummary } from "@/lib/types";
import { BottomSheet, Button, ErrorBox, Field, Select, TextInput, Toggle } from "@/components/ui/controls";

function describe(stage: StageSummary, tr: (s: string) => string): string {
  if (stage.type === "playoff") {
    return [
      stage.playoffSeeding === "classic" ? tr("классический посев") : tr("пары вручную"),
      stage.playoffLegs === 2 ? tr("два матча") : tr("один матч"),
      stage.thirdPlaceGame ? tr("+ за 3-е место") : null,
    ]
      .filter(Boolean)
      .join(" · ");
  }
  return [
    stage.type === "groups" ? `${stage.groupsCount} ${tr("группы")}` : null,
    `${stage.roundRobinCycles} ${tr("круг(а)")}`,
    stage.qualifiersPerGroup ? `${tr("выходят")} ${stage.qualifiersPerGroup}` : null,
  ]
    .filter(Boolean)
    .join(" · ");
}

// Stage summary + its generator action (round robin / groups) or playoff draw
export function StageCard({
  stage,
  teams,
  hasSchedule,
  t,
  onGenerated,
}: {
  stage: StageSummary;
  teams: CompetitionTeam[];
  hasSchedule: boolean;
  t: Dict;
  onGenerated: () => void;
}) {
  const tr = useTr();
  const [open, setOpen] = useState(false);
  const [firstDate, setFirstDate] = useState("");
  const [days, setDays] = useState("7");
  const [replace, setReplace] = useState(false);
  const [pairs, setPairs] = useState<[string, string][]>([["", ""], ["", ""]]);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function run() {
    setBusy(true);
    setError(null);
    try {
      if (stage.type === "playoff") {
        const body: Record<string, unknown> = { replaceDraft: replace };
        if (stage.playoffSeeding === "manual") {
          body.pairs = pairs.map(([x, y]) => [Number(x), y ? Number(y) : null]);
        }
        await api(`/api/stages/${stage.id}/playoff-draw`, { method: "POST", body });
      } else {
        await api(`/api/stages/${stage.id}/generate-schedule`, {
          method: "POST",
          body: { firstRoundDate: firstDate || null, daysBetweenRounds: Number(days) || 7, replaceDraft: replace },
        });
      }
      setOpen(false);
      onGenerated();
    } catch (e) {
      setError(errorText(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="rounded-2xl bg-white p-4 shadow-sm">
      <div className="flex items-start justify-between gap-3">
        <div>
          <p className="text-xs uppercase tracking-wide text-neutral-500">{t.stageType[stage.type]}</p>
          <h3 className="font-semibold">{stage.name}</h3>
          <p className="text-xs text-neutral-500">{describe(stage, tr)}</p>
        </div>
        <Button variant={hasSchedule ? "secondary" : "primary"} className="min-h-10 shrink-0 text-sm" onClick={() => setOpen(true)}>
          {stage.type === "playoff" ? tr("Жеребьёвка") : hasSchedule ? tr("Пересоздать") : tr("Расписание")}
        </Button>
      </div>

      <BottomSheet open={open} onClose={() => setOpen(false)} title={stage.type === "playoff" ? tr("Сетка плей-офф") : tr("Сгенерировать расписание")}>
        <div className="space-y-4">
          {stage.type !== "playoff" ? (
            <>
              <p className="text-sm text-neutral-600">
                Система разложит пары по турам. Время и площадки вы поставите сами, затем опубликуете туры.
                {stage.type === "groups" && " Если группы пустые, команды распределятся змейкой."}
              </p>
              <Field label={tr("Дата первого тура (необязательно)")}>
                <TextInput type="date" value={firstDate} onChange={(e) => setFirstDate(e.target.value)} />
              </Field>
              <Field label={tr("Дней между турами")}>
                <TextInput inputMode="numeric" value={days} onChange={(e) => setDays(e.target.value.replace(/\D/g, ""))} />
              </Field>
            </>
          ) : stage.playoffSeeding === "manual" ? (
            <>
              <p className="text-sm text-neutral-600">{tr("Пары первого раунда. Пустой соперник — команда проходит дальше без игры.")}</p>
              {pairs.map(([x, y], i) => (
                <div key={i} className="grid grid-cols-2 gap-2">
                  {[x, y].map((value, side) => (
                    <Select
                      key={side}
                      value={value}
                      onChange={(e) =>
                        setPairs((p) => p.map((pair, j) => (j === i ? (side === 0 ? [e.target.value, pair[1]] : [pair[0], e.target.value]) : pair)))
                      }
                    >
                      <option value="">—</option>
                      {teams.map((team) => (
                        <option key={team.id} value={team.id}>
                          {team.name}
                        </option>
                      ))}
                    </Select>
                  ))}
                </div>
              ))}
              <div className="flex gap-2">
                <Button variant="secondary" className="flex-1" onClick={() => setPairs((p) => [...p, ...p.map(() => ["", ""] as [string, string])])}>
                  {tr("×2 пар")}
                </Button>
                {pairs.length > 1 && (
                  <Button variant="secondary" className="flex-1" onClick={() => setPairs((p) => p.slice(0, p.length / 2))}>
                    {tr("÷2 пар")}
                  </Button>
                )}
              </div>
            </>
          ) : (
            <p className="text-sm text-neutral-600">
              {tr("Пары возьмутся из таблицы предыдущей стадии: 1–4, 2–3; из групп — A1–B2, B1–A2. Ручные правки прохода и жребий учитываются.")}
            </p>
          )}
          {hasSchedule && <Toggle label={tr("Заменить черновик")} hint={tr("Только если ничего не опубликовано и нет результатов")} checked={replace} onChange={setReplace} />}
          <ErrorBox message={error} />
          <Button className="w-full" disabled={busy} onClick={run}>
            {busy ? tr("Готовим…") : tr("Сгенерировать")}
          </Button>
        </div>
      </BottomSheet>
    </div>
  );
}
