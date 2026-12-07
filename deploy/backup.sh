#!/usr/bin/env bash
# Veritabanı + yüklenen dosyalar yedeği. Her gece cron ile (deploy/dolka.cron) ve her güncellemeden önce çalışır.
# Yedekler BACKUP_DIR altında tarihli klasörlerde durur; KEEP_DAYS günden eskiler silinir.
# Yedekleri ayrıca sunucu dışına (NAS, başka disk, bulut) kopyalamayı unutmayın: disk bozulursa ikisi birden gider.
#
# Geri yükleme (örnek):
#   pg_restore --clean --if-exists -d "$DATABASE_URL" /var/backups/dolka/2026-12-07_0230/veritabani.dump
#   tar -xzf /var/backups/dolka/2026-12-07_0230/dosyalar.tar.gz -C /var/www/dolka
set -euo pipefail

APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/dolka}"
KEEP_DAYS="${KEEP_DAYS:-14}"
STAMP="$(date +%Y-%m-%d_%H%M)"
TARGET="$BACKUP_DIR/$STAMP"

# DATABASE_URL .env.local'dan okunur (Symfony biçimi: postgresql://kullanici:sifre@host:5432/veritabani?...)
DATABASE_URL="$(cd "$APP_DIR" && APP_ENV=prod php -r 'require "vendor/autoload.php"; (new Symfony\Component\Dotenv\Dotenv())->bootEnv(".env"); echo $_SERVER["DATABASE_URL"];')"
PG_URL="${DATABASE_URL%%\?*}"   # ?serverVersion=… kısmı pg_dump'a verilmez

mkdir -p "$TARGET"
pg_dump --format=custom --no-owner --file="$TARGET/veritabani.dump" "$PG_URL"
if [ -d "$APP_DIR/var/uploads" ]; then
    tar -czf "$TARGET/dosyalar.tar.gz" -C "$APP_DIR" var/uploads
fi

find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -mtime +"$KEEP_DAYS" -exec rm -rf {} +
echo "Yedek: $TARGET ($(du -sh "$TARGET" | cut -f1))"
