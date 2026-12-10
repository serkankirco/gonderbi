"use client";

import { useEffect, useState } from "react";
import { X } from "lucide-react";
import type { Facets } from "@/lib/api/types";
import { Filters } from "./Filters";
import { SortSelect } from "./SortSelect";

/** Mobil: "Filtrele" alt sayfa + sıralama. */
export function FilterSheet({ facets, subcategories, activeCount }: { facets: Facets; subcategories?: { id: number; name: string; url: string }[]; activeCount: number }) {
  const [open, setOpen] = useState(false);

  useEffect(() => {
    document.body.style.overflow = open ? "hidden" : "";
    return () => {
      document.body.style.overflow = "";
    };
  }, [open]);

  return (
    <div className="mb-3 flex gap-2 md:hidden">
      <button type="button" onClick={() => setOpen(true)} className="h-10 flex-1 rounded-[var(--radius-ctl)] border border-line bg-white text-[13px] font-semibold">
        Filtrele{activeCount > 0 ? ` (${activeCount})` : ""}
      </button>
      <SortSelect className="flex-1" />
      {open && (
        <div className="fixed inset-0 z-50 md:hidden" role="dialog" aria-modal="true" aria-label="Filtreler">
          <button type="button" aria-label="Kapat" className="absolute inset-0 bg-black/40" onClick={() => setOpen(false)} />
          <div className="absolute inset-x-0 bottom-0 max-h-[85vh] overflow-y-auto rounded-t-2xl bg-white">
            <div className="sticky top-0 z-10 flex items-center justify-between border-b border-line bg-white px-4 py-3">
              <b className="text-[15px]">Filtreler</b>
              <button type="button" onClick={() => setOpen(false)} aria-label="Kapat"><X size={22} /></button>
            </div>
            <Filters facets={facets} subcategories={subcategories} onNavigate={() => setOpen(false)} />
          </div>
        </div>
      )}
    </div>
  );
}
