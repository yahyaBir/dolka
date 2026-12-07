import { test, expect } from '@playwright/test';
import path from 'node:path';
import { USERS, login, unique } from './fixtures';

/**
 * Faz 7a uçtan uca akış: yönetici göreve PDF yükler ve yorumda çalışanı @ ile anar →
 * çalışan zilde bildirimi görür, tıklayıp yoruma gider, sayı sıfırlanır →
 * çalışan yanıt yazar, kendi yorumunu düzenler ve siler.
 * Ekran görüntüleri var/e2e-screens/ altına kaydedilir (gözden geçirme için).
 */
const SHOTS = 'var/e2e-screens';
const PDF = path.join(__dirname, '..', 'Fixtures', 'files', 'cizim.pdf');

test.describe.serial('Yorumlar ve dosyalar', () => {
  const id = unique();
  const taskTitle = `Şasi çizimi ${id}`;
  let taskUrl = '';

  test('yönetici PDF yükler ve yorumda çalışanı anar', async ({ page }) => {
    await login(page, USERS.admin);

    await page.goto('/projeler/yeni');
    await page.getByLabel('Proje adı').fill(`Yorum projesi ${id}`);
    await page.getByRole('button', { name: 'Projeyi oluştur' }).click();
    await page.getByRole('link', { name: 'Görev ekle', exact: true }).first().click();
    await page.getByLabel('Görev başlığı').fill(taskTitle);
    await page.getByRole('button', { name: 'Görevi ekle' }).click();
    await expect(page).toHaveURL(/\/gorevler\/\d+$/);
    taskUrl = new URL(page.url()).pathname;

    // Dosya yükle
    const files = page.locator('#dosyalar');
    await files.locator('input[type="file"]').setInputFiles(PDF);
    await files.getByRole('button', { name: 'Yükle' }).click();
    await expect(page.getByRole('status')).toContainText('"cizim.pdf" yüklendi.');
    const link = files.getByRole('link', { name: 'cizim.pdf' });
    await expect(link).toHaveAttribute('href', /^\/ekler\/\d+$/);
    const download = await page.request.get((await link.getAttribute('href'))!);
    expect(download.headers()['content-type']).toBe('application/pdf');

    // @ yazınca kişi listesi açılır, seçince kullanıcı adı eklenir
    const box = page.getByRole('combobox', { name: 'Yorum' });
    await box.click();
    await box.pressSequentially('Çizim hazır @kem');
    const option = page.getByRole('option', { name: /Kemal Usta/ });
    await expect(option).toBeVisible();
    await page.screenshot({ path: `${SHOTS}/masaustu-anma-listesi.png` });
    await option.click();
    await expect(box).toHaveValue(`Çizim hazır @${USERS.worker.username} `);
    await box.pressSequentially('ölçüleri kontrol eder misin?');
    await page.getByRole('button', { name: 'Yorum ekle' }).click();

    await expect(page).toHaveURL(/#yorum-\d+$/);
    const comment = page.locator('[data-test="comment"]').last();
    await expect(comment).toContainText('ölçüleri kontrol eder misin?');
    await expect(comment.locator('.mention')).toHaveText(USERS.worker.fullName);
    await page.screenshot({ path: `${SHOTS}/masaustu-gorev-dosyalar-yorumlar.png`, fullPage: true });
  });

  test('çalışan zilden yoruma gider ve yanıtlar', async ({ page }) => {
    await login(page, USERS.worker);

    // Ortak E2E veritabanında başka akışlardan (ör. iş atama) bildirim de gelebilir: kesin sayı yerine azalmaya bakılır.
    const badge = page.locator('#sidebar [data-unread-badge]');
    await expect(badge).toBeVisible();
    const unreadBefore = Number(await badge.textContent());
    expect(unreadBefore).toBeGreaterThanOrEqual(1);

    await page.locator('#sidebar').getByRole('link', { name: /Bildirimler/ }).click();
    await expect(page).toHaveURL('/bildirimler');
    const item = page.locator('[data-test="notification"]').filter({ hasText: taskTitle });
    await expect(item).toContainText(`${USERS.admin.fullName} seni andı`);
    await page.screenshot({ path: `${SHOTS}/masaustu-bildirimler.png` });
    await item.getByRole('link').click();

    await expect(page).toHaveURL(new RegExp(`${taskUrl}#yorum-\\d+$`));
    if (unreadBefore === 1) {
      await expect(badge).toBeHidden();
    } else {
      await expect(badge).toHaveText(String(unreadBefore - 1));
    }

    // Yanıt
    const box = page.getByRole('combobox', { name: 'Yorum' }).last();
    await box.fill('Baktım, ölçüler doğru.');
    await page.getByRole('button', { name: 'Yorum ekle' }).click();
    const mine = page.locator('[data-test="comment"]').filter({ hasText: 'Baktım, ölçüler doğru.' });
    await expect(mine).toBeVisible();

    // Yerinde düzenle (Turbo Frame)
    await mine.getByRole('link', { name: 'Düzenle' }).click();
    const editBox = mine.getByRole('combobox', { name: 'Yorum' });
    await editBox.fill('Baktım, ölçüler doğru. Kaynağa başlıyorum.');
    await mine.getByRole('button', { name: 'Kaydet' }).click();
    const edited = page.locator('[data-test="comment"]').filter({ hasText: 'Kaynağa başlıyorum.' });
    await expect(edited).toContainText('düzenlendi');
    await expect(page).toHaveURL(new RegExp(`${taskUrl}`));

    // Sil
    page.once('dialog', (d) => d.accept());
    await edited.getByRole('button', { name: 'Sil' }).click();
    await expect(page.getByRole('status')).toContainText('Yorum silindi.');
    await expect(page.locator('[data-test="comment"]').filter({ hasText: 'Kaynağa başlıyorum.' })).toHaveCount(0);

    // Yöneticinin yorumunu çalışan düzenleyemez
    const adminComment = page.locator('[data-test="comment"]').filter({ hasText: 'ölçüleri kontrol eder misin?' });
    await expect(adminComment.getByRole('link', { name: 'Düzenle' })).toHaveCount(0);

    // Telefon görünümü: üst çubukta zil
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(taskUrl);
    await expect(page.locator('header').getByRole('link', { name: 'Bildirimler' })).toBeVisible();
    await page.locator('#dosyalar').scrollIntoViewIfNeeded();
    await page.screenshot({ path: `${SHOTS}/mobil-gorev-dosyalar-yorumlar.png`, fullPage: true });
  });
});
