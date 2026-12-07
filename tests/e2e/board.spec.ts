import { test, expect, type Locator, type Page } from '@playwright/test';
import { USERS, login, unique } from './fixtures';

/**
 * Kanban panosu: kartı sürükleyerek statü değiştirme.
 * SortableJS fare olaylarıyla çalışır (forceFallback); sürükleme adım adım fare hareketiyle yapılır.
 */
test.describe.serial('Kanban panosu', () => {
  const id = unique();
  const title = `Gövde kaynağı ${id}`;
  let boardUrl = '';

  const card = (page: Page) => page.locator('[data-card]').filter({ hasText: title });
  const column = (page: Page, status: string) => page.locator(`[data-board-target="list"][data-status="${status}"]`);

  async function drag(page: Page, source: Locator, target: Locator) {
    const from = (await source.boundingBox())!;
    const to = (await target.boundingBox())!;
    await page.mouse.move(from.x + from.width / 2, from.y + 12);
    await page.mouse.down();
    // Sortable sürüklemeyi birkaç piksel hareketten sonra başlatır.
    await page.mouse.move(from.x + from.width / 2 + 8, from.y + 20, { steps: 4 });
    await page.mouse.move(to.x + to.width / 2, to.y + 40, { steps: 12 });
    await page.mouse.up();
  }

  test('yönetici iş açar', async ({ page }) => {
    await login(page, USERS.admin);
    await page.goto('/projeler/yeni');
    await page.getByLabel('Proje adı').fill(`Pano projesi ${id}`);
    await page.getByRole('button', { name: 'Projeyi oluştur' }).click();
    await expect(page).toHaveURL(/\/projeler\/PRJ-\d{4}-\d{3}$/);
    boardUrl = new URL(page.url()).pathname + '/pano';

    await page.getByRole('link', { name: 'Görev ekle', exact: true }).first().click();
    await page.getByLabel('Görev başlığı').fill('Şasi');
    await page.getByRole('button', { name: 'Görevi ekle' }).click();
    await page.getByRole('link', { name: 'Alt görev ekle', exact: true }).first().click();
    await page.getByLabel('Alt görev başlığı').fill(title);
    await page.getByLabel('Sorumlu').selectOption({ label: USERS.worker.fullName });
    await page.getByRole('button', { name: 'Alt görevi ekle' }).click();
    await expect(page.getByRole('link', { name: title }).first()).toBeVisible();
  });

  test('çalışan kartı sürükleyerek başlatır ve sebep yazarak bekletir', async ({ page }) => {
    await login(page, USERS.worker);
    await page.getByRole('navigation', { name: 'Ana menü' }).getByRole('link', { name: 'Pano' }).click();
    await expect(page).toHaveURL('/pano');
    await expect(column(page, 'todo').filter({ has: card(page) })).toHaveCount(1);

    await drag(page, card(page), column(page, 'in_progress'));
    await expect(page.getByRole('status')).toContainText('devam ediyor');
    await expect(column(page, 'in_progress').filter({ has: card(page) })).toHaveCount(1);

    // İzin verilmeyen sütun (Tamamlandı): kart yerinde kalır, istek gitmez.
    await drag(page, card(page), column(page, 'done'));
    await expect(column(page, 'in_progress').filter({ has: card(page) })).toHaveCount(1);

    // Beklet: sebep penceresi; vazgeçince kart geri döner.
    await drag(page, card(page), column(page, 'on_hold'));
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    await expect(dialog).toContainText('Beklet');
    await dialog.getByRole('button', { name: 'Vazgeç' }).click();
    await expect(column(page, 'in_progress').filter({ has: card(page) })).toHaveCount(1);

    await drag(page, card(page), column(page, 'on_hold'));
    await dialog.getByLabel('Sebep').fill('Kaynak teli bitti');
    await dialog.getByRole('button', { name: 'Kaydet' }).click();
    await expect(page.getByRole('status')).toContainText('beklemede');
    await expect(column(page, 'on_hold').filter({ has: card(page) })).toHaveCount(1);
    await expect(card(page)).toContainText('Kaynak teli bitti');
  });

  test('başka çalışanın kartı yönetici dışında kilitli; yönetici proje panosundan taşır', async ({ page }) => {
    await login(page, USERS.admin);
    await page.goto(boardUrl);
    await expect(card(page)).toHaveClass(/board-card--movable/);
    await drag(page, card(page), column(page, 'in_progress'));
    await expect(page.getByRole('status')).toContainText('devam ediyor');
    await expect(column(page, 'in_progress').filter({ has: card(page) })).toHaveCount(1);
  });
});
