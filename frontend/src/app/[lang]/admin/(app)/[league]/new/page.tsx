import { notFound } from "next/navigation";
import { apiGet, apiGetOrNull } from "@/lib/api-server";
import { getDict } from "@/lib/i18n";
import type { Competition, League, Template } from "@/lib/types";
import { CompetitionWizard } from "@/components/admin/wizard/CompetitionWizard";

export default async function NewCompetitionPage(props: PageProps<"/[lang]/admin/[league]/new">) {
  const { lang, league: slug } = await props.params;
  const league = await apiGetOrNull<League>(`/api/leagues/${encodeURIComponent(slug)}`);
  if (!league) notFound();
  const [templates, competitions] = await Promise.all([
    apiGet<Template[]>(`/api/competition_templates?itemsPerPage=100`),
    apiGet<Competition[]>(`/api/competitions?league.slug=${encodeURIComponent(slug)}&itemsPerPage=100`),
  ]);

  return <CompetitionWizard lang={lang} t={getDict(lang)} league={league} templates={templates} competitions={competitions} />;
}
