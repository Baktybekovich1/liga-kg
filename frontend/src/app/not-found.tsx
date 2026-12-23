import { headers } from "next/headers";
import Link from "next/link";
import { defaultLocale, getDict } from "@/lib/i18n";

export default async function NotFound() {
  const lang = (await headers()).get("x-locale") ?? defaultLocale;
  const t = getDict(lang);
  return (
    <main className="mx-auto flex min-h-[70vh] max-w-md flex-col justify-center p-4 text-center">
      <div className="hero space-y-4 pt-8">
        <p className="font-display text-7xl font-extrabold leading-none text-accent">404</p>
        <h1 className="font-display text-xl font-bold">{t.notFound}</h1>
        <Link href={`/${lang}`} className="inline-flex min-h-12 items-center rounded-xl bg-accent px-6 font-semibold text-accent-ink">
          {t.toLeagues}
        </Link>
        <div className="pulse" aria-hidden />
      </div>
    </main>
  );
}
