"use client";

import { useEffect, useRef } from "react";

// Horizontally scrolling row of links that keeps the open one (aria-current) in view
export function ScrollNav({ active, className, label, children }: { active: string; className?: string; label?: string; children: React.ReactNode }) {
  const nav = useRef<HTMLElement>(null);

  useEffect(() => {
    const el = nav.current;
    const current = el?.querySelector<HTMLElement>("[aria-current]");
    if (el && current) el.scrollLeft = current.offsetLeft - (el.clientWidth - current.offsetWidth) / 2;
  }, [active]);

  return (
    <nav ref={nav} aria-label={label} className={`scroll-x relative ${className ?? ""}`}>
      {children}
    </nav>
  );
}
