import type { Metadata } from "next";
import { PageBackground } from "@/components/PageBackground";

export const metadata: Metadata = {
  title: "Privacy Policy",
  description:
    "How OLGE Foundation collects, uses, and protects your data on Green Grant Finder.",
};

export default function PrivacyPage() {
  return (
    <PageBackground>
      <div className="mx-auto max-w-3xl px-4 py-14 sm:px-6">
        <div className="rounded-3xl border border-white/60 bg-white/80 p-6 shadow-sm [backdrop-filter:blur(12px)] sm:p-10">
          <h1 className="text-2xl font-bold tracking-tight text-emerald-950 sm:text-3xl">
            Privacy Policy
          </h1>
          <p className="mt-2 text-sm text-zinc-500">Last updated: 9 July 2026</p>

          <div className="mt-8 space-y-8 text-sm leading-relaxed text-zinc-700">
            <p>
              Green Grant Finder (&ldquo;the Service&rdquo;) is operated by OLGE
              Foundation (&ldquo;we&rdquo;, &ldquo;us&rdquo;). This policy
              explains what personal data we collect, why, and the choices you
              have. By using the Service you agree to this policy.
            </p>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                1. Information we collect
              </h2>
              <ul className="mt-2 list-disc space-y-1 pl-5">
                <li>
                  <strong>Account details</strong> — the email address you use
                  to sign up and log in.
                </li>
                <li>
                  <strong>Alert preferences</strong> — the sectors and regions
                  you choose for the weekly grant digest.
                </li>
                <li>
                  <strong>Saved grants</strong> — the grants you bookmark while
                  signed in.
                </li>
                <li>
                  <strong>Grant submissions</strong> — if you submit a grant, the
                  organisation name, contact email, and grant details you
                  provide.
                </li>
                <li>
                  <strong>Technical data</strong> — standard log and device
                  information (such as IP address and browser type) generated
                  when you use the Service.
                </li>
              </ul>
            </section>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                2. How we use your data
              </h2>
              <ul className="mt-2 list-disc space-y-1 pl-5">
                <li>To create and manage your account.</li>
                <li>
                  To send the weekly grant digest, when you have enabled alerts.
                </li>
                <li>To review, approve, and publish grant submissions.</li>
                <li>To operate, secure, and improve the Service.</li>
              </ul>
              <p className="mt-2">
                We do not sell your personal data or use it for advertising.
              </p>
            </section>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                3. Service providers
              </h2>
              <p className="mt-2">
                We share data only with the providers that run the Service on our
                behalf, under their own privacy commitments:
              </p>
              <ul className="mt-2 list-disc space-y-1 pl-5">
                <li>
                  <strong>Supabase</strong> — database, authentication, and data
                  storage.
                </li>
                <li>
                  <strong>Resend</strong> — delivery of the weekly digest and
                  notification emails.
                </li>
                <li>
                  <strong>Vercel</strong> — application hosting.
                </li>
              </ul>
              <p className="mt-2">
                These providers may process data outside your country; where they
                do, they maintain appropriate safeguards.
              </p>
            </section>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                4. Cookies
              </h2>
              <p className="mt-2">
                We use only essential cookies needed to keep you signed in. We do
                not use advertising or third-party tracking cookies.
              </p>
            </section>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                5. Data retention
              </h2>
              <p className="mt-2">
                We keep your data for as long as your account is active. If you
                close your account, we delete or anonymise your personal data,
                except where we must retain it to meet legal obligations.
              </p>
            </section>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                6. Your rights
              </h2>
              <p className="mt-2">
                Depending on your location, you may have the right to access,
                correct, delete, or export your personal data, and to object to
                or restrict certain processing. You can unsubscribe from the
                weekly digest at any time using the link in any digest email or
                from your alert preferences. To exercise any right, contact us
                using the details below.
              </p>
            </section>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                7. Children
              </h2>
              <p className="mt-2">
                The Service is not directed to children under 16, and we do not
                knowingly collect their personal data.
              </p>
            </section>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                8. Changes to this policy
              </h2>
              <p className="mt-2">
                We may update this policy from time to time. Material changes will
                be reflected by the &ldquo;last updated&rdquo; date above.
              </p>
            </section>
          </div>

          <p className="mt-10 border-t border-zinc-200 pt-6 text-sm text-zinc-600">
            Questions about your privacy? Contact OLGE Foundation at{" "}
            <a
              className="font-semibold text-emerald-700 hover:text-emerald-800"
              href="mailto:info@ol-ge.org"
            >
              info@ol-ge.org
            </a>
            .
          </p>
        </div>
      </div>
    </PageBackground>
  );
}
