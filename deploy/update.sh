#!/usr/bin/env bash
# Canlıdaki uygulamayı main dalının son haline günceller. Sunucuda, uygulama klasöründe çalıştırın:
#   cd /var/www/dolka && sudo -u www-data ./deploy/update.sh
# Önce yedek alır; bir adım hata verirse durur (set -e). var/uploads ve .env.local'a dokunmaz.
set -euo pipefail

APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
cd "$APP_DIR"
export APP_ENV=prod APP_DEBUG=0

echo "==> Yedek"
"$APP_DIR/deploy/backup.sh"

echo "==> Kod"
git fetch --quiet origin
git checkout --quiet main
git pull --ff-only --quiet origin main
git log -1 --format='    %h %s'

echo "==> Bağımlılıklar"
composer install --no-dev --optimize-autoloader --classmap-authoritative --no-interaction --quiet

# Önbellek önce temizlenir: asset-map:compile prod önbelleğini kullanır, eski önbellekle eski CSS'i derler.
echo "==> Önbellek"
php bin/console cache:clear --quiet

echo "==> Arayüz dosyaları"
php bin/console tailwind:build --minify --quiet
php bin/console importmap:install --quiet
php bin/console asset-map:compile --quiet

echo "==> Veritabanı"
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

php bin/console cache:warmup --quiet

# opcache.validate_timestamps=0 olduğu için PHP-FPM yeniden yüklenmeli (www-data yetkisi yoksa sudoers'a eklenir)
if command -v sudo >/dev/null && sudo -n systemctl reload php8.3-fpm 2>/dev/null; then
    echo "==> PHP-FPM yeniden yüklendi"
else
    echo "!!  PHP-FPM'i elle yeniden yükleyin: sudo systemctl reload php8.3-fpm"
fi

echo "==> Bitti. Kontrol: curl -fsS https://\$ALAN_ADI/saglik"
