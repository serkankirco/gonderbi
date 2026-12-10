/** "kulaklik-c-12" → 12; eşleşmezse null. kind: p = ürün, c = kategori */
export function parseIdFromSlug(segment: string, kind: "p" | "c"): number | null {
  const m = new RegExp(`^.+-${kind}-([1-9]\\d{0,8})$`).exec(decodeURIComponent(segment));
  return m ? Number(m[1]) : null;
}

export function categoryUrl(c: { slug: string; id: number }): string {
  return `/${c.slug}-c-${c.id}`;
}

export function siteUrl(path = ""): string {
  const base = (process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:3000").replace(/\/$/, "");
  return `${base}${path}`;
}
