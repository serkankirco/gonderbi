"use client";

import Link from "next/link";
import Image from "next/image";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { Search } from "lucide-react";
import type { SuggestResponse } from "@/lib/api/types";
import { formatTL } from "@/lib/format";

const EMPTY: SuggestResponse = { products: [], categories: [] };

export function SearchBox() {
  const router = useRouter();
  const params = useSearchParams();
  const [q, setQ] = useState(params.get("q") ?? "");
  const [open, setOpen] = useState(false);
  const [data, setData] = useState<SuggestResponse>(EMPTY);
  const boxRef = useRef<HTMLFormElement>(null);

  useEffect(() => {
    const term = q.trim();
    if (term.length < 2) {
      setData(EMPTY);
      return;
    }
    const ctrl = new AbortController();
    const t = setTimeout(() => {
      fetch(`/api/suggest?q=${encodeURIComponent(term)}`, { signal: ctrl.signal })
        .then((r) => (r.ok ? r.json() : EMPTY))
        .then(setData)
        .catch(() => {});
    }, 200);
    return () => {
      clearTimeout(t);
      ctrl.abort();
    };
  }, [q]);

  useEffect(() => {
    const close = (e: MouseEvent) => {
      if (!boxRef.current?.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener("mousedown", close);
    return () => document.removeEventListener("mousedown", close);
  }, []);

  const showPanel = open && (data.products.length > 0 || data.categories.length > 0);

  return (
    <form
      ref={boxRef}
      role="search"
      action="/ara"
      className="relative"
      onSubmit={(e) => {
        e.preventDefault();
        const term = q.trim();
        if (term) {
          setOpen(false);
          router.push(`/ara?q=${encodeURIComponent(term)}`);
        }
      }}
    >
      <input
        name="q"
        value={q}
        onChange={(e) => {
          setQ(e.target.value);
          setOpen(true);
        }}
        onFocus={() => setOpen(true)}
        onKeyDown={(e) => e.key === "Escape" && setOpen(false)}
        placeholder="Ürün, marka veya kategori ara"
        autoComplete="off"
        aria-label="Ara"
        className="h-[42px] w-full rounded-[var(--radius-ctl)] border-[1.5px] border-line bg-[#fafafa] pl-4 pr-12 text-[14px] outline-none transition focus:border-orange focus:bg-white focus:shadow-[0_0_0_4px_var(--color-orange-soft)] md:h-[46px]"
      />
      <button type="submit" aria-label="Ara" className="absolute right-3 top-1/2 -translate-y-1/2 text-orange">
        <Search size={20} strokeWidth={2} />
      </button>

      {showPanel && (
        <div className="absolute inset-x-0 top-[calc(100%+6px)] z-50 overflow-hidden rounded-[var(--radius-card)] border border-line bg-white shadow-[0_12px_32px_rgba(0,0,0,.1)]">
          {data.categories.length > 0 && (
            <div className="flex flex-wrap gap-2 border-b border-line p-3">
              {data.categories.map((c) => (
                <Link
                  key={c.url}
                  href={c.url}
                  onClick={() => setOpen(false)}
                  className="rounded-full bg-orange-soft px-3 py-1 text-[12px] font-semibold text-orange-h"
                >
                  {c.name}
                </Link>
              ))}
            </div>
          )}
          <ul>
            {data.products.map((p) => (
              <li key={p.id}>
                <Link
                  href={p.url}
                  onClick={() => setOpen(false)}
                  className="flex items-center gap-3 px-3 py-2 hover:bg-bg"
                >
                  <span className="relative grid size-10 shrink-0 place-items-center overflow-hidden rounded-lg border border-line bg-white">
                    {p.image && <Image src={p.image} alt="" fill sizes="40px" className="object-contain" />}
                  </span>
                  <span className="min-w-0 flex-1 truncate text-[13px]">
                    {p.brand && <b className="font-semibold">{p.brand} </b>}
                    {p.title}
                  </span>
                  {p.price_min && <span className="text-[13px] font-semibold">{formatTL(p.price_min)}</span>}
                </Link>
              </li>
            ))}
          </ul>
          <button
            type="submit"
            className="block w-full border-t border-line px-3 py-2.5 text-left text-[13px] font-semibold text-orange"
          >
            “{q.trim()}” için tüm sonuçlar →
          </button>
        </div>
      )}
    </form>
  );
}
