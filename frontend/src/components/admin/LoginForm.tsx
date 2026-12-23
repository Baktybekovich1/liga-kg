"use client";

import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import type { Dict } from "@/lib/i18n";
import { Button, ErrorBox, Field, TextInput } from "@/components/ui/controls";

export function LoginForm({ lang, t, next }: { lang: string; t: Dict; next: string }) {
  const router = useRouter();
  const [username, setUsername] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  // Only same-site relative paths are allowed as redirect target
  const target = next.startsWith("/") && !next.startsWith("//") ? next : `/${lang}/admin`;

  // Silent re-login when the access token expired but the refresh cookie is still valid
  useEffect(() => {
    fetch("/api/auth/refresh", { method: "POST", credentials: "same-origin" }).then((r) => {
      if (r.ok) router.replace(target);
    });
  }, [router, target]);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    const res = await fetch("/api/auth/login", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ username, password }),
      credentials: "same-origin",
    });
    setBusy(false);
    if (!res.ok) {
      setError(t.loginError);
      return;
    }
    router.replace(target);
    router.refresh();
  }

  return (
    <main className="mx-auto flex min-h-screen max-w-md flex-col justify-center gap-4 p-4">
      <div className="hero pt-6 text-center">
        <h1 className="font-display text-2xl font-bold">{t.siteTitle}</h1>
        <p className="mb-3 mt-1 text-sm text-white/85">{t.admin}</p>
        <div className="pulse" aria-hidden />
      </div>
      <form onSubmit={submit} className="card space-y-4 p-4 sm:p-6">
        <Field label={t.username}>
          <TextInput autoComplete="username" autoCapitalize="none" value={username} onChange={(e) => setUsername(e.target.value)} required />
        </Field>
        <Field label={t.password}>
          <TextInput type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required />
        </Field>
        <ErrorBox message={error} />
        <Button type="submit" disabled={busy} className="w-full">
          {t.login}
        </Button>
      </form>
    </main>
  );
}
