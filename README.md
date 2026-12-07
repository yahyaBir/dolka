# Dolka Üretim Takip

Dolka'nın üretim planlama (proje → görev → alt görev) ve depo/stok takip uygulaması.

**Teknoloji:** Symfony 7.4 · Twig + Symfony UX (Turbo, Stimulus, Live Components) · Tailwind CSS v4 · PostgreSQL 15

## Kurulum (geliştirme)

```bash
composer install
php bin/console tailwind:build          # CSS'i üret (geliştirirken: --watch)
# .env.local içine DATABASE_URL ve APP_SECRET yazın
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
php bin/console app:user:create admin "Ad Soyad" --admin   # ilk yönetici
composer serve      # CSS'i derler ve sunucuyu açar: http://127.0.0.1:8000 (aynı ağdaki telefondan da açılır)
```

`composer serve` sunucuyu Xdebug kapalı başlatır: Xdebug `develop` modundayken PHP'nin yerleşik sunucusu
Symfony'yi yükleyemiyor ("SymfonyRuntime not found"). Elle başlatırken de `-d xdebug.mode=off` ekleyin.

Dosya ekleri `var/uploads/attachments/` altında saklanır (public/ dışında, yalnızca girişle indirilir).
Dosya başına 20 MB, tek seferde 10 dosya: PHP'nin `upload_max_filesize` ve `post_max_size` ayarları
en az bu kadar olmalı (yukarıdaki komut gibi ya da php.ini'de). Canlıda web sunucusunun gövde sınırı da
(ör. nginx `client_max_body_size 210m`) buna göre ayarlanmalı.

**Önemli:** `var/uploads/` veritabanı gibi kalıcı veridir. Canlıya her kurulumda korunmalı (yeni sürümle
silinmemeli; kalıcı bir klasöre/diske bağlanmalı) ve veritabanı yedeğiyle birlikte yedeklenmelidir.
Yalnızca veritabanını geri yüklemek eklerin kaydını getirir ama dosyaları getirmez.

## Canlıya alma

Sunucu kurulumu, yedekleme ve yeni sürüm yükleme: [docs/CANLIYA-ALMA.md](docs/CANLIYA-ALMA.md).
Kısaca: `deploy/` klasöründe nginx ve PHP ayarları, gece yedeği (`backup.sh`) ve güncelleme betiği (`update.sh`) var.

## Testler

Üç katman var; her faz bu üçüyle birlikte teslim edilir.

| Katman | Nerede | Ne test eder | Çalıştırma |
|---|---|---|---|
| Birim | `tests/Unit/` | Tek bir sınıfın kuralları (veritabanı yok) | `php bin/phpunit tests/Unit` |
| Fonksiyonel | `tests/Functional/` | HTTP istekleri, yetkiler, formlar, veritabanı | `php bin/phpunit tests/Functional` |
| Uçtan uca (E2E) | `tests/e2e/` | Gerçek tarayıcıda masaüstü ve mobil kullanım | `npm run test:e2e` |

Tüm PHP testleri: `php bin/phpunit`

PHP testleri PostgreSQL'de çalışır: `.env.test.local` içine geliştirmedeki `DATABASE_URL`'i yazın; testler `_test` ekli
veritabanını kullanır (ilk kez: `APP_ENV=test php bin/console doctrine:database:create`). Şema her çalıştırmada bir kez kurulur,
her testten önce tablolar boşaltılır. `MigrationsTest`, migration'ların entity'lerle aynı şemayı kurduğunu doğrular.
Şema değişikliğinde: `php bin/console doctrine:migrations:diff` ile migration üretip gözden geçirin.

E2E ilk kurulum: `npm install && npx playwright install chromium`.
E2E testleri uygulamayı `e2e` ortamında, ayrı bir veritabanıyla (`var/e2e.db`) 8020 portunda kendisi başlatır.
Hata olursa rapor: `npm run test:e2e:report`.

## Git düzeni

- `main` her zaman çalışır durumdadır; doğrudan commit atılmaz.
- Her faz/özellik ayrı dalda: `feature/phase-N-...`, `fix/...`, `chore/...`
- Commit mesajları [Conventional Commits](https://www.conventionalcommits.org/): `feat(user): add user list and search`
  - Türler: `feat` `fix` `refactor` `style` `test` `docs` `chore`
  - Alanlar: `infra` `auth` `user` `ui` `project` `task` `stock` `count`
- Faz onaylanınca `main`'e birleştirilir ve sürüm etiketi atılır (`v0.1.0`, `v0.2.0` …).
