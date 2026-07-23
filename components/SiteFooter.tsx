"use client";

import Link from "next/link";
import { useIsEmbedded } from "@/lib/hooks/useIsEmbedded";

export function SiteFooter() {
  const embedded = useIsEmbedded();
  // Hidden in the embedded (WordPress iframe) view — the host site has its own footer.
  if (embedded) return null;

  return (
    <footer className="border-t border-white/60 bg-white/70 [backdrop-filter:blur(12px)]">
      <div className="mx-auto flex max-w-6xl flex-col items-center justify-between gap-3 px-4 py-6 text-xs text-zinc-500 sm:flex-row sm:px-6 lg:px-8">
        <p>© {new Date().getFullYear()} OLGE Foundation</p>
        <nav className="flex items-center gap-4">
          <Link href="/" className="transition-colors hover:text-emerald-800">
            Directory
          </Link>
          <Link href="/submit" className="transition-colors hover:text-emerald-800">
            Submit grant
          </Link>
          <Link href="/privacy" className="transition-colors hover:text-emerald-800">
            Privacy
          </Link>
          <Link href="/terms" className="transition-colors hover:text-emerald-800">
            Terms
          </Link>
        </nav>
      </div>
    </footer>
  );
}
