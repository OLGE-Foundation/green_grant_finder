import type { Metadata } from "next";
import { PageBackground } from "@/components/PageBackground";

export const metadata: Metadata = {
  title: "Terms of Service",
  description:
    "The terms for using Green Grant Finder, operated by OLGE Foundation.",
};

export default function TermsPage() {
  return (
    <PageBackground>
      <div className="mx-auto max-w-3xl px-4 py-14 sm:px-6">
        <div className="rounded-3xl border border-white/60 bg-white/80 p-6 shadow-sm [backdrop-filter:blur(12px)] sm:p-10">
          <h1 className="text-2xl font-bold tracking-tight text-emerald-950 sm:text-3xl">
            Terms of Service
          </h1>
          <p className="mt-2 text-sm text-zinc-500">Last updated: 9 July 2026</p>

          <div className="mt-8 space-y-8 text-sm leading-relaxed text-zinc-700">
            <p>
              These terms govern your use of Green Grant Finder (&ldquo;the
              Service&rdquo;), operated by OLGE Foundation (&ldquo;we&rdquo;,
              &ldquo;us&rdquo;). By using the Service, you agree to these terms.
              If you do not agree, please do not use the Service.
            </p>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                1. The Service
              </h2>
              <p className="mt-2">
                Green Grant Finder is a directory of green and climate-related
                funding opportunities, gathered from public sources and from
                submissions by providers. It is provided for informational
                purposes only and does not constitute financial, legal, or
                professional advice.
              </p>
            </section>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                2. Accounts
              </h2>
              <p className="mt-2">
                You are responsible for the accuracy of the information you
                provide and for keeping your login credentials secure. You are
                responsible for activity that occurs under your account.
              </p>
            </section>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                3. Grant submissions
              </h2>
              <p className="mt-2">
                If you submit a grant, you confirm that the information is
                accurate and that you are entitled to share it. All submissions
                are reviewed before publication, and we may edit, reject, or
                remove any submission at our discretion. Submitting a grant does
                not guarantee it will be listed.
              </p>
            </section>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                4. Acceptable use
              </h2>
              <p className="mt-2">
                You agree not to misuse the Service, including by attempting to
                disrupt it, access it in unauthorised ways, scrape it at scale,
                or use it for unlawful purposes.
              </p>
            </section>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                5. Accuracy of listings
              </h2>
              <p className="mt-2">
                Grant listings may be incomplete, out of date, or inaccurate.
                Deadlines, amounts, and eligibility can change without notice.
                Always confirm the details directly with the funding provider
                before applying. A listing is not an endorsement or a guarantee
                of funding.
              </p>
            </section>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                6. Third-party links
              </h2>
              <p className="mt-2">
                The Service links to external websites we do not control. We are
                not responsible for their content, availability, or practices.
              </p>
            </section>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                7. Disclaimer and limitation of liability
              </h2>
              <p className="mt-2">
                The Service is provided &ldquo;as is&rdquo; and &ldquo;as
                available&rdquo;, without warranties of any kind. To the fullest
                extent permitted by law, OLGE Foundation is not liable for any
                loss or damage arising from your use of the Service or from
                reliance on any listing.
              </p>
            </section>

            <section>
              <h2 className="text-base font-semibold text-emerald-900">
                8. Changes and termination
              </h2>
              <p className="mt-2">
                We may modify or discontinue the Service, and may update these
                terms from time to time. Material changes will be reflected by
                the &ldquo;last updated&rdquo; date above. Continued use after a
                change means you accept the updated terms.
              </p>
            </section>
          </div>

          <p className="mt-10 border-t border-zinc-200 pt-6 text-sm text-zinc-600">
            Questions about these terms? Contact OLGE Foundation at{" "}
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
