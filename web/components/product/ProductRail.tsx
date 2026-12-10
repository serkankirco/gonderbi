import Link from "next/link";
import type { ProductCard as Card } from "@/lib/api/types";
import { ProductCard } from "./ProductCard";

export function ProductRail({ title, href, products }: { title: string; href?: string; products: Card[] }) {
  if (products.length === 0) return null;

  return (
    <section className="my-8">
      <div className="mb-4 flex items-baseline justify-between">
        <h2 className="text-[20px] font-bold tracking-[-0.02em]">{title}</h2>
        {href && (
          <Link href={href} className="text-[13px] font-semibold text-orange hover:text-orange-h">
            Tümünü gör →
          </Link>
        )}
      </div>
      <div className="no-scrollbar flex snap-x snap-mandatory gap-2.5 overflow-x-auto md:mx-0 md:grid md:grid-cols-5 md:gap-4 md:overflow-visible md:px-0">
        {products.slice(0, 10).map((p, i) => (
          <div key={p.id} className={`w-[46%] shrink-0 snap-start md:w-auto ${i >= 5 ? "md:hidden" : ""}`}>
            <ProductCard p={p} />
          </div>
        ))}
      </div>
    </section>
  );
}
