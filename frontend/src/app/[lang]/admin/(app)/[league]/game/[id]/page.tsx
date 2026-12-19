import { ProtocolApp } from "@/components/protocol/ProtocolApp";

// Admin enters or fixes the protocol when the referee could not (journaled with a reason after closing)
export default async function AdminGameProtocolPage(props: PageProps<"/[lang]/admin/[league]/game/[id]">) {
  const { id } = await props.params;
  return (
    <div className="-mx-4">
      <ProtocolApp apiBase={`/api/games/${encodeURIComponent(id)}/protocol`} admin />
    </div>
  );
}
