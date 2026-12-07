import { test, expect } from '@playwright/test';
import { USERS, login, unique } from './fixtures';

/** Faz 8b: şablonu indir, CSV yükle, önizle, aktar. */
const SHOTS = 'var/e2e-screens';

test('Excel/CSV ile toplu stok kartı', async ({ page }) => {
  const id = unique();
  const prefix = `I${id.slice(0, 3).toUpperCase().replace(/[^A-Z]/g, 'X')}`;
  await login(page, USERS.admin);

  await page.goto('/stok/kategoriler');
  await page.getByRole('link', { name: 'Kategori ekle', exact: true }).first().click();
  await page.getByLabel('Kategori adı').fill(`Aktarım ${id}`);
  await page.getByLabel('Kısaltma').fill(prefix);
  await page.getByRole('button', { name: /kaydet|ekle/i }).last().click();

  await page.goto('/stok');
  await page.getByRole('link', { name: "Excel'den aktar" }).click();
  const download = page.waitForEvent('download');
  await page.getByRole('link', { name: 'Şablonu indir (.xlsx)' }).click();
  expect((await download).suggestedFilename()).toBe('stok-kartlari-sablon.xlsx');

  const csv = `Kategori;Ad;Birim;Açılış miktarı;Marka\nAktarım ${id};Rulman 6204 ${id};Adet;12;SKF ${id}\nAktarım ${id};Rulman 6205 ${id};Adet;8;SKF ${id}\n`;
  await page.locator('#import-file').setInputFiles({ name: 'stok.csv', mimeType: 'text/csv', buffer: Buffer.from(csv) });
  await page.getByRole('button', { name: 'Önizle' }).click();
  await expect(page.getByRole('status')).toContainText('2 kart aktarılmaya hazır');
  await page.screenshot({ path: `${SHOTS}/8b-onizleme.png`, fullPage: true });

  await page.getByRole('button', { name: '2 kartı aktar' }).click();
  await expect(page).toHaveURL(/\/stok$/);
  await expect(page.getByRole('status')).toContainText('2 stok kartı aktarıldı.');
  await expect(page.locator('main')).toContainText(`Rulman 6204 ${id}`);

  // 8c: aktarılan kartların QR etiketleri
  await page.goto(`/stok?q=${encodeURIComponent(`Rulman 620`)}`);
  await page.getByRole('link', { name: 'Etiket yazdır' }).click();
  await expect(page.locator('#labels .label svg').first()).toBeVisible();
  await page.screenshot({ path: `${SHOTS}/8c-etiketler.png`, fullPage: true });
});
