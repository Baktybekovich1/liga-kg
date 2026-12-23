import type { MetadataRoute } from "next";

// Installable PWA (referee protocol and the admin on the home screen)
export default function manifest(): MetadataRoute.Manifest {
  return {
    name: "Футбольные лиги",
    short_name: "Лиги",
    start_url: "/",
    display: "standalone",
    background_color: "#fbf1dc",
    theme_color: "#a01922",
    icons: [{ src: "/icon.svg", sizes: "any", type: "image/svg+xml" }],
  };
}
