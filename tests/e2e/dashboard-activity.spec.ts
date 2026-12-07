import { test, expect } from '@playwright/test';
import { USERS, login, unique } from './fixtures';

/**
 * Faz 7b: yönetici proje + görev açar, görevi düzenler → görev sayfasında ve /etkinlik'te kayıtlar görünür;
 * panoda devam eden projeler, departman yükü ve son etkinlikler blokları görünür.
 */
const SHOTS = 'var/e2e-screens';

test('etkinlik geçmişi ve pano blokları', async ({ page }) => {
  const id = unique();
  await login(page, USERS.admin);

  await page.goto('/projeler/yeni');
  await page.getByLabel('Proje adı').fill(`Pano projesi ${id}`);
  await page.getByRole('button', { name: 'Projeyi oluştur' }).click();
  const projectCode = (await page.locator('h1').first().textContent())?.match(/PRJ-\d{4}-\d+/)?.[0];
  await page.getByRole('link', { name: 'Görev ekle', exact: true }).first().click();
  await page.getByLabel('Görev başlığı').fill(`Gövde ${id}`);
  await page.getByRole('button', { name: 'Görevi ekle' }).click();
  await expect(page).toHaveURL(/\/gorevler\/\d+$/);

  await page.getByRole('link', { name: 'Düzenle' }).first().click();
  await page.getByLabel('Görev başlığı').fill(`Gövde kaynağı ${id}`);
  await page.getByRole('button', { name: 'Değişiklikleri kaydet' }).click();

  const activity = page.locator('#etkinlik');
  await expect(activity).toContainText(`Görev güncellendi: #1 Gövde kaynağı ${id} (Başlık)`);
  await expect(activity).toContainText(`Görev eklendi: #1 Gövde ${id}`);
  await page.screenshot({ path: `${SHOTS}/7b-gorev-etkinlik.png`, fullPage: true });

  await page.goto('/etkinlik');
  await expect(page.getByRole('heading', { name: 'Etkinlik', level: 1 })).toBeVisible();
  if (projectCode) {
    await page.getByLabel('Proje').selectOption(projectCode);
    await expect(page).toHaveURL(new RegExp(`proje=${projectCode}`));
    await expect(page.locator('#etkinlik-listesi li')).toHaveCount(3);
  }
  await page.screenshot({ path: `${SHOTS}/7b-etkinlik.png`, fullPage: true });

  await page.goto('/');
  await expect(page.locator('#project-progress')).toContainText(`Pano projesi ${id}`);
  await expect(page.locator('#department-load')).toBeVisible();
  await expect(page.locator('#recent-activity')).toContainText(`Gövde kaynağı ${id}`);
  await expect(page.locator('#critical-stock')).toBeVisible();
  await page.screenshot({ path: `${SHOTS}/7b-pano.png`, fullPage: true });
});
