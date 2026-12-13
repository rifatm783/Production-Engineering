#!/bin/sh
# Dijalankan setiap container aplikasi start.
set -e
cd /var/www/html

if [ -z "$APP_KEY" ]; then
  echo "[GAGAL] APP_KEY kosong. Buat dengan:"
  echo "  docker compose run --rm app php artisan key:generate --show"
  echo "lalu isi APP_KEY di file .env, kemudian jalankan ulang."
  exit 1
fi

if [ "$APP_DEBUG" = "true" ] && [ "$APP_ENV" = "production" ]; then
  echo "[GAGAL] APP_DEBUG=true tidak boleh dipakai di production. Ubah menjadi false di .env."
  exit 1
fi

# Folder storage ada di volume; pastikan struktur & izin benar
mkdir -p storage/app/private storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
chown -R www-data:www-data storage bootstrap/cache

# Tunggu database siap (maks ±60 detik)
i=0
until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: 3306).";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); } catch (Throwable $e) { exit(1); }'; do
  i=$((i+1))
  if [ "$i" -ge 30 ]; then echo "[GAGAL] Database tidak dapat dihubungi."; exit 1; fi
  echo "Menunggu database... ($i)"
  sleep 2
done

[ -L public/storage ] || php artisan storage:link >/dev/null 2>&1 || true

# Migrasi hanya MENAMBAH perubahan struktur yang belum dijalankan (tidak menghapus data)
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
  php artisan migrate --force
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache

exec "$@"
