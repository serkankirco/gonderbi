import { MessageSquare, RotateCcw, ShieldCheck, Truck } from "lucide-react";
import { formatTL } from "@/lib/format";

export function TrustBar({ threshold }: { threshold: string }) {
  const items = [
    { Icon: Truck, title: "Hızlı kargo", sub: `${formatTL(threshold).replace(",00", "")} üzeri ücretsiz` },
    { Icon: RotateCcw, title: "14 gün iade", sub: "Sorgusuz, kolay iade" },
    { Icon: ShieldCheck, title: "Güvenli ödeme", sub: "3D Secure ile korunur" },
    { Icon: MessageSquare, title: "Destek", sub: "Hafta içi 09:00–18:00" },
  ];
  return (
    <section className="my-10 grid grid-cols-2 gap-4 rounded-2xl border border-line bg-white p-6 md:grid-cols-4">
      {items.map(({ Icon, title, sub }) => (
        <div key={title} className="flex items-center gap-3">
          <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-orange-soft text-orange">
            <Icon size={22} strokeWidth={1.6} />
          </span>
          <p>
            <b className="block text-[14px]">{title}</b>
            <small className="text-[12px] text-muted">{sub}</small>
          </p>
        </div>
      ))}
    </section>
  );
}
