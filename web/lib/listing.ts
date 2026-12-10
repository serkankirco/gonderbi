export type SP = Record<string, string | string[] | undefined>;

const ARRAY_KEYS = ["brand", "color", "size"] as const;
const SCALAR_KEYS = ["q", "price_min", "price_max", "in_stock", "sort", "page", "category"] as const;
const FILTER_KEYS = ["brand", "color", "size", "price_min", "price_max", "in_stock"];

const values = (v: string | string[] | undefined): string[] =>
  (Array.isArray(v) ? v : v === undefined ? [] : [v]).map((s) => s.trim()).filter(Boolean);

/** Vitrin URL'si → Laravel /products sorgusu (yalnız bilinen anahtarlar; dizi alanlar `key[]`). */
export function listingParams(sp: SP): URLSearchParams {
  const out = new URLSearchParams();
  for (const k of ARRAY_KEYS) for (const v of values(sp[k])) out.append(`${k}[]`, v);
  for (const k of SCALAR_KEYS) {
    const v = values(sp[k])[0];
    if (v) out.set(k, v);
  }
  return out;
}

/** Filtre uygulanmış mı (sayfa/sıralama/arama filtre sayılmaz) → noindex kararı */
export function isFiltered(sp: SP): boolean {
  return FILTER_KEYS.some((k) => values(sp[k]).length > 0);
}

/** Çoklu seçim filtresini aç/kapa; sayfa sıfırlanır. */
export function toggleParam(qs: string, key: string, value: string): string {
  const p = new URLSearchParams(qs);
  const current = p.getAll(key);
  p.delete(key);
  p.delete("page");
  const next = current.includes(value) ? current.filter((v) => v !== value) : [...current, value];
  for (const v of next) p.append(key, v);
  return p.toString();
}

/** Tekil parametreyi ayarla/sil; sayfa sıfırlanır. */
export function setParam(qs: string, key: string, value: string | null): string {
  const p = new URLSearchParams(qs);
  p.delete("page");
  if (value === null || value === "") p.delete(key);
  else p.set(key, value);
  return p.toString();
}

export function withPage(qs: string, page: number): string {
  const p = new URLSearchParams(qs);
  p.delete("page");
  if (page > 1) p.set("page", String(page));
  return p.toString();
}

/** searchParams nesnesi → query string (vitrin URL'si için) */
export function toQueryString(sp: SP): string {
  const p = new URLSearchParams();
  for (const [k, v] of Object.entries(sp)) for (const x of values(v)) p.append(k, x);
  return p.toString();
}

export const SORT_OPTIONS = [
  { value: "relevance", label: "Önerilen" },
  { value: "price_asc", label: "En düşük fiyat" },
  { value: "price_desc", label: "En yüksek fiyat" },
  { value: "newest", label: "En yeniler" },
] as const;

/** Renk adı → çip rengi (tanınmazsa null: yazılı çip) */
const COLORS: Record<string, string> = {
  siyah: "#111111", beyaz: "#ffffff", gri: "#9ca3af", gümüş: "#c0c0c0", lacivert: "#1e3a8a", mavi: "#2563eb",
  kırmızı: "#b91c1c", bordo: "#7f1d1d", pembe: "#ec4899", mor: "#7c3aed", yeşil: "#15803d", haki: "#6b7f3a",
  sarı: "#facc15", turuncu: "#f97316", kahverengi: "#7c4a21", bej: "#e8d5b7", krem: "#f5f0e1", altın: "#d4af37",
  gold: "#d4af37", şeffaf: "transparent", lila: "#c4b5fd", turkuaz: "#14b8a6", vizon: "#a39081",
};

export function colorHex(name: string): string | null {
  return COLORS[name.toLocaleLowerCase("tr-TR").trim()] ?? null;
}
