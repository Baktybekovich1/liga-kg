import { getDict } from "@/lib/i18n";
import { LoginForm } from "@/components/admin/LoginForm";

export default async function LoginPage(props: PageProps<"/[lang]/admin/login">) {
  const { lang } = await props.params;
  const next = (await props.searchParams).next;
  return <LoginForm lang={lang} t={getDict(lang)} next={typeof next === "string" ? next : `/${lang}/admin`} />;
}
