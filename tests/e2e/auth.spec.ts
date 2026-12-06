import { test, expect } from '@playwright/test';
import { USERS, login } from './fixtures';

test.describe('Giriş ve çıkış', () => {
  test('girişsiz kullanıcı giriş sayfasına yönlenir', async ({ page }) => {
    await page.goto('/kullanicilar');
    await expect(page).toHaveURL(/\/giris$/);
    await expect(page.getByRole('heading', { name: 'Giriş yap' })).toBeVisible();
  });

  test('hatalı şifrede Türkçe uyarı gösterilir ve kullanıcı adı korunur', async ({ page }) => {
    await page.goto('/giris');
    await page.getByLabel('Kullanıcı adı').fill(USERS.worker.username);
    await page.getByLabel('Şifre').fill('yanlis-parola');
    await page.getByRole('button', { name: 'Giriş yap' }).click();

    await expect(page.getByRole('alert')).toHaveText('Kullanıcı adı veya şifre hatalı.');
    await expect(page.getByLabel('Kullanıcı adı')).toHaveValue(USERS.worker.username);
  });

  test('doğru bilgilerle giriş yapılır, çıkış yapılınca oturum kapanır', async ({ page, isMobile }) => {
    await login(page, USERS.worker);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Merhaba Kemal');

    if (isMobile) {
      await page.getByRole('button', { name: 'Menüyü aç' }).click();
    }
    await page.getByRole('link', { name: 'Çıkış yap' }).click();
    await expect(page).toHaveURL(/\/giris$/);

    await page.goto('/');
    await expect(page).toHaveURL(/\/giris$/);
  });
});
