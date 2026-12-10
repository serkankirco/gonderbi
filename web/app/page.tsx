import { Hero } from "@/components/home/Hero";
import { CategoryTiles } from "@/components/home/CategoryTiles";
import { TrustBar } from "@/components/home/TrustBar";
import { ProductRail } from "@/components/product/ProductRail";
import { apiGetOr } from "@/lib/api/client";
import type { HomeResponse } from "@/lib/api/types";

export default async function Home() {
  const home = await apiGetOr<HomeResponse>("/home", { categories: [], sections: [] }, { revalidate: 60 });
  const threshold = process.env.FREE_SHIPPING_THRESHOLD ?? "1500.00";

  return (
    <>
      <Hero />
      <CategoryTiles categories={home.categories} />
      {home.sections.map((s) => (
        <ProductRail key={s.key} title={s.title} href={s.key === "new" ? "/ara?sort=newest" : undefined} products={s.products} />
      ))}
      <TrustBar threshold={threshold} />
    </>
  );
}
