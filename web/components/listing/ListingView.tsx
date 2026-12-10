import type { SearchResponse } from "@/lib/api/types";
import { type SP, listingParams, toQueryString, withPage } from "@/lib/listing";
import { ProductCard } from "@/components/product/ProductCard";
import { Filters } from "./Filters";
import { FilterSheet } from "./FilterSheet";
import { ActiveChips } from "./ActiveChips";
import { SortSelect } from "./SortSelect";
import { LoadMore } from "./LoadMore";

export function ListingView({ title, result, sp, basePath, categoryId, subcategories, empty }: {
  title: string;
  result: SearchResponse;
  sp: SP;
  basePath: string;
  categoryId?: number;
  subcategories?: { id: number; name: string; url: string }[];
  empty: React.ReactNode;
}) {
  const { data, facets, meta } = result;
  const activeCount = ["brand", "color", "size"].reduce((n, k) => n + [sp[k]].flat().filter(Boolean).length, 0)
    + (sp.price_min || sp.price_max ? 1 : 0) + (sp.in_stock === "1" ? 1 : 0);
  const apiQuery = listingParams({ ...sp, category: categoryId ? String(categoryId) : undefined });
  apiQuery.delete("page");
  const nextQs = withPage(toQueryString(sp), meta.page + 1);

  return (
    <>
      <div className="mb-4 flex items-end justify-between gap-4">
        <h1 className="text-[22px] font-bold tracking-[-0.02em] md:text-[24px]">
          {title}
          <small className="ml-2 text-[13px] font-normal text-muted">{meta.total.toLocaleString("tr-TR")} ürün</small>
        </h1>
        <div className="hidden md:block">
          <SortSelect />
        </div>
      </div>
      <FilterSheet facets={facets} subcategories={subcategories} activeCount={activeCount} />
      <div className="grid items-start gap-6 md:grid-cols-[248px_1fr]">
        <aside className="sticky top-[132px] hidden rounded-[var(--radius-card)] border border-line bg-white md:block">
          <Filters facets={facets} subcategories={subcategories} />
        </aside>
        <div>
          <ActiveChips sp={sp} facets={facets} basePath={basePath} />
          {data.length === 0 ? (
            empty
          ) : (
            <>
              <div className="grid grid-cols-2 gap-2.5 md:grid-cols-3 md:gap-4 lg:grid-cols-4">
                {data.map((p, i) => <ProductCard key={p.id} p={p} priority={i < 4} />)}
              </div>
              <LoadMore
                key={apiQuery.toString() + meta.page}
                apiQuery={apiQuery.toString()}
                page={meta.page}
                lastPage={meta.last_page}
                total={meta.total}
                shown={(meta.page - 1) * meta.per_page + data.length}
                nextHref={`${basePath}?${nextQs}`}
              />
            </>
          )}
        </div>
      </div>
    </>
  );
}
