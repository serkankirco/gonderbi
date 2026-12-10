import type { ProductDetail } from "@/lib/api/types";
import { siteUrl } from "@/lib/urls";

export function productJsonLd(p: ProductDetail) {
  const url = siteUrl(p.url);
  const availability = `https://schema.org/${p.in_stock ? "InStock" : "OutOfStock"}`;
  const prices = p.variants.map((v) => Number(v.price)).filter((n) => n > 0);

  const product = {
    "@context": "https://schema.org",
    "@type": "Product",
    name: p.title,
    url,
    image: p.images.map((i) => i.main),
    description: p.seo.description,
    sku: p.variants[0]?.sku,
    ...(p.brand ? { brand: { "@type": "Brand", name: p.brand.name } } : {}),
    offers:
      prices.length > 1 && Math.min(...prices) !== Math.max(...prices)
        ? { "@type": "AggregateOffer", priceCurrency: "TRY", lowPrice: Math.min(...prices).toFixed(2), highPrice: Math.max(...prices).toFixed(2), offerCount: prices.length, availability, url }
        : { "@type": "Offer", priceCurrency: "TRY", price: p.price_min, availability, url },
  };

  const breadcrumb = {
    "@context": "https://schema.org",
    "@type": "BreadcrumbList",
    itemListElement: [{ name: "Anasayfa", url: "/" }, ...p.breadcrumb, { name: p.title, url: p.url }].map((c, i) => ({
      "@type": "ListItem",
      position: i + 1,
      name: c.name,
      item: siteUrl(c.url),
    })),
  };

  return [product, breadcrumb];
}

export function JsonLd({ data }: { data: unknown }) {
  // "<" kaçışı: JSON içindeki </script> enjeksiyonunu engeller
  return <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(data).replace(/</g, "\\u003c") }} />;
}
