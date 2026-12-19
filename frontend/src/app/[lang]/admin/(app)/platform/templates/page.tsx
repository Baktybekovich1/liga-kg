import { redirect } from "next/navigation";
import { apiGet } from "@/lib/api-server";
import type { Me } from "@/lib/types";
import { TemplatesManager } from "@/components/admin/social/TemplatesManager";

// Instagram templates are uploaded by the super admin only; leagues choose from them
export default async function TemplatesPage(props: PageProps<"/[lang]/admin/platform/templates">) {
  const { lang } = await props.params;
  const me = await apiGet<Me>("/api/auth/me");
  if (!me.superAdmin) redirect(`/${lang}/admin`);
  return <TemplatesManager />;
}
