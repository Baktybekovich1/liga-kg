"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";

// Anything that is not a section of its own (competition, wizard, protocol) belongs to "Competitions"
export function LeagueNav({ base, items }: { base: string; items: { path: string; label: string }[] }) {
  const pathname = usePathname();
  const active = items.find((i) => i.path && pathname.startsWith(base + i.path))?.path ?? "";
  return (
    <nav className="-mx-1 mt-1 flex sm:gap-2">
      {items.map((i) => (
        <Link
          key={i.path}
          href={base + i.path}
          aria-current={i.path === active ? "page" : undefined}
          className={`grow whitespace-nowrap border-b-[3px] px-1 py-3 text-center text-sm font-medium sm:grow-0 sm:px-4 ${
            i.path === active ? "border-brand text-ink" : "border-transparent text-muted"
          }`}
        >
          {i.label}
        </Link>
      ))}
    </nav>
  );
}
