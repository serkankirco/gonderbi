"use client";

import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { ChevronDown } from "lucide-react";
import { SORT_OPTIONS, setParam } from "@/lib/listing";

export function SortSelect({ className = "" }: { className?: string }) {
  const router = useRouter();
  const pathname = usePathname();
  const params = useSearchParams();
  const current = params.get("sort") ?? "relevance";

  return (
    <label className={`relative inline-flex h-10 items-center rounded-[var(--radius-ctl)] border border-line bg-white ${className}`}>
      <span className="sr-only">Sırala</span>
      <select
        value={current}
        onChange={(e) => {
          const qs = setParam(params.toString(), "sort", e.target.value === "relevance" ? null : e.target.value);
          router.replace(qs ? `${pathname}?${qs}` : pathname, { scroll: false });
        }}
        className="h-full w-full cursor-pointer appearance-none bg-transparent pl-3.5 pr-9 text-[13px] font-medium outline-none"
      >
        {SORT_OPTIONS.map((o) => (
          <option key={o.value} value={o.value}>{o.label}</option>
        ))}
      </select>
      <ChevronDown size={16} className="pointer-events-none absolute right-3" />
    </label>
  );
}
