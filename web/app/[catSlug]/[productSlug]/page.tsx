import type { Metadata } from "next";
import { notFound, permanentRedirect } from "next/navigation";
import { Breadcrumb } from "@/components/listing/Breadcrumb";
import { BuyBox } from "@/components/pdp/BuyBox";
import { DeliveryInfo } from "@/components/pdp/DeliveryInfo";
import { Gallery } from "@/components/pdp/Gallery";
import { JsonLd, productJsonLd } from "@/components/pdp/JsonLd";
import { ProductTabs } from "@/components/pdp/ProductTabs";
import { ProductRail } from "@/components/product/ProductRail";
import { getOr404 } from "@/lib/api/catalog";
import type { ProductDetail } from "@/lib/api/types";
import { sanitizeHtml } from "@/lib/sanitize";
import { parseIdFromSlug } from "@/lib/urls";

type Props = { params: Promise<{ catSlug: string; productSlug: string }> };

async function load(productSlug: string) {
  const id = parseIdFromSlug(productSlug, "p");
  if (id === null) notFound();
  const { data } = await getOr404<{ data: ProductDetail }>(`/products/${id}`, { revalidate: 60 });
  return data;
}

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const p = await load((await params).productSlug);
  return {
    title: p.seo.title,
    description: p.seo.description,
    alternates: { canonical: p.url },
    openGraph: { title: p.seo.title, description: p.seo.description, url: p.url, images: p.images[0] ? [p.images[0].main] : [] },
  };
}

export default async function ProductPage({ params }: Props) {
  const { catSlug, productSlug } = await params;
  const p = await load(productSlug);
  if (`/${decodeURIComponent(catSlug)}/${decodeURIComponent(productSlug)}` !== p.url) permanentRedirect(p.url);

  return (
    <div className="pb-20 md:pb-0">
      <JsonLd data={productJsonLd(p)} />
      <Breadcrumb items={p.breadcrumb} current={p.title} />
      <div className="grid gap-8 rounded-2xl border border-line bg-white p-3 md:grid-cols-[1.05fr_1fr] md:p-6">
        <Gallery images={p.images} title={p.title} />
        <div>
          {p.brand && <span className="text-[13px] font-semibold text-orange">{p.brand.name}</span>}
          <h1 className="mb-2.5 mt-1 text-[20px] font-semibold leading-[1.3] tracking-[-0.01em] md:text-[22px]">{p.title}</h1>
          <div className="mb-[18px] flex gap-4 text-[12px] text-muted">
            {p.variants[0] && <span>Stok kodu: {p.variants[0].sku}</span>}
          </div>
          <BuyBox product={p} />
          <DeliveryInfo dispatchDays={p.dispatch_days} freeShipping={p.shipping.free} threshold={p.shipping.threshold} />
        </div>
      </div>
      <ProductTabs descriptionHtml={sanitizeHtml(p.description)} attributes={p.attributes} />
      <ProductRail title="Benzer ürünler" products={p.related} />
    </div>
  );
}
