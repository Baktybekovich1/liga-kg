import { kyAdmin } from "./admin-i18n-ky";

// Server components variant of the admin translator
export function trFor(lang: string): (ru: string) => string {
  return (ru: string) => (lang === "ky" ? (kyAdmin[ru] ?? ru) : ru);
}
