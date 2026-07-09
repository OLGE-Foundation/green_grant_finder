/**
 * Canonical public base URL — used for SEO (sitemap, robots, canonical + OG
 * links) and for building absolute links inside emails.
 *
 * Set NEXT_PUBLIC_SITE_URL to your real address in the deployment environment
 * (e.g. https://your-app.vercel.app or a custom domain). Falls back to the
 * Vercel-provided deployment URL, then a placeholder so nothing crashes locally.
 */
export function siteUrl(): string {
  const explicit = process.env.NEXT_PUBLIC_SITE_URL?.trim();
  const vercel = process.env.VERCEL_URL?.trim();
  const raw =
    explicit ||
    (vercel ? `https://${vercel}` : "") ||
    "https://green-grant-finder.vercel.app";
  return raw.replace(/\/+$/, "");
}
