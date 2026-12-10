import Link from "next/link";
import { apiGetOr } from "@/lib/api/client";
import type { CategoryNode } from "@/lib/api/types";
import { SearchBox } from "@/components/layout/SearchBox";
import { Suspense } from "react";

export default async function NotFound() {
  const { data } = await apiGetOr<{ data: CategoryNode[] }>("/categories", { data: [] }, { revalidate: 300 });

  return (
    <div className="mx-auto my-12 max-w-[560px] text-center">
      <p className="text-[56px] font-bold tracking-[-0.04em] text-orange">404</p>
      <h1 className="mt-1 text-[22px] font-bold">Aradığın sayfayı bulamadık</h1>
      <p className="mt-2 text-muted">Sayfa kaldırılmış ya da adresi değişmiş olabilir. Aramayı dene ya da kategorilere göz at.</p>
      <div className="mt-6 text-left">
        <Suspense>
          <SearchBox />
        </Suspense>
      </div>
      {data.length > 0 && (
        <div className="mt-6 flex flex-wrap justify-center gap-2">
          {data.slice(0, 10).map((c) => (
            <Link key={c.id} href={c.url} className="rounded-full border border-line bg-white px-3.5 py-1.5 text-[13px] hover:border-orange hover:text-orange">
              {c.name}
            </Link>
          ))}
        </div>
      )}
      <Link href="/" className="mt-8 inline-flex h-[46px] items-center rounded-[var(--radius-ctl)] bg-orange px-6 font-semibold text-white hover:bg-orange-h">
        Anasayfaya dön
      </Link>
    </div>
  );
}
