import { headers } from "next/headers";
import Link from "next/link";
import { defaultLocale, getDict } from "@/lib/i18n";

export default async function NotFound() {
  const lang = (await headers()).get("x-locale") ?? defaultLocale;
  const t = getDict(lang);
  return (
    <main className="mx-auto flex min-h-screen max-w-md flex-col items-center justify-center gap-4 p-6 text-center">
      <p className="text-5xl">⚽</p>
      <h1 className="text-xl font-semibold">{t.notFound}</h1>
      <Link href={`/${lang}`} className="rounded-xl bg-neutral-900 px-5 py-3 text-white">
        {t.toLeagues}
      </Link>
    </main>
  );
}
