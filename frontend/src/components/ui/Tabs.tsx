"use client";

import Link from "next/link";
import { useEffect, useRef } from "react";

// Link-based tabs: SSR friendly, every tab has its own URL
export function Tabs({ items, active }: { items: { key: string; label: string; href: string }[]; active: string }) {
  const nav = useRef<HTMLElement>(null);

  // On very narrow screens the row still scrolls: keep the open tab in view
  useEffect(() => {
    const el = nav.current;
    const current = el?.querySelector<HTMLElement>('[aria-current="page"]');
    if (el && current) el.scrollLeft = current.offsetLeft - (el.clientWidth - current.offsetWidth) / 2;
  }, [active]);

  return (
    <nav ref={nav} className="scroll-x sticky top-0 z-10 flex border-b border-neutral-200 bg-white min-[380px]:px-1 sm:gap-1 sm:px-2">
      {items.map((item) => (
        <Link
          key={item.key}
          href={item.href}
          scroll={false}
          aria-current={item.key === active ? "page" : undefined}
          className={`grow whitespace-nowrap border-b-2 px-1 py-3 text-center text-[13px] font-medium min-[380px]:px-1.5 sm:grow-0 sm:px-4 sm:text-sm ${
            item.key === active ? "border-brand text-neutral-900" : "border-transparent text-neutral-500"
          }`}
        >
          {item.label}
        </Link>
      ))}
    </nav>
  );
}
