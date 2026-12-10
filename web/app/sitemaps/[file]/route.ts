import { notFound } from "next/navigation";
import { apiGet } from "@/lib/api/client";
import { urlset, xml } from "@/lib/sitemap";

export const dynamic = "force-dynamic";

export async function GET(_req: Request, { params }: { params: Promise<{ file: string }> }) {
  const { file } = await params;

  if (file === "categories.xml") {
    const { data } = await apiGet<{ data: { url: string }[] }>("/sitemap/categories", { revalidate: 3600 });
    return xml(urlset([{ url: "/" }, ...data]));
  }

  const m = /^products-([1-9]\d{0,4})\.xml$/.exec(file);
  if (!m) notFound();
  const page = new URLSearchParams({ page: m[1] });
  const { data } = await apiGet<{ data: { url: string; updated_at: string | null }[] }>("/sitemap/products", { revalidate: 3600, searchParams: page });
  if (data.length === 0) notFound();
  return xml(urlset(data.map((d) => ({ url: d.url, lastmod: d.updated_at }))));
}
