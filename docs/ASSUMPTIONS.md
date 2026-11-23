# Asumsi dan Keputusan Desain — GMF Competency Matrix Dashboard

Dokumen ini mencatat semua asumsi yang diambil oleh agent AI selama implementasi,
sesuai instruksi PRD §1 ("catat asumsi di docs/ASSUMPTIONS.md").

---

## Asumsi Data & Domain

| Item | Asumsi | Alasan |
|---|---|---|
| Satu pegawai satu unit utama | ✓ | PRD §16 |
| Skala 1-4 seragam untuk semua unit | ✓ | PRD §6 |
| Broad Capability Threshold | Default 75% | PRD §7.1, dapat dikonfigurasi di Settings |
| Exempt (X) | Dikecualikan dari pembilang DAN penyebut | PRD §8 — "dikecualikan dari semua perhitungan" |
| Null cell | Dikecualikan dari persentase, diberi warning | PRD §8 — "diperlakukan sebagai belum dinilai" |
| SSO korporat | Belum dalam scope MVP | PRD §16 (pertanyaan terbuka) |
| Skill terkait lisensi/sertifikasi | Belum dalam scope MVP | PRD §16 (pertanyaan terbuka) |
| Approval berjenjang perubahan level | Belum dalam scope MVP | PRD §16 (pertanyaan terbuka) |

---

## Keputusan Teknis

### Backend

| Item | Keputusan | Alasan |
|---|---|---|
| PHP Version | 8.3.x | Versi terpasang di sistem; Laravel 13 mendukung 8.2+ |
| Pest testing | Digunakan PHPUnit 12.x bawaan Laravel | Pest v4 conflict dengan phpunit/phpunit > 12.5.12 yang sudah terpasang |
| Rate limiting login | 5 req/menit per IP | PRD §11 wajib |
| Rate limiting API | 60 req/menit per user | Standard Laravel throttle |
| Guard driver | Sanctum only (token driver disabled) | PRD §11 wajib (CVE-2026-114509) |
| Authorization | Laravel Policy + Gate | PRD §12; spatie/permission optional |

### Frontend

| Item | Keputusan | Alasan |
|---|---|---|
| Chart library | Apache ECharts | PRD §12 ditetapkan |
| Table virtualization | @tanstack/vue-virtual | PRD §12 ditetapkan; handle 500×40 matrix |
| State management | Vue 3 reactive (no Pinia) | Scope terbatas, Inertia handles page data |
| Optimistic update | Local state update + revert on error | PRD §11 — interaksi sel < 100ms |

### Database

| Item | Keputusan | Alasan |
|---|---|---|
| MySQL Engine | InnoDB | PRD §9 |
| Collation | utf8mb4_unicode_ci | PRD §9 |
| CHECK constraints | Via raw SQL after migration | Laravel Blueprint tidak mendukung CHECK natively pre-12 |
| Timestamps pada assessments | `updated_at` only (no `created_at`) | Assessments di-upsert, created_at tidak relevan |

---

## Penyederhanaan (Simplest Option Rule, PRD §1)

1. **Dark mode** — tidak diimplementasi (opsional, fase 5)
2. **2FA via Fortify** — tidak diaktifkan (opsional per PRD §11)
3. **Export PDF/PNG** — belum diimplementasi di fase pertama (fase 4)
4. **Playwright E2E** — belum diimplementasi (fase 5)
5. **Spatie/laravel-permission** — installed tapi tidak dipakai; menggunakan built-in `role` column + Policy
6. **Import template Excel** — file template placeholder dibuat, logic di fase 4

---

## Perubahan dari PRD (dengan justifikasi)

Tidak ada perubahan. Semua implementasi mengikuti PRD secara presisi.
Lihat bagian "Penyederhanaan" untuk fitur yang sengaja ditunda ke fase berikutnya.

---

*Terakhir diperbarui: 16 November 2026*

