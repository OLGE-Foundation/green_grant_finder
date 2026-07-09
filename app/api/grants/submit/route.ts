import { createHash } from "node:crypto";
import { NextResponse } from "next/server";
import { mapSubmitGrantToRow, submitGrantSchema } from "@/lib/validation/submit-grant";
import { createAdminClient } from "@/lib/supabase/admin";

// Matches the scraper's fingerprint (sha256 of "title|provider|url", trimmed +
// lowercased) so a submission that duplicates a scraped grant — or a repeat
// submission — is rejected by the unique index instead of creating a duplicate.
function grantFingerprint(title: string, provider: string, url: string): string {
  const raw = `${title.trim().toLowerCase()}|${provider.trim().toLowerCase()}|${url.trim().toLowerCase()}`;
  return createHash("sha256").update(raw).digest("hex");
}

export async function POST(request: Request) {
  let body: unknown;
  try {
    body = await request.json();
  } catch {
    return NextResponse.json({ error: "Invalid JSON body" }, { status: 400 });
  }

  const parsed = submitGrantSchema.safeParse(body);
  if (!parsed.success) {
    return NextResponse.json(
      {
        error: "Validation failed",
        details: parsed.error.flatten().fieldErrors,
      },
      { status: 400 },
    );
  }

  try {
    const supabase = createAdminClient();
    const row = mapSubmitGrantToRow(parsed.data);
    const fingerprint = grantFingerprint(row.title, row.provider, row.url);

    const { data, error } = await supabase
      .from("grants")
      .insert({ ...row, fingerprint })
      .select("id")
      .single();

    if (error) {
      // 23505 = unique_violation on the fingerprint index: this grant already exists.
      if (error.code === "23505") {
        return NextResponse.json(
          { error: "This grant looks like it has already been submitted." },
          { status: 409 },
        );
      }
      console.error("[api/grants/submit] insert error:", error);
      return NextResponse.json(
        { error: "Failed to submit grant" },
        { status: 500 },
      );
    }

    return NextResponse.json({ id: data.id }, { status: 201 });
  } catch (err) {
    console.error("[api/grants/submit] error:", err);
    return NextResponse.json(
      { error: "Failed to submit grant" },
      { status: 500 },
    );
  }
}
