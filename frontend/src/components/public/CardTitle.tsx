import Link from "next/link";

export function CardTitle({ title, meta, href, link }: { title: string; meta?: string | null; href?: string; link?: string }) {
  return (
    <div className="flex min-h-12 items-baseline gap-2 border-l-[5px] border-accent py-3 pl-3 pr-4">
      {/* Long date and venue wrap under the title, not into a narrow column */}
      <div className="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2">
        <h2 className="font-display font-bold leading-tight">{title}</h2>
        {meta && <span className="text-xs text-muted">{meta}</span>}
      </div>
      {href && link && (
        <Link href={href} className="-my-3 shrink-0 py-3 text-sm font-semibold text-brand-ink">
          {link}
        </Link>
      )}
    </div>
  );
}
