import { createAdminClient } from "@/lib/supabase/admin";

// One-click unsubscribe (RFC 8058). Email clients follow the List-Unsubscribe
// URL as a GET when the user clicks, or POST it automatically for one-click, so
// we handle both. The token is the only credential — no login required.

function page(message: string, status: number): Response {
  const html = `<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex" />
    <title>Green Grant Finder</title>
  </head>
  <body style="font-family:system-ui,sans-serif;background:#f4f9f6;color:#18181b;display:flex;min-height:100vh;margin:0;align-items:center;justify-content:center;padding:24px">
    <div style="max-width:460px;background:#fff;border:1px solid #d1fae5;border-radius:16px;padding:32px;text-align:center">
      <div style="font-size:22px;font-weight:700;color:#064e3b;margin-bottom:12px">Green Grant Finder</div>
      <p style="color:#3f3f46;font-size:15px;line-height:1.5;margin:0">${message}</p>
    </div>
  </body>
</html>`;
  return new Response(html, {
    status,
    headers: { "content-type": "text/html; charset=utf-8" },
  });
}

async function unsubscribe(token: string | null): Promise<Response> {
  if (!token) {
    return page("This unsubscribe link is missing its code.", 400);
  }

  const supabase = createAdminClient();
  const { data, error } = await supabase
    .from("alert_preferences")
    .update({ enabled: false, updated_at: new Date().toISOString() })
    .eq("unsubscribe_token", token)
    .select("user_id")
    .maybeSingle();

  if (error) {
    console.error("[api/alerts/unsubscribe] error:", error);
    return page("Something went wrong. Please try again later.", 500);
  }

  if (!data) {
    return page("This unsubscribe link is invalid or has already been used.", 404);
  }

  return page(
    "You've been unsubscribed from weekly grant emails. You can turn them back on anytime from your account's alert preferences.",
    200,
  );
}

export async function GET(request: Request) {
  const token = new URL(request.url).searchParams.get("token");
  return unsubscribe(token);
}

export async function POST(request: Request) {
  const token = new URL(request.url).searchParams.get("token");
  return unsubscribe(token);
}
