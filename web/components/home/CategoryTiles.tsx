import Image from "next/image";
import Link from "next/link";
import { LayoutGrid } from "lucide-react";

export function CategoryTiles({ categories }: { categories: { id: number; name: string; url: string; image: string | null }[] }) {
  if (categories.length === 0) return null;

  return (
    <section className="my-8">
      <h2 className="mb-4 text-[20px] font-bold tracking-[-0.02em]">Kategoriler</h2>
      <div className="no-scrollbar -mx-4 flex gap-4 overflow-x-auto px-4 md:mx-0 md:grid md:grid-cols-8 md:px-0">
        {categories.slice(0, 16).map((c) => (
          <Link key={c.id} href={c.url} className="group flex w-[76px] shrink-0 flex-col items-center gap-2.5 text-center text-[13px] font-medium md:w-auto">
            <span className="relative grid size-[68px] place-items-center overflow-hidden rounded-full border border-line bg-white transition group-hover:border-orange md:size-[88px]">
              {c.image ? (
                <Image src={c.image} alt="" fill sizes="88px" className="object-contain p-3" />
              ) : (
                <LayoutGrid size={30} strokeWidth={1.4} className="text-ink group-hover:text-orange" />
              )}
            </span>
            <span className="line-clamp-2">{c.name}</span>
          </Link>
        ))}
      </div>
    </section>
  );
}
