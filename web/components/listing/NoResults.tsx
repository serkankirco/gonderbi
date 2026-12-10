import Link from "next/link";
import { SearchX } from "lucide-react";
import { apiGetOr } from "@/lib/api/client";
import type { CategoryNode } from "@/lib/api/types";

export async function NoResults({ message = "Aradığın kriterlere uygun ürün bulunamadı." }: { message?: string }) {
  const { data } = await apiGetOr<{ data: CategoryNode[] }>("/categories", { data: [] }, { revalidate: 300 });

  return (
    <div className="rounded-[var(--radius-card)] border border-line bg-white px-6 py-12 text-center">
      <SearchX size={40} strokeWidth={1.4} className="mx-auto text-neutral-300" />
      <p className="mt-3 text-[15px] font-semibold">Sonuç bulunamadı</p>
      <p className="mt-1 text-muted">{message}</p>
      {data.length > 0 && (
        <div className="mt-6 flex flex-wrap justify-center gap-2">
          {data.slice(0, 10).map((c) => (
            <Link key={c.id} href={c.url} className="rounded-full border border-line px-3.5 py-1.5 text-[13px] hover:border-orange hover:text-orange">
              {c.name}
            </Link>
          ))}
        </div>
      )}
    </div>
  );
}
