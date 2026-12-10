import { formatTL } from "@/lib/format";

export function TopStrip({ threshold }: { threshold: string }) {
  return (
    <div className="bg-ink text-[12px] text-neutral-300">
      <div className="mx-auto flex h-8 max-w-[1240px] items-center justify-center gap-7 px-4">
        <span>
          <b className="font-semibold text-white">{formatTL(threshold).replace(",00", "")}</b> üzeri kargo bedava
        </span>
        <span className="hidden sm:inline">
          <b className="font-semibold text-white">14 gün</b> koşulsuz iade
        </span>
        <span className="hidden sm:inline">
          <b className="font-semibold text-white">Güvenli ödeme</b> · 3D Secure
        </span>
      </div>
    </div>
  );
}
