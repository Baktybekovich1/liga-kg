"use client";

import { useEffect } from "react";

// Big, thumb-friendly controls for the phone-first admin

export function Button({
  variant = "primary",
  className = "",
  ...props
}: React.ButtonHTMLAttributes<HTMLButtonElement> & { variant?: "primary" | "secondary" | "danger" | "ghost" }) {
  const styles = {
    primary: "bg-neutral-900 text-white disabled:bg-neutral-400",
    secondary: "bg-white text-neutral-900 ring-1 ring-neutral-300 disabled:text-neutral-400",
    danger: "bg-red-600 text-white disabled:bg-red-300",
    ghost: "text-neutral-700",
  }[variant];
  return (
    <button
      {...props}
      className={`min-h-12 rounded-xl px-4 text-base font-semibold transition active:scale-[0.98] ${styles} ${className}`}
    />
  );
}

export function Field({ label, hint, children }: { label: string; hint?: string; children: React.ReactNode }) {
  return (
    <label className="block space-y-1.5">
      <span className="text-sm font-medium text-neutral-700">{label}</span>
      {children}
      {hint && <span className="block text-xs text-neutral-500">{hint}</span>}
    </label>
  );
}

export const inputClass =
  "block min-h-12 w-full rounded-xl border-0 bg-white px-4 text-base ring-1 ring-neutral-300 focus:ring-2 focus:ring-neutral-900 focus:outline-none";

export function TextInput(props: React.InputHTMLAttributes<HTMLInputElement>) {
  return <input {...props} className={`${inputClass} ${props.className ?? ""}`} />;
}

export function Select(props: React.SelectHTMLAttributes<HTMLSelectElement>) {
  return <select {...props} className={`${inputClass} appearance-none ${props.className ?? ""}`} />;
}

// − value + : no keyboard needed for small numbers
export function Stepper({
  value,
  onChange,
  min = 0,
  max = 99,
  label,
}: {
  value: number;
  onChange: (v: number) => void;
  min?: number;
  max?: number;
  label?: string;
}) {
  return (
    <div className="flex items-center justify-between gap-3 rounded-xl bg-white p-2 ring-1 ring-neutral-300">
      {label && <span className="pl-2 text-sm font-medium">{label}</span>}
      <div className="flex items-center gap-2">
        <button
          type="button"
          aria-label="−"
          onClick={() => onChange(Math.max(min, value - 1))}
          className="h-11 w-11 rounded-lg bg-neutral-100 text-xl font-bold active:bg-neutral-200"
        >
          −
        </button>
        <span className="w-8 text-center text-lg font-bold tabular-nums">{value}</span>
        <button
          type="button"
          aria-label="+"
          onClick={() => onChange(Math.min(max, value + 1))}
          className="h-11 w-11 rounded-lg bg-neutral-100 text-xl font-bold active:bg-neutral-200"
        >
          +
        </button>
      </div>
    </div>
  );
}

export function Toggle({ checked, onChange, label, hint }: { checked: boolean; onChange: (v: boolean) => void; label: string; hint?: string }) {
  return (
    <button
      type="button"
      role="switch"
      aria-checked={checked}
      onClick={() => onChange(!checked)}
      className="flex min-h-14 w-full items-center justify-between gap-4 rounded-xl bg-white px-4 py-3 text-left ring-1 ring-neutral-300"
    >
      <span>
        <span className="block text-base font-medium">{label}</span>
        {hint && <span className="block text-xs text-neutral-500">{hint}</span>}
      </span>
      <span className={`relative h-7 w-12 shrink-0 rounded-full transition ${checked ? "bg-green-600" : "bg-neutral-300"}`}>
        <span className={`absolute top-0.5 h-6 w-6 rounded-full bg-white shadow transition ${checked ? "left-[1.375rem]" : "left-0.5"}`} />
      </span>
    </button>
  );
}

// Segmented choice for 2–4 options
export function Choice<T extends string | number>({
  value,
  options,
  onChange,
}: {
  value: T;
  options: { value: T; label: string }[];
  onChange: (v: T) => void;
}) {
  return (
    <div className="grid gap-2" style={{ gridTemplateColumns: `repeat(${Math.min(options.length, 3)}, minmax(0, 1fr))` }}>
      {options.map((o) => (
        <button
          key={String(o.value)}
          type="button"
          onClick={() => onChange(o.value)}
          className={`min-h-12 rounded-xl px-3 text-sm font-semibold ring-1 ${
            o.value === value ? "bg-neutral-900 text-white ring-neutral-900" : "bg-white ring-neutral-300"
          }`}
        >
          {o.label}
        </button>
      ))}
    </div>
  );
}

// Bottom sheet: the main editing surface on phones
export function BottomSheet({ open, onClose, title, children }: { open: boolean; onClose: () => void; title: string; children: React.ReactNode }) {
  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && onClose();
    document.addEventListener("keydown", onKey);
    document.body.style.overflow = "hidden";
    return () => {
      document.removeEventListener("keydown", onKey);
      document.body.style.overflow = "";
    };
  }, [open, onClose]);

  if (!open) return null;
  return (
    <div className="fixed inset-0 z-50 flex items-end justify-center sm:items-center" role="dialog" aria-modal="true" aria-label={title}>
      <button type="button" aria-label="Закрыть" className="absolute inset-0 bg-black/40" onClick={onClose} />
      <div className="relative max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-neutral-50 p-4 pb-safe sm:rounded-3xl">
        <div className="mx-auto mb-3 h-1.5 w-10 rounded-full bg-neutral-300 sm:hidden" />
        <h2 className="mb-4 text-lg font-bold">{title}</h2>
        {children}
      </div>
    </div>
  );
}

export function ErrorBox({ message }: { message: string | null }) {
  if (!message) return null;
  return <p className="whitespace-pre-line rounded-xl bg-red-50 p-3 text-sm text-red-700">{message}</p>;
}

export function WarningBox({ items }: { items: string[] }) {
  if (items.length === 0) return null;
  return (
    <ul className="space-y-1 rounded-xl bg-amber-50 p-3 text-sm text-amber-800">
      {items.map((w) => (
        <li key={w}>⚠ {w}</li>
      ))}
    </ul>
  );
}
