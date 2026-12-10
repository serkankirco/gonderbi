import type { Variant } from "./api/types";

export type Selection = Record<string, string>;

const matches = (v: Variant, sel: Selection) => Object.entries(sel).every(([k, val]) => v.options[k] === val);

/** Seçimle tam eşleşen varyant (tüm seçenek anahtarları seçilmiş olmalı). */
export function pickVariant(variants: Variant[], sel: Selection): Variant | null {
  const keys = new Set(variants.flatMap((v) => Object.keys(v.options)));
  if ([...keys].some((k) => !(k in sel))) return null;
  return variants.find((v) => matches(v, sel)) ?? null;
}

/** Diğer seçimler sabitken key=value seçilirse stoklu bir varyant kalır mı? */
export function isOptionAvailable(variants: Variant[], sel: Selection, key: string, value: string): boolean {
  const rest = Object.fromEntries(Object.entries(sel).filter(([k]) => k !== key));
  return variants.some((v) => v.in_stock && v.options[key] === value && matches(v, rest));
}

/** İlk stoklu varyantın seçenekleri; hiç stok yoksa ilk varyantınki. */
export function defaultSelection(variants: Variant[]): Selection {
  const v = variants.find((x) => x.in_stock) ?? variants[0];
  return v ? Object.fromEntries(Object.entries(v.options).filter(([, val]) => val !== "")) : {};
}
