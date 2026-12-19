import type { Metadata } from "next";
import { ProtocolApp } from "@/components/protocol/ProtocolApp";

export const metadata: Metadata = {
  title: "Протокол матча",
  
  robots: { index: false, follow: false },
};

// Referee app: the one-time token from the link is the only credential
export default async function RefereePage(props: PageProps<"/ref/[token]">) {
  const { token } = await props.params;
  return <ProtocolApp apiBase={`/api/referee/${encodeURIComponent(token)}`} />;
}
