import { redirect } from "next/navigation";
import { apiGet } from "@/lib/api-server";
import type { Me } from "@/lib/types";
import { NewLeagueForm } from "@/components/admin/platform/NewLeagueForm";

// Only the super admin creates leagues; a new league starts as a draft
export default async function NewLeaguePage(props: PageProps<"/[lang]/admin/platform/leagues">) {
  const { lang } = await props.params;
  const me = await apiGet<Me>("/api/auth/me");
  if (!me.superAdmin) redirect(`/${lang}/admin`);
  return <NewLeagueForm lang={lang} />;
}
