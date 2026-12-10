import type { Metadata } from "next";
import { Breadcrumb } from "@/components/listing/Breadcrumb";
import { ListingView } from "@/components/listing/ListingView";
import { NoResults } from "@/components/listing/NoResults";
import { apiGet } from "@/lib/api/client";
import type { SearchResponse } from "@/lib/api/types";
import { type SP, listingParams } from "@/lib/listing";

type Props = { searchParams: Promise<SP> };

const term = (sp: SP) => (typeof sp.q === "string" ? sp.q.trim().slice(0, 100) : "");

export async function generateMetadata({ searchParams }: Props): Promise<Metadata> {
  const q = term(await searchParams);
  return { title: q ? `“${q}” araması` : "Tüm ürünler", robots: { index: false, follow: true } };
}

export default async function SearchPage({ searchParams }: Props) {
  const sp = await searchParams;
  const q = term(sp);
  const result = await apiGet<SearchResponse>("/products", { searchParams: listingParams(sp), revalidate: 30 });

  return (
    <>
      <Breadcrumb items={[]} current={q ? `“${q}” araması` : "Tüm ürünler"} />
      <ListingView
        title={q ? `“${q}”` : "Tüm ürünler"}
        result={result}
        sp={sp}
        basePath="/ara"
        empty={<NoResults message={q ? `“${q}” ile eşleşen ürün yok. Farklı bir kelime dene.` : undefined} />}
      />
    </>
  );
}
