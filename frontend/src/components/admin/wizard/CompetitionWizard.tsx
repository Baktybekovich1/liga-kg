"use client";

import { useMemo, useState } from "react";
import { useTr } from "@/lib/admin-i18n";
import { useRouter } from "next/navigation";
import { api, errorText } from "@/lib/api-client";
import type { Dict } from "@/lib/i18n";
import { slugify } from "@/lib/slug";
import type { Competition, League, Regulation, StageSummary, Template } from "@/lib/types";
import { Button, Choice, ErrorBox, Field, Select, Stepper, TextInput, Toggle } from "@/components/ui/controls";
import { Preview } from "./Preview";
import { StageEditor } from "./StageEditor";
import { defaultRegulation, newStage, type WizardState } from "./types";

type Step = { key: string; title: string; hint: string };

const STEPS: Step[] = [
  { key: "source", title: "С чего начнём?", hint: "Готовый шаблон или копия прошлого турнира: настройки и стадии, без команд и матчей." },
  { key: "name", title: "Как называется турнир?", hint: "Так он будет подписан на сайте. Адрес страницы подставится сам." },
  { key: "points", title: "Сколько очков даём?", hint: "Обычно 3 за победу, 1 за ничью, 0 за поражение." },
  { key: "tiebreakers", title: "Если очков поровну?", hint: "Сверху вниз — порядок проверки. Жребий всегда последний, его результат вы ставите вручную." },
  { key: "forfeit", title: "Техническое поражение", hint: "Счёт неявки. Такой матч не идёт в статистику игроков." },
  { key: "format", title: "Формат матча", hint: "Зал, мини-футбол или 11×11 — всё через эти числа. Можно оставить пустым." },
  { key: "stats", title: "Что ведём в протоколе?", hint: "Выключено — у судьи не будет такой кнопки." },
  { key: "stages", title: "Стадии турнира", hint: "Например: круг → плей-офф топ-4 или группы → плей-офф." },
  { key: "preview", title: "Проверьте и создайте", hint: "После старта регламент замораживается." },
];

function fromTemplate(regulation: Regulation, stages: Partial<StageSummary>[]): Pick<WizardState, "regulation" | "stages"> {
  return {
    regulation: { ...defaultRegulation, ...regulation, tiebreakers: [...regulation.tiebreakers] },
    // Copy only format fields: ids, status etc. of a source competition must not leak into the new one
    stages: stages.map((s) =>
      newStage({
        name: s.name,
        type: s.type,
        roundRobinCycles: s.roundRobinCycles,
        groupsCount: s.groupsCount ?? null,
        qualifiersPerGroup: s.qualifiersPerGroup ?? null,
        playoffSeeding: s.playoffSeeding,
        playoffLegs: s.playoffLegs,
        drawResolution: s.drawResolution,
        thirdPlaceGame: s.thirdPlaceGame,
        resetYellowCards: s.resetYellowCards,
      }),
    ),
  };
}

export function CompetitionWizard({
  lang,
  t,
  league,
  templates,
  competitions,
}: {
  lang: string;
  t: Dict;
  league: League;
  templates: Template[];
  competitions: Competition[];
}) {
  const tr = useTr();
  const router = useRouter();
  const [step, setStep] = useState(0);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [sourceKey, setSourceKey] = useState<string>(templates[0] ? `t${templates[0].id}` : "blank");
  const [state, setState] = useState<WizardState>(() => ({
    name: "",
    slug: "",
    slugTouched: false,
    seasonLabel: String(new Date().getFullYear()),
    divisionId: null,
    type: "season",
    previewTeams: 8,
    ...(templates[0] ? fromTemplate(templates[0].regulation, templates[0].stages) : { regulation: defaultRegulation, stages: [newStage()] }),
  }));

  const reg = state.regulation;
  const setReg = (patch: Partial<Regulation>) => setState((s) => ({ ...s, regulation: { ...s.regulation, ...patch } }));
  const current = STEPS[step];

  function pickSource(key: string) {
    setSourceKey(key);
    if (key.startsWith("t")) {
      const tpl = templates.find((x) => `t${x.id}` === key)!;
      setState((s) => ({ ...s, ...fromTemplate(tpl.regulation, tpl.stages) }));
    } else if (key.startsWith("c")) {
      const c = competitions.find((x) => `c${x.id}` === key)!;
      setState((s) => ({ ...s, type: c.type, ...fromTemplate(c.regulation, c.stages) }));
    } else {
      setState((s) => ({ ...s, regulation: defaultRegulation, stages: [newStage()] }));
    }
  }

  const stepError = useMemo(() => {
    if (current.key === "name" && (!state.name.trim() || !state.slug)) return "Укажите название";
    if (current.key === "stages" && state.stages.length === 0) return "Нужна хотя бы одна стадия";
    return null;
  }, [current.key, state.name, state.slug, state.stages.length]);

  function moveTiebreaker(index: number, dir: -1 | 1) {
    const list = reg.tiebreakers.filter((k) => k !== "lots");
    const target = index + dir;
    if (target < 0 || target >= list.length) return;
    [list[index], list[target]] = [list[target], list[index]];
    setReg({ tiebreakers: [...list, "lots"] });
  }

  function toggleTiebreaker(key: string, on: boolean) {
    const list = reg.tiebreakers.filter((k) => k !== "lots" && k !== key);
    setReg({ tiebreakers: [...(on ? [...list, key] : list), "lots"] });
  }

  async function create() {
    setBusy(true);
    setError(null);
    try {
      const competition = await api<Competition>("/api/competitions", {
        method: "POST",
        body: {
          league: `/api/leagues/${league.slug}`,
          division: state.divisionId ? `/api/divisions/${state.divisionId}` : null,
          name: state.name.trim(),
          slug: state.slug,
          seasonLabel: state.seasonLabel || null,
          type: state.type,
          regulation: state.regulation,
        },
      });
      for (const [i, s] of state.stages.entries()) {
        const { key: _key, ...stage } = s;
        void _key;
        await api("/api/stages", { method: "POST", body: { ...stage, competition: `/api/competitions/${competition.id}`, sortOrder: i } });
      }
      router.push(`/${lang}/admin/${league.slug}/c/${competition.id}`);
    } catch (e) {
      setError(errorText(e));
      setBusy(false);
    }
  }

  const optionalTiebreakers = ["head_to_head", "goal_difference", "goals_scored", "wins", "fewer_goals_conceded"];
  const activeTiebreakers = reg.tiebreakers.filter((k) => k !== "lots");

  return (
    <main className="mx-auto flex min-h-[calc(100vh-13rem)] max-w-xl flex-col">
      {/* Progress */}
      <div className="mb-4 flex gap-1" aria-label={`Шаг ${step + 1} из ${STEPS.length}`}>
        {STEPS.map((s, i) => (
          <span key={s.key} className={`h-1.5 flex-1 rounded-full ${i <= step ? "bg-brand" : "bg-line"}`} />
        ))}
      </div>
      <h1 className="font-display text-xl font-bold">{tr(current.title)}</h1>
      <p className="mb-4 mt-1 text-sm text-muted">{tr(current.hint)}</p>

      <div className="flex-1 space-y-3">
        {current.key === "source" && (
          <>
            {templates.map((tpl) => (
              <button
                key={tpl.id}
                type="button"
                onClick={() => pickSource(`t${tpl.id}`)}
                className={`block w-full rounded-2xl border border-line p-4 text-left ring-2 ${sourceKey === `t${tpl.id}` ? "bg-card ring-brand" : "bg-card ring-transparent"}`}
              >
                {/* Built-in templates are translated; league templates show their own text */}
                <span className="block font-semibold">{tpl.builtIn ? tr(tpl.name) : tpl.name}</span>
                {tpl.description && <span className="text-sm text-muted">{tpl.builtIn ? tr(tpl.description) : tpl.description}</span>}
              </button>
            ))}
            {competitions.length > 0 && (
              <Field label={tr("Или на основе турнира")}>
                <Select value={sourceKey.startsWith("c") ? sourceKey : ""} onChange={(e) => e.target.value && pickSource(e.target.value)}>
                  <option value="">{tr("— выбрать —")}</option>
                  {competitions.map((c) => (
                    <option key={c.id} value={`c${c.id}`}>
                      {c.name} {c.seasonLabel ? `(${c.seasonLabel})` : ""}
                    </option>
                  ))}
                </Select>
              </Field>
            )}
            <button
              type="button"
              onClick={() => pickSource("blank")}
              className={`block w-full rounded-2xl border border-line p-4 text-left ring-2 ${sourceKey === "blank" ? "bg-card ring-brand" : "bg-card ring-transparent"}`}
            >
              <span className="font-semibold">{tr("С нуля")}</span>
            </button>
          </>
        )}

        {current.key === "name" && (
          <>
            <Field label={tr("Название")}>
              <TextInput
                value={state.name}
                placeholder={tr("Чемпионат 2026")}
                onChange={(e) => setState((s) => ({ ...s, name: e.target.value, slug: s.slugTouched ? s.slug : slugify(e.target.value) }))}
              />
            </Field>
            <Field label={tr("Адрес")} hint={`/${lang}/${league.slug}/${state.slug || "…"}`}>
              <TextInput value={state.slug} onChange={(e) => setState((s) => ({ ...s, slug: slugify(e.target.value), slugTouched: true }))} />
            </Field>
            <Field label={tr("Сезон")} hint={tr("Для переключателя сезонов на сайте")}>
              <TextInput value={state.seasonLabel} onChange={(e) => setState((s) => ({ ...s, seasonLabel: e.target.value }))} />
            </Field>
            {league.divisions.length > 0 && (
              <Field label={tr("Дивизион")}>
                <Select
                  value={state.divisionId ?? ""}
                  onChange={(e) => setState((s) => ({ ...s, divisionId: e.target.value ? Number(e.target.value) : null }))}
                >
                  <option value="">{tr("Без дивизиона")}</option>
                  {league.divisions.map((d) => (
                    <option key={d.id} value={d.id}>
                      {d.name}
                    </option>
                  ))}
                </Select>
              </Field>
            )}
            <Choice
              value={state.type}
              onChange={(type) => setState((s) => ({ ...s, type }))}
              options={[
                { value: "season", label: tr("Сезон") },
                { value: "tournament", label: tr("Отдельный турнир") },
              ]}
            />
          </>
        )}

        {current.key === "points" && (
          <>
            <Stepper label={tr("Победа")} value={reg.pointsWin} max={10} onChange={(pointsWin) => setReg({ pointsWin })} />
            <Stepper label={tr("Ничья")} value={reg.pointsDraw} max={10} onChange={(pointsDraw) => setReg({ pointsDraw })} />
            <Stepper label={tr("Поражение")} value={reg.pointsLoss} max={10} onChange={(pointsLoss) => setReg({ pointsLoss })} />
          </>
        )}

        {current.key === "tiebreakers" && (
          <>
            <ol className="space-y-2">
              {activeTiebreakers.map((k, i) => (
                <li key={k} className="flex items-center gap-2 rounded-xl bg-card p-2 ring-1 ring-line">
                  <span className="w-6 text-center font-bold text-muted">{i + 1}</span>
                  <span className="flex-1 font-medium">{t.tiebreaker[k]}</span>
                  <button type="button" aria-label={tr("Выше")} onClick={() => moveTiebreaker(i, -1)} className="h-11 w-11 rounded-lg bg-hair text-lg">
                    ↑
                  </button>
                  <button type="button" aria-label={tr("Ниже")} onClick={() => moveTiebreaker(i, 1)} className="h-11 w-11 rounded-lg bg-hair text-lg">
                    ↓
                  </button>
                  <button type="button" aria-label={tr("Убрать")} onClick={() => toggleTiebreaker(k, false)} className="h-11 w-11 rounded-lg bg-hair text-lg">
                    ✕
                  </button>
                </li>
              ))}
              <li className="flex items-center gap-2 rounded-xl bg-hair p-3 text-muted">
                <span className="w-6 text-center font-bold">{activeTiebreakers.length + 1}</span>
                {t.tiebreaker.lots}
              </li>
            </ol>
            <div className="flex flex-wrap gap-2">
              {optionalTiebreakers
                .filter((k) => !activeTiebreakers.includes(k))
                .map((k) => (
                  <button
                    key={k}
                    type="button"
                    onClick={() => toggleTiebreaker(k, true)}
                    className="min-h-11 rounded-full bg-card px-4 text-sm ring-1 ring-line"
                  >
                    + {t.tiebreaker[k]}
                  </button>
                ))}
            </div>
          </>
        )}

        {current.key === "forfeit" && (
          <>
            <Stepper label={tr("Голов победителю")} value={reg.forfeitGoalsWinner} max={20} onChange={(forfeitGoalsWinner) => setReg({ forfeitGoalsWinner })} />
            <Stepper label={tr("Голов проигравшему")} value={reg.forfeitGoalsLoser} max={20} onChange={(forfeitGoalsLoser) => setReg({ forfeitGoalsLoser })} />
            <Stepper
              label={tr("Неявок до снятия (0 — не снимать)")}
              value={reg.noShowsBeforeWithdrawal ?? 0}
              max={10}
              onChange={(v) => setReg({ noShowsBeforeWithdrawal: v || null })}
            />
            {reg.noShowsBeforeWithdrawal && (
              <Field label={tr("Матчи снятой команды")}>
                <Choice
                  value={reg.withdrawalPolicy}
                  onChange={(withdrawalPolicy) => setReg({ withdrawalPolicy })}
                  options={[
                    { value: "keep_forfeits", label: tr("Оставить, остальные — техпоражения") },
                    { value: "annul", label: tr("Аннулировать все") },
                  ]}
                />
              </Field>
            )}
          </>
        )}

        {current.key === "format" && (
          <>
            <Stepper label={tr("Игроков на поле")} value={reg.playersOnField ?? 0} max={11} onChange={(v) => setReg({ playersOnField: v || null })} />
            <Stepper label={tr("Таймов")} value={reg.periodsCount ?? 0} max={4} onChange={(v) => setReg({ periodsCount: v || null })} />
            <Stepper label={tr("Минут в тайме")} value={reg.periodMinutes ?? 0} max={60} onChange={(v) => setReg({ periodMinutes: v || null })} />
            <Toggle
              label={tr("Живой счёт")}
              hint={tr("Протокол судьи сразу виден всем, таблица пересчитывается вживую")}
              checked={reg.liveScore}
              onChange={(liveScore) => setReg({ liveScore })}
            />
          </>
        )}

        {current.key === "stats" && (
          <>
            <Toggle label={tr("Голы")} checked={reg.trackGoals} onChange={(trackGoals) => setReg({ trackGoals })} />
            <Toggle label={tr("Ассисты")} checked={reg.trackAssists} onChange={(trackAssists) => setReg({ trackAssists })} />
            <Toggle label={tr("Жёлтые и красные карточки")} checked={reg.trackCards} onChange={(trackCards) => setReg({ trackCards })} />
            {reg.trackCards && (
              <>
                <Stepper
                  label={tr("Жёлтых до пропуска (0 — без пропуска)")}
                  value={reg.yellowCardsThreshold ?? 0}
                  max={20}
                  onChange={(v) => setReg({ yellowCardsThreshold: v || null })}
                />
                <Stepper
                  label={tr("Матчей пропуска за красную")}
                  value={reg.redCardSuspensionMatches}
                  max={20}
                  onChange={(redCardSuspensionMatches) => setReg({ redCardSuspensionMatches })}
                />
              </>
            )}
          </>
        )}

        {current.key === "stages" && (
          <>
            {state.stages.map((stage, i) => (
              <StageEditor
                key={stage.key}
                stage={stage}
                canRemove={state.stages.length > 1}
                onChange={(s) => setState((st) => ({ ...st, stages: st.stages.map((x, j) => (j === i ? s : x)) }))}
                onRemove={() => setState((st) => ({ ...st, stages: st.stages.filter((_, j) => j !== i) }))}
              />
            ))}
            <Button
              type="button"
              variant="secondary"
              className="w-full"
              onClick={() => setState((s) => ({ ...s, stages: [...s.stages, newStage({ name: "Плей-офф", type: "playoff" })] }))}
            >
              {tr("+ Добавить стадию")}
            </Button>
          </>
        )}

        {current.key === "preview" && (
          <>
            <Stepper
              label={tr("Примерно команд")}
              value={state.previewTeams}
              min={2}
              max={64}
              onChange={(previewTeams) => setState((s) => ({ ...s, previewTeams }))}
            />
            <Preview state={state} t={t} />
            <ErrorBox message={error} />
          </>
        )}
      </div>

      {/* Sticky actions within thumb reach */}
      <div className="sticky bottom-0 -mx-4 mt-6 flex gap-2 bg-page/95 px-4 py-3 pb-safe backdrop-blur">
        {step > 0 && (
          <Button type="button" variant="secondary" onClick={() => setStep(step - 1)} className="flex-1">
            {tr("Назад")}
          </Button>
        )}
        {step < STEPS.length - 1 ? (
          <Button type="button" disabled={!!stepError} onClick={() => setStep(step + 1)} className="flex-[2]">
            {stepError ? tr(stepError) : tr("Дальше")}
          </Button>
        ) : (
          <Button type="button" disabled={busy} onClick={create} className="flex-[2]">
            {busy ? tr("Создаём…") : tr("Создать турнир")}
          </Button>
        )}
      </div>
    </main>
  );
}
