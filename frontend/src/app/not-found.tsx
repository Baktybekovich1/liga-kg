import Link from "next/link";

export default function NotFound() {
  return (
    <main className="mx-auto flex min-h-screen max-w-md flex-col items-center justify-center gap-4 p-6 text-center">
      <p className="text-5xl">⚽</p>
      <h1 className="text-xl font-semibold">Страница не найдена</h1>
      <Link href="/ru" className="rounded-xl bg-neutral-900 px-5 py-3 text-white">
        К списку лиг
      </Link>
    </main>
  );
}
