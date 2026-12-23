import { notFound } from "next/navigation";
import { trFor } from "@/lib/admin-i18n-server";
import { apiGetOrNull } from "@/lib/api-server";
import type { League } from "@/lib/types";
import { LeagueNav } from "@/components/admin/LeagueNav";
import { Logo } from "@/components/ui/Logo";

// League name and sections above every page of one league
export default async function AdminLeagueLayout(props: LayoutProps<"/[lang]/admin/[league]">) {
  const { lang, league: slug } = await props.params;
  const tr = trFor(lang);
  const league = await apiGetOrNull<League>(`/api/leagues/${encodeURIComponent(slug)}`);
  if (!league) notFound();
  const base = `/${lang}/admin/${slug}`;

  return (
    <div className="space-y-5">
      <div className="-mx-4 -mt-4 border-b border-line bg-card lg:mx-0 lg:mt-0 lg:rounded-2xl lg:border">
        <div className="mx-auto max-w-5xl px-4 pt-4">
          <div className="flex items-center gap-3">
            <Logo src={league.logoUrl} name={league.name} size={36} color={league.primaryColor} />
            <span className="min-w-0 flex-1 truncate font-display text-lg font-bold">{league.name}</span>
            <a href={`/${lang}/${slug}`} className="flex min-h-10 shrink-0 items-center text-sm font-semibold text-brand-ink">
              {tr("На сайте")} ↗
            </a>
          </div>
          <LeagueNav
            base={base}
            items={[
              { path: "", label: tr("Турниры") },
              { path: "/news", label: tr("Новости") },
              { path: "/settings", label: tr("Настройки") },
              { path: "/log", label: tr("Журнал") },
            ]}
          />
        </div>
      </div>
      {props.children}
    </div>
  );
}
