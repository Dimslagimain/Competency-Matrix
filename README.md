# GMF AeroAsia Competency Matrix Dashboard

Sistem web terpusat, multi-unit, dan interaktif untuk memantau **matriks kompetensi (skills matrix)** pegawai GMF AeroAsia, menggantikan template Excel manual "Client Services Skills Matrix / Training Report".

---

## 🛠️ Tech Stack

- **Backend:** Laravel 13.42.0 (PHP 8.3 / 8.4)
- **Database:** MySQL 8.4 LTS (InnoDB, utf8mb4_unicode_ci, CHECK constraints)
- **Frontend:** Vue 3 (Composition API) + Inertia.js + TypeScript
- **Styling:** Tailwind CSS v4 (Desain GMF: Biru Garuda #1E3A5F & Putih/Abu)
- **Visualisasi & Charts:** Apache ECharts (Line, Half-Circle Gauge, Donut, Bar, Radar)
- **Tabel & Interaksi:** TanStack Table & TanStack Virtual (Optimistic update < 100ms)
- **Excel:** PhpSpreadsheet & Maatwebsite Excel

---

## 🚀 Panduan Menjalankan Aplikasi

### Opsi 1: Menjalankan Secara Lokal

1. **Pastikan MySQL 8.4 Berjalan:**
   - Database: `gmf_competency_matrix`
   - Port: `3306`
   - User: `root` (tanpa password)

2. **Jalankan Migrasi dan Seed Data:**
   ```bash
   php artisan migrate:fresh --seed
   ```

3. **Build Frontend Assets:**
   ```bash
   npm run build
   ```

4. **Jalankan Server Laravel:**
   ```bash
   php artisan serve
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

## 👥 Akun Demo & Hak Akses (RBAC)

| Role | Email | Password | Hak Akses |
|---|---|---|---|
| **Admin** | `admin@gmf-aeroasia.co.id` | `password123` | Akses penuh seluruh master data, unit, konfigurasi |
| **HC / Training Officer** | `hc@gmf-aeroasia.co.id` | `password123` | Lihat seluruh unit, kelola skill & target, audit log |
| **Manager (Line Maint.)** | `manager.lm@gmf-aeroasia.co.id` | `password123` | Lihat & ubah level pegawai pada unit LM |
| **Manager (Base Maint.)** | `manager.bm@gmf-aeroasia.co.id` | `password123` | Lihat & ubah level pegawai pada unit BM |
| **Executive (VP Ops)** | `executive@gmf-aeroasia.co.id` | `password123` | Read-only agregat seluruh unit & dashboard |
| **Pegawai (Viewer)** | `budi.santoso@gmf-aeroasia.co.id` | `password123` | Read-only detail & gap kompetensi milik sendiri |

---

## 📊 Fitur Utama Dashboard

1. **Dashboard Overview (`/dashboard`):**
   - KPI Cards: Nama Unit, Jumlah Pegawai, Jumlah Skill, Current Score %, Target Score %, Upskill Target Date
   - **Line Chart ECharts:** *Current vs Target Individual Capability* dengan garis *Broad Capability Threshold (75%)*
   - **Gauge Chart ECharts:** *Current vs Target Team Capability* dengan 4 zona warna: Broad (0-25%), Developing (25-50%), Capability Threshold (50-75%), Expert (75-100%)
   - **Donut Chart ECharts:** *Current vs Target vs Absolute Potential Capability*
   - **Top Skill Gaps Bar Chart:** 10 skill dengan gap terbesar
   - **Training Priority List:** Tabel prioritas pelatihan pegawai dan tombol Export Excel

2. **Interactive Skills Matrix (`/matrix`):**
   - Sel interaktif dengan format **`Current>Target`** dan pewarnaan otomatis:
     - `1`: Belum capable (`#C00000`)
     - `2`: Training dimulai (`#F5A623`)
     - `3`: Capable (`#5CB85C`)
     - `4`: Expert / Trainer (`#7030A0`)
     - `X`: Exempt (Dikecualikan dari seluruh perhitungan skor)
   - Popover edit cepat untuk mengubah current, target, dan catatan asesmen
   - **Optimistic update:** skor pegawai, skill, dan tabel terupdate instan (<100ms) tanpa reload
   - Ringkasan kanan: Capable, Required, Gap (merah jika > 0), Current %, Target %
   - Ringkasan bawah: Capable Staff, Required Staff, Gap (merah jika > 0), Current Skill %

3. **Detail Pegawai (`/employees/{id}`):**
   - Radar chart kompetensi *Current vs Target* per skill
   - Daftar gap kompetensi & rekomendasi pelatihan
   - Timeline riwayat perubahan level (audit history)

4. **Detail Skill (`/skills/{id}`):**
   - Histogram distribusi level pegawai (1-4)
   - Daftar pegawai capable dan pegawai yang masih gap
   - Daftar kandidat trainer (pegawai level 4)

5. **Tren & Snapshot (`/trend`):**
   - Grafik tren peningkatan kapabilitas tim dari waktu ke waktu
   - Fitur ambil snapshot manual & riwayat snapshot bulanan

6. **Audit Log (`/audit-log`):**
   - Pencatatan seluruh perubahan level: siapa, kapan, nilai lama, nilai baru, dan alasan

7. **Import & Export (`/api/export/matrix.xlsx` & `/api/import`):**
   - Export Excel matriks kompetensi lengkap
   - Template import CSV di `templates/import_template.csv`

---

## 🧪 Pengujian & Kualitas Kode

Jalankan test suite (Pest / PHPUnit):
```bash
php artisan test
```
*Hasil: 20 passed (26 assertions)*

Verifikasi audit keamanan:
```bash
composer audit
```
*Hasil: No security vulnerability advisories found (Laravel 13.42.0).*

Verifikasi formatting Pint:
```bash
./vendor/bin/pint --test
```
*Hasil: passed.*

Build frontend:
```bash
npm run build
```
*Hasil: 0 errors.*
