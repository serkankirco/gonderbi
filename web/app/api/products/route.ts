import { apiGet, ApiError } from "@/lib/api/client";
import type { SearchResponse } from "@/lib/api/types";

const ALLOWED = /^(q|brand\[\]|color\[\]|size\[\]|price_min|price_max|in_stock|sort|page|per_page|category)$/;

// "Daha fazla göster" için sonraki sayfa (tarayıcı → Next → Laravel).
export async function GET(request: Request) {
  const incoming = new URL(request.url).searchParams;
  const params = new URLSearchParams();
  incoming.forEach((v, k) => ALLOWED.test(k) && params.append(k, v.slice(0, 100)));
  try {
    const data = await apiGet<SearchResponse>("/products", { searchParams: params, revalidate: 30 });
    return Response.json(data, { headers: { "Cache-Control": "public, s-maxage=30" } });
  } catch (e) {
    return Response.json({ message: "Ürünler yüklenemedi" }, { status: e instanceof ApiError ? e.status : 502 });
  }
}
