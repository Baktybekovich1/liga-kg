"use client";

import { useEffect, useRef } from "react";
import { useRouter } from "next/navigation";

// Mercure hub URL as seen by the browser (nginx serves it on the same origin in production)
const HUB = process.env.NEXT_PUBLIC_MERCURE_URL ?? "/.well-known/mercure";

/**
 * Subscribes to live updates and re-renders the server page (table, score) when something changes.
 * Refreshes are throttled so a burst of events costs one request on a slow mobile network.
 */
export function LiveRefresh({ topics }: { topics: string[] }) {
  const router = useRouter();
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const key = topics.join("|");

  useEffect(() => {
    if (typeof EventSource === "undefined") return;
    const url = new URL(HUB, window.location.origin);
    // Mercure 1.x subscribe parameter (older hubs used "topic")
    key.split("|").forEach((t) => url.searchParams.append("match", t));
    const source = new EventSource(url);
    source.onmessage = () => {
      if (timer.current) return;
      timer.current = setTimeout(() => {
        timer.current = null;
        router.refresh();
      }, 1500);
    };
    return () => {
      source.close();
      if (timer.current) clearTimeout(timer.current);
    };
  }, [key, router]);

  return null;
}
