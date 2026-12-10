import type { Metadata } from "next";
import { notFound, permanentRedirect } from "next/navigation";
import { Breadcrumb } from "@/components/listing/Breadcrumb";
import { ListingView } from "@/components/listing/ListingView";
import { NoResults } from "@/components/listing/NoResults";
import { apiGet } from "@/lib/api/client";
import { getOr404 } from "@/lib/api/catalog";
import type { CategoryDetail, SearchResponse } from "@/lib/api/types";
import { type SP, isFiltered, listingParams, toQueryString } from "@/lib/listing";
import { parseIdFromSlug } from "@/lib/urls";

type Props = { params: Promise<{ catSlug: string }>; searchParams: Promise<SP> };

async function load(catSlug: string) {
  const id = parseIdFromSlug(catSlug, "c");
  if (id === null) notFound();
  const { data } = await getOr404<{ data: CategoryDetail }>(`/categories/${id}`, { revalidate: 60 });
  return data;
}

export async function generateMetadata({ params, searchParams }: Props): Promise<Metadata> {
  const [{ catSlug }, sp] = await Promise.all([params, searchParams]);
  const cat = await load(catSlug);
  const page = Number(sp.page) > 1 ? Number(sp.page) : 1;

  return {
    title: page > 1 ? `${cat.name} – Sayfa ${page}` : cat.name,
    description: `${cat.name} kategorisindeki ürünler. Şeffaf fiyat, hızlı kargo, 14 gün iade.`,
    alternates: { canonical: page > 1 ? `${cat.url}?page=${page}` : cat.url },
    robots: isFiltered(sp) ? { index: false, follow: true } : undefined,
  };
}

export default async function CategoryPage({ params, searchParams }: Props) {
  const [{ catSlug }, sp] = await Promise.all([params, searchParams]);
  const cat = await load(catSlug);
  if (decodeURIComponent(catSlug) !== `${cat.slug}-c-${cat.id}`) {
    const qs = toQueryString(sp);
    permanentRedirect(qs ? `${cat.url}?${qs}` : cat.url);
  }

  const result = await apiGet<SearchResponse>("/products", {
    searchParams: listingParams({ ...sp, category: String(cat.id) }),
    revalidate: 30,
  });

  return (
    <>
      <Breadcrumb items={cat.breadcrumb.slice(0, -1)} current={cat.name} />
      <ListingView
        title={cat.name}
        result={result}
        sp={sp}
        basePath={cat.url}
        categoryId={cat.id}
        subcategories={cat.children}
        empty={<NoResults />}
      />
    </>
  );
}
