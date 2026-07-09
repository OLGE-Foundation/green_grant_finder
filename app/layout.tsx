import type { Metadata, Viewport } from "next";
import Link from "next/link";
import { Geist, Geist_Mono } from "next/font/google";
import { AppHeader } from "@/components/AppHeader";
import { AuthModal } from "@/components/auth/AuthModal";
import { AuthProvider } from "@/components/auth/AuthProvider";
import { siteUrl } from "@/lib/site";
import "./globals.css";

const geistSans = Geist({
  variable: "--font-geist-sans",
  subsets: ["latin"],
});

const geistMono = Geist_Mono({
  variable: "--font-geist-mono",
  subsets: ["latin"],
});

const DESCRIPTION =
  "Find approved green funding opportunities by sector, region, and eligibility.";

export const metadata: Metadata = {
  metadataBase: new URL(siteUrl()),
  title: {
    default: "Green Grant Finder",
    template: "%s · Green Grant Finder",
  },
  description: DESCRIPTION,
  applicationName: "Green Grant Finder",
  keywords: [
    "green grants",
    "climate funding",
    "environmental grants",
    "clean energy grants",
    "sustainability funding",
    "NGO grants",
  ],
  alternates: { canonical: "/" },
  openGraph: {
    type: "website",
    siteName: "Green Grant Finder",
    title: "Green Grant Finder",
    description: DESCRIPTION,
    url: "/",
  },
  twitter: {
    card: "summary_large_image",
    title: "Green Grant Finder",
    description: DESCRIPTION,
  },
};

export const viewport: Viewport = {
  themeColor: "#059669",
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html
      lang="en"
      className={`${geistSans.variable} ${geistMono.variable} antialiased`}
    >
      <body className="min-h-screen font-sans antialiased">
        <AuthProvider>
          <AppHeader />
          <AuthModal />
          <main>{children}</main>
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
        </AuthProvider>
      </body>
    </html>
  );
}
