import type { Dict } from "@/lib/i18n";

const STYLE: Record<string, string> = { W: "bg-green-700", D: "bg-[#8a6d3b]", L: "bg-red-700" };

// Last five results, newest on the right
export function FormBadges({ form, t }: { form: string[]; t: Dict }) {
  if (form.length === 0) return <span className="text-muted">–</span>;
  return (
    <span className="inline-flex gap-1">
      {form.slice(-5).map((r, i) => (
        <span key={i} className={`flex h-5 w-5 items-center justify-center rounded text-[10px] font-bold text-white ${STYLE[r] ?? "bg-muted"}`}>
          {t.formLetter[r] ?? r}
        </span>
      ))}
    </span>
  );
}
