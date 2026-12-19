import { notFound } from "next/navigation";
import { apiGetOrNull } from "@/lib/api-server";
import type { League } from "@/lib/types";
import { NewsManager } from "@/components/admin/news/NewsManager";

export default async function AdminNewsPage(props: PageProps<"/[lang]/admin/[league]/news">) {
  const { league: slug } = await props.params;
  const league = await apiGetOrNull<League>(`/api/leagues/${encodeURIComponent(slug)}`);
  if (!league) notFound();
  return <NewsManager league={league} />;
}
