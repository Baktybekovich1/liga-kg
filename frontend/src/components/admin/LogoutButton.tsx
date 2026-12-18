"use client";

import { useRouter } from "next/navigation";

export function LogoutButton({ lang, label }: { lang: string; label: string }) {
  const router = useRouter();
  return (
    <button
      type="button"
      className="rounded-lg bg-white/10 px-3 py-2"
      onClick={async () => {
        await fetch("/api/auth/logout", { method: "POST", credentials: "same-origin" });
        router.replace(`/${lang}/admin/login`);
      }}
    >
      {label}
    </button>
  );
}
