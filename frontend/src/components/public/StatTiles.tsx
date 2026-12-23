// Big numbers under a hero header
export function StatTiles({ items }: { items: [string, string | number][] }) {
  return (
    <dl className="grid auto-cols-fr grid-flow-col border-t border-white/15 bg-black/15 text-center">
      {items.map(([label, value]) => (
        <div key={label} className="flex min-w-0 flex-col-reverse px-1 py-3">
          <dt className="truncate text-[11px] text-white/80 sm:text-xs">{label}</dt>
          <dd className="font-display text-xl font-bold tabular-nums text-accent sm:text-2xl">{value}</dd>
        </div>
      ))}
    </dl>
  );
}
