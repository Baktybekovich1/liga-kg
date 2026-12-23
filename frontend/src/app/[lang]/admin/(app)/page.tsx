import Link from "next/link";
import { redirect } from "next/navigation";
import { trFor } from "@/lib/admin-i18n-server";
import { apiGet } from "@/lib/api-server";
import type { League, Me } from "@/lib/types";
import { Logo } from "@/components/ui/Logo";

// Leagues this admin manages; the super admin sees all of them
export default async function AdminHome(props: PageProps<"/[lang]/admin">) {
  const { lang } = await props.params;
  const tr = trFor(lang);
  const me = await apiGet<Me>("/api/auth/me");
  const leagues: (Me["leagues"][number] & Partial<League>)[] = me.superAdmin ? await apiGet<League[]>("/api/leagues?itemsPerPage=200") : me.leagues;
  if (!me.superAdmin && leagues.length === 1) {
    redirect(`/${lang}/admin/${leagues[0].slug}`);
  }

  return (
    <main className="space-y-4">
      <h1 className="font-display text-xl font-bold">{tr("Лиги")}</h1>
      {me.superAdmin && (
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
          <Link href={`/${lang}/admin/platform/leagues`} className="flex min-h-12 items-center justify-center rounded-xl bg-brand font-semibold text-white">
            {tr("+ Новая лига")}
          </Link>
          <Link href={`/${lang}/admin/platform/admins`} className="flex min-h-12 items-center justify-center rounded-xl bg-card font-semibold ring-1 ring-line">
            {tr("Админы")}
          </Link>
          <Link
            href={`/${lang}/admin/platform/templates`}
            className="col-span-2 flex sm:col-span-1 min-h-12 items-center justify-center rounded-xl bg-card font-semibold ring-1 ring-line"
          >
            {tr("Шаблоны Instagram")}
          </Link>
        </div>
      )}
      <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {leagues.map((l) => (
          <li key={l.slug}>
            <Link href={`/${lang}/admin/${l.slug}`} className="card flex min-h-16 items-center gap-3 px-4 font-semibold active:bg-hair">
              <Logo src={l.logoUrl} name={l.name} size={36} color={l.primaryColor ?? "#a01922"} />
              {l.name}
              {l.status === "draft" && <span className="ml-2 rounded bg-hair px-1.5 text-xs font-normal">{tr("черновик")}</span>}
            </Link>
          </li>
        ))}
      </ul>
    </main>
  );
}
