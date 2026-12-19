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
    <main className="mx-auto max-w-xl px-4 pb-safe pt-6">
      <header className="mb-5 flex items-center justify-between">
        <h1 className="text-2xl font-bold">{t.leagues}</h1>
        <nav className="flex gap-1 text-sm">
          {(["ru", "ky"] as const).map((l) => (
            <Link key={l} href={`/${l}`} className={`rounded-lg px-2 py-1 ${l === lang ? "bg-neutral-900 text-white" : "text-neutral-500"}`}>
              {l.toUpperCase()}
            </Link>
          ))}
        </nav>
      </header>
      {leagues.length === 0 ? (
        <p className="rounded-2xl bg-white p-6 text-center text-neutral-500">{t.noLeagues}</p>
      ) : (
        <ul className="grid grid-cols-2 gap-3">
          {leagues.map((league) => (
            <li key={league.slug}>
              <Link
                href={`/${lang}/${league.slug}`}
                className="flex h-full flex-col items-center gap-3 rounded-2xl bg-white p-4 text-center shadow-sm active:scale-[0.98]"
                style={{ borderTop: `4px solid ${league.primaryColor}` }}
              >
                <Logo src={league.logoUrl} name={league.name} size={56} />
                <span className="text-sm font-semibold leading-tight">{league.name}</span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </main>
  );
}
