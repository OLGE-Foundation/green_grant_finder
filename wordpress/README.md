# Green Grant Finder for WordPress

`olge-grant-finder/` is the plugin that draws the finder inside an ol-ge.org page with the shortcode `[olge_grant_finder]`. It has no build step. It replaces the Next.js alpha in this repository.

- Data lives in Supabase, in the private schema `gf` (`supabase/migrations/20261223000001_grant_finder_v2.sql`). WordPress calls one function, `public.gf_api`, with a secret token. The token's SHA-256 is stored in `gf.config` under `token_sha256`, and the token itself only in the WordPress option `olge_gf_settings`. Browsers never see it.
- Two jobs run through WP-Cron. `olge_gf_daily_finder` looks for new grants on Grants.gov and the EU Funding & Tenders Portal once a day. `olge_gf_check_links` runs hourly and checks each grant's link once a day; its requests also keep the free Supabase project from being paused.
- Visitors can save grants with a free account. They sign in with a one-time emailed link, and only hashes of the link and session keys are stored.
- Grants, activity and settings are under **Grant Finder** in the WordPress admin.
- `tests/e2e.js` runs the whole flow in a browser against a test site. `PART=layout` checks the page widths.
