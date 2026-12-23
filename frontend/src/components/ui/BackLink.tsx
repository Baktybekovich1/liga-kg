import Link from "next/link";

export function BackLink({ href, children }: { href: string; children: React.ReactNode }) {
  return (
    <Link href={href} className="-mb-1 -mt-2 flex min-h-10 w-fit items-center text-sm text-muted">
      ← {children}
    </Link>
  );
}
