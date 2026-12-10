const tl = new Intl.NumberFormat("tr-TR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** "1249.9" → "1.249,90 TL" */
export function formatTL(value: string | number): string {
  return `${tl.format(typeof value === "number" ? value : Number(value))} TL`;
}

/** İndirim yüzdesi (tam sayı), indirim yoksa null */
export function discountPercent(price: string | null, compareAt: string | null): number | null {
  if (!price || !compareAt) return null;
  const p = Number(price);
  const c = Number(compareAt);
  if (!(c > p) || p <= 0) return null;
  const pct = Math.round((1 - p / c) * 100);
  return pct > 0 ? pct : null;
}
