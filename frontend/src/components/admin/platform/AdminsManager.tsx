"use client";

import { useState } from "react";
import { useTr } from "@/lib/admin-i18n";
import { api, errorText } from "@/lib/api-client";
import { BottomSheet, Button, ErrorBox, Field, TextInput, Toggle } from "@/components/ui/controls";
import { useResource } from "@/components/admin/dashboard/useResource";

type AdminUser = { id: number; username: string; displayName: string | null; superAdmin: boolean; active: boolean; leagues: string[] };

// The super admin sets login + password and hands them over; one admin may run several leagues
export function AdminsManager({ leagues }: { leagues: { slug: string; name: string }[] }) {
  const tr = useTr();
  const users = useResource<AdminUser[]>("/api/admin-users");
  const [edit, setEdit] = useState<AdminUser | "new" | null>(null);
  const [username, setUsername] = useState("");
  const [displayName, setDisplayName] = useState("");
  const [password, setPassword] = useState("");
  const [selected, setSelected] = useState<string[]>([]);
  const [error, setError] = useState<string | null>(null);

  function open(u: AdminUser | "new") {
    setEdit(u);
    setError(null);
    setPassword("");
    setUsername(u === "new" ? "" : u.username);
    setDisplayName(u === "new" ? "" : (u.displayName ?? ""));
    setSelected(u === "new" ? [] : u.leagues);
  }

  async function save() {
    try {
      if (edit === "new") {
        await api("/api/admin-users", { method: "POST", body: { username, password, displayName: displayName || null, leagues: selected } });
      } else if (edit) {
        await api(`/api/admin-users/${edit.id}`, {
          method: "PATCH",
          body: { displayName: displayName || null, leagues: selected, ...(password ? { password } : {}) },
        });
      }
      setEdit(null);
      users.reload();
    } catch (e) {
      setError(errorText(e));
    }
  }

  return (
    <main className="space-y-3">
      <div className="flex items-center justify-between">
        <h1 className="font-display text-xl font-bold">{tr("Админы")}</h1>
        <Button className="min-h-10 text-sm" onClick={() => open("new")}>
          {tr("+ Админ")}
        </Button>
      </div>
      <ul className="divide-y divide-hair card">
        {(users.data ?? []).map((u) => (
          <li key={u.id}>
            <button
              type="button"
              onClick={() => open(u)}
              className={`flex min-h-14 w-full flex-col justify-center px-4 py-2 text-left ${u.active ? "" : "opacity-50"}`}
            >
              <span className="font-medium">
                {u.displayName ?? u.username} {u.superAdmin && <span className="text-xs text-[#8a5a00]">{tr("суперадмин")}</span>}
              </span>
              <span className="text-xs text-muted">
                {u.username} · {u.leagues.join(", ") || tr("без лиг")}
              </span>
            </button>
          </li>
        ))}
      </ul>
      {edit && (
        <BottomSheet open onClose={() => setEdit(null)} title={edit === "new" ? tr("Новый админ") : edit.username}>
          <div className="space-y-3">
            {edit === "new" && (
              <Field label={tr("Логин")}>
                <TextInput autoCapitalize="none" value={username} onChange={(e) => setUsername(e.target.value.toLowerCase())} />
              </Field>
            )}
            <Field label={tr("Имя")}>
              <TextInput value={displayName} onChange={(e) => setDisplayName(e.target.value)} />
            </Field>
            <Field label={edit === "new" ? tr("Пароль") : tr("Новый пароль (необязательно)")}>
              <TextInput value={password} onChange={(e) => setPassword(e.target.value)} />
            </Field>
            <p className="text-sm font-medium">{tr("Лиги")}</p>
            {leagues.map((l) => (
              <Toggle
                key={l.slug}
                label={l.name}
                checked={selected.includes(l.slug)}
                onChange={(on) => setSelected((s) => (on ? [...s, l.slug] : s.filter((x) => x !== l.slug)))}
              />
            ))}
            <ErrorBox message={error} />
            <Button className="w-full" onClick={save}>
              {tr("Сохранить")}
            </Button>
            {edit !== "new" && (
              <Button
                variant="ghost"
                className="w-full text-red-600"
                onClick={() =>
                  api(`/api/admin-users/${edit.id}`, { method: "PATCH", body: { active: !edit.active } }).then(() => (setEdit(null), users.reload()))
                }
              >
                {edit.active ? tr("Отключить доступ") : tr("Вернуть доступ")}
              </Button>
            )}
          </div>
        </BottomSheet>
      )}
    </main>
  );
}
