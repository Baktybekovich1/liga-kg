"use client";

import { useCallback } from "react";
import { useParams } from "next/navigation";
import { kyAdmin } from "./admin-i18n-ky";

/**
 * Admin/referee UI translation. Keys are the Russian source strings (the default language),
 * so a missing Kyrgyz translation simply shows Russian.
 */
export function translate(lang: string | undefined, ru: string): string {
  return lang === "ky" ? (kyAdmin[ru] ?? ru) : ru;
}

export function useTr(): (ru: string) => string {
  const params = useParams<{ lang?: string }>();
  const lang = params?.lang ?? (typeof window !== "undefined" ? (localStorage.getItem("lang") ?? "ru") : "ru");
  // Stable per language, so it can sit in effect dependency lists
  return useCallback((ru: string) => translate(lang, ru), [lang]);
}
