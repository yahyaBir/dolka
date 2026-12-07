import { test, expect, type Page } from '@playwright/test';
import { USERS, login, unique } from './fixtures';

/**
 * Faz 2 uçtan uca akış:
 * yönetici makine tipi → proje → görev → alt görev açar ve çalışana atar;
 * çalışan "İşlerim"den başlatır, sebep yazarak bekletir, devam eder, kontrole gönderir;
 * yönetici genel bakıştan onaylar; proje %100 olur.
 */
test.describe.serial('Üretim akışı', () => {
  const id = unique();
  const machineType = `Rotary Line ${id}`;
  const projectName = `ABC Kozmetik ${id}`;
  const taskTitle = 'Şasi imalatı';
  const subTaskTitle = `Profil kesim ${id}`;
  let projectUrl = '';

  const logout = async (page: Page) => {
    await page.goto('/cikis');
    await expect(page).toHaveURL(/\/giris$/);
  };

  const card = (page: Page) => page.locator('article').filter({ hasText: subTaskTitle });

  test('yönetici projeyi planlar ve işi çalışana atar', async ({ page }) => {
    await login(page, USERS.admin);

    await page.goto('/makine-tipleri');
    await page.getByLabel('Makine tipi adı').fill(machineType);
    await page.getByRole('button', { name: 'Ekle' }).click();
    await expect(page.getByRole('cell', { name: machineType }).or(page.getByText(machineType).first())).toBeVisible();

    await page.getByRole('navigation', { name: 'Ana menü' }).getByRole('link', { name: 'Projeler' }).click();
    await page.getByRole('link', { name: 'Proje ekle', exact: true }).click();
    await page.getByLabel('Proje adı').fill(projectName);
    await page.getByLabel('Müşteri').fill('ABC Kozmetik A.Ş.');
    await page.getByLabel('Makine tipi', { exact: true }).selectOption({ label: machineType });
    await page.getByRole('button', { name: 'Projeyi oluştur' }).click();

    await expect(page).toHaveURL(/\/projeler\/PRJ-\d{4}-\d{3}$/);
    await expect(page.getByRole('heading', { level: 1 })).toContainText(projectName);
    projectUrl = new URL(page.url()).pathname;

    await page.getByRole('link', { name: 'Görev ekle', exact: true }).first().click();
    await page.getByLabel('Görev başlığı').fill(taskTitle);
    await page.getByRole('button', { name: 'Görevi ekle' }).click();
    await expect(page.getByRole('heading', { level: 1 })).toContainText(taskTitle);

    await page.getByRole('link', { name: 'Alt görev ekle', exact: true }).first().click();
    await page.getByLabel('Alt görev başlığı').fill(subTaskTitle);
    await page.getByLabel('Sorumlu').selectOption({ label: USERS.worker.fullName });
    await page.getByRole('button', { name: 'Alt görevi ekle' }).click();

    await expect(page.getByRole('link', { name: subTaskTitle }).first()).toBeVisible();
    await expect(page.getByText('Yapılacak').first()).toBeVisible();
  });

  test('çalışan işi İşlerim ekranından ilerletir', async ({ page }) => {
    await login(page, USERS.worker);
    await page.getByRole('navigation', { name: 'Ana menü' }).getByRole('link', { name: 'İşlerim' }).click();
    await expect(page).toHaveURL('/islerim');
    await expect(card(page)).toBeVisible();

    await card(page).getByRole('button', { name: 'Başla' }).click();
    await expect(page.getByRole('status')).toContainText('devam ediyor');

    // Beklet: sebep zorunlu
    await card(page).locator('summary', { hasText: 'Beklet' }).click();
    await card(page).getByLabel('Sebep').fill('Profil malzemesi bekleniyor');
    await card(page).getByRole('button', { name: 'Beklet' }).click();
    await expect(page.getByRole('status')).toContainText('beklemede');
    await expect(card(page)).toContainText('Profil malzemesi bekleniyor');

    await card(page).getByRole('button', { name: 'Devam et' }).click();
    await card(page).getByRole('button', { name: 'Kontrole gönder' }).click();
    await expect(page.getByRole('status')).toContainText('kontrolde');
    await expect(card(page)).toContainText('Yönetici onayı bekleniyor');
    await expect(card(page).getByRole('button', { name: 'Onayla' })).toHaveCount(0);
  });

  test('yönetici genel bakıştan onaylar, proje tamamlanmış görünür', async ({ page }) => {
    await login(page, USERS.admin);
    const queue = page.locator('#review-queue');
    const item = queue.getByRole('listitem').filter({ hasText: subTaskTitle });
    await expect(item).toBeVisible();

    await item.getByRole('button', { name: 'Onayla' }).click();
    await expect(page.getByRole('status')).toContainText('tamamlandı');
    await expect(queue.getByRole('listitem').filter({ hasText: subTaskTitle })).toHaveCount(0);

    await page.goto(projectUrl);
    await expect(page.getByRole('progressbar').first()).toHaveAttribute('aria-valuenow', '100');
    await expect(page.getByText('Üretimde').first()).toBeVisible(); // ilk işte otomatik geçti

    // Statü geçmişi alt görev sayfasında
    await page.getByRole('link', { name: subTaskTitle }).first().click();
    for (const text of ['Profil malzemesi bekleniyor', USERS.worker.fullName, USERS.admin.fullName]) {
      await expect(page.getByText(text).first()).toBeVisible();
    }
  });

  test('çalışan başkasının işini ilerletemez', async ({ page }) => {
    await login(page, USERS.worker);
    await page.goto(projectUrl);
    // Proje sayfasını görebilir ama düzenleme/ekleme düğmeleri yoktur
    await expect(page.getByRole('link', { name: 'Görev ekle', exact: true })).toHaveCount(0);
    const res = await page.goto(`${projectUrl}/duzenle`);
    expect(res?.status()).toBe(403);
  });
});
