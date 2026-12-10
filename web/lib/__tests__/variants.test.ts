import { test } from "node:test";
import assert from "node:assert/strict";
import { defaultSelection, isOptionAvailable, pickVariant } from "../variants";
import type { Variant } from "../api/types";

const v = (id: number, renk: string, beden: string, in_stock: boolean): Variant => ({
  id, sku: `S${id}`, options: { renk, beden }, price: "100.00", compare_at_price: null, in_stock, low_stock: false,
});
const variants = [v(1, "Siyah", "M", true), v(2, "Siyah", "L", false), v(3, "Beyaz", "M", true), v(4, "Beyaz", "L", true)];

test("stoksuz kombinasyon seçilemez", () => {
  assert.equal(isOptionAvailable(variants, { renk: "Siyah" }, "beden", "L"), false);
  assert.equal(isOptionAvailable(variants, { renk: "Beyaz" }, "beden", "L"), true);
  assert.equal(isOptionAvailable(variants, {}, "beden", "L"), true);
});

test("pickVariant tam eşleşme", () => {
  assert.equal(pickVariant(variants, { renk: "Beyaz", beden: "M" })?.id, 3);
  assert.equal(pickVariant(variants, { renk: "Beyaz" }), null);
});

test("seçeneksiz tek varyant", () => {
  const single: Variant[] = [{ ...v(9, "", "", true), options: {} }];
  assert.equal(pickVariant(single, {})?.id, 9);
  assert.deepEqual(defaultSelection(single), {});
});

test("varsayılan seçim ilk stoklu varyant", () => {
  assert.deepEqual(defaultSelection([v(2, "Siyah", "L", false), v(3, "Beyaz", "M", true)]), { renk: "Beyaz", beden: "M" });
  assert.deepEqual(defaultSelection([v(2, "Siyah", "L", false)]), { renk: "Siyah", beden: "L" });
});

import { sanitizeHtml } from "../sanitize";

test("sanitizeHtml öznitelik ve tehlikeli etiketleri atar", () => {
  assert.equal(
    sanitizeHtml('<p onclick="x()">Merhaba <strong style="c">dünya</strong><script>alert(1)</script><img src=x onerror=y></p><a href="j">l</a>'),
    "<p>Merhaba <strong>dünya</strong></p>l",
  );
});
