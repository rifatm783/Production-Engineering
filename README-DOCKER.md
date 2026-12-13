# Menjalankan dengan Docker

Aplikasi: SI Pengendalian Persediaan Spare Part (Laravel 13, PHP 8.3, MySQL 8.4).
Isi: `Dockerfile`, `docker-compose.yml`, `docker/` (entrypoint & php.ini), `docker/env-docker.example`.

## Pertama kali

```bash
git clone https://github.com/rifatm783/Production-Engineering.git
cd Production-Engineering

cp docker/env-docker.example .env
# edit .env: isi DB_PASSWORD, DB_ROOT_PASSWORD, ADMIN_PASSWORD, APP_URL

# buat APP_KEY lalu tempel ke baris APP_KEY= di .env
docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show

docker compose up -d --build
docker compose exec app php artisan db:seed --force   # membuat akun Admin awal (sekali saja)
```

Buka `http://<alamat-server>:8080` (port diatur lewat `APP_PORT`). Login dengan `ADMIN_USERNAME` / `ADMIN_PASSWORD`,
lalu segera ganti sandi di menu Profil. Setelah itu kosongkan `ADMIN_PASSWORD` di `.env`.

Database dimulai **kosong**. Data perusahaan tidak termasuk di repo ini.

## Update setelah ada perubahan kode

```bash
docker compose exec db sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > backup_$(date +%Y%m%d_%H%M).sql
git pull
docker compose up -d --build      # migrasi baru dijalankan otomatis saat container start
```

## Catatan

- `APP_DEBUG` harus `false`. Container menolak start bila `APP_ENV=production` dan `APP_DEBUG=true`.
- Port MySQL tidak dibuka ke luar. Data tersimpan di volume `dbdata` dan berkas unggahan di volume `storage`.
  **Jangan** menjalankan `docker compose down -v` (opsi `-v` menghapus volume = menghapus database).
- Bila memakai HTTPS di belakang reverse proxy (Nginx/Caddy/Cloudflare), set `APP_URL=https://...`
  dan `SESSION_SECURE_COOKIE=true`. Bila link/form masih mengarah ke `http://`, proxy perlu dipercaya
  di `bootstrap/app.php`: `$middleware->trustProxies(at: '*');` (beri tahu pemilik repo).
- Log aplikasi: `docker compose logs -f app`.
