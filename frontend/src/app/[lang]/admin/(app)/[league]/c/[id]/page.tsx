import { notFound } from "next/navigation";
import { apiGetOrNull } from "@/lib/api-server";
import { getDict } from "@/lib/i18n";
import type { Competition } from "@/lib/types";
import { CompetitionDashboard } from "@/components/admin/dashboard/CompetitionDashboard";

export default async function CompetitionAdminPage(props: PageProps<"/[lang]/admin/[league]/c/[id]">) {
  const { lang, league, id } = await props.params;
  const competition = await apiGetOrNull<Competition>(`/api/competitions/${encodeURIComponent(id)}`);
  if (!competition || competition.league.slug !== league) notFound();

  return <CompetitionDashboard lang={lang} t={getDict(lang)} initial={competition} />;
}
