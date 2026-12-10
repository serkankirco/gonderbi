import Link from "next/link";
import { ShoppingCart, User } from "lucide-react";
import { Logo } from "./Logo";
import { SearchBox } from "./SearchBox";
import { CategoryNav } from "./CategoryNav";
import type { CategoryNode } from "@/lib/api/types";

export function Header({ categories }: { categories: CategoryNode[] }) {
  return (
    <header className="sticky top-0 z-30 border-b border-line bg-white">
      <div className="mx-auto flex max-w-[1240px] flex-wrap items-center gap-x-8 gap-y-2 px-4 py-2.5 md:h-[72px] md:flex-nowrap md:py-0">
        <Logo className="text-[22px] md:text-[26px]" />
        <div className="order-3 basis-full md:order-none md:basis-auto md:flex-1">
          <SearchBox />
        </div>
        <nav className="ml-auto flex items-center gap-5 md:ml-0 md:gap-6" aria-label="Hesap">
          <Link href="/hesabim" className="flex items-center gap-2 text-[13px] font-medium hover:text-orange">
            <User size={22} strokeWidth={1.6} />
            <span className="hidden md:inline">Hesabım</span>
          </Link>
          <Link href="/sepet" className="relative flex items-center gap-2 text-[13px] font-medium hover:text-orange">
            <ShoppingCart size={22} strokeWidth={1.6} />
            <span className="hidden md:inline">Sepetim</span>
          </Link>
        </nav>
      </div>
      <CategoryNav categories={categories} />
    </header>
  );
}
