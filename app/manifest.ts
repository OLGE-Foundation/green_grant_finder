import type { MetadataRoute } from "next";

export default function manifest(): MetadataRoute.Manifest {
  return {
    name: "Green Grant Finder",
    short_name: "Grant Finder",
    description:
      "Find approved green funding opportunities by sector, region, and eligibility.",
    start_url: "/",
    display: "standalone",
    background_color: "#f4f9f6",
    theme_color: "#059669",
    icons: [
      { src: "/icon.svg", type: "image/svg+xml", sizes: "any" },
      { src: "/apple-icon", type: "image/png", sizes: "180x180" },
    ],
  };
}
