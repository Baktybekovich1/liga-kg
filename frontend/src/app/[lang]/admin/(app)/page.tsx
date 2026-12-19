import Link from "next/link";
import { redirect } from "next/navigation";
import { trFor } from "@/lib/admin-i18n-server";
import { apiGet } from "@/lib/api-server";
import type { League, Me } from "@/lib/types";

// Leagues this admin manages; the super admin sees all of them
export default async function AdminHome(props: PageProps<"/[lang]/admin">) {
  const { lang } = await props.params;
  const tr = trFor(lang);
  const me = await apiGet<Me>("/api/auth/me");
  const leagues = me.superAdmin ? await apiGet<League[]>("/api/leagues?itemsPerPage=200") : me.leagues;
  if (!me.superAdmin && leagues.length === 1) {
    redirect(`/${lang}/admin/${leagues[0].slug}`);
  }

  return (
    <main className="space-y-3">
      <h1 className="text-xl font-bold">{tr("Лиги")}</h1>
      {me.superAdmin && (
        <div className="grid grid-cols-2 gap-2">
          <Link href={`/${lang}/admin/platform/leagues`} className="flex min-h-12 items-center justify-center rounded-xl bg-neutral-900 font-semibold text-white">
            {tr("+ Новая лига")}
          </Link>
          <Link href={`/${lang}/admin/platform/admins`} className="flex min-h-12 items-center justify-center rounded-xl bg-white font-semibold ring-1 ring-neutral-300">
            {tr("Админы")}
          </Link>
          <Link href={`/${lang}/admin/platform/templates`} className="col-span-2 flex min-h-12 items-center justify-center rounded-xl bg-white font-semibold ring-1 ring-neutral-300">
            {tr("Шаблоны Instagram")}
          </Link>
        </div>
      )}
      <ul className="space-y-2">
        {leagues.map((l) => (
          <li key={l.slug}>
            <Link href={`/${lang}/admin/${l.slug}`} className="flex min-h-14 items-center rounded-2xl bg-white px-4 font-semibold shadow-sm">
              {l.name}
              {"status" in l && l.status === "draft" && <span className="ml-2 rounded bg-neutral-200 px-1.5 text-xs font-normal">{tr("черновик")}</span>}
            </Link>
          </li>
        ))}
      </ul>
    </main>
  );
}
