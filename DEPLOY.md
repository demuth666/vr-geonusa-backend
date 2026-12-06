# Panduan Setup Deploy Produksi — `vr-geonusa-backend`

Dokumen ini berisi langkah setup **satu kali** di VPS dan GitHub agar setiap push ke branch `main` otomatis membangun image Docker, push ke GHCR (`ghcr.io`), lalu deploy ke VPS dengan verifikasi healthcheck.

---

## Ringkasan Arsitektur Produksi

| Service | Image | Port (Host `127.0.0.1`) | Healthcheck | Volume Persisten |
| :--- | :--- | :--- | :--- | :--- |
| `api` (Laravel 13 + Filament 5 + FrankenPHP) | `ghcr.io/<owner>/vr-geonusa-api:${TAG:-latest}` | `8000` | `GET /health` (+ verifikasi `/api/v1/health`) | `api_storage` (`/app/storage`) |
| `ml` (FastAPI + Uvicorn + YOLO CPU-only) | `ghcr.io/<owner>/vr-geonusa-ml:${ML_TAG:-latest}` | `8001` | `GET /health` | `./artifacts:/app/artifacts:ro` |
| `postgres` | `postgres:17-alpine` | internal only | `pg_isready` | `postgres_data` |
| `redis` | `redis:7.4-alpine` | internal only | `redis-cli ping` | `redis_data` |
| `minio` | `pgsty/minio:RELEASE.2026-08-04T00-00-00Z` | `9000` | `/minio/health/live` | `minio_data` |

> **Optimasi build ML**: Workflow hanya membangun ulang image `ml` ketika ada perubahan pada `services/ml/**` atau `infrastructure/docker/ml.prod.Dockerfile`, pada deploy pertama (image belum ada di GHCR), atau ketika dipicu manual via **Actions -> Run workflow -> `build_ml: true`**.

---

## Langkah Setup Satu Kali

### 1. Install Docker & Docker Compose Plugin di VPS (Ubuntu/Debian)

```bash
sudo apt-get update
sudo apt-get install -y ca-certificates curl gnupg
sudo install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg | sudo gpg --dearmor -o /etc/apt/keyrings/docker.gpg
sudo chmod a+r /etc/apt/keyrings/docker.gpg

echo \
  "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] https://download.docker.com/linux/ubuntu \
  $(. /etc/os-release && echo "$VERSION_CODENAME") stable" | \
  sudo tee /etc/apt/sources.list.d/docker.list > /dev/null

sudo apt-get update
sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-compose-plugin
sudo systemctl enable --now docker
```

### 2. Buat User & SSH Key Khusus Deploy di VPS

Disarankan memakai user non-root khusus deploy (mis. `deploy`) yang tergabung ke grup `docker`:

```bash
sudo adduser --disabled-password --gecos "" deploy
sudo usermod -aG docker deploy
sudo mkdir -p /opt/vr-geonusa/backend/artifacts
sudo chown -R deploy:deploy /opt/vr-geonusa/backend
```

Buat pasangan SSH key khusus CI/CD (jalankan di komputer lokal atau di VPS):

```bash
ssh-keygen -t ed25519 -C "github-actions-vr-geonusa-backend" -f ~/.ssh/vr_geonusa_deploy -N ""
```

Pasang **public key** (`vr_geonusa_deploy.pub`) ke VPS:

```bash
sudo -u deploy mkdir -p /home/deploy/.ssh
sudo -u deploy chmod 700 /home/deploy/.ssh
cat ~/.ssh/vr_geonusa_deploy.pub | sudo -u deploy tee -a /home/deploy/.ssh/authorized_keys
sudo -u deploy chmod 600 /home/deploy/.ssh/authorized_keys
```

Simpan isi **private key** (`cat ~/.ssh/vr_geonusa_deploy`) untuk GitHub Secret `VPS_SSH_KEY`, lalu hapus private key sementara jika tidak lagi dibutuhkan.

### 3. Siapkan File Environment & Model ML di VPS

Di direktori deploy VPS (mis. `/opt/vr-geonusa/backend`):

1. Buat `.env` dari template `.env.prod.example` lalu isi password PostgreSQL & MinIO yang kuat:
   ```bash
   cd /opt/vr-geonusa/backend
   # Salin template dari repo (atau buat manual sesuai .env.prod.example)
   chmod 600 .env
   ```
2. Buat `.env.api` dari template `.env.api.example` lalu isi `APP_KEY`, `APP_URL`, `AWS_URL`, dll.:
   ```bash
   # Generate APP_KEY baru (base64 32 bytes):
   echo "base64:$(openssl rand -base64 32)"
   chmod 600 .env.api
   ```
3. Salin model YOLO terlatih ke direktori artifacts:
   ```bash
   cp /path/to/best.pt /opt/vr-geonusa/backend/artifacts/best.pt
   chmod 644 /opt/vr-geonusa/backend/artifacts/best.pt
   ```

> **Catatan**: Jangan pernah commit `.env` atau `.env.api` ke repositori Git.

### 4. Konfigurasi GitHub Secrets

Buka repositori `vr-geonusa-backend` di GitHub -> **Settings -> Secrets and variables -> Actions -> New repository secret**, lalu tambahkan:

| Nama Secret | Contoh Nilai | Keterangan |
| :--- | :--- | :--- |
| `VPS_HOST` | `203.0.113.10` | IP publik atau domain SSH VPS |
| `VPS_PORT` | `22` | Port SSH VPS (opsional, default `22`) |
| `VPS_USER` | `deploy` | User SSH di VPS (anggota grup `docker`) |
| `VPS_SSH_KEY` | `-----BEGIN OPENSSH PRIVATE KEY-----...` | Isi lengkap private key khusus deploy |
| `VPS_APP_DIR` | `/opt/vr-geonusa/backend` | Direktori tujuan file compose & `.env` di VPS |

> `GITHUB_TOKEN` disediakan otomatis oleh GitHub Actions dan digunakan untuk push ke GHCR serta pull saat CI deploy.

### 5. Login GHCR di VPS (Opsional, untuk Rollback Manual jika Package Private)

Saat CI berjalan, workflow melakukan `docker login ghcr.io` sementara memakai `GITHUB_TOKEN`. Namun jika package GHCR bersifat **private** dan Anda ingin menjalankan `./rollback.sh` secara manual di VPS, login sekali memakai GitHub Personal Access Token (classic) dengan scope `read:packages`:

```bash
echo "<GHCR_READ_PACKAGES_PAT>" | docker login ghcr.io -u demuth666 --password-stdin
```

### 6. Reverse Proxy di VPS (Contoh Nginx)

Container `api` dan `minio` hanya mendengarkan di `127.0.0.1:8000` dan `127.0.0.1:9000`. Arahkan domain HTTPS (mis. `admin.vr-geonusa.my.id`) via Nginx/Caddy:

```nginx
server {
    listen 443 ssl http2;
    server_name admin.example.com;

    client_max_body_size 15M;

    location /media/ {
        proxy_pass http://127.0.0.1:9000/;
        proxy_set_header Host $http_host;
        proxy_set_header X-Forwarded-Proto $scheme;
    }

    location / {
        proxy_pass http://127.0.0.1:8000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

---

## Cara Menguji Deploy Pertama Kali

1. Push commit ke branch `main` (atau buka tab **Actions -> Build & Deploy Backend -> Run workflow**).
2. Pantau job `detect-changes`, `build-api`, `build-ml` (pada run pertama akan otomatis build ML), dan `deploy`.
3. Di VPS, pastikan semua container `healthy`:
   ```bash
   cd /opt/vr-geonusa/backend
   docker compose -f docker-compose.prod.yml ps
   curl -i http://127.0.0.1:8000/health
   curl -i http://127.0.0.1:8000/api/v1/health
   curl -i http://127.0.0.1:8001/health
   ```

---

## Cara Rollback

Masuk ke VPS lalu jalankan `rollback.sh` di direktori deploy:

```bash
cd /opt/vr-geonusa/backend

# Lihat daftar commit SHA yang pernah di-deploy
./rollback.sh --list

# Rollback service API ke commit SHA sebelumnya
./rollback.sh <commit-sha-sebelumnya>

# Rollback service ML saja
./rollback.sh --ml <commit-sha-sebelumnya>

# Rollback API dan ML sekaligus
./rollback.sh --all <commit-sha-sebelumnya>
```

> **Perhatian tentang migrasi database**: Rollback container tidak otomatis menjalankan `migrate:rollback`. Jika rilis yang bermasalah membawa migrasi destruktif, pastikan migrasi selalu bersifat *backward-compatible* atau lakukan restore backup PostgreSQL secara terpisah.
