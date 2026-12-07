import { test, expect } from '@playwright/test';
import { USERS, login, unique } from './fixtures';

test.describe('Kullanıcı yönetimi (yönetici)', () => {
  test.beforeEach(async ({ page }) => {
    await login(page, USERS.admin);
  });

  test('yan menüden kullanıcılar sayfasına gidilir', async ({ page }) => {
    await page.getByRole('navigation', { name: 'Ana menü' }).getByRole('link', { name: 'Kullanıcılar' }).click();
    await expect(page).toHaveURL('/kullanicilar');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Kullanıcılar');
    await expect(page.getByRole('link', { name: 'Kemal Usta', exact: true })).toBeVisible();
  });

  test('yeni kullanıcı eklenir ve listede görünür', async ({ page }) => {
    const id = unique();
    await page.goto('/kullanicilar');
    await page.getByRole('link', { name: 'Kullanıcı ekle', exact: true }).click();

    await page.getByLabel('Ad soyad').fill(`Gülşen Depo ${id}`);
    await page.getByLabel('Kullanıcı adı').fill(`Gülşen.${id}`);
    await page.getByLabel('Departman').selectOption({ label: 'Depo' });
    await page.getByText('Depo sorumlusu', { exact: true }).click();
    await page.getByLabel('Şifre', { exact: true }).fill('parola123');
    await page.getByLabel('Şifre (tekrar)').fill('parola123');
    await page.getByRole('button', { name: 'Kullanıcıyı ekle' }).click();

    await expect(page).toHaveURL('/kullanicilar');
    await expect(page.getByRole('status')).toHaveText(`Gülşen Depo ${id} eklendi.`);
    const row = page.getByRole('row', { name: new RegExp(`Gülşen Depo ${id}`) });
    await expect(row).toContainText(`gulsen.${id}`);
    await expect(row).toContainText('Depo sorumlusu');
  });

  test('boş form gönderilince alan hataları gösterilir', async ({ page }) => {
    await page.goto('/kullanicilar/yeni');
    await page.getByRole('button', { name: 'Kullanıcıyı ekle' }).click();

    await expect(page.getByText('Ad soyad boş olamaz.')).toBeVisible();
    await expect(page.getByText('Kullanıcı adı boş olamaz.')).toBeVisible();
    await expect(page.getByText('Şifre boş olamaz.')).toBeVisible();
  });

  test('arama sonuç bulamazsa yönlendirici mesaj gösterilir', async ({ page }) => {
    await page.goto('/kullanicilar');
    await page.getByPlaceholder('Ad veya kullanıcı adı').fill('boyle-biri-yok');
    await page.getByRole('button', { name: 'Filtrele' }).click();
    await expect(page.getByText('Aramaya uyan kullanıcı yok')).toBeVisible();
  });

  test('pasife alınan kullanıcı giriş yapamaz', async ({ page, browser }) => {
    const id = unique();
    // Hazırlık: yeni bir çalışan ekle
    await page.goto('/kullanicilar/yeni');
    await page.getByLabel('Ad soyad').fill(`Geçici ${id}`);
    await page.getByLabel('Kullanıcı adı').fill(`gecici.${id}`);
    await page.getByLabel('Şifre', { exact: true }).fill('parola123');
    await page.getByLabel('Şifre (tekrar)').fill('parola123');
    await page.getByRole('button', { name: 'Kullanıcıyı ekle' }).click();

    // Pasife al
    await page.getByRole('link', { name: `Geçici ${id}`, exact: true }).click();
    await page.getByLabel('Hesap aktif').uncheck();
    await page.getByRole('button', { name: 'Değişiklikleri kaydet' }).click();
    await expect(page.getByRole('status')).toHaveText(`Geçici ${id} güncellendi.`);

    // Ayrı bir tarayıcı oturumunda giriş dene
    const other = await browser.newPage();
    await other.goto('/giris');
    await other.getByLabel('Kullanıcı adı').fill(`gecici.${id}`);
    await other.getByLabel('Şifre').fill('parola123');
    await other.getByRole('button', { name: 'Giriş yap' }).click();
    await expect(other.getByRole('alert')).toContainText('Bu hesap pasif');
    await other.close();
  });
});

test.describe('Kullanıcı yönetimi (çalışan)', () => {
  test('çalışan menüde Kullanıcılar bağlantısını görmez ve sayfaya giremez', async ({ page }) => {
    await login(page, USERS.worker);
    await expect(page.getByRole('navigation', { name: 'Ana menü' }).getByRole('link', { name: 'Kullanıcılar' })).toHaveCount(0);

    const response = await page.goto('/kullanicilar');
    expect(response?.status()).toBe(403);
  });
});
