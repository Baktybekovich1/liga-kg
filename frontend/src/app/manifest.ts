import type { MetadataRoute } from "next";

// Installable PWA (referee protocol and the admin on the home screen)
export default function manifest(): MetadataRoute.Manifest {
  return {
    name: "Футбольные лиги",
    short_name: "Лиги",
    start_url: "/",
    display: "standalone",
    background_color: "#f5f5f5",
    theme_color: "#1f7a3a",
    icons: [{ src: "/icon.svg", sizes: "any", type: "image/svg+xml" }],
  };
}
