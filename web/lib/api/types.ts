// Laravel /api/v1 yanıtlarının birebir tipleri. Para alanları string decimal ("1249.90").

export type ProductCard = {
  id: number;
  title: string;
  brand: string | null;
  url: string;
  image: string | null;
  price_min: string | null;
  compare_at_price: string | null;
  in_stock: boolean;
  low_stock: boolean;
  free_shipping: boolean;
  colors_count: number;
};

export type Facets = {
  brands: { id: number; name: string; count: number }[];
  colors: { value: string; count: number }[];
  sizes: { value: string; count: number }[];
  price: { min: string | null; max: string | null };
};

export type SearchResponse = {
  data: ProductCard[];
  facets: Facets;
  meta: { total: number; page: number; per_page: number; last_page: number };
};

export type Crumb = { name: string; url: string };

export type Variant = {
  id: number;
  sku: string;
  options: Record<string, string>;
  price: string | null;
  compare_at_price: string | null;
  in_stock: boolean;
  low_stock: boolean;
};

export type ProductDetail = {
  id: number;
  title: string;
  slug: string;
  url: string;
  brand: { id: number; name: string } | null;
  breadcrumb: Crumb[];
  description: string | null;
  images: { main: string; thumb: string }[];
  attributes: Record<string, string>;
  options: Partial<Record<"renk" | "beden", string[]>>;
  variants: Variant[];
  price_min: string | null;
  compare_at_price: string | null;
  in_stock: boolean;
  shipping: { free: boolean; threshold: string };
  dispatch_days: number;
  seo: { title: string; description: string };
  related: ProductCard[];
};

export type CategoryNode = {
  id: number;
  name: string;
  slug: string;
  url: string;
  image: string | null;
  children: CategoryNode[];
};

export type CategoryDetail = {
  id: number;
  name: string;
  slug: string;
  url: string;
  breadcrumb: Crumb[];
  children: { id: number; name: string; slug: string; url: string }[];
};

export type HomeResponse = {
  categories: Omit<CategoryNode, "children">[];
  sections: { key: string; title: string; products: ProductCard[] }[];
};

export type SuggestResponse = {
  products: ProductCard[];
  categories: { name: string; url: string }[];
};
