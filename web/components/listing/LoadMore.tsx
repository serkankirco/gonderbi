"use client";

import Link from "next/link";
import { useState } from "react";
import type { ProductCard as Card, SearchResponse } from "@/lib/api/types";
import { ProductCard } from "@/components/product/ProductCard";

/**
 * "Daha fazla göster": JS varken sonraki sayfayı ekler, yoksa ?page=n linki (SEO için de link durur).
 */
export function LoadMore({ apiQuery, page, lastPage, total, shown, nextHref }: {
  apiQuery: string; page: number; lastPage: number; total: number; shown: number; nextHref: string;
}) {
  const [extra, setExtra] = useState<Card[]>([]);
  const [current, setCurrent] = useState(page);
  const [loading, setLoading] = useState(false);
  const count = shown + extra.length;

  const load = async () => {
    setLoading(true);
    const p = new URLSearchParams(apiQuery);
    p.set("page", String(current + 1));
    try {
      const res = await fetch(`/api/products?${p}`);
      if (res.ok) {
        const json = (await res.json()) as SearchResponse;
        setExtra((e) => [...e, ...json.data]);
        setCurrent(current + 1);
      }
    } finally {
      setLoading(false);
    }
  };

  return (
    <>
      {extra.length > 0 && (
        <div className="mt-2.5 grid grid-cols-2 gap-2.5 md:mt-4 md:grid-cols-3 md:gap-4 lg:grid-cols-4">
          {extra.map((p) => <ProductCard key={p.id} p={p} />)}
        </div>
      )}
      <div className="mb-2 mt-8 flex flex-col items-center gap-2.5 text-[12px] text-muted">
        <span>{total.toLocaleString("tr-TR")} üründen {count.toLocaleString("tr-TR")} tanesini görüyorsun</span>
        <div className="h-[3px] w-[200px] overflow-hidden rounded bg-line">
          <i className="block h-full bg-orange" style={{ width: `${Math.min(100, (count / Math.max(total, 1)) * 100)}%` }} />
        </div>
        {current < lastPage && (
          <Link
            href={nextHref}
            onClick={(e) => {
              e.preventDefault();
              if (!loading) load();
            }}
            className="inline-flex h-[46px] items-center rounded-[var(--radius-ctl)] border-[1.5px] border-ink bg-white px-6 text-[14px] font-semibold text-ink"
          >
            {loading ? "Yükleniyor…" : "Daha fazla göster"}
          </Link>
        )}
      </div>
    </>
  );
}
