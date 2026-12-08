# CargoTrace — Global Maritime Grid

Aplikasi web pelacakan pengiriman dan logistik maritim berbasis **Laravel** yang mendukung manajemen pengiriman (*sea shipments*), riwayat *tracking event*, evaluasi keterlambatan (*ETA/delay*), pengelolaan *port exceptions*, peta rute/pelacakan, *audit log*, serta **REST API** (termasuk integrasi endpoint cuaca dan otorisasi berbasis peran).

- **Live Hosting (Railway):** https://cargotrace-uas-production-fe619677.up.railway.app
- **Akun Demo:** `rayyan@cargo.test`
- **Pengembang:** Rayyan Putri — Sistem Informasi, Fakultas Teknik, Universitas Malikussaleh

---

## Arsitektur & Teknologi
- **Backend & Framework:** PHP, Laravel (Routing, Eloquent ORM, Middleware/Authorization, Validation, Migration & Seeder, Feature/Unit Tests)
- **Database:** MySQL (lokal via XAMPP/MySQL; produksi di Railway)
- **Frontend & UI:** Blade Templates, HTML, CSS, JavaScript, serta library/plugin tampilan & visualisasi (seperti peta/chart sesuai modul aplikasi)
- **Integrasi & API:** REST API JSON (`/api/*`) dan integrasi layanan cuaca eksternal dengan mekanisme *fallback* (`/api/shipments/{id}/weather`)
- **AI Pendukung:** Google Gemini dan ChatGPT

---

## Ringkasan ERD (Entitas & Relasi Utama)
- **`users`**: menyimpan data akun pengguna, kredensial, dan peran/otorisasi (`Admin` / `Operator` / `Customer`).
- **`locations` / `ports` & `carriers` / `vessels`**: menyimpan data lokasi/pelabuhan asal-tujuan serta armada kapal/operator pengiriman.
- **`shipments`**: menyimpan data pengiriman utama (nomor waybill/tracking, asal, tujuan, kapal/carrier, status *lifecycle*, estimasi tiba/ETA, dan relasi ke pengguna/pemilik).
- **`tracking_events`**: menyimpan riwayat kronologis perubahan status dan titik lokasi/pelacakan setiap *shipment*.
- **`exceptions`**: menyimpan catatan kendala/pengecualian pengiriman beserta tipe, tingkat keparahan (*severity*), dan status penanganan.

---

## Ringkasan Endpoint API Utama
- **Auth:** `POST /api/login`, `POST /api/register`, `POST /api/logout`, `GET /api/user`
- **Master Data:** `GET/POST /api/carriers`, `GET/POST /api/locations`
- **Shipments:** `GET/POST /api/shipments`, `GET/PUT/PATCH/DELETE /api/shipments/{id}`
- **Tracking, Exception & Weather:**
  - `GET/POST /api/shipments/{id}/tracking`
  - `GET/POST /api/shipments/{id}/exceptions`, `PATCH /api/exceptions/{id}`
  - `GET /api/shipments/{id}/weather`

---

## Menjalankan Proyek & Testing Secara Lokal
```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve