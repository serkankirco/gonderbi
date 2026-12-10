import Link from "next/link";
import type { CategoryNode } from "@/lib/api/types";

/** Kök kategoriler; masaüstünde üzerine gelince 2. ve 3. seviye sütunlar (mega menü). */
export function CategoryNav({ categories }: { categories: CategoryNode[] }) {
  if (categories.length === 0) return null;

  return (
    <nav className="border-t border-line" aria-label="Kategoriler">
      <ul className="no-scrollbar mx-auto flex h-11 max-w-[1240px] items-stretch gap-7 overflow-x-auto px-4 md:overflow-visible">
        {categories.map((c) => (
          <li key={c.id} className="group relative flex">
            <Link
              href={c.url}
              className="flex items-center whitespace-nowrap border-b-2 border-transparent text-[13px] font-medium hover:border-orange hover:text-orange"
            >
              {c.name}
            </Link>
            {c.children.length > 0 && (
              <div className="invisible absolute left-0 top-full z-40 hidden w-max max-w-[720px] rounded-b-[var(--radius-card)] border border-line bg-white p-5 opacity-0 shadow-[0_12px_32px_rgba(0,0,0,.08)] transition md:block group-hover:visible group-hover:opacity-100 group-focus-within:visible group-focus-within:opacity-100">
                <div className="grid auto-cols-[180px] grid-flow-col gap-6">
                  {c.children.slice(0, 4).map((sub) => (
                    <div key={sub.id}>
                      <Link href={sub.url} className="mb-2 block text-[13px] font-semibold hover:text-orange">
                        {sub.name}
                      </Link>
                      <ul className="space-y-1.5">
                        {sub.children.slice(0, 8).map((leaf) => (
                          <li key={leaf.id}>
                            <Link href={leaf.url} className="text-[13px] text-muted hover:text-orange">
                              {leaf.name}
                            </Link>
                          </li>
                        ))}
                      </ul>
                    </div>
                  ))}
                </div>
              </div>
            )}
          </li>
        ))}
      </ul>
    </nav>
  );
}
