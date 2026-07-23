import type { Metadata, Viewport } from "next";
import { Geist, Geist_Mono } from "next/font/google";
import { AppHeader } from "@/components/AppHeader";
import { SiteFooter } from "@/components/SiteFooter";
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
          <SiteFooter />
        </AuthProvider>
      </body>
    </html>
  );
}
