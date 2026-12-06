import { test, expect } from '@playwright/test';
import { USERS, login } from './fixtures';

test.describe('Mobil görünüm', () => {
  test('yan menü gizli başlar, düğmeyle açılır ve kapanır', async ({ page }) => {
    await login(page, USERS.admin);
    const sidebar = page.locator('#sidebar');

    await expect(sidebar).not.toBeInViewport();
    await page.getByRole('button', { name: 'Menüyü aç' }).click();
    await expect(sidebar).toBeInViewport();

    await page.getByRole('button', { name: 'Menüyü kapat' }).click();
    await expect(sidebar).not.toBeInViewport();
  });

  test('menüden sayfaya geçilir', async ({ page }) => {
    await login(page, USERS.admin);
    await page.getByRole('button', { name: 'Menüyü aç' }).click();
    await page.getByRole('link', { name: 'Kullanıcılar' }).click();
    await expect(page).toHaveURL('/kullanicilar');
    await expect(page.locator('#sidebar')).not.toBeInViewport();
  });

  test('kullanıcı listesi tablo yerine dokunmatik liste olarak gösterilir', async ({ page }) => {
    await login(page, USERS.admin);
    await page.goto('/kullanicilar');
    await expect(page.getByRole('table')).toBeHidden();
    await expect(page.getByRole('link', { name: /Kemal Usta/ })).toBeVisible();
  });

  test('pano sütunları yatay kaydırılır, ilk sütun ekrana sığar', async ({ page }) => {
    await login(page, USERS.worker);
    await page.goto('/pano');
    const board = page.locator('[data-controller="board"]');
    if (await board.count() === 0) {
      await expect(page.locator('[data-empty-state]')).toBeVisible();
      return;
    }
    const viewport = page.viewportSize()!;
    const first = (await page.locator('[data-board-target="column"]').first().boundingBox())!;
    expect(first.width).toBeLessThan(viewport.width);
    expect(first.width).toBeGreaterThan(viewport.width * 0.7);
    await expect(page.locator('[data-board-target="column"][data-status="done"]')).not.toBeInViewport();
    expect(await board.evaluate((el) => el.scrollWidth > el.clientWidth)).toBe(true);
  });

  test('dokunma hedefleri en az 44px yüksekliğinde', async ({ page }) => {
    await page.goto('/giris');
    for (const target of [page.getByLabel('Kullanıcı adı'), page.getByLabel('Şifre'), page.getByRole('button', { name: 'Giriş yap' })]) {
      const box = await target.boundingBox();
      expect(box?.height).toBeGreaterThanOrEqual(44);
    }
  });
});
