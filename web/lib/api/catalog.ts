import "server-only";
import { notFound } from "next/navigation";
import { apiGet, ApiNotFound } from "./client";

/** API 404 → Next notFound(); diğer hatalar error.tsx'e gider. */
export async function getOr404<T>(path: string, init?: Parameters<typeof apiGet>[1]): Promise<T> {
  try {
    return await apiGet<T>(path, init);
  } catch (e) {
    if (e instanceof ApiNotFound) notFound();
    throw e;
  }
}
