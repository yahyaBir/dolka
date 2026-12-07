# Canlıya alma (sunucu kurulumu)

Bu belge Dolka Üretim Takip'i bir Linux sunucuya (Ubuntu 24.04 örnek alındı) kurmayı ve güncellemeyi anlatır.
Gerekli dosyalar `deploy/` klasöründedir.

| Dosya | Ne işe yarar | Sunucudaki yeri |
|---|---|---|
| `deploy/nginx/dolka.conf` | Web sunucusu ayarı | `/etc/nginx/sites-available/dolka.conf` |
| `deploy/php/99-dolka.ini` | PHP sınırları ve performans | `/etc/php/8.3/fpm/conf.d/99-dolka.ini` |
| `deploy/dolka.cron` | Gece yedeği, geçici dosya temizliği | `/etc/cron.d/dolka` |
| `deploy/backup.sh` | Veritabanı + dosya yedeği | (yerinde çalışır) |
| `deploy/update.sh` | Yeni sürümü yükleme | (yerinde çalışır) |

Aşağıda `uretim.ornek.com.tr` geçen her yere kendi alan adınızı yazın.

## 1. Sunucu gereksinimleri

- 2 çekirdek, 4 GB RAM, 40 GB disk rahatça yeter (dosya ekleri arttıkça disk büyütülür).
- PHP 8.3 (en az 8.2), PostgreSQL 15 veya üstü, nginx, git, composer.

```bash
sudo apt update
sudo apt install -y nginx postgresql git unzip certbot python3-certbot-nginx \
    php8.3-fpm php8.3-cli php8.3-pgsql php8.3-intl php8.3-bcmath php8.3-mbstring \
    php8.3-xml php8.3-zip php8.3-gd php8.3-curl php8.3-opcache
# composer: https://getcomposer.org/download/ adresindeki komutlarla kurulur
```

## 2. Veritabanı

```bash
sudo -u postgres psql -c "CREATE USER dolka WITH PASSWORD 'GÜÇLÜ-BİR-ŞİFRE';"
sudo -u postgres psql -c "CREATE DATABASE dolka OWNER dolka ENCODING 'UTF8';"
```

## 3. Uygulama

```bash
sudo mkdir -p /var/www/dolka && sudo chown www-data:www-data /var/www/dolka
sudo -u www-data git clone <depo-adresi> /var/www/dolka
cd /var/www/dolka
```

`/var/www/dolka/.env.local` dosyasını oluşturun (git'e girmez, sunucuda kalır):

```dotenv
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=buraya-64-karakterlik-rastgele-değer   # üretmek için: php -r 'echo bin2hex(random_bytes(32));'
DATABASE_URL="postgresql://dolka:GÜÇLÜ-BİR-ŞİFRE@127.0.0.1:5432/dolka?serverVersion=16&charset=utf8"
DEFAULT_URI=https://uretim.ornek.com.tr
# nginx aynı makinedeyse 127.0.0.1 yeterli. Önünde Cloudflare / şirket proxy'si varsa onun adresleri de virgülle eklenir.
TRUSTED_PROXIES=127.0.0.1
```

```bash
sudo chmod 640 .env.local && sudo chown www-data:www-data .env.local
sudo -u www-data APP_ENV=prod composer install --no-dev --optimize-autoloader --classmap-authoritative
sudo -u www-data APP_ENV=prod php bin/console doctrine:migrations:migrate --no-interaction
sudo -u www-data APP_ENV=prod php bin/console tailwind:build --minify
sudo -u www-data APP_ENV=prod php bin/console importmap:install
sudo -u www-data APP_ENV=prod php bin/console asset-map:compile
sudo -u www-data APP_ENV=prod php bin/console cache:clear
# İlk yönetici (şifre sorulur):
sudo -u www-data APP_ENV=prod php bin/console app:user:create admin "Ad Soyad" --admin
```

## 4. PHP ve nginx

```bash
sudo cp deploy/php/99-dolka.ini /etc/php/8.3/fpm/conf.d/
sudo systemctl reload php8.3-fpm

sudo cp deploy/nginx/dolka.conf /etc/nginx/sites-available/
sudo sed -i 's/uretim.ornek.com.tr/KENDİ-ALAN-ADINIZ/' /etc/nginx/sites-available/dolka.conf
sudo ln -s /etc/nginx/sites-available/dolka.conf /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx

# HTTPS (alan adı sunucuya yönlendirilmiş olmalı):
sudo certbot --nginx -d KENDİ-ALAN-ADINIZ
```

Kontrol: `curl -fsS https://KENDİ-ALAN-ADINIZ/saglik` → `{"status":"ok"}`. Tarayıcıda giriş sayfası açılmalı.

`/saglik` adresi girişsiz açılır ve yalnızca uygulamanın ve veritabanının ayakta olup olmadığını söyler.
UptimeRobot gibi bir izleme servisine bu adres verilebilir.

## 5. Yedekleme

```bash
sudo mkdir -p /var/backups/dolka && sudo chown www-data:www-data /var/backups/dolka
sudo touch /var/log/dolka-backup.log && sudo chown www-data:www-data /var/log/dolka-backup.log
sudo apt install -y postgresql-client       # pg_dump
sudo cp deploy/dolka.cron /etc/cron.d/dolka
sudo -u www-data ./deploy/backup.sh         # ilk yedeği elle alıp deneyin
```

Her gece 02:30'da `/var/backups/dolka/TARİH/` altına iki dosya yazılır:

- `veritabani.dump`: tüm kayıtlar
- `dosyalar.tar.gz`: yüklenen dosya ekleri (`var/uploads`)

İkisi **birlikte** saklanmalıdır: yalnızca veritabanını geri yüklemek eklerin kaydını getirir ama dosyaların kendisini getirmez.
14 günden eski yedekler silinir (`KEEP_DAYS` ile değişir).

**Yedekler sunucunun dışına da kopyalanmalı** (NAS, ikinci disk, bulut depolama). Örneğin her sabah:
`rsync -a /var/backups/dolka/ yedek-sunucusu:/yedekler/dolka/`

Geri yükleme:

```bash
cd /var/www/dolka
sudo -u www-data pg_restore --clean --if-exists --no-owner -d "postgresql://dolka:ŞİFRE@127.0.0.1:5432/dolka" /var/backups/dolka/TARİH/veritabani.dump
sudo -u www-data tar -xzf /var/backups/dolka/TARİH/dosyalar.tar.gz -C /var/www/dolka
```

## 6. Yeni sürüm yükleme

```bash
cd /var/www/dolka
sudo -u www-data ./deploy/update.sh
sudo systemctl reload php8.3-fpm
```

Betik sırayla şunları yapar: yedek alır, `main` dalını çeker, bağımlılıkları kurar, önbelleği temizler,
CSS/JS'i derler, veritabanı değişikliklerini (migration) uygular ve önbelleği ısıtır. Bir adım hata verirse durur;
o durumda son yedek `/var/backups/dolka/` altındadır. `var/uploads` ve `.env.local`'a dokunmaz.

## 7. Bilinmesi gerekenler

- **Kalıcı klasörler:** `var/uploads/` (dosya ekleri) asla silinmemeli. `var/imports/` Excel aktarımında
  önizleme sırasında dosyayı tutar; bir günden eskiler gece temizlenir.
- **Alan adı ve QR etiketleri:** Stok etiketlerindeki QR kodları, sayfanın açıldığı adresi kullanır.
  Etiketleri her zaman alan adıyla (`https://uretim.ornek.com.tr`) açıp yazdırın; IP adresiyle açılan
  sayfadan basılan etiketler o IP'ye gider. nginx'in önünde başka bir proxy varsa `TRUSTED_PROXIES`'e
  eklenmezse adresler `http://` ile ya da yanlış alan adıyla üretilir.
- **Hata kayıtları:** `var/log/prod-YYYY-MM-DD.log` (30 gün). Kullanıcılara Türkçe hata sayfası gösterilir;
  teknik ayrıntı yalnızca bu dosyalarda bulunur. nginx kayıtları `/var/log/nginx/dolka_*.log`.
- **Dosya boyutu sınırı:** dosya başına 20 MB, tek seferde 10 dosya. Değiştirmek için hem
  `99-dolka.ini` (`upload_max_filesize`, `post_max_size`) hem nginx (`client_max_body_size`) birlikte güncellenir.
- **Oturum süresi:** 8 saat işlem yapılmazsa yeniden giriş istenir (`session.gc_maxlifetime`).
- **Saat dilimi:** `Europe/Istanbul`. Sunucunun saatini de ayarlayın: `sudo timedatectl set-timezone Europe/Istanbul`.
- **E-posta yok:** Uygulama e-posta göndermez; bildirimler uygulama içindeki zil simgesindedir.
  Bu yüzden ayrıca kuyruk/worker çalıştırmaya gerek yoktur.
