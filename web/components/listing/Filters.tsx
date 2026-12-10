"use client";

import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import { Check } from "lucide-react";
import type { Facets } from "@/lib/api/types";
import { colorHex, setParam, toggleParam } from "@/lib/listing";

type Sub = { id: number; name: string; url: string };

function Box({ on }: { on: boolean }) {
  return (
    <span className={`grid size-[18px] shrink-0 place-items-center rounded-[5px] border-[1.5px] ${on ? "border-orange bg-orange text-white" : "border-neutral-300"}`}>
      {on && <Check size={11} strokeWidth={3.5} />}
    </span>
  );
}

function Group({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <div className="border-b border-line p-4 last:border-0">
      <h3 className="mb-2.5 text-[13px] font-semibold">{title}</h3>
      {children}
    </div>
  );
}

export function Filters({ facets, subcategories = [], onNavigate }: { facets: Facets; subcategories?: Sub[]; onNavigate?: () => void }) {
  const router = useRouter();
  const pathname = usePathname();
  const params = useSearchParams();
  const qs = params.toString();
  const [brandQuery, setBrandQuery] = useState("");
  const [min, setMin] = useState(params.get("price_min") ?? "");
  const [max, setMax] = useState(params.get("price_max") ?? "");

  const go = (next: string) => {
    router.replace(next ? `${pathname}?${next}` : pathname, { scroll: false });
    onNavigate?.();
  };
  const selected = (key: string) => params.getAll(key);
  const brands = facets.brands.filter((b) => b.name.toLocaleLowerCase("tr-TR").includes(brandQuery.toLocaleLowerCase("tr-TR")));
  const inStock = params.get("in_stock") === "1";

  return (
    <div>
      {subcategories.length > 0 && (
        <Group title="Kategori">
          <ul className="space-y-1">
            {subcategories.map((c) => (
              <li key={c.id}>
                <Link href={c.url} className="block py-1 text-[13px] hover:text-orange" onClick={onNavigate}>{c.name}</Link>
              </li>
            ))}
          </ul>
        </Group>
      )}

      {facets.brands.length > 0 && (
        <Group title="Marka">
          {facets.brands.length > 6 && (
            <input
              value={brandQuery}
              onChange={(e) => setBrandQuery(e.target.value)}
              placeholder="Marka ara"
              className="mb-1.5 h-[34px] w-full rounded-lg border border-line bg-[#fafafa] px-2.5 text-[12px] outline-none focus:border-orange"
            />
          )}
          <div className="max-h-[220px] overflow-y-auto">
            {brands.map((b) => {
              const on = selected("brand").includes(String(b.id));
              return (
                <button key={b.id} type="button" onClick={() => go(toggleParam(qs, "brand", String(b.id)))} className="flex w-full items-center gap-2.5 py-[5px] text-left text-[13px]">
                  <Box on={on} />
                  <span className="min-w-0 flex-1 truncate">{b.name}</span>
                  <small className="text-[12px] text-muted">{b.count}</small>
                </button>
              );
            })}
          </div>
        </Group>
      )}

      <Group title="Fiyat">
        <form
          className="flex items-center gap-2"
          onSubmit={(e) => {
            e.preventDefault();
            go(setParam(setParam(qs, "price_min", min.replace(",", ".")), "price_max", max.replace(",", ".")));
          }}
        >
          <input inputMode="decimal" value={min} onChange={(e) => setMin(e.target.value)} placeholder={facets.price.min ? `${Math.floor(Number(facets.price.min))}` : "En az"} aria-label="En az fiyat" className="h-9 w-full rounded-lg border border-line px-2.5 text-[13px] outline-none focus:border-orange" />
          <span className="text-muted">–</span>
          <input inputMode="decimal" value={max} onChange={(e) => setMax(e.target.value)} placeholder={facets.price.max ? `${Math.ceil(Number(facets.price.max))}` : "En çok"} aria-label="En çok fiyat" className="h-9 w-full rounded-lg border border-line px-2.5 text-[13px] outline-none focus:border-orange" />
          <button type="submit" className="h-9 shrink-0 rounded-lg bg-ink px-3 text-[12px] font-semibold text-white">Uygula</button>
        </form>
      </Group>

      {facets.colors.length > 0 && (
        <Group title="Renk">
          <div className="flex flex-wrap gap-2">
            {facets.colors.map((c) => {
              const on = selected("color").includes(c.value);
              const hex = colorHex(c.value);
              return (
                <button
                  key={c.value}
                  type="button"
                  title={`${c.value} (${c.count})`}
                  aria-pressed={on}
                  onClick={() => go(toggleParam(qs, "color", c.value))}
                  className={hex
                    ? `size-7 rounded-full border border-line ${on ? "shadow-[0_0_0_2px_#fff,0_0_0_4px_var(--color-orange)]" : ""}`
                    : `h-8 rounded-lg border px-2.5 text-[12px] font-medium ${on ? "border-ink bg-ink text-white" : "border-line"}`}
                  style={hex ? { background: hex === "transparent" ? "repeating-linear-gradient(45deg,#eee 0 4px,#fff 4px 8px)" : hex } : undefined}
                >
                  {hex ? <span className="sr-only">{c.value}</span> : c.value}
                </button>
              );
            })}
          </div>
        </Group>
      )}

      {facets.sizes.length > 0 && (
        <Group title="Beden">
          <div className="flex flex-wrap gap-1.5">
            {facets.sizes.map((s) => {
              const on = selected("size").includes(s.value);
              return (
                <button key={s.value} type="button" aria-pressed={on} onClick={() => go(toggleParam(qs, "size", s.value))} className={`h-8 min-w-10 rounded-lg border px-2 text-[12px] font-medium ${on ? "border-ink bg-ink text-white" : "border-line"}`}>
                  {s.value}
                </button>
              );
            })}
          </div>
        </Group>
      )}

      <div className="p-4">
        <button type="button" onClick={() => go(setParam(qs, "in_stock", inStock ? null : "1"))} className="flex items-center gap-2.5 text-[13px]">
          <Box on={inStock} /> Sadece stoktakiler
        </button>
      </div>
    </div>
  );
}
