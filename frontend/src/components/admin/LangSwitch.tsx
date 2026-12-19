"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";

// RU / KY switch keeping the current admin page
export function LangSwitch({ lang }: { lang: string }) {
  const path = usePathname();
  const other = lang === "ky" ? "ru" : "ky";
  return (
    <Link href={path.replace(/^\/(ru|ky)(?=\/|$)/, `/${other}`)} className="rounded-lg bg-white/10 px-2 py-2 text-xs font-semibold uppercase">
      {other}
    </Link>
  );
}
