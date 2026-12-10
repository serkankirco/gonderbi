import { test } from "node:test";
import assert from "node:assert/strict";
import { formatTL } from "../format";
import { categoryUrl, parseIdFromSlug } from "../urls";

test("formatTL Türk lirası biçimi", () => {
  assert.equal(formatTL("1249.9"), "1.249,90 TL");
  assert.equal(formatTL(89.9), "89,90 TL");
  assert.equal(formatTL("1500.00"), "1.500,00 TL");
});

test("parseIdFromSlug", () => {
  assert.equal(parseIdFromSlug("kulaklik-c-12", "c"), 12);
  assert.equal(parseIdFromSlug("kablosuz-kulaklik-p-345", "p"), 345);
  assert.equal(parseIdFromSlug("kulaklik", "c"), null);
  assert.equal(parseIdFromSlug("a-p-7", "c"), null);
  assert.equal(parseIdFromSlug("-c-0", "c"), null);
  assert.equal(parseIdFromSlug("x-c-12abc", "c"), null);
});

test("categoryUrl", () => {
  assert.equal(categoryUrl({ slug: "kulaklik", id: 12 }), "/kulaklik-c-12");
});
