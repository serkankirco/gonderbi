import { discountPercent, formatTL } from "@/lib/format";

export function PriceTag({
  price,
  compareAt,
  size = "sm",
  muted = false,
}: {
  price: string | null;
  compareAt: string | null;
  size?: "sm" | "lg";
  muted?: boolean;
}) {
  if (!price) return null;
  const pct = discountPercent(price, compareAt);

  return (
    <div className={`flex flex-wrap items-baseline ${size === "lg" ? "gap-3" : "gap-x-2 gap-y-0.5"}`}>
      <strong
        className={`font-bold tabular-nums ${muted ? "text-muted" : ""} ${
          size === "lg" ? "text-[28px] tracking-[-0.02em]" : "text-[15px] md:text-[17px]"
        }`}
      >
        {formatTL(price)}
      </strong>
      {pct && compareAt && (
        <>
          <s className={`text-muted ${size === "lg" ? "text-[15px]" : "text-[12px]"}`}>{formatTL(compareAt)}</s>
          {size === "lg" && <span className="rounded-md bg-red px-2 py-0.5 text-[12px] font-bold text-white">%{pct}</span>}
        </>
      )}
    </div>
  );
}
