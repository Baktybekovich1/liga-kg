import type { Metadata, Viewport } from "next";
import { headers } from "next/headers";
import "./globals.css";

export const metadata: Metadata = {
  title: { default: "Футбольные лиги", template: "%s · Футбольные лиги" },
  description: "Таблицы, календарь и результаты местных футбольных лиг",
};

// Mobile-first: no zoom tricks, proper safe-area handling
export const viewport: Viewport = {
  width: "device-width",
  initialScale: 1,
  viewportFit: "cover",
  themeColor: "#1f7a3a",
};

export default async function RootLayout({ children }: LayoutProps<"/">) {
  const lang = (await headers()).get("x-locale") ?? "ru";
  return (
    <html lang={lang} className="h-full antialiased">
      <body className="min-h-full bg-neutral-100 text-neutral-900">{children}</body>
    </html>
  );
}
