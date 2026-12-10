import { RotateCcw, ShieldCheck, Truck } from "lucide-react";
import { formatTL } from "@/lib/format";

export function DeliveryInfo({ dispatchDays, freeShipping, threshold }: { dispatchDays: number; freeShipping: boolean; threshold: string }) {
  return (
    <div className="mt-[18px] divide-y divide-line rounded-[var(--radius-card)] border border-line text-[13px]">
      <div className="flex items-center gap-3 px-3.5 py-3">
        <Truck size={22} strokeWidth={1.6} className="shrink-0 text-orange" />
        <span>
          Tahmini kargoya teslim: <b className="font-semibold">{dispatchDays} iş günü</b> ·{" "}
          {freeShipping ? (
            <span className="font-semibold text-green">Kargo bedava</span>
          ) : (
            <span>{formatTL(threshold).replace(",00", "")} üzeri kargo bedava</span>
          )}
        </span>
      </div>
      <div className="flex items-center gap-3 px-3.5 py-3">
        <RotateCcw size={22} strokeWidth={1.6} className="shrink-0 text-orange" />
        <span><b className="font-semibold">14 gün</b> içinde ücretsiz iade</span>
      </div>
      <div className="flex items-center gap-3 px-3.5 py-3">
        <ShieldCheck size={22} strokeWidth={1.6} className="shrink-0 text-orange" />
        <span>Fiyatlara <b className="font-semibold">KDV dahildir</b> · 3D Secure güvenli ödeme</span>
      </div>
    </div>
  );
}
