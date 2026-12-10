import Link from "next/link";
import type { Crumb } from "@/lib/api/types";

export function Breadcrumb({ items, current }: { items: Crumb[]; current?: string }) {
  return (
    <nav aria-label="Konum" className="my-5 mb-2 text-[12px] text-muted">
      <ol className="flex flex-wrap items-center gap-1">
        <li>
          <Link href="/" className="hover:text-orange">Anasayfa</Link>
        </li>
        {items.map((c) => (
          <li key={c.url} className="flex items-center gap-1">
            <span aria-hidden>›</span>
            <Link href={c.url} className="hover:text-orange">{c.name}</Link>
          </li>
        ))}
        {current && (
          <li className="flex items-center gap-1" aria-current="page">
            <span aria-hidden>›</span>
            <span className="line-clamp-1">{current}</span>
          </li>
        )}
      </ol>
    </nav>
  );
}
