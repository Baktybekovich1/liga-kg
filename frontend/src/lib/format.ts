// Small display helpers shared by public and admin pages

export function formatDate(date: string | null, locale = "ru"): string | null {
  if (!date) return null;
  const d = new Date(date.slice(0, 10) + "T00:00:00");
  return d.toLocaleDateString(locale === "ky" ? "ky-KG" : "ru-RU", { day: "numeric", month: "short", weekday: "short" });
}

// "21 год", "23 года", "25 лет"; Kyrgyz has a single form
export function formatAge(age: number, locale = "ru"): string {
  if (locale === "ky") return `${age} жаш`;
  const forms: Record<string, string> = { one: "год", few: "года", many: "лет" };
  return `${age} ${forms[new Intl.PluralRules("ru").select(age)] ?? "лет"}`;
}

export function formatTime(time: string | null): string | null {
  if (!time) return null;
  // API returns full ISO datetime for TIME columns: keep HH:MM
  const m = time.match(/T?(\d{2}:\d{2})/);
  return m ? m[1] : null;
}

export function roundLabel(round: { number: number; name: string | null }, word: string): string {
  return round.name ?? `${word} ${round.number}`;
}

// Picks a readable text color for a kit/brand background
export function textOn(hex: string): string {
  const v = hex.replace("#", "");
  const r = parseInt(v.slice(0, 2), 16);
  const g = parseInt(v.slice(2, 4), 16);
  const b = parseInt(v.slice(4, 6), 16);
  return (r * 299 + g * 587 + b * 114) / 1000 > 150 ? "#111111" : "#ffffff";
}

// League color used as text on a light card: light colors are darkened
export function brandInk(hex: string): string {
  return textOn(hex) === "#ffffff" ? hex : `color-mix(in srgb, ${hex} 45%, black)`;
}

export function youtubeId(url: string | null): string | null {
  if (!url) return null;
  const m = url.match(/(?:youtu\.be\/|youtube\.com\/(?:watch\?v=|live\/|embed\/|shorts\/))([\w-]{11})/);
  return m ? m[1] : null;
}
