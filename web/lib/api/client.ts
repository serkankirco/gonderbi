import "server-only";

export class ApiError extends Error {
  constructor(public status: number, path: string) {
    super(`API ${status}: ${path}`);
  }
}

export class ApiNotFound extends ApiError {
  constructor(path: string) {
    super(404, path);
  }
}

const base = () => (process.env.API_URL ?? "http://127.0.0.1:8000/api/v1").replace(/\/$/, "");

/** Laravel /api/v1 GET. Sunucu tarafında çalışır (API_URL tarayıcıya açılmaz). */
export async function apiGet<T>(
  path: string,
  init: { revalidate?: number; searchParams?: URLSearchParams } = {},
): Promise<T> {
  const qs = init.searchParams?.toString();
  const url = `${base()}${path}${qs ? `?${qs}` : ""}`;
  const res = await fetch(url, {
    headers: { Accept: "application/json" },
    next: { revalidate: init.revalidate ?? 60 },
  });
  if (res.status === 404) throw new ApiNotFound(path);
  if (!res.ok) throw new ApiError(res.status, path);
  return (await res.json()) as T;
}

/** Hata verirse yedek değer (üst bar kategori menüsü gibi kritik olmayan parçalar için). */
export async function apiGetOr<T>(path: string, fallback: T, init?: Parameters<typeof apiGet>[1]): Promise<T> {
  try {
    return await apiGet<T>(path, init);
  } catch {
    return fallback;
  }
}
