import { redirect } from "next/navigation";
import { apiGet } from "@/lib/api-server";
import type { League, Me } from "@/lib/types";
import { AdminsManager } from "@/components/admin/platform/AdminsManager";

export default async function AdminsPage(props: PageProps<"/[lang]/admin/platform/admins">) {
  const { lang } = await props.params;
  const me = await apiGet<Me>("/api/auth/me");
  if (!me.superAdmin) redirect(`/${lang}/admin`);
  const leagues = await apiGet<League[]>("/api/leagues?itemsPerPage=200");
  return <AdminsManager leagues={leagues.map((l) => ({ slug: l.slug, name: l.name }))} />;
}
