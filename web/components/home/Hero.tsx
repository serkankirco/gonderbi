import Link from "next/link";
import { ShoppingBag } from "lucide-react";

export function Hero() {
  return (
    <section className="my-6 grid min-h-[300px] overflow-hidden rounded-2xl bg-ink text-white md:grid-cols-[1.1fr_1fr]">
      <div className="flex flex-col justify-center gap-4 p-7 md:p-12">
        <small className="text-[12px] font-semibold tracking-[0.08em] text-orange">YENİ SEZON</small>
        <h1 className="text-[28px] font-bold leading-[1.1] tracking-[-0.03em] md:text-[40px]">
          İhtiyacın olan her şey,
          <br />
          <em className="not-italic text-orange">tek sepette.</em>
        </h1>
        <p className="max-w-[420px] text-neutral-400">
          Binlerce ürün, şeffaf fiyat ve hızlı kargo. Beğenmezsen 14 gün içinde iade et.
        </p>
        <div>
          <Link
            href="/ara"
            className="inline-flex h-[46px] items-center rounded-[var(--radius-ctl)] bg-orange px-6 font-semibold text-white transition hover:bg-orange-h"
          >
            Alışverişe başla
          </Link>
        </div>
      </div>
      <div className="hidden place-items-center bg-[radial-gradient(circle_at_60%_50%,#2a2a2a,#111_70%)] md:grid" aria-hidden>
        <div className="grid size-[220px] place-items-center rounded-full border-2 border-orange">
          <div className="grid size-[150px] place-items-center rounded-full bg-orange">
            <ShoppingBag size={64} strokeWidth={1.4} />
          </div>
        </div>
      </div>
    </section>
  );
}
