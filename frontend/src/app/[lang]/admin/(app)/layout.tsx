import Link from "next/link";
import { redirect } from "next/navigation";
import { apiGetOrNull } from "@/lib/api-server";
import { getDict } from "@/lib/i18n";
import type { Me } from "@/lib/types";
import { LogoutButton } from "@/components/admin/LogoutButton";

// Protected admin shell. The token is checked server-side; an expired one goes through the login page's silent refresh.
export default async function AdminLayout(props: LayoutProps<"/[lang]/admin">) {
  const { lang } = await props.params;
  const me = await apiGetOrNull<Me>("/api/auth/me");
  if (!me) redirect(`/${lang}/admin/login`);
  const t = getDict(lang);

  return (
    <div className="min-h-screen">
      <header className="sticky top-0 z-20 bg-neutral-900 text-white">
        <div className="mx-auto flex max-w-xl items-center justify-between px-4 py-3">
          <Link href={`/${lang}/admin`} className="font-bold">
            {t.admin}
          </Link>
          <div className="flex items-center gap-3 text-sm">
            <span className="text-neutral-400">{me.displayName ?? me.username}</span>
            <LogoutButton lang={lang} label={t.logout} />
          </div>
        </div>
      </header>
      <div className="mx-auto max-w-xl px-4 pb-safe pt-4">{props.children}</div>
    </div>
  );
}
