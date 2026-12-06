import { test, expect } from '@playwright/test';
import { USERS, login } from './fixtures';

/**
 * Faz 5: karttan giriş/çıkış/düzeltme ve kör stok sayımı.
 * Kendi kategorisini ve kartlarını oluşturur (diğer testlerden bağımsız).
 */
test.describe.serial('Stok hareketleri ve sayım', () => {
  test('hazırlık: kategori ve iki kart', async ({ page }) => {
    await login(page, USERS.admin);
    await page.goto('/stok/kategoriler/yeni');
    await page.getByLabel('Kategori adı').fill('Rakor');
    await page.getByLabel('Kısaltma').fill('RKR');
    await page.getByRole('button', { name: 'Kategoriyi ekle' }).click();
    await expect(page.getByRole('status')).toContainText('Rakor');

    for (const [name, qty] of [['Düz rakor 8 mm', '50'], ['Dirsek rakor 6 mm', '20']]) {
      await page.goto('/stok/yeni');
      await page.getByRole('link', { name: /Rakor/ }).first().click();
      await page.getByLabel('Malzeme adı').fill(name);
      await page.getByLabel('Açılış miktarı').fill(qty);
      await page.getByRole('button', { name: 'Stok kartını oluştur' }).click();
      await expect(page).toHaveURL(/\/stok\/RKR-000\d$/);
    }
  });

  test('karttan giriş, çıkış ve düzeltme', async ({ page }) => {
    await login(page, USERS.admin);
    await page.goto('/stok/RKR-0001');

    await page.getByRole('link', { name: 'Giriş', exact: true }).click();
    await page.getByLabel(/Giren miktar/).fill('30');
    await page.getByLabel(/Not/).fill('İrsaliye 1001');
    await page.getByRole('button', { name: 'Girişi kaydet' }).click();
    await expect(page.getByRole('status')).toContainText('RKR-0001 → 80 adet');

    await page.getByRole('link', { name: 'Çıkış', exact: true }).click();
    await page.getByLabel(/Çıkan miktar/).fill('100');
    await page.getByRole('button', { name: 'Çıkışı kaydet' }).click();
    await expect(page.getByRole('alert')).toContainText('Stok yetersiz');
    await page.getByLabel(/Çıkan miktar/).fill('15');
    await page.getByRole('button', { name: 'Çıkışı kaydet' }).click();
    await expect(page.getByRole('status')).toContainText('65 adet');

    await page.getByRole('link', { name: 'Düzeltme', exact: true }).click();
    await page.getByLabel(/Doğru miktar/).fill('64');
    await page.getByLabel(/Not/).fill('Bir adet hasarlı');
    await page.getByRole('button', { name: 'Düzeltmeyi kaydet' }).click();
    await expect(page.getByRole('status')).toContainText('64 adet');

    const history = page.locator('[data-test="movements"]').first();
    await expect(history).toContainText('Bir adet hasarlı');
    await expect(history).toContainText('İrsaliye 1001');
  });

  test('kör sayım, fark ve onay', async ({ page }) => {
    await login(page, USERS.admin);
    await page.getByRole('navigation', { name: 'Ana menü' }).getByRole('link', { name: 'Sayım' }).click();
    await page.getByLabel('Kapsam').selectOption({ label: 'Rakor' });
    await page.getByLabel(/Not/).fill('Rakor rafı');
    await page.getByRole('button', { name: 'Sayımı başlat' }).click();
    await expect(page.getByRole('status')).toContainText('(2 kart)');

    const first = page.locator('[data-line="RKR-0001"]');
    const second = page.locator('[data-line="RKR-0002"]');
    await expect(first).not.toContainText('Sistem:');

    await first.getByRole('textbox').fill('60');
    await second.getByRole('textbox').fill('20');
    await page.getByRole('button', { name: 'Sayılanları kaydet' }).click();
    await expect(page.locator('[data-test="progress"]')).toContainText('2 / 2');
    await expect(first).toContainText('Fark: -4 adet');
    await expect(second).toContainText('Fark yok');

    page.once('dialog', (d) => d.accept());
    await page.getByRole('button', { name: 'Sayımı onayla' }).click();
    await expect(page.getByRole('status')).toContainText('1 kartın miktarı düzeltildi');
    await expect(page.locator('input[name^="counted"]')).toHaveCount(0);

    await page.goto('/stok/RKR-0001');
    await expect(page.locator('[data-test="quantity"]')).toContainText('60 adet');
    await expect(page.locator('[data-test="movements"]').first()).toContainText('Sayım farkı');
  });

  test('çalışan sayım menüsünü ve hareket düğmelerini görmez', async ({ page }) => {
    await login(page, USERS.worker);
    await expect(page.getByRole('navigation', { name: 'Ana menü' }).getByRole('link', { name: 'Sayım' })).toHaveCount(0);
    await page.goto('/stok/RKR-0001');
    await expect(page.getByRole('link', { name: 'Giriş', exact: true })).toHaveCount(0);
    const response = await page.goto('/stok/sayimlar');
    expect(response?.status()).toBe(403);
  });
});
