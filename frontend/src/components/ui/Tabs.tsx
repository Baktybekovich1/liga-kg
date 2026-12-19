import Link from "next/link";

// Link-based tabs: SSR friendly, every tab has its own URL
export function Tabs({ items, active }: { items: { key: string; label: string; href: string }[]; active: string }) {
  return (
    <nav className="scroll-x sticky top-0 z-10 flex gap-1 border-b border-neutral-200 bg-white px-2">
      {items.map((item) => (
        <Link
          key={item.key}
          href={item.href}
          scroll={false}
          className={`whitespace-nowrap border-b-2 px-4 py-3 text-sm font-medium ${
            item.key === active ? "border-brand text-neutral-900" : "border-transparent text-neutral-500"
          }`}
        >
          {item.label}
        </Link>
      ))}
    </nav>
  );
}
