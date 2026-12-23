import Link from "next/link";
import { ScrollNav } from "./ScrollNav";

// Link-based tabs: SSR friendly, every tab has its own URL
export function Tabs({ items, active }: { items: { key: string; label: string; href: string }[]; active: string }) {
  return (
    <div className="sticky top-0 z-10 border-b border-line bg-card">
      <ScrollNav active={active} className="mx-auto flex max-w-6xl min-[380px]:px-1 sm:gap-1 sm:px-2">
        {items.map((item) => (
          <Link
            key={item.key}
            href={item.href}
            scroll={false}
            aria-current={item.key === active ? "page" : undefined}
            className={`grow whitespace-nowrap border-b-[3px] px-1 py-3 text-center text-[13px] font-medium min-[380px]:px-1.5 sm:grow-0 sm:px-4 sm:text-sm ${
              item.key === active ? "border-brand text-ink" : "border-transparent text-muted"
            }`}
          >
            {item.label}
          </Link>
        ))}
      </ScrollNav>
    </div>
  );
}
