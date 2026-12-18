import { ImageResponse } from "next/og";
import { loadMatch } from "@/lib/match";
import { formatDate, textOn } from "@/lib/format";
import { apiGetOrNull } from "@/lib/api-server";
import type { League } from "@/lib/types";

export const size = { width: 1200, height: 630 };
export const contentType = "image/png";
export const alt = "Матч";

// Preview card for WhatsApp / Telegram links: teams, score or date, league color
export default async function Image(props: { params: Promise<{ id: string; league: string }> }) {
  const { id, league } = await props.params;
  const [game, leagueRow] = await Promise.all([loadMatch(id), apiGetOrNull<League>(`/api/leagues/${encodeURIComponent(league)}`)]);
  const brand = leagueRow?.primaryColor ?? "#1f7a3a";
  const fg = textOn(brand);
  const name1 = game?.team1?.name ?? game?.placeholder1 ?? "?";
  const name2 = game?.team2?.name ?? game?.placeholder2 ?? "?";
  const hasScore = game && game.score1 !== null && game.score2 !== null && game.status !== "scheduled";
  const logo = (src: string | null | undefined, name: string) =>
    src ? (
      <img src={src} width={160} height={160} alt="" style={{ borderRadius: 80, background: "#fff" }} />
    ) : (
      <div style={{ width: 160, height: 160, borderRadius: 80, background: "#fff", color: brand, fontSize: 64, display: "flex", alignItems: "center", justifyContent: "center", fontWeight: 800 }}>
        {name.slice(0, 2).toUpperCase()}
      </div>
    );

  return new ImageResponse(
    (
      <div style={{ width: "100%", height: "100%", display: "flex", flexDirection: "column", background: brand, color: fg, padding: 60, justifyContent: "space-between" }}>
        <div style={{ display: "flex", alignItems: "center", justifyContent: "space-between" }}>
          {[{ n: name1, l: game?.team1?.team?.logoUrl }, null, { n: name2, l: game?.team2?.team?.logoUrl }].map((x, i) =>
            x ? (
              <div key={i} style={{ display: "flex", flexDirection: "column", alignItems: "center", width: 380, gap: 24 }}>
                {logo(x.l, x.n)}
                <div style={{ fontSize: 44, fontWeight: 700, textAlign: "center" }}>{x.n}</div>
              </div>
            ) : (
              <div key={i} style={{ fontSize: hasScore ? 140 : 72, fontWeight: 900, display: "flex" }}>
                {hasScore ? `${game!.score1}:${game!.score2}` : "vs"}
              </div>
            ),
          )}
        </div>
        <div style={{ fontSize: 34, opacity: 0.9, display: "flex", justifyContent: "center" }}>
          {[formatDate(game?.date ?? null), game?.effectiveVenue?.name].filter(Boolean).join(" · ") || " "}
        </div>
      </div>
    ),
    size,
  );
}
