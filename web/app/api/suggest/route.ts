import { apiGetOr } from "@/lib/api/client";
import type { SuggestResponse } from "@/lib/api/types";

// Tarayıcı → Next → Laravel. API adresi istemciye açılmaz.
export async function GET(request: Request) {
  const q = (new URL(request.url).searchParams.get("q") ?? "").trim().slice(0, 100);
  if (q.length < 2) return Response.json({ products: [], categories: [] });

  const data = await apiGetOr<SuggestResponse>(
    "/search/suggest",
    { products: [], categories: [] },
    { revalidate: 30, searchParams: new URLSearchParams({ q }) },
  );
  return Response.json(data, { headers: { "Cache-Control": "public, s-maxage=30" } });
}
