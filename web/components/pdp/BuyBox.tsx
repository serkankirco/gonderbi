"use client";

import { useEffect, useMemo, useState } from "react";
import { Minus, Plus, ShoppingCart } from "lucide-react";
import type { ProductDetail } from "@/lib/api/types";
import { colorHex } from "@/lib/listing";
import { defaultSelection, isOptionAvailable, pickVariant, type Selection } from "@/lib/variants";
import { PriceTag } from "@/components/product/PriceTag";

const LABELS: Record<string, string> = { renk: "Renk", beden: "Beden" };

export function BuyBox({ product }: { product: ProductDetail }) {
  const [sel, setSel] = useState<Selection>(() => defaultSelection(product.variants));
  const [qty, setQty] = useState(1);
  const [toast, setToast] = useState<string | null>(null);
  const variant = useMemo(() => pickVariant(product.variants, sel), [product.variants, sel]);
  const optionKeys = (Object.keys(product.options) as (keyof typeof product.options)[]).filter((k) => (product.options[k]?.length ?? 0) > 0);

  const price = variant?.price ?? product.price_min;
  const compareAt = variant ? variant.compare_at_price : product.compare_at_price;
  const canBuy = product.in_stock && (variant ? variant.in_stock : optionKeys.length === 0);

  useEffect(() => {
    if (!toast) return;
    const t = setTimeout(() => setToast(null), 2500);
    return () => clearTimeout(t);
  }, [toast]);

  const add = () => setToast("Sepet çok yakında açılıyor. İlgin için teşekkürler!");

  return (
    <>
      <div className="flex items-center gap-3 border-y border-line py-4">
        <PriceTag price={price} compareAt={compareAt} size="lg" muted={!canBuy} />
        {variant?.low_stock && variant.in_stock && (
          <span className="rounded-md bg-orange-soft px-2 py-0.5 text-[12px] font-bold text-orange-h">Son ürünler</span>
        )}
      </div>

      {optionKeys.map((key) => (
        <div key={key} className="mt-[18px]">
          <h4 className="mb-2 text-[13px] text-muted">
            {LABELS[key] ?? key}: <b className="font-semibold text-ink">{sel[key] ?? "Seçiniz"}</b>
          </h4>
          <div className="flex flex-wrap gap-2">
            {product.options[key]!.map((value) => {
              const available = isOptionAvailable(product.variants, sel, key, value);
              const on = sel[key] === value;
              const hex = key === "renk" ? colorHex(value) : null;
              return (
                <button
                  key={value}
                  type="button"
                  disabled={!available}
                  aria-pressed={on}
                  onClick={() => setSel((s) => ({ ...s, [key]: value }))}
                  className={`flex h-[42px] min-w-[52px] items-center gap-2 rounded-[var(--radius-ctl)] border px-3 text-[13px] font-medium transition ${
                    on ? (key === "renk" ? "border-2 border-orange" : "border-ink bg-ink text-white") : "border-line bg-white hover:border-neutral-400"
                  } ${available ? "" : "cursor-not-allowed bg-[#fafafa] text-neutral-400 line-through"}`}
                >
                  {hex && <span className="size-4 rounded-full border border-line" style={{ background: hex }} aria-hidden />}
                  {value}
                </button>
              );
            })}
          </div>
        </div>
      ))}

      <div className="mt-[22px] flex gap-3">
        <div className="flex h-[52px] items-center rounded-[var(--radius-ctl)] border-[1.5px] border-line">
          <button type="button" aria-label="Azalt" onClick={() => setQty((q) => Math.max(1, q - 1))} className="grid h-full w-11 place-items-center text-muted">
            <Minus size={16} />
          </button>
          <span className="w-7 text-center font-semibold tabular-nums" aria-live="polite">{qty}</span>
          <button type="button" aria-label="Artır" onClick={() => setQty((q) => Math.min(10, q + 1))} className="grid h-full w-11 place-items-center text-muted">
            <Plus size={16} />
          </button>
        </div>
        <button
          type="button"
          disabled={!canBuy}
          onClick={add}
          className="flex h-[52px] flex-1 items-center justify-center gap-2 rounded-[var(--radius-ctl)] bg-orange text-[15px] font-semibold text-white transition hover:bg-orange-h disabled:cursor-not-allowed disabled:bg-neutral-300"
        >
          <ShoppingCart size={20} strokeWidth={1.8} />
          {canBuy ? "Sepete ekle" : product.in_stock ? "Seçenek tükendi" : "Tükendi"}
        </button>
      </div>

      {/* Mobil yapışkan alt bar */}
      <div className="fixed inset-x-0 bottom-0 z-40 flex items-center gap-3 border-t border-line bg-white px-4 py-3 md:hidden">
        <div className="min-w-0 flex-1">
          <PriceTag price={price} compareAt={compareAt} muted={!canBuy} />
        </div>
        <button
          type="button"
          disabled={!canBuy}
          onClick={add}
          className="h-12 flex-1 rounded-[var(--radius-ctl)] bg-orange font-semibold text-white disabled:bg-neutral-300"
        >
          {canBuy ? "Sepete ekle" : "Tükendi"}
        </button>
      </div>

      {toast && (
        <div role="status" className="fixed bottom-20 left-1/2 z-50 -translate-x-1/2 rounded-[var(--radius-ctl)] bg-ink px-4 py-3 text-[13px] text-white shadow-lg md:bottom-8">
          {toast}
        </div>
      )}
    </>
  );
}
