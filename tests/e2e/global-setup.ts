import { execFileSync } from 'node:child_process';
import { E2E_ENV } from '../../playwright.config';
import { USERS } from './fixtures';

/** Her çalıştırmada E2E veritabanını sıfırlar ve test kullanıcılarını oluşturur. */
export default function globalSetup(): void {
  const run = (...args: string[]) =>
    execFileSync('php', ['-d', 'variables_order=EGPCS', '-d', 'xdebug.mode=off', 'bin/console', ...args, '--no-interaction'], {
      env: { ...process.env, ...E2E_ENV },
      stdio: 'pipe',
    });

  run('doctrine:schema:drop', '--force', '--full-database');
  run('doctrine:schema:create');
  run('cache:warmup'); // ilk isteklerin yavaşlığından kaynaklı zaman aşımlarını önler
  for (const u of Object.values(USERS)) {
    run('app:user:create', u.username, u.fullName, '--password', u.password, ...(u.admin ? ['--admin'] : []));
  }
}
