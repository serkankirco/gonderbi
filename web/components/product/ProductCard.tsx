import Link from "next/link";
import { Truck } from "lucide-react";
import type { ProductCard as Card } from "@/lib/api/types";
import { discountPercent } from "@/lib/format";
import { ProductImage } from "./ProductImage";
import { PriceTag } from "./PriceTag";

export function ProductCard({ p, priority = false }: { p: Card; priority?: boolean }) {
  const pct = discountPercent(p.price_min, p.compare_at_price);
  const out = !p.in_stock;

  return (
    <Link
      href={p.url}
      className="group relative flex flex-col overflow-hidden rounded-[var(--radius-card)] border border-line bg-white transition hover:border-neutral-300 hover:shadow-[0_10px_28px_rgba(0,0,0,.08)]"
    >
      <div className={`relative aspect-square border-b border-neutral-100 ${out ? "opacity-45" : ""}`}>
        <div className="absolute inset-3 transition duration-300 group-hover:scale-[1.03]">
          <ProductImage src={p.image} alt={p.title} sizes="(max-width: 768px) 50vw, 240px" priority={priority} />
        </div>
        {!out && pct ? (
          <span className="absolute left-2.5 top-2.5 rounded-md bg-red px-2 py-0.5 text-[11px] font-bold text-white">%{pct}</span>
        ) : !out && p.low_stock ? (
          <span className="absolute left-2.5 top-2.5 rounded-md bg-orange-soft px-2 py-0.5 text-[11px] font-bold text-orange-h">
            Son ürünler
          </span>
        ) : null}
      </div>
      {out && (
        <span className="absolute right-2.5 top-2.5 rounded-md bg-ink px-2 py-0.5 text-[11px] font-semibold text-white">Tükendi</span>
      )}
      <div className="flex flex-1 flex-col gap-1.5 px-3.5 pb-3.5 pt-3">
        <h3 className="line-clamp-2 min-h-[38px] text-[13px] text-neutral-700">
          {p.brand && <b className="font-semibold text-ink">{p.brand} </b>}
          {p.title}
        </h3>
        <div className="mt-auto">
          <PriceTag price={p.price_min} compareAt={p.compare_at_price} muted={out} />
        </div>
        <div className={`flex items-center gap-1 text-[11.5px] font-semibold text-green ${p.free_shipping ? "" : "invisible"}`}>
          <Truck size={14} strokeWidth={1.8} /> Kargo bedava
        </div>
      </div>
    </Link>
  );
}
