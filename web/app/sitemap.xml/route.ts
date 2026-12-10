import { apiGet } from "@/lib/api/client";
import { sitemapIndex, xml } from "@/lib/sitemap";

export const dynamic = "force-dynamic";

// Site haritası dizini: anasayfa+kategoriler + ürün sayfaları (5000'lik parçalar)
export async function GET() {
  const { meta } = await apiGet<{ meta: { last_page: number } }>("/sitemap/products", { revalidate: 3600 });
  const files = ["categories.xml", ...Array.from({ length: meta.last_page }, (_, i) => `products-${i + 1}.xml`)];
  return xml(sitemapIndex(files));
}
