-- Phase 5: one-click email unsubscribe
--
-- Each alert_preferences row gets a stable, unguessable token. The weekly digest
-- embeds it in a List-Unsubscribe link so recipients can opt out from the email
-- without logging in. Unsubscribing simply flips `enabled` to false.

alter table public.alert_preferences
  add column if not exists unsubscribe_token uuid not null default gen_random_uuid();

create unique index if not exists alert_preferences_unsubscribe_token_key
  on public.alert_preferences (unsubscribe_token);
