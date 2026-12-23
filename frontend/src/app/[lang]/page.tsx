import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGet } from "@/lib/api-server";
import { getDict, isLocale } from "@/lib/i18n";
import type { League } from "@/lib/types";
import { Logo } from "@/components/ui/Logo";

// Platform home: all published leagues as cards
export default async function LeaguesPage(props: PageProps<"/[lang]">) {
  const { lang } = await props.params;
  if (!isLocale(lang)) notFound();
  const t = getDict(lang);
  const leagues = await apiGet<League[]>("/api/leagues?status=published");

  return (
    <main className="min-h-screen bg-page text-ink">
      <div className="bg-[#6e0c15]">
        <div className="pulse" aria-hidden />
      </div>
      <div className="mx-auto max-w-6xl px-4 pb-safe pt-6">
        <header className="mb-5 flex items-center justify-between">
          <h1 className="font-display text-2xl font-bold">{t.leagues}</h1>
          <nav className="flex gap-1 text-sm">
            {(["ru", "ky"] as const).map((l) => (
              <Link key={l} href={`/${l}`} className={`rounded-lg px-2 py-1 ${l === lang ? "bg-ink text-page" : "text-muted"}`}>
                {l.toUpperCase()}
              </Link>
            ))}
          </nav>
        </header>
        {leagues.length === 0 ? (
          <p className="card p-6 text-center text-muted">{t.noLeagues}</p>
        ) : (
          <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            {leagues.map((league) => (
              <li key={league.slug}>
                <Link
                  href={`/${lang}/${league.slug}`}
                  className="flex h-full flex-col items-center gap-3 card p-4 text-center active:scale-[0.98]"
                  style={{ borderTop: `4px solid ${league.primaryColor}` }}
                >
                  <Logo src={league.logoUrl} name={league.name} size={56} color={league.primaryColor} />
                  <span className="text-sm font-semibold leading-tight">{league.name}</span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </div>
    </main>
  );
}
