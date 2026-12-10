import { test } from "node:test";
import assert from "node:assert/strict";
import { isFiltered, listingParams, toggleParam, withPage } from "../listing";

test("listingParams yalnız bilinen anahtarlar, diziler [] ile", () => {
  const p = listingParams({ brand: ["3", "x"], foo: "1", page: "2", color: "Siyah" });
  assert.equal(p.toString(), "brand%5B%5D=3&brand%5B%5D=x&color%5B%5D=Siyah&page=2");
});

test("listingParams boş değerleri atar", () => {
  assert.equal(listingParams({ q: "", sort: "price_asc", in_stock: "1" }).toString(), "in_stock=1&sort=price_asc");
});

test("isFiltered: sayfa ve sıralama filtre sayılmaz", () => {
  assert.equal(isFiltered({ page: "2" }), false);
  assert.equal(isFiltered({ sort: "price_asc" }), false);
  assert.equal(isFiltered({ brand: "3" }), true);
  assert.equal(isFiltered({ in_stock: "1" }), true);
});

test("toggleParam ekler/çıkarır ve sayfayı sıfırlar", () => {
  assert.equal(toggleParam("brand=3&page=4", "brand", "5"), "brand=3&brand=5");
  assert.equal(toggleParam("brand=3&brand=5", "brand", "3"), "brand=5");
});

test("withPage", () => {
  assert.equal(withPage("brand=3&page=2", 3), "brand=3&page=3");
  assert.equal(withPage("brand=3&page=2", 1), "brand=3");
});
