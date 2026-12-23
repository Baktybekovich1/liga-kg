/* eslint-disable @next/next/no-img-element */
import { textOn } from "@/lib/format";

// Team/league logo with an initials fallback on the team kit color. Plain <img> + lazy loading keeps pages light on slow networks.
export function Logo({ src, name, size = 32, color }: { src: string | null | undefined; name: string; size?: number; color?: string | null }) {
  if (src) {
    return (
      <img
        src={src}
        alt=""
        width={size}
        height={size}
        loading="lazy"
        className="shrink-0 rounded-full bg-white object-contain"
        style={{ width: size, height: size }}
      />
    );
  }
  const initials = name
    .split(/\s+/)
    .slice(0, 2)
    .map((w) => w[0])
    .join("")
    .toUpperCase();
  return (
    <span
      className={`inline-flex shrink-0 items-center justify-center rounded-full font-semibold ${color ? "" : "bg-neutral-200 text-neutral-600"}`}
      style={{ width: size, height: size, fontSize: size * 0.38, ...(color ? { background: color, color: textOn(color) } : {}) }}
      aria-hidden
    >
      {initials}
    </span>
  );
}
