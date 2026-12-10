import { expect, test } from "@playwright/test";

// Yerel API seed'li ve ayakta olmalı (en az birkaç aktif, stoklu, kategorili ürün).
test("anasayfa → ürün → kategori", async ({ page }) => {
  await page.goto("/");
  const card = page.locator('main a[href*="-p-"]').first();
  await expect(card).toBeVisible();
  await card.click();
  await expect(page.locator("h1")).toBeVisible();
  await expect(page.getByRole("button", { name: /Sepete ekle|Tükendi/ }).first()).toBeVisible();

  const crumb = page.getByRole("navigation", { name: "Konum" }).getByRole("link").nth(1);
  await crumb.click();
  await expect(page).toHaveURL(/-c-\d+/);
  await expect(page.locator('main a[href*="-p-"]').first()).toBeVisible();
});

test("olmayan ürün 404", async ({ page }) => {
  const res = await page.goto("/urun/olmayan-sayfa-p-99999999");
  expect(res?.status()).toBe(404);
  await expect(page.getByText("Aradığın sayfayı bulamadık")).toBeVisible();
});

test("arama sonuç verir", async ({ page }) => {
  await page.goto("/");
  await page.getByRole("searchbox", { name: "Ara" }).or(page.getByLabel("Ara").first()).fill("a");
  await page.keyboard.press("Enter");
  await expect(page).toHaveURL(/\/ara\?q=a/);
  await expect(page.locator("h1")).toContainText("“a”");
});
