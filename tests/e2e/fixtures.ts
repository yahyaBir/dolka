import { expect, type Page } from '@playwright/test';

export const USERS = {
  admin: { username: 'e2e.yonetici', fullName: 'Selin Yönetici', password: 'e2e-parola', admin: true },
  worker: { username: 'e2e.usta', fullName: 'Kemal Usta', password: 'e2e-parola', admin: false },
} as const;

export async function login(page: Page, user: { username: string; password: string }): Promise<void> {
  await page.goto('/giris');
  await page.getByLabel('Kullanıcı adı').fill(user.username);
  await page.getByLabel('Şifre').fill(user.password);
  await page.getByRole('button', { name: 'Giriş yap' }).click();
  await expect(page).toHaveURL('/');
}

/** Çakışmasın diye her testte benzersiz bir ek. */
export const unique = () => Date.now().toString(36).slice(-5);
