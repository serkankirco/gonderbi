import type { Metadata } from "next";
import { Inter } from "next/font/google";
import { Suspense } from "react";
import "./globals.css";
import { TopStrip } from "@/components/layout/TopStrip";
import { Header } from "@/components/layout/Header";
import { Footer } from "@/components/layout/Footer";
import { apiGetOr } from "@/lib/api/client";
import type { CategoryNode } from "@/lib/api/types";
import { siteUrl } from "@/lib/urls";

const inter = Inter({ subsets: ["latin", "latin-ext"], variable: "--font-inter", display: "swap" });

export const metadata: Metadata = {
  metadataBase: new URL(siteUrl()),
  title: { default: "Gönderbi · Binlerce ürün, hızlı kargo", template: "%s | Gönderbi" },
  description: "Elektronikten ev yaşama binlerce ürün, şeffaf fiyat ve hızlı kargo. 14 gün iade, güvenli ödeme.",
  openGraph: { siteName: "Gönderbi", locale: "tr_TR", type: "website" },
};

export default async function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  const { data: categories } = await apiGetOr<{ data: CategoryNode[] }>("/categories", { data: [] }, { revalidate: 300 });
  const threshold = process.env.FREE_SHIPPING_THRESHOLD ?? "1500.00";

  return (
    <html lang="tr" className={inter.variable}>
      <body className="min-h-screen antialiased">
        <TopStrip threshold={threshold} />
        <Suspense fallback={<div className="h-[116px] border-b border-line bg-white" />}>
          <Header categories={categories} />
        </Suspense>
        <main className="mx-auto max-w-[1240px] px-4">{children}</main>
        <Footer />
      </body>
    </html>
  );
}
