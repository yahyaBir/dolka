import { test, expect, type Page } from '@playwright/test';
import { USERS, login, unique } from './fixtures';

/**
 * Faz 6 uçtan uca akış: göreve malzeme eklenir → çalışan işi kontrole gönderir →
 * yönetici onay ekranında gerçek miktarı yazar, stok düşer → yeniden açınca iade edilir.
 * Stok yetmeyen alt görevin onayı engellenir.
 */
test.describe.serial('Görev malzemeleri', () => {
  const id = unique();
  // Kategori kısaltması yalnızca harf olabilir.
  const prefix = 'M' + Date.now().toString(26).slice(-4).replace(/[0-9]/g, (d) => 'ABCDEFGHIJ'[Number(d)]).toUpperCase();
  const category = `Malzeme ${id}`;
  const itemName = `DKP sac ${id}`;
  const welding = `Gövde kaynağı ${id}`;
  const frame = `Çerçeve kaynağı ${id}`;
  let taskUrl = '';
  let itemUrl = '';

  const myCard = (page: Page, title: string) => page.locator('article').filter({ hasText: title });

  test('yönetici kartı, işi ve malzemeleri hazırlar', async ({ page }) => {
    await login(page, USERS.admin);

    await page.goto('/stok/kategoriler/yeni');
    await page.getByLabel('Kategori adı').fill(category);
    await page.getByLabel('Kısaltma').fill(prefix);
    await page.getByLabel('Varsayılan birim').selectOption({ label: 'Kilogram' });
    await page.getByRole('button', { name: 'Kategoriyi ekle' }).click();
    await expect(page.getByRole('status')).toContainText(category);

    await page.goto('/stok/yeni');
    await page.getByRole('link', { name: new RegExp(category) }).first().click();
    await page.getByLabel('Malzeme adı').fill(itemName);
    await page.getByLabel('Açılış miktarı').fill('20');
    await page.getByRole('button', { name: 'Stok kartını oluştur' }).click();
    await expect(page).toHaveURL(`/stok/${prefix}-0001`);
    itemUrl = `/stok/${prefix}-0001`;

    await page.goto('/projeler/yeni');
    await page.getByLabel('Proje adı').fill(`Malzeme projesi ${id}`);
    await page.getByRole('button', { name: 'Projeyi oluştur' }).click();
    await page.getByRole('link', { name: 'Görev ekle', exact: true }).first().click();
    await page.getByLabel('Görev başlığı').fill('Şasi imalatı');
    await page.getByRole('button', { name: 'Görevi ekle' }).click();
    await expect(page).toHaveURL(/\/gorevler\/\d+$/);
    taskUrl = new URL(page.url()).pathname;

    for (const title of [welding, frame]) {
      await page.getByRole('link', { name: 'Alt görev ekle', exact: true }).first().click();
      await page.getByLabel('Alt görev başlığı').fill(title);
      await page.getByLabel('Sorumlu').selectOption({ label: USERS.worker.fullName });
      await page.getByRole('button', { name: 'Alt görevi ekle' }).click();
    }

    const addMaterial = async (subTask: string, quantity: string) => {
      await page.getByRole('link', { name: 'Malzeme ekle', exact: true }).click();
      await page.getByLabel('Stok kartı').selectOption({ label: `${prefix}-0001 · ${itemName} (kg)` });
      await page.getByLabel('Tüketecek alt görev').selectOption({ label: subTask });
      await page.getByLabel('Planlanan miktar').fill(quantity);
      await page.getByRole('button', { name: 'Malzemeyi ekle' }).click();
      await expect(page).toHaveURL(taskUrl);
    };
    await addMaterial(welding, '10');
    await addMaterial(frame, '30');

    const materials = page.locator('#malzemeler');
    await expect(materials.locator('[data-test="material"]').filter({ hasText: '10 kg' })).toContainText('Bekliyor');
    await expect(materials.locator('[data-test="material"]').filter({ hasText: '30 kg' })).toContainText('Stok yetersiz');
  });

  test('çalışan iki işi de kontrole gönderir', async ({ page }) => {
    await login(page, USERS.worker);
    await page.goto('/islerim');
    for (const title of [welding, frame]) {
      await myCard(page, title).getByRole('button', { name: 'Başla' }).click();
      await expect(page.getByRole('status')).toContainText('devam ediyor');
      await myCard(page, title).getByRole('button', { name: 'Kontrole gönder' }).click();
      await expect(page.getByRole('status')).toContainText('kontrolde');
    }
  });

  test('yönetici gerçek miktarla onaylar, stok düşer', async ({ page }) => {
    await login(page, USERS.admin);
    await page.goto(taskUrl);
    await page.locator('[id^="alt-gorev-"]').filter({ hasText: welding }).getByRole('link', { name: 'Onayla' }).click();

    await expect(page.getByRole('heading', { level: 1 })).toContainText('Onayla ve malzemeleri düş');
    const used = page.getByLabel('Kullanılan (kg)');
    await expect(used).toHaveValue('10');
    await used.fill('12,5');
    await page.getByRole('button', { name: 'Onayla ve stoktan düş' }).click();

    await expect(page).toHaveURL(taskUrl);
    await expect(page.getByRole('status')).toContainText('malzemeler stoktan düşüldü');
    await expect(page.locator('#malzemeler [data-test="material"]').filter({ hasText: '12,5 kg' })).toContainText('Düşüldü');

    await page.goto(itemUrl);
    await expect(page.getByRole('main')).toContainText('7,5 kg');
    await expect(page.getByRole('main')).toContainText('İşte kullanım');
  });

  test('stok yetmeyen işin onayı engellenir', async ({ page }) => {
    await login(page, USERS.admin);
    await page.goto(taskUrl);
    await page.locator('[id^="alt-gorev-"]').filter({ hasText: frame }).getByRole('link', { name: 'Onayla' }).click();
    await page.getByRole('button', { name: 'Onayla ve stoktan düş' }).click();

    await expect(page.getByRole('alert')).toContainText('Stok yetersiz');
    await expect(page.getByRole('alert')).toContainText('gereken 30 kg, mevcut 7,5 kg');
    await page.getByRole('link', { name: 'Vazgeç' }).click();
    await expect(page).toHaveURL(/\/alt-gorevler\/\d+$/);
    await expect(page.getByRole('main')).toContainText('Kontrolde');
  });

  test('yeniden açılan işin malzemesi stoğa iade edilir', async ({ page }) => {
    await login(page, USERS.admin);
    await page.goto(taskUrl);
    await page.locator('[id^="alt-gorev-"]').filter({ hasText: welding }).getByRole('link', { name: welding, exact: true }).click();
    await expect(page).toHaveURL(/\/alt-gorevler\/\d+$/);
    await page.locator('summary', { hasText: 'Yeniden aç' }).click();
    await page.getByLabel('Sebep').fill('Ölçü hatalı');
    await page.getByRole('button', { name: 'Yeniden aç' }).click();
    await expect(page.getByRole('status')).toContainText('devam ediyor');

    await page.goto(itemUrl);
    await expect(page.getByRole('main')).toContainText('20 kg');
    await expect(page.getByRole('main')).toContainText('İade');
  });
});
