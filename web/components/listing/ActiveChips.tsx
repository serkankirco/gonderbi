import Link from "next/link";
import { X } from "lucide-react";
import type { Facets } from "@/lib/api/types";
import { formatTL } from "@/lib/format";
import { type SP, setParam, toQueryString, toggleParam } from "@/lib/listing";

export function ActiveChips({ sp, facets, basePath }: { sp: SP; facets: Facets; basePath: string }) {
  const qs = toQueryString(sp);
  const params = new URLSearchParams(qs);
  const href = (next: string) => (next ? `${basePath}?${next}` : basePath);
  const brandName = new Map(facets.brands.map((b) => [String(b.id), b.name]));

  const chips: { label: string; href: string }[] = [
    ...params.getAll("brand").map((v) => ({ label: brandName.get(v) ?? "Marka", href: href(toggleParam(qs, "brand", v)) })),
    ...params.getAll("color").map((v) => ({ label: v, href: href(toggleParam(qs, "color", v)) })),
    ...params.getAll("size").map((v) => ({ label: v, href: href(toggleParam(qs, "size", v)) })),
  ];
  const min = params.get("price_min");
  const max = params.get("price_max");
  if (min || max) {
    chips.push({
      label: `${min ? formatTL(min) : "0"} – ${max ? formatTL(max) : "∞"}`,
      href: href(setParam(setParam(qs, "price_min", null), "price_max", null)),
    });
  }
  if (params.get("in_stock") === "1") chips.push({ label: "Stoktakiler", href: href(setParam(qs, "in_stock", null)) });
  if (chips.length === 0) return null;

  const keep = new URLSearchParams();
  for (const k of ["q", "sort"]) if (params.get(k)) keep.set(k, params.get(k)!);

  return (
    <div className="mb-4 flex flex-wrap items-center gap-2">
      {chips.map((c) => (
        <Link key={c.href + c.label} href={c.href} scroll={false} className="flex h-[30px] items-center gap-1.5 rounded-full bg-orange-soft pl-3 pr-2.5 text-[12px] font-semibold text-orange-h">
          {c.label} <X size={12} strokeWidth={2.5} />
        </Link>
      ))}
      <Link href={href(keep.toString())} scroll={false} className="px-1 text-[12px] text-muted underline">Temizle</Link>
    </div>
  );
}
