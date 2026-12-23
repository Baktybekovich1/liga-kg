import { trFor } from "@/lib/admin-i18n-server";
import { apiGet } from "@/lib/api-server";

type Entry = {
  id: string;
  actorType: string;
  actorLabel: string | null;
  entityClass: string;
  entityId: string;
  action: string;
  changes: Record<string, [unknown, unknown]>;
  reason: string | null;
  createdAt: string;
  leagueSlug: string | null;
};

const ACTION: Record<string, string> = { create: "создал", update: "изменил", archive: "удалил", restore: "восстановил", delete: "убрал" };

function short(v: unknown): string {
  if (v === null || v === undefined) return "—";
  if (typeof v === "object") return "id" in (v as object) ? `#${(v as { id: unknown }).id}` : JSON.stringify(v);
  return String(v);
}

// Who changed what and when (admins see their league, the super admin sees everything)
export default async function AuditLogPage(props: PageProps<"/[lang]/admin/[league]/log">) {
  const { lang, league } = await props.params;
  const tr = trFor(lang);
  const page = Number((await props.searchParams).page ?? 1);
  const leagueRow = await apiGet<{ id: number }>(`/api/leagues/${encodeURIComponent(league)}`);
  const entries = await apiGet<Entry[]>(`/api/audit_logs?league=${leagueRow.id}&page=${page}`);

  return (
    <main className="space-y-3">
      <h1 className="font-display text-xl font-bold">{tr("Журнал правок")}</h1>
      <ul className="grid gap-3 lg:grid-cols-2">
        {entries.map((e) => (
          <li key={e.id} className="card p-3 text-sm">
            <div className="flex justify-between gap-2 text-xs text-muted">
              <span>{new Date(e.createdAt).toLocaleString("ru-RU")}</span>
              <span>{tr(e.actorType === "referee" ? "судья" : e.actorType === "user" ? "админ" : "система")}</span>
            </div>
            <div className="font-medium">
              {e.actorLabel ?? "—"} {tr(ACTION[e.action] ?? e.action)} {e.entityClass} #{e.entityId}
            </div>
            {e.reason && (
              <div className="text-[#7a4b00]">
                {tr("Причина")}: {e.reason}
              </div>
            )}
            <ul className="mt-1 text-xs text-muted">
              {Object.entries(e.changes)
                .slice(0, 6)
                .map(([field, [from, to]]) => (
                  <li key={field} className="break-all">
                    {field}: {short(from)} → {short(to)}
                  </li>
                ))}
            </ul>
          </li>
        ))}
      </ul>
      {entries.length === 50 && (
        <a href={`?page=${page + 1}`} className="block min-h-12 rounded-xl bg-card py-3 text-center ring-1 ring-line">
          {tr("Дальше")}
        </a>
      )}
    </main>
  );
}
