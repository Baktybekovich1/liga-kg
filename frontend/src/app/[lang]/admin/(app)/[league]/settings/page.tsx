import { notFound } from "next/navigation";
import { apiGetOrNull } from "@/lib/api-server";
import type { League } from "@/lib/types";
import { LeagueSettings } from "@/components/admin/platform/LeagueSettings";

export default async function LeagueSettingsPage(props: PageProps<"/[lang]/admin/[league]/settings">) {
  const { lang, league: slug } = await props.params;
  const league = await apiGetOrNull<League>(`/api/leagues/${encodeURIComponent(slug)}`);
  if (!league) notFound();
  return <LeagueSettings lang={lang} initial={league} />;
}
