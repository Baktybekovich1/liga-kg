"use client";

import Link from "next/link";
import { useTr } from "@/lib/admin-i18n";
import { useCallback, useState } from "react";
import { api, errorText } from "@/lib/api-client";
import type { Dict } from "@/lib/i18n";
import type { Competition, CompetitionTeam, Round, VenueRef } from "@/lib/types";
import { Button, ErrorBox } from "@/components/ui/controls";
import { useResource } from "./useResource";
import { TeamsSection } from "./TeamsSection";
import { StageCard } from "./StageCard";
import { StageSchedule } from "./StageSchedule";
import { RostersSection } from "./RostersSection";
import { MoreSection } from "./MoreSection";

const TAB_LABEL = { setup: "Стадии", rosters: "Составы", schedule: "Матчи", more: "Ещё" } as const;

const STATUS_LABEL: Record<Competition["status"], string> = {
  draft: "Черновик",
  active: "Идёт",
  finished: "Завершён",
  archived: "Архив",
};

export function CompetitionDashboard({ lang, t, initial }: { lang: string; t: Dict; initial: Competition }) {
  const tr = useTr();
  const [competition, setCompetition] = useState(initial);
  const [version, setVersion] = useState(0);
  const [tab, setTab] = useState<"setup" | "rosters" | "schedule" | "more">("setup");
  const [error, setError] = useState<string | null>(null);
  const teams = useResource<CompetitionTeam[]>(`/api/competition_teams?competition=${competition.id}&itemsPerPage=200`);
  const venues = useResource<VenueRef[]>(`/api/venues?league.slug=${competition.league.slug}&itemsPerPage=200`);
  const rounds = useResource<Round[]>(`/api/rounds?stage.competition=${competition.id}&itemsPerPage=500&v=${version}`);
  const bump = useCallback(() => setVersion((v) => v + 1), []);

  const stageHasRounds = (stageIri: string) => (rounds.data ?? []).some((r) => (r as unknown as { stage: string }).stage === stageIri);

  async function start() {
    if (!confirm(tr("Начать турнир? Регламент, стадии и составы заморозятся."))) return;
    try {
      setCompetition(await api<Competition>(`/api/competitions/${competition.id}/start`, { method: "POST", body: {} }));
    } catch (e) {
      setError(errorText(e));
    }
  }

  async function addVenue(name: string): Promise<VenueRef> {
    const v = await api<VenueRef>("/api/venues", { method: "POST", body: { league: `/api/leagues/${competition.league.slug}`, name } });
    venues.reload();
    return v;
  }

  return (
    <main className="space-y-5">
      <div>
        <div className="flex items-start justify-between gap-3">
          <h1 className="font-display text-xl font-bold leading-tight">{competition.name}</h1>
          <span className="shrink-0 rounded-full bg-accent px-2.5 py-1 text-xs font-semibold text-accent-ink">{tr(STATUS_LABEL[competition.status])}</span>
        </div>
        <Link
          href={`/${lang}/${competition.league.slug}/${competition.slug}`}
          className="inline-flex min-h-10 items-center text-sm font-semibold text-brand-ink"
        >
          {tr("Страница на сайте")} ↗
        </Link>
      </div>

      {competition.status === "draft" && (
        <Button className="w-full sm:w-auto" onClick={start} disabled={(teams.data?.length ?? 0) < 2}>
          {tr("Начать турнир")}
        </Button>
      )}
      <ErrorBox message={error} />

      <div className="grid grid-cols-4 gap-1 rounded-xl border border-line bg-hair p-1">
        {(["setup", "rosters", "schedule", "more"] as const).map((k) => (
          <button
            key={k}
            type="button"
            onClick={() => setTab(k)}
            className={`min-h-11 rounded-lg text-sm font-semibold ${tab === k ? "bg-brand text-white" : "text-muted"}`}
          >
            {tr(TAB_LABEL[k])}
          </button>
        ))}
      </div>

      {tab === "rosters" && <RostersSection competition={competition} teams={teams.data ?? []} onTeamsChanged={teams.reload} />}
      {tab === "more" && <MoreSection competition={competition} teams={teams.data ?? []} onChanged={setCompetition} />}
      {tab === "setup" ? (
        <div className="grid gap-5 lg:grid-cols-2 lg:items-start">
          <TeamsSection competition={competition} teams={teams.data ?? []} onChange={teams.reload} />
          <section className="space-y-2">
            <h2 className="font-display text-lg font-bold">{tr("Стадии")}</h2>
            {competition.stages.map((stage) => (
              <StageCard
                key={stage.id}
                stage={stage}
                teams={teams.data ?? []}
                hasSchedule={stageHasRounds(`/api/stages/${stage.id}`)}
                t={t}
                onGenerated={() => {
                  bump();
                  setTab("schedule");
                }}
              />
            ))}
          </section>
        </div>
      ) : (
        tab === "schedule" &&
        competition.stages.map((stage) => (
          <section key={stage.id} className="space-y-2">
            <h2 className="font-display text-lg font-bold">{stage.name}</h2>
            <StageSchedule
              stage={stage}
              teams={teams.data ?? []}
              venues={venues.data ?? []}
              lang={lang}
              t={t}
              onAddVenue={addVenue}
              version={version}
              leagueSlug={competition.league.slug}
            />
          </section>
        ))
      )}
    </main>
  );
}
