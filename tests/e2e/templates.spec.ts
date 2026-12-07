import { test, expect } from '@playwright/test';
import { USERS, login, unique } from './fixtures';

/**
 * Faz 8a: yönetici bir projeyi makine tipinin şablonu yapar; aynı tipte açılan yeni proje şablondaki işlerle gelir.
 */
const SHOTS = 'var/e2e-screens';

test('projeyi şablon yap, yeni projeyi şablondan kur', async ({ page }) => {
  const id = unique();
  const type = `Kapak hattı ${id}`;
  await login(page, USERS.admin);

  await page.goto('/makine-tipleri');
  await page.getByLabel('Makine tipi adı').fill(type);
  await page.getByRole('button', { name: 'Ekle' }).click();

  await page.goto('/projeler/yeni');
  await page.getByLabel('Proje adı').fill(`Örnek kapak ${id}`);
  await page.getByLabel('Makine tipi', { exact: true }).selectOption({ label: type });
  await page.getByRole('button', { name: 'Projeyi oluştur' }).click();
  await page.getByRole('link', { name: 'Görev ekle', exact: true }).first().click();
  await page.getByLabel('Görev başlığı').fill('Gövde imalatı');
  await page.getByRole('button', { name: 'Görevi ekle' }).click();
  await page.getByRole('link', { name: 'Alt görev ekle', exact: true }).first().click();
  await page.getByLabel('Alt görev başlığı').fill('Torna');
  await page.getByRole('button', { name: 'Alt görevi ekle' }).click();

  await page.getByRole('link', { name: 'Projeler', exact: true }).first().click();
  await page.getByRole('link', { name: `Örnek kapak ${id}` }).first().click();
  await page.getByRole('link', { name: 'Şablon yap' }).click();
  await expect(page.getByLabel('Makine tipi')).toHaveValue(/\d+/);
  await page.getByRole('button', { name: 'Şablon olarak kaydet' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toContainText(`${type} şablonu`);
  await expect(page.locator('main')).toContainText('Gövde imalatı');
  await expect(page.locator('main')).toContainText('Torna');
  await page.screenshot({ path: `${SHOTS}/8a-sablon.png`, fullPage: true });

  await page.goto('/projeler/yeni');
  await page.getByLabel('Proje adı').fill(`Yeni kapak ${id}`);
  await page.getByLabel('Makine tipi', { exact: true }).selectOption({ label: type });
  await expect(page.getByLabel('Makine tipinin şablonundaki görev ve malzemeleri ekle')).toBeChecked();
  await page.screenshot({ path: `${SHOTS}/8a-yeni-proje.png`, fullPage: true });
  await page.getByRole('button', { name: 'Projeyi oluştur' }).click();

  await expect(page.getByRole('status')).toContainText('Şablondan 1 görev, 1 alt görev ve 0 malzeme eklendi.');
  await expect(page.locator('main')).toContainText('Gövde imalatı');
  await expect(page.locator('main')).toContainText('Torna');
});
