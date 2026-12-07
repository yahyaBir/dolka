import { test, expect } from '@playwright/test';
import { USERS, login } from './fixtures';

/**
 * Stok kartları: kategori + teknik alanlar (JS ile satır ekleme), kategoriye göre dinamik kart formu,
 * açılış hareketi, teknik özellikle filtreleme ve fiyatın çalışandan gizlenmesi.
 */
test.describe.serial('Stok kartları', () => {
  test('yönetici teknik alanlı kategori tanımlar', async ({ page }) => {
    await login(page, USERS.admin);
    await page.getByRole('navigation', { name: 'Ana menü' }).getByRole('link', { name: 'Kategoriler' }).click();
    await page.getByRole('link', { name: 'Kategori ekle', exact: true }).first().click();

    await page.getByLabel('Kategori adı').fill('Sac');
    await page.getByLabel('Kısaltma').fill('sac');
    await page.getByLabel('Varsayılan birim').selectOption({ label: 'Kilogram' });

    const rows = page.locator('[data-collection-target="item"]');
    await page.getByRole('button', { name: 'Teknik alan ekle' }).click();
    await rows.nth(0).getByLabel('Alan adı').fill('Kalınlık');
    await rows.nth(0).getByLabel('Tür').selectOption({ label: 'Sayı' });
    await rows.nth(0).getByLabel('Birim').fill('mm');
    await expect(rows.nth(0).getByLabel('Seçenekler')).toBeHidden();

    await page.getByRole('button', { name: 'Teknik alan ekle' }).click();
    await rows.nth(1).getByLabel('Alan adı').fill('Kalite');
    await rows.nth(1).getByLabel('Tür').selectOption({ label: 'Seçim listesi' });
    await expect(rows.nth(1).getByLabel('Birim')).toBeHidden();
    await rows.nth(1).getByLabel('Seçenekler').fill('DKP\nPaslanmaz 304\nGalvaniz');

    // Yanlışlıkla eklenen üçüncü satır kaldırılır (değeri olmadığı için onay sorulmaz).
    await page.getByRole('button', { name: 'Teknik alan ekle' }).click();
    await expect(rows).toHaveCount(3);
    await rows.nth(2).getByRole('button', { name: 'Alanı kaldır' }).click();
    await expect(rows).toHaveCount(2);

    await page.getByRole('button', { name: 'Kategoriyi ekle' }).click();
    await expect(page.getByRole('status')).toContainText('Sac');
    await expect(page.getByRole('main')).toContainText('SAC');
  });

  test('depo kartı kategori alanlarıyla oluşturur, açılış hareketi yazılır', async ({ page }) => {
    await login(page, USERS.admin);
    await page.goto('/stok/yeni');
    await page.getByRole('link', { name: /Sac/ }).first().click();

    await page.getByLabel('Malzeme adı').fill('DKP sac 2 mm');
    await page.getByLabel('Açılış miktarı').fill('125,5');
    await page.getByLabel('Kritik seviye').fill('200');
    await page.getByLabel('Kalınlık').fill('2');
    await page.getByLabel('Kalite').selectOption('DKP');
    await page.getByLabel('Son alış fiyatı (birim)').fill('42,50');
    await page.getByRole('button', { name: 'Stok kartını oluştur' }).click();

    await expect(page).toHaveURL('/stok/SAC-0001');
    await expect(page.getByRole('status')).toContainText('SAC-0001');
    const main = page.getByRole('main');
    await expect(main).toContainText('125,5 kg');
    await expect(main).toContainText('Kritik');
    await expect(main).toContainText('2 mm');
    await expect(main).toContainText('Açılış');
    await expect(main).toContainText('42,50');

    // İkinci kart: farklı kalınlık, filtre testinde ayırt etmek için.
    await page.goto('/stok/yeni');
    await page.getByRole('link', { name: /Sac/ }).first().click();
    await page.getByLabel('Malzeme adı').fill('Paslanmaz sac 5 mm');
    await page.getByLabel('Açılış miktarı').fill('40');
    await page.getByLabel('Kalınlık').fill('5');
    await page.getByLabel('Kalite').selectOption('Paslanmaz 304');
    await page.getByRole('button', { name: 'Stok kartını oluştur' }).click();
    await expect(page).toHaveURL('/stok/SAC-0002');
  });

  test('liste teknik özelliğe göre filtrelenir', async ({ page }) => {
    await login(page, USERS.admin);
    await page.getByRole('navigation', { name: 'Ana menü' }).getByRole('link', { name: 'Stok kartları' }).click();
    await expect(page.getByRole('main')).toContainText('SAC-0002');

    await page.getByLabel('Kategori').selectOption({ label: 'Sac' });
    await page.getByRole('button', { name: 'Filtrele' }).click();
    await page.getByLabel('Kalınlık en çok').fill('2,5');
    await page.getByRole('button', { name: 'Filtrele' }).click();

    const main = page.getByRole('main');
    await expect(main).toContainText('SAC-0001');
    await expect(main).not.toContainText('SAC-0002');
  });

  test('çalışan kartı görür ama fiyatı göremez, düzenleyemez', async ({ page }) => {
    await login(page, USERS.worker);
    await page.getByRole('navigation', { name: 'Ana menü' }).getByRole('link', { name: 'Stok kartları' }).click();
    await expect(page.getByRole('navigation', { name: 'Ana menü' }).getByRole('link', { name: 'Kategoriler' })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Stok kartı ekle', exact: true })).toHaveCount(0);

    await page.goto('/stok/SAC-0001');
    const main = page.getByRole('main');
    await expect(main).toContainText('DKP sac 2 mm');
    await expect(main).not.toContainText('42,50');
    await expect(main).not.toContainText('₺');
    await expect(page.getByRole('link', { name: 'Düzenle' })).toHaveCount(0);
  });
});
