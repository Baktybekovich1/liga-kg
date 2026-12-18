import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGetOrNull } from "@/lib/api-server";
import { getDict, isLocale } from "@/lib/i18n";
import { textOn } from "@/lib/format";
import type { League } from "@/lib/types";
import { Logo } from "@/components/ui/Logo";

// Each league has its own colors: injected as CSS variables for the whole subtree
export default async function LeagueLayout(props: LayoutProps<"/[lang]/[league]">) {
  const { lang, league: slug } = await props.params;
  if (!isLocale(lang)) notFound();
  const league = await apiGetOrNull<League>(`/api/leagues/${encodeURIComponent(slug)}`);
  if (!league) notFound();
  const t = getDict(lang);

  return (
    <div
      style={{ "--brand": league.primaryColor, "--brand-contrast": textOn(league.primaryColor) } as React.CSSProperties}
      className="min-h-screen"
    >
      <header className="bg-brand text-brand-contrast">
        <div className="mx-auto flex max-w-xl items-center gap-3 px-4 py-3">
          <Link href={`/${lang}/${league.slug}`} className="flex min-w-0 flex-1 items-center gap-3">
            <Logo src={league.logoUrl} name={league.name} size={36} />
            <span className="truncate text-lg font-bold">{league.name}</span>
          </Link>
          <Link href={`/${lang}`} className="shrink-0 rounded-lg bg-black/15 px-3 py-2 text-xs font-medium">
            {t.allLeagues}
          </Link>
        </div>
      </header>
      <div className="mx-auto max-w-xl">{props.children}</div>
    </div>
  );
}
