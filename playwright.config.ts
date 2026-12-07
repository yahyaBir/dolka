import { defineConfig, devices } from '@playwright/test';

/**
 * Uçtan uca (E2E) arayüz testleri.
 * Uygulama "e2e" ortamında (profiler yok, gerçek oturum) ve ayrı bir SQLite veritabanıyla (var/e2e.db) 8020 portunda çalıştırılır;
 * geliştirme veritabanına dokunulmaz. Test verisi tests/e2e/global-setup.ts içinde hazırlanır.
 */
const PORT = 8020;

export const E2E_ENV = {
  APP_ENV: 'e2e',
  APP_DEBUG: '1',
  DATABASE_URL: 'sqlite:///%kernel.project_dir%/var/e2e.db',
};

export default defineConfig({
  testDir: './tests/e2e',
  globalSetup: './tests/e2e/global-setup.ts',
  fullyParallel: false,
  workers: 1, // tek SQLite dosyası paylaşılıyor
  retries: process.env.CI ? 1 : 0,
  expect: { timeout: 10_000 },
  reporter: [['list'], ['html', { open: 'never' }]],
  use: {
    baseURL: `http://127.0.0.1:${PORT}`,
    locale: 'tr-TR',
    timezoneId: 'Europe/Istanbul',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [
    { name: 'masaustu', use: { ...devices['Desktop Chrome'], viewport: { width: 1400, height: 900 } }, testIgnore: /mobile\.spec\.ts/ },
    { name: 'mobil', use: { ...devices['Pixel 7'] }, testMatch: /(mobile|auth)\.spec\.ts/ },
  ],
  webServer: {
    command: `php -d variables_order=EGPCS -d xdebug.mode=off -d upload_max_filesize=20M -d post_max_size=210M -S 127.0.0.1:${PORT} -t public bin/dev-router.php`,
    url: `http://127.0.0.1:${PORT}/giris`,
    env: E2E_ENV,
    reuseExistingServer: !process.env.CI,
    timeout: 120_000,
  },
});
