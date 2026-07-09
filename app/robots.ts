import type { MetadataRoute } from "next";
import { siteUrl } from "@/lib/site";

export default function robots(): MetadataRoute.Robots {
  const base = siteUrl();
  return {
    rules: [
      {
        userAgent: "*",
        allow: "/",
        // Keep private/admin/auth-only surfaces out of search results.
        disallow: ["/admin", "/api/", "/saved"],
      },
    ],
    sitemap: `${base}/sitemap.xml`,
    host: base,
  };
}
