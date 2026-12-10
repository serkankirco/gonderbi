import Link from "next/link";
import { Logo } from "./Logo";

const cols = [
  { title: "Kurumsal", links: [["Hakkımızda", "/hakkimizda"], ["İletişim", "/iletisim"], ["KVKK", "/kvkk"]] },
  { title: "Yardım", links: [["Sipariş takibi", "/siparis-takibi"], ["İade ve değişim", "/iade"], ["Sıkça sorulanlar", "/sss"]] },
  { title: "Sözleşmeler", links: [["Mesafeli satış", "/mesafeli-satis"], ["Ön bilgilendirme", "/on-bilgilendirme"], ["Çerez politikası", "/cerez-politikasi"]] },
] as const;

export function Footer() {
  return (
    <footer className="mt-12 bg-ink pb-6 pt-10 text-[13px] text-neutral-400">
      <div className="mx-auto max-w-[1240px] px-4">
        <div className="grid grid-cols-2 gap-8 md:grid-cols-[2fr_1fr_1fr_1fr]">
          <div className="col-span-2 md:col-span-1">
            <Logo className="text-[22px] text-white" />
            <p className="mt-2.5 max-w-[280px]">Binlerce ürün, şeffaf fiyat, hızlı kargo.</p>
          </div>
          {cols.map((c) => (
            <div key={c.title}>
              <h4 className="mb-3 text-[13px] font-semibold text-white">{c.title}</h4>
              <ul className="space-y-1.5">
                {c.links.map(([label, href]) => (
                  <li key={href}>
                    <Link href={href} className="hover:text-white">
                      {label}
                    </Link>
                  </li>
                ))}
              </ul>
            </div>
          ))}
        </div>
        <div className="mt-8 border-t border-neutral-800 pt-4 text-[12px]">
          © {new Date().getFullYear()} Gönderbi · Tüm fiyatlara KDV dahildir.
        </div>
      </div>
    </footer>
  );
}
