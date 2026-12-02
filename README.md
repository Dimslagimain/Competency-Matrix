# GMF AeroAsia Competency Matrix Dashboard

Sistem web terpusat, multi-unit, dan interaktif untuk memantau **matriks kompetensi (skills matrix)** pegawai GMF AeroAsia—khususnya unit Cabin Line Services & Maintenance—sebagai pengganti template Excel manual.

---

## 🛠️ Tech Stack

- **Backend:** Laravel 13 (PHP 8.3+), Laravel Sanctum, Spatie Laravel Permission
- **Database:** MySQL 8.4 LTS (InnoDB, `utf8mb4_unicode_ci`) atau SQLite untuk pengembangan/pengujian lokal
- **Frontend:** Vue 3 (Composition API) + Inertia.js v3 + TypeScript
- **Styling:** Tailwind CSS v4 (Desain GMF: Biru Garuda `#1E3A5F` & Putih/Abu)
- **Visualisasi & Charts:** Apache ECharts 6 (Line, Half-Circle Gauge, Donut, Bar, Radar)
- **Tabel & Interaksi:** TanStack Table & TanStack Virtual (Optimistic update)
- **Excel & Spreadsheet:** Maatwebsite Excel (`^4.0`) & sinkronisasi CSV Google Sheet

---

## 🚀 Panduan Menjalankan Aplikasi

### Opsi 1: Menjalankan Secara Lokal

1. **Install Dependensi:**
   ```bash
   composer install
   npm install
   ```

2. **Konfigurasi Environment (`.env`):**
   - Salin `.env.example` menjadi `.env` lalu sesuaikan koneksi database (MySQL `gmf_competency_matrix` port `3306`, atau SQLite).
   - Generate application key:
     ```bash
     php artisan key:generate
     ```

3. **Jalankan Migrasi dan Seed Data:**
   ```bash
   php artisan migrate:fresh --seed
   ```

4. **Build Frontend Assets:**
   ```bash
   npm run build
   ```

5. **Jalankan Server Laravel:**
   ```bash
   php artisan serve
   ```
   Atau jalankan server + Vite watch secara bersamaan:
   ```bash
   composer dev
   ```
   Aplikasi dapat diakses di: **`http://localhost:8000`**

---

### Opsi 2: Menjalankan Menggunakan Docker Compose

```bash
docker-compose up -d --build
docker-compose exec app php artisan migrate:fresh --seed
```
Akses di: **`http://localhost:8000`**

---

## 👥 Hak Akses (RBAC) & Autentikasi

Login pada `/login` menggunakan email (atau username) dan kata sandi. Seluruh akun pengguna serta hak akses unit dikelola langsung oleh **Admin** melalui menu **Pengaturan Sistem → Manajemen Akun** (`/admin/settings`).

Role yang tersedia di sistem:
- **Admin:** Akses penuh master data, unit, skill, pengaturan threshold, sinkronisasi Google Sheet, & manajemen akun.
- **HC (Human Capital):** Melihat seluruh unit, mengelola skill & target, serta melihat audit log.
- **Manager:** Melihat, mengubah level, dan memverifikasi kompetensi pegawai pada unit kerja yang ditetapkan.
- **Executive:** Read-only agregat seluruh unit & dashboard.
- **Employee:** Read-only detail & gap kompetensi milik sendiri.

---

## 📊 Fitur Utama Dashboard

1. **Dashboard Overview (`/dashboard`):**
   - KPI Cards: Nama Unit, Jumlah Pegawai, Jumlah Skill, Current Score %, Target Score %, Upskill Target Date.
   - **Line Chart ECharts:** *Current vs Target Individual Capability*.
   - **Gauge Chart ECharts:** *Current vs Target Team Capability* (zona Broad, Developing, Capability Threshold, Expert).
   - **Donut Chart ECharts:** *Current vs Target vs Absolute Potential Capability*.
   - **Top Skill Gaps Bar Chart:** 10 skill dengan gap terbesar.
   - **Training Priority List:** Tabel prioritas pelatihan pegawai dan tombol Export Excel.

2. **Interactive Skills Matrix (`/matrix`):**
   - Sel interaktif dengan format **`Current>Target`** dan pewarnaan standar GMF:
     - `0`: No Competency / Never Performed (`#64748B`)
     - `1`: Basic – Need Supervision (`#C00000`)
     - `2`: Independent – Intermediate (`#F5A623`)
     - `3`: Advanced – Capable (`#5CB85C`)
     - `4`: Expert – Trainer / Troubleshooter (`#7030A0`)
     - `X`: Exempt / Dikecualikan (`#9CA3AF`, termasuk item yang tidak diisi pada Google Form)
   - Filter **Unit Kerja**, **Section Komponen**, **Fleet Type** (`A330`, `A330 NEO`, `737`, `737 MAX`, `777`), **Dimensi Sub-Task** (`Inspection`, `Knowledge`, `Perform`, `Repair`, `Replacement`, `Troubleshooting`), dan **Hanya yang Gap**.
   - Tampilan **Matrix Tim** & **Lembar Kerja Cabin (Excel Style)** serta modal ringkasan detail per crew.
   - Popover edit cepat untuk mengubah `current_level`, `target_level`, status `Exempt`, dan catatan asesmen dengan optimistic update.

3. **Detail Pegawai (`/employees/{id}`):**
   - Filter kompetensi per **Fleet Type** (*Semua Fleet* atau per armada).
   - **Grafik Analisis Kompetensi Crew:** *Radar Kompetensi* dan *Capaian per Seksi* beserta ringkasan jumlah level (`L0`–`L4` & `X`).
   - Matriks teknis crew per seksi dan sub-task, daftar gap kompetensi, form verifikasi manager, dan timeline riwayat perubahan level.

4. **Detail Skill (`/skills/{id}`):**
   - Histogram distribusi level pegawai (1–4).
   - Daftar pegawai **Capable** (`Level ≥ capable_threshold`), pegawai dengan **Gap**, dan kandidat **Trainer** (`Level ≥ trainer_threshold`).

5. **Tren & Snapshot (`/trends` / `/trend`):**
   - Grafik tren peningkatan kapabilitas tim dari waktu ke waktu, pengambilan snapshot manual, dan riwayat snapshot.

6. **Audit Log (`/audit-log`):**
   - Pencatatan seluruh perubahan level (`old_current`, `new_current`, `old_target`, `new_target`), pelaku perubahan, waktu, dan alasan.

7. **Panel Admin (`/admin/units`, `/admin/employees`, `/admin/skills`, `/admin/settings`):**
   - Manajemen Master Data Unit Kerja, Pegawai, dan Kompetensi/Skill.
   - **Pengaturan Standar Kompetensi (`/admin/settings`):**
     - **Standar Target Crew (Manager)** (`default_target_level`, default: Level `2`).
     - **Standar Kompeten (Capable)** (`capable_threshold`, default: Level `≥ 3`).
     - **Standar Trainer / Expert** (`trainer_threshold`, default: Level `4`).
   - **Sinkronisasi Google Form / Spreadsheet:**
     - Tarik & sinkronkan nilai langsung dari URL CSV Google Sheet melalui halaman Pengaturan atau CLI:
       ```bash
       php artisan gform:sync {url?}
       ```
     - Menyimpan nilai per `fleet_type`, menandai sel kosong/tidak diisi sebagai **Exempt (`X`)**, dan otomatis mengisi `target_level` default (`2`) untuk data baru dari spreadsheet (sambil mempertahankan target yang sudah diatur manager).
     - **Antrean Persetujuan Pegawai Baru:** Nopeg/NIK dari spreadsheet yang belum terdaftar di database akan masuk antrean persetujuan agar Admin dapat meninjau/memilih unit kerja sebelum mengimpor pegawai beserta nilainya.
   - **Manajemen Akun:** Tambah, edit, dan hapus akun pengguna serta hak akses unit untuk role `manager`.

8. **Import & Export:**
   - Export Excel matriks kompetensi lengkap: `GET /api/export/matrix.xlsx`
   - Preview & commit import Excel/CSV: `POST /api/import/preview` & `POST /api/import/commit` (template tersedia di `templates/import_template.csv`).

---

## 🧪 Pengujian & Kualitas Kode

Jalankan test suite (PHPUnit):
```bash
php artisan test
```
*Hasil terbaru: `34 passed (133 assertions)`.*

Verifikasi formatting Laravel Pint:
```bash
php vendor/bin/pint --test
```
*Hasil terbaru: `passed`.*

Build frontend produksi:
```bash
npm run build
```
*Hasil terbaru: `vite build` sukses tanpa error.*
