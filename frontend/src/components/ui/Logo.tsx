/* eslint-disable @next/next/no-img-element */
// Team/league logo with an initials fallback. Plain <img> + lazy loading keeps pages light on slow networks.
export function Logo({ src, name, size = 32 }: { src: string | null | undefined; name: string; size?: number }) {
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
      className="inline-flex shrink-0 items-center justify-center rounded-full bg-neutral-200 font-semibold text-neutral-600"
      style={{ width: size, height: size, fontSize: size * 0.38 }}
      aria-hidden
    >
      {initials}
    </span>
  );
}
