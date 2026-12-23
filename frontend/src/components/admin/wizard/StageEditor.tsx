"use client";

import { Choice, Field, Stepper, TextInput, Toggle, Button } from "@/components/ui/controls";
import { useTr } from "@/lib/admin-i18n";
import type { StageDraft } from "./types";

export function StageEditor({
  stage,
  onChange,
  onRemove,
  canRemove,
}: {
  stage: StageDraft;
  onChange: (s: StageDraft) => void;
  onRemove: () => void;
  canRemove: boolean;
}) {
  const tr = useTr();
  const set = (patch: Partial<StageDraft>) => onChange({ ...stage, ...patch });

  return (
    <div className="space-y-3 card p-3">
      <Field label={tr("Название стадии")}>
        <TextInput value={stage.name} onChange={(e) => set({ name: e.target.value })} />
      </Field>
      <Choice
        value={stage.type}
        onChange={(type) => set({ type, groupsCount: type === "groups" ? (stage.groupsCount ?? 2) : null })}
        options={[
          { value: "round_robin", label: tr("Круг") },
          { value: "groups", label: tr("Группы") },
          { value: "playoff", label: tr("Плей-офф") },
        ]}
      />
      {stage.type !== "playoff" && (
        <>
          <Choice
            value={stage.roundRobinCycles}
            onChange={(roundRobinCycles) => set({ roundRobinCycles })}
            options={[
              { value: 1, label: tr("1 круг") },
              { value: 2, label: tr("2 круга") },
            ]}
          />
          {stage.type === "groups" && (
            <Stepper label={tr("Групп")} value={stage.groupsCount ?? 2} min={2} max={16} onChange={(groupsCount) => set({ groupsCount })} />
          )}
          <Stepper
            label={stage.type === "groups" ? "Выходят из группы" : "Выходят дальше"}
            value={stage.qualifiersPerGroup ?? 0}
            min={0}
            max={32}
            onChange={(v) => set({ qualifiersPerGroup: v || null })}
          />
        </>
      )}
      {stage.type === "playoff" && (
        <>
          <Field label={tr("Посев")} hint={tr("Классика: 1-й с последним, 2-й с предпоследним. Вручную — пары выбираете сами.")}>
            <Choice
              value={stage.playoffSeeding}
              onChange={(playoffSeeding) => set({ playoffSeeding })}
              options={[
                { value: "classic", label: tr("Классика") },
                { value: "manual", label: tr("Вручную") },
              ]}
            />
          </Field>
          <Field label={tr("Матчей в паре")}>
            <Choice
              value={stage.playoffLegs}
              onChange={(playoffLegs) => set({ playoffLegs })}
              options={[
                { value: 1, label: tr("Один") },
                { value: 2, label: tr("Два (дома и в гостях)") },
              ]}
            />
          </Field>
          <Field label={tr("При ничьей")}>
            <Choice
              value={stage.drawResolution}
              onChange={(drawResolution) => set({ drawResolution })}
              options={[
                { value: "penalties", label: tr("Сразу пенальти") },
                { value: "extra_time_penalties", label: tr("Доп. время + пенальти") },
              ]}
            />
          </Field>
          <Toggle label={tr("Матч за 3-е место")} checked={stage.thirdPlaceGame} onChange={(thirdPlaceGame) => set({ thirdPlaceGame })} />
        </>
      )}
      <Toggle
        label={tr("Обнулить жёлтые перед стадией")}
        hint={tr("Красные не сгорают никогда")}
        checked={stage.resetYellowCards}
        onChange={(resetYellowCards) => set({ resetYellowCards })}
      />
      {canRemove && (
        <Button variant="ghost" type="button" className="w-full text-red-600" onClick={onRemove}>
          {tr("Убрать стадию")}
        </Button>
      )}
    </div>
  );
}
