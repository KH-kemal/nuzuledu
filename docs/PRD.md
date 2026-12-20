# Product Requirements Document (PRD) — NuzulEdu

**Versi:** 1.0 · **Tanggal:** 14 Desember 2026 · **Status:** Baseline implementasi, menunggu persetujuan atas usulan teknis

## 1. Ringkasan produk
NuzulEdu adalah LMS berbasis web untuk satu mata pelajaran, dengan ETHOL PENS sebagai inspirasi struktur navigasi dan alur akademik (bukan salinan visual). Produk memudahkan guru mengelola pembelajaran dan siswa mengikuti materi, mengumpulkan tugas, melihat nilai, hadir, serta memantau progres. Antarmuka berbahasa Indonesia, modern, formal, ringan, responsif, dengan identitas ungu cerah dan putih.

## 2. Tujuan dan indikator keberhasilan
- Guru dapat menjalankan siklus publikasi materi → tugas → pengumpulan → penilaian → monitoring tanpa proses manual di luar sistem.
- Siswa dapat menemukan kegiatan berikutnya, tenggat, materi terakhir dan feedback dari dashboard.
- Data nilai, presensi dan progres konsisten antara dashboard, detail dan ekspor.
- Seluruh alur inti lulus pengujian end-to-end, termasuk pembatasan akses lintas akun.
- Target usulan: p95 API baca umum < 500 ms pada lingkungan uji yang disepakati (di luar transfer file dan ekspor); tidak ada kerentanan kritis yang diketahui; WCAG 2.2 AA sebagai target aksesibilitas. Target ini belum merupakan hasil pengukuran.

## 3. Ruang lingkup dan pengguna
Dua role: `admin` (guru sekaligus administrator) dan `student`. Satu mata pelajaran, satu guru pengampu secara operasional; kelas hanya pengelompokan opsional. Tidak ada registrasi publik (usulan); akun dibuat admin. Tidak ada ujian, kuis, bank soal, proctoring, forum, chat, multi-mata-pelajaran, multi-guru pengampu, fakultas/prodi atau pembayaran.

| Kapabilitas | Admin/Guru | Siswa |
|---|---|---|
| Akun dan kelas | Kelola semua siswa | Profil sendiri |
| Materi | CRUD, draft, jadwal, publikasi | Baca materi yang tersedia, tandai selesai |
| Tugas | CRUD, atur pengumpulan, periksa | Kumpulkan pekerjaan sendiri |
| Nilai | Nilai, revisi, publikasi, ekspor | Nilai sendiri yang diterbitkan |
| Presensi | Sesi, koreksi, persetujuan izin | Presensi sendiri, ajukan izin/sakit |
| Jadwal/pengumuman | Kelola dan publikasi | Lihat yang tersedia |
| Monitoring/laporan | Seluruh siswa dalam cakupan | Progres pribadi |
| Pengaturan | Identitas situs dan preferensi sendiri | Preferensi sendiri |

Seluruh otorisasi ditegakkan di server, bukan hanya melalui sidebar. Kelas kosong berarti tidak ada pengelompokan; konten global berlaku bagi semua siswa yang berhak. Konten yang ditargetkan ke kelas hanya dapat dilihat anggota kelas tersebut.

## 4. Arsitektur dan stack
**Wajib:** React + TypeScript, Laravel, Golang, PostgreSQL, Docker.
**Usulan baseline:** monorepo; modular monolith Laravel + layanan internal Golang, bukan full microservices; Vite, Tailwind CSS, shadcn/ui, Lucide, React Router, TanStack Query, Zustand (hanya state UI yang diperlukan), React Hook Form + Zod, Recharts, FullCalendar, TanStack Table, Sonner. Laravel Sanctum SPA cookie/session, Redis untuk cache/queue, Nginx reverse proxy, Gin untuk HTTP internal Go, Docker Compose.

```mermaid
flowchart TD
 U[Browser siswa/guru] --> N[Nginx]
 N --> F[React SPA]
 N --> L[Laravel REST API]
 L --> P[(PostgreSQL)]
 L --> R[(Redis)]
 L --> S[(Private file storage)]
 L --> G[Go analytics/report service]
 G --> P
 G --> R
 G --> S
 W[Laravel queue worker & scheduler] --> R
 W --> P
 W --> G
```

Laravel adalah pemilik autentikasi, otorisasi, transaksi, CRUD domain, migrasi, penyimpanan file dan publikasi. Go menangani agregasi dashboard, monitoring, penghitungan statistik dan pembuatan ekspor. Pengingat terjadwal dapat diproses Go melalui panggilan internal scheduler Laravel; Laravel tetap pemilik aturan dan pencatatan notifikasi. Jangan menduplikasi scheduler atau aturan bisnis. Go tidak diekspos publik dan menggunakan akun DB read-only untuk data domain; output laporan disimpan pada area ekspor terbatas, status job dikelola Laravel. Gunakan autentikasi antarservice, timeout, request ID dan retry terbatas hanya untuk operasi idempotent. Jika Go gagal, tampilkan status gagal statistik/ekspor tanpa mengganggu materi, tugas atau presensi.

## 5. Struktur repository
```text
nuzuledu/
  apps/web/                 # React TS; src/features, components, layouts, routes, lib
  services/api/             # Laravel; app, routes, database, tests
  services/worker/          # Go; cmd, internal, tests
  infrastructure/nginx/
  infrastructure/scripts/   # deploy, backup, restore
  docs/PRD.md
  docs/architecture.md
  docs/openapi.yaml
  docs/implementation-plan.md
  compose.yaml
  compose.dev.yaml
  compose.prod.yaml
  .env.example
  .github/workflows/
  AGENTS.md
  README.md
```

Docker service: nginx (80/443 atau di belakang terminator TLS), web (Vite 5173 hanya dev; production static build), api (PHP-FPM 9000 internal), worker (Go HTTP 8080 internal), postgres (5432 internal), redis (6379 internal), queue (Laravel worker), scheduler (Laravel scheduler). Production hanya reverse proxy yang publik. Gunakan named volumes untuk DB, file private dan ekspor; backup DB dan file secara terpisah. Healthcheck, restart policy, graceful shutdown, secrets dari environment, image version pinning; jangan commit kredensial. Migrasi dijalankan sekali melalui deployment job, bukan setiap replika. Dokumentasikan development setup, restore, dan rollback.

## 6. Kebutuhan fungsional dan acceptance criteria
P0 = inti rilis, P1 = kelengkapan rilis setelah inti stabil. P1 bukan fitur yang dibuang. Semua modul harus mempunyai loading, empty, error, sukses dan validasi yang relevan.

### FR-01 — Authentication dan profil (P0)
Login/logout, lupa/reset password via kanal email yang dikonfigurasi, ubah password, foto profil, informasi pribadi, role, aktivasi/nonaktivasi. Admin dapat reset akun siswa dengan token reset atau password sementara yang harus diganti (usulan). Tidak mengirim password lama atau plaintext melalui log.
**AC:** sesi valid mengarah ke dashboard sesuai role; akun nonaktif ditolak dan sesi lama dicabut; reset token kedaluwarsa dan sekali pakai; logout membatalkan sesi; perubahan password memerlukan verifikasi password lama atau reset sah; siswa tidak dapat mengganti role/status akun.

### FR-02 — Manajemen siswa dan kelas (P0; impor P1)
CRUD profil siswa, kelas opsional, pencarian, filter, pagination, detail riwayat, reset password, aktivasi. Impor Excel/CSV dengan template, preview, validasi per baris, laporan kesalahan dan pencegahan duplikat email/identitas.
**AC:** akun duplikat ditolak; impor tidak membuat data ganda ketika diulang; baris gagal dijelaskan; nonaktivasi mempertahankan histori; kelas tidak wajib diisi; detail siswa hanya dapat diakses admin atau pemilik untuk data pribadi yang diizinkan.

### FR-03 — Dashboard (P0; grafik agregat P1)
Guru: total/aktif siswa, materi, tugas, pengumpulan belum diperiksa dan dinilai, statistik pengumpulan dan kehadiran, jadwal terdekat, aktivitas terbaru, grafik perkembangan. Siswa: sambutan, progres, materi terbaru/belum dipelajari, tombol lanjutkan terakhir, tugas belum dikumpulkan, tenggat, jadwal berikutnya, nilai terbaru, kehadiran, pengumuman.
**AC:** angka bersumber dari data nyata dengan definisi konsisten; data siswa lain tidak bocor; card navigasi menuju detail yang relevan; tanpa data tampil empty state, bukan angka dummy; statistik gagal dapat dicoba ulang.

### FR-04 — Materi pembelajaran (P0)
Bab dan submateri berurutan; CRUD, reorder, draft, tanggal publikasi, tampil/sembunyi, wajib/tambahan, target kelas opsional. Isi berupa rich text aman, PDF, Word, PowerPoint, gambar, video, YouTube, tautan dan lampiran. Siswa dapat membaca, preview format yang didukung browser, unduh, menandai selesai dan lanjutkan materi terakhir. Untuk DOCX/PPTX tanpa viewer terkonfigurasi, gunakan fallback unduh; jangan menjanjikan preview native yang tidak tersedia.
**AC:** draft/tersembunyi/masa depan tidak dapat dibaca termasuk URL file langsung; urutan tersimpan; satu record progres per siswa/materi; materi wajib menentukan persentase bab; admin melihat progres per materi; tautan eksternal dan HTML disanitasi.

### FR-05 — Manajemen dan pengumpulan tugas (P0)
Guru CRUD tugas, bab/materi opsional, instruksi, lampiran, publikasi, deadline, nilai maksimal, jenis/ukuran file, opsi terlambat, opsi pengumpulan ulang, daftar sudah/belum mengumpulkan, unduh pekerjaan. Siswa melihat detail, mengirim teks/file/tautan, mengedit sesuai aturan, melihat histori, mengirim revisi dan feedback.
**AC:** server menolak file yang tidak sesuai, deadline terlewati tanpa izin, serta akses pekerjaan milik siswa lain; pengumpulan sukses hanya setelah data/file tersimpan; retry tidak membuat versi ganda; histori versi tidak tertimpa; guru dapat mengunduh lampiran yang diotorisasi; tugas yang belum terbit tidak terlihat siswa.

### FR-06 — Penilaian dan feedback (P0; bobot/ekspor P1)
Guru memberi skor, komentar, meminta revisi, mengubah nilai, melihat statistik dan rata-rata, mengatur bobot opsional, menerbitkan nilai serta ekspor. Siswa melihat nilai miliknya yang diterbitkan, feedback, histori dan grafik.
**AC:** skor 0 hingga nilai maksimal; draft nilai tidak terlihat siswa; feedback revisi dapat diterbitkan tanpa skor; perubahan nilai tercatat (aktor, waktu, nilai lama/baru); revisi terkait versi pekerjaan; nilai terbit lama tetap dapat dilihat sebagai histori ketika versi baru menunggu penilaian; publikasi memicu notifikasi sekali.

### FR-07 — Jadwal pembelajaran (P0)
CRUD jadwal mulai/selesai, deskripsi, lokasi, mode online/offline, tautan rapat, riwayat, perubahan/pembatalan dan pengingat. Siswa hanya membaca jadwal dalam cakupannya.
**AC:** selesai harus setelah mulai; perubahan/pembatalan tercermin di kalender dan memicu notifikasi; jadwal batal tidak dianggap agenda aktif; tanggal ditampilkan sesuai zona waktu.

### FR-08 — Presensi (P0)
Guru membuat sesi terkait jadwal opsional, waktu buka/tutup, cutoff terlambat opsional, buka/tutup manual, koreksi manual, persetujuan izin/sakit, riwayat dan ekspor. Siswa presensi sesi aktif, ajukan izin/sakit dengan bukti opsional dan lihat histori/persentase.
**AC:** hanya siswa yang berhak dapat presensi dalam sesi aktif; satu record per sesi/siswa meski request ganda; status berdasarkan waktu server; sesi selesai menandai alfa untuk peserta tanpa catatan atau izin disetujui; persetujuan/koreksi memperbarui hasil dan audit; bukti bersifat privat. Permohonan pending bukan status hadir.

### FR-09 — Kalender pembelajaran (P1)
Kalender bulanan/mingguan/harian yang menggabungkan jadwal, deadline tugas, publikasi materi, presensi dan agenda lain. Warna kategori dan label teks, klik menuju detail. Gunakan data sumber, bukan entri duplikat yang harus disinkronkan manual.
**AC:** perubahan tanggal segera tercermin; filter tipe kegiatan; event hanya dalam cakupan pengguna; kalender mobile tetap dapat dibaca; event yang belum boleh dilihat tidak membocorkan judul atau isi.

### FR-10 — Pengumuman (P0)
CRUD, lampiran, prioritas, pin, jadwal publikasi, histori, target kelas opsional.
**AC:** pin tampil di atas, selebihnya urut tanggal terbaru; pengumuman masa depan/draft tidak terlihat; lampiran memiliki otorisasi; edit dan penghapusan sesuai hak admin.

### FR-11 — Notifikasi (P1)
In-app notification untuk materi/tugas baru, tenggat, pengumpulan sukses, nilai terbit, revisi, perubahan jadwal, sesi presensi dibuka, pengumuman. Unread count, daftar, tandai satu/semua dibaca, deep link, preferensi. Pengiriman email notifikasi pembelajaran opsional; email reset password tetap memerlukan konfigurasi.
**AC:** event yang sama tidak menghasilkan duplikasi; notifikasi hanya untuk penerima berhak; link memeriksa izin saat dibuka; tandai dibaca tidak mengubah akun lain; kegagalan pengiriman dapat diproses ulang. Default pengingat usulan 24 jam sebelum tenggat dan 30 menit sebelum jadwal; dapat dikonfigurasi.

### FR-12 — Monitoring progres (P1)
Guru melihat progres tiap siswa: materi selesai/belum, pengumpulan selesai/belum, ketepatan waktu, rata-rata nilai, kehadiran, aktivitas terakhir. Filter kelas, bab, siswa; detail dengan grafik. Siswa melihat data sendiri.
**AC:** agregat sesuai definisi pada bagian 7 dan hasil ekspor; tidak menganggap buka halaman sebagai selesai; nol denominator tampil “—” atau belum ada data, bukan persentase palsu.

### FR-13 — Laporan dan rekapitulasi (P1)
Rekap siswa, tugas, nilai, presensi, materi, progres per siswa; filter siswa/kelas/bab/tanggal sesuai jenis laporan. Excel (.xlsx) dan CSV. Job asynchronous untuk ekspor berat dengan status queued/processing/completed/failed, tombol unduh setelah selesai.
**AC:** isi ekspor sesuai filter dan hak akses; file tidak publik, URL unduh terbatas waktu atau route terotorisasi; job gagal dapat diulang; CSV aman dari formula injection; file ekspor memiliki masa retensi yang dikonfigurasi.

### FR-14 — Pengaturan website (P1; profil P0)
Identitas NuzulEdu, logo, nama mata pelajaran tunggal, informasi guru, preferensi notifikasi, light/dark mode, aksesibilitas (misalnya reduced motion). Admin mengelola pengaturan global; siswa hanya preferensi sendiri.
**AC:** branding konsisten; tema tersimpan; nilai pengaturan tervalidasi; pengaturan siswa tidak mengubah identitas situs.

## 7. Aturan bisnis dan metrik
- Simpan waktu UTC, tampilkan Asia/Jakarta sebagai default; waktu server menjadi sumber keputusan deadline/presensi. Deadline inklusif: diterima tepat pada deadline; lewat deadline = terlambat.
- Publikasi efektif jika status published, tidak diarsipkan, publish_at <= waktu kini, dan pengguna dalam target. Draft, scheduled dan hidden bukan konten tersedia. Scheduler hanya memicu event, akses tetap memeriksa waktu.
- Tugas memiliki dimensi terpisah: status publikasi; ketepatan pengumpulan (belum, tepat waktu, terlambat, lewat tenggat); penilaian (belum dinilai, draft nilai, dinilai/terbit, perlu revisi). UI menggabungkan label tanpa menghilangkan informasi keterlambatan. Revisi memiliki batas waktu sendiri bila guru mengizinkan; aturan deadline awal tetap tercatat.
- Progres materi = materi wajib tersedia yang ditandai selesai / seluruh materi wajib tersedia yang dapat diakses × 100. Materi tambahan tidak memengaruhi denominator. Jika tidak ada materi wajib, tampil “—”. Pembukaan materi hanya mencatat aktivitas terakhir.
- Pengumpulan = jumlah tugas tersedia yang memiliki versi pengumpulan sah / jumlah tugas tersedia. Ketepatan = tugas dengan pengumpulan sah pertama tepat waktu / tugas yang pernah dikumpulkan × 100. Tugas belum dikumpulkan ditampilkan terpisah.
- Rata-rata nilai = rata-rata skor terbit yang dinormalisasi ke skala 100; bila bobot diaktifkan, gunakan sum(nilai_normalisasi × bobot)/sum(bobot tugas yang dinilai). Tugas belum dinilai tidak dianggap nol; skor nol yang diterbitkan tetap dihitung. Bobot positif; tampilkan cakupan tugas yang telah dinilai.
- Kehadiran = (hadir + terlambat) / sesi final yang wajib diikuti × 100. Izin, sakit, alfa ditampilkan terpisah. Sesi batal/masih aktif tidak masuk denominator; cakupan peserta disnapshot saat sesi dibuka (usulan). Koreksi tercatat.
- Aktivitas terakhir = waktu aktivitas belajar bermakna (buka materi, selesai materi, submit, presensi), bukan polling aplikasi.
- Penghapusan bab/tugas/siswa yang memiliki histori menggunakan arsip/soft delete; hard delete hanya data tanpa dependensi atau prosedur admin yang disetujui. Jangan menghapus histori nilai/presensi secara cascade tanpa kebijakan eksplisit.
- Agregat memakai filter dan cakupan yang sama di Laravel/Go; dokumentasikan query dan uji fixture bersama.

## 8. Data model awal (bukan ERD final)
Gunakan PK konsisten (usulan UUID), FK, timestamps, indeks pada FK/filter/tanggal, unique constraint dan check constraint. Migrasi hanya dari Laravel.

| Entitas | Kolom penting / relasi |
|---|---|
| users, user_profiles | email unik, password_hash melalui Laravel, role, active, name, avatar |
| classes, class_students | kelas opsional, unique(class_id,user_id) |
| chapters | title, description, position, status |
| materials, material_attachments | chapter_id, content, type, required, position, status, publish_at, file_id |
| material_progress | student_id, material_id, completed_at, last_opened_at; unique pasangan |
| assignments, assignment_attachments | chapter/material opsional, instruction, publish_at, due_at, max_score, weight, late/resubmit flags, upload rules |
| submissions, submission_files | assignment_id, student_id, version, text/link, submitted_at, lateness; unique triple versi |
| grades, grade_histories | submission_id, score, feedback, revision_due_at, published_at, grader_id, perubahan |
| schedules | title, start_at, end_at, location, mode, meeting_url, status |
| attendance_sessions, attendance_participants | schedule_id opsional, open_at, late_at, close_at, status; snapshot peserta |
| attendance_records, attendance_requests | session_id, student_id, status, checkin_at, request/evidence/review; unique record pasangan |
| announcements, announcement_attachments | title, content, priority, pinned, publish_at, status |
| files | storage_key, original_name, mime, bytes, owner_id, visibility |
| notifications, notification_preferences | recipient_id, event_key unik per penerima, type, link, read_at, preferences |
| activity_logs, audit_logs | actor, action, target, timestamp, metadata aman |
| settings | key, value tervalidasi |
| report_jobs | requester_id, filters, type, format, status, output_key, expires_at |
| password_reset_tokens, sessions | tabel standar Laravel |

Tambahkan tabel pivot target kelas untuk materi, tugas, jadwal, presensi dan pengumuman bila targeting dipakai. Gunakan transaksi untuk pengumpulan, penilaian, finalisasi presensi, dan notifikasi outbox bila diperlukan. Simpan isi file di storage, bukan bytea DB. Detail ERD dan constraints dibuat sebelum implementasi modul terkait.

## 9. UI/UX dan design system
Inspirasi ETHOL: sidebar kiri, topbar, dashboard card, struktur akademik formal; jangan menyalin aset/logo/layout secara persis. Identitas NuzulEdu harus mandiri. Hindari gradien, glassmorphism, emoji navigasi dan ornamen berlebihan. Gunakan icon Lucide, white space, rounded card 12 px, border tipis, shadow lembut.

| Token | Nilai light mode |
|---|---|
| primary | #7C3AED |
| primary-hover | #6D28D9 |
| soft-purple | #E9D5FF |
| light-purple | #F5F3FF |
| page-background | #F8FAFC |
| card | #FFFFFF |
| text | #1F2937 |
| muted | #6B7280 |
| border | #E5E7EB |

Dark mode usulan: background #14121D, surface #211E2D, text #F5F3FF, muted #A5A1B5, border #383347, accent #C4B5FD; tombol primer tetap memiliki kontras teks yang memadai. Gunakan token semantik, bukan warna hard-coded di setiap halaman. Status sukses hijau, pending amber, error/terlambat merah, revisi/izin biru, in-progress ungu, draft abu-abu; selalu sertakan label, bukan warna saja.

Heading Plus Jakarta Sans 28–32 px, section 18–22 px, body Inter 14–16 px, caption 12–13 px. Sidebar 248 px/72 px collapsed, topbar 72 px, padding konten 24–32 px, button radius 8 px, spacing kelipatan 4/8. Transisi 150–250 ms dan hormati reduced motion. Desktop ≥1024 px sidebar penuh, tablet 768–1023 px compact, mobile <768 px drawer, kartu 1–2 kolom. Bottom navigation mobile opsional (Dashboard, Materi, Tugas, Profil), tidak menggandakan navigasi secara membingungkan. Tabel horizontal scroll atau card adaptif; modal memiliki focus trap, Escape dan focus restore. Target interaksi sentuh 44 px bila memungkinkan.

Topbar: breadcrumb/judul halaman, pencarian materi/tugas/pengumuman (guru juga siswa), notifikasi, menu profil. Search hanya pada data berhak. Sidebar dapat diperkecil dan preferensi disimpan. Komponen reusable: Button, Input, Select, Dialog, DataTable, Pagination, StatusBadge, StatCard, ProgressBar, MaterialCard, AssignmentCard, Calendar, Chart, FileUpload, Toast, Skeleton, EmptyState, ErrorState. Jangan tampilkan tombol tanpa implementasi; konfirmasi aksi destruktif, feedback submit, cegah klik ganda.

### Peta halaman dan rute frontend (usulan)
| Halaman | Guru | Siswa | Layout / UX utama |
|---|---|---|---|
| Login/reset | /login, /forgot-password, /reset-password | sama | Form sederhana, validasi inline, branding lavender |
| Dashboard | /admin/dashboard | /student/dashboard | Ringkasan, aksi utama, statistik dan agenda |
| Siswa | /admin/students | — | Tabel, filter, impor, detail siswa |
| Materi | /admin/materials | /student/materials | Bab accordion/card, detail konten dan lampiran |
| Tugas | /admin/assignments | /student/assignments | Tabel guru, card siswa, detail dan riwayat submit |
| Nilai | /admin/grades | /student/grades | Tabel nilai, feedback, chart, penilaian per submission |
| Jadwal | /admin/schedules | /student/schedules | Daftar agenda, detail kegiatan |
| Presensi | /admin/attendance | /student/attendance | Sesi aktif, rekap dan status |
| Kalender | /admin/calendar | /student/calendar | Bulan/minggu/hari, filter kategori |
| Pengumuman | /admin/announcements | /student/announcements | Pinned notice dan histori |
| Monitoring | /admin/monitoring | /student/progress | Progres per bab dan statistik |
| Laporan | /admin/reports | — | Filter, job ekspor, unduh |
| Pengaturan | /admin/settings | /student/settings | Profil, password, tema; guru juga identitas situs |
| Notifikasi | /admin/notifications | /student/notifications | Riwayat, unread, deep link |

Dashboard siswa: greeting lavender dengan CTA lanjutkan pembelajaran, empat stat card (progres, tugas aktif, rata-rata, kehadiran), materi terakhir, tenggat dan agenda, pengumuman. Dashboard guru: stat card siswa, materi, tugas perlu diperiksa, kehadiran; grafik aktivitas/pengumpulan, daftar tugas belum diperiksa, jadwal, aktivitas terbaru. Tidak ada course switcher karena hanya satu mapel. Detail materi: navigasi bab, area konten, tombol sebelumnya/berikutnya dan tandai selesai. Detail tugas: instruksi, deadline, status, lampiran, form submit dan histori. Detail penilaian guru: preview/unduh pekerjaan, skor, feedback, draft/publikasi, revisi. Halaman mobile prioritaskan aksi utama dan informasi tenggat.

## 10. Kontrak API awal
REST `/api/v1`; JSON kecuali upload/download; OpenAPI sebagai kontrak sebelum integrasi, tipe frontend dihasilkan atau disinkronkan dari kontrak. Daftar ini adalah kelompok endpoint, bukan spesifikasi lengkap setiap request/response.

| Kelompok | Contoh resource |
|---|---|
| Auth | POST /login, /logout, /forgot-password, /reset-password; GET /me; PATCH /me, /me/password |
| Admin siswa | GET/POST /admin/students; GET/PATCH /admin/students/{id}; POST /admin/students/import; /admin/classes |
| Materi | /admin/chapters, /admin/materials; GET /student/chapters, /student/materials/{id}; PUT /student/materials/{id}/progress |
| Tugas | /admin/assignments; GET /admin/assignments/{id}/submissions; GET /student/assignments; POST /student/assignments/{id}/submissions |
| Nilai | /admin/submissions/{id}/grade; POST /admin/submissions/{id}/grade/publish; GET /student/grades |
| Jadwal/kalender | /admin/schedules; GET /student/schedules; GET /calendar |
| Presensi | /admin/attendance/sessions; POST /student/attendance/sessions/{id}/check-in; POST /student/attendance/requests; /admin/attendance/requests/{id} |
| Pengumuman | /admin/announcements; GET /student/announcements |
| Statistik | GET /admin/dashboard, /student/dashboard, /admin/monitoring, /student/progress |
| Laporan | POST/GET /admin/reports; GET /admin/reports/{id}/download |
| Notifikasi | GET /notifications; PATCH /notifications/{id}/read; POST /notifications/read-all |
| Pengaturan/file | /admin/settings; /me/preferences; GET /files/{id}/download |

Gunakan route standar Sanctum untuk CSRF (`/sanctum/csrf-cookie`), cookie secure/HttpOnly untuk sesi dan CSRF sesuai Laravel, same-origin production. Status HTTP: 200/201/204, 401 unauthenticated, 403 forbidden, 404 not found (dapat digunakan untuk menyembunyikan resource lintas akun), 409 conflict, 422 validation, 429 throttled, 503 dependency unavailable. Error konsisten dengan message, code, errors opsional, request_id. List memakai pagination dan filter tervalidasi; sorting allowlist. Gunakan idempotency key atau unique constraint pada submit/check-in/publish/job sesuai kebutuhan. API internal Go tidak bisa diakses browser; Laravel mengirim konteks pengguna yang sudah diotorisasi, bukan menerima user ID bebas dari client.

## 11. Non-functional requirements
- Security: Laravel policies/middleware, CSRF, secure session, password hashing, rate limit login/reset, input validation, ORM/parameterized queries, sanitasi rich text, CSP, HTTPS production, minimisasi CORS, proteksi IDOR, secrets dan log tanpa password/token. File private, MIME sniffing dan allowlist, batas ukuran configurable, nama storage acak, blok executable/HTML aktif; malware scanning sebelum akses bila dikonfigurasi, dokumentasikan risiko jika belum tersedia.
- Privacy: siswa tidak dapat melihat nilai, pekerjaan, bukti sakit/izin, atau data pribadi siswa lain. Guru hanya melihat data dalam kewenangan. Audit untuk perubahan nilai, presensi, akun dan pengaturan penting. Kebijakan retensi ditetapkan pemilik sistem.
- Reliability: transaksi dan constraint DB; retry terbatas; queue failure visibility; health/readiness endpoint; backup terjadwal DB + storage dan uji restore. Target awal usulan RPO 24 jam, RTO 4 jam; validasi terhadap infrastruktur nyata.
- Performance: pagination server, indeks, lazy loading dokumen/video, cache agregat dengan invalidasi atau TTL terdefinisi, hindari N+1; ekspor async, hindari query besar tanpa batas. Jangan cache data lintas akun dengan key yang sama.
- Accessibility: navigasi keyboard, label form, kontras, focus indicator, teks alternatif, status nonwarna, live region untuk feedback, chart memiliki ringkasan tekstual.
- Compatibility: Chrome, Edge, Firefox, Safari modern; uji viewport 360, 768, 1024, 1440 px; tanpa horizontal overflow halaman kecuali area tabel yang disengaja.
- Observability: structured logs, request ID lintas layanan, error tracking, metrik latency/error/queue, healthcheck DB/Redis/Go, tidak mencatat isi pekerjaan atau bukti medis.

## 12. Roadmap implementasi Codex
| Milestone | Deliverable | Gate |
|---|---|---|
| M0 Foundation | Monorepo, compose dev, Laravel/Go/React scaffold, PostgreSQL/Redis, lint/test, env example, README, design tokens, API contract awal | Docker services sehat; build/lint/test dasar lulus; tidak ada secrets |
| M1 Identity & shell | Auth, roles, reset, profil, siswa/kelas, sidebar/topbar, dashboard shell | Uji login/logout/role/IDOR dan responsive |
| M2 Learning | Bab, materi, file, publikasi, progres, tugas, submission versi | Alur guru publikasi hingga siswa submit lulus E2E |
| M3 Assessment | Nilai, feedback, revisi, histori, publikasi | Nilai draft privat; revisi dan perubahan tercatat |
| M4 Academic operations | Jadwal, presensi, pengumuman | Race check-in, alfa, approval, jadwal batal teruji |
| M5 Integration & analytics | Kalender, notifikasi, Go analytics, dashboard nyata, monitoring | Angka konsisten dengan fixture; event idempotent; fallback Go |
| M6 Reporting & settings | Excel/CSV, impor, report jobs, branding, dark mode | Ekspor sesuai filter, akses aman, tema tersimpan |
| M7 Release | E2E, accessibility, security, performance, compose prod, backup/restore, deployment docs | Semua acceptance criteria yang disetujui lulus; tidak ada bug blocker |

Setiap milestone: inspeksi repository → rencana perubahan → kontrak/migrasi → implementasi backend/frontend → pengujian → dokumentasi → laporan hasil. Jangan membangun semua modul sekaligus tanpa gate. Jangan mengubah stack atau menambah fitur di luar scope tanpa persetujuan. Versi framework/runtime dipilih saat bootstrap berdasarkan kompatibilitas, lalu dipin pada lockfile dan image. Jika repository sudah ada, gunakan struktur yang ada atau dokumentasikan alasan perubahan; jangan overwrite pekerjaan pengguna.

## 13. Strategi pengujian dan definition of done
- Laravel: unit dan feature test untuk rules, policies, file access, deadline, grade publish, attendance, imports, notifications.
- Go: unit test agregat dan ekspor, integration test PostgreSQL, contract test HTTP internal, timeout/error, fixture konsisten dengan Laravel.
- React: typecheck, ESLint, unit/component tests (Vitest + Testing Library usulan), E2E Playwright untuk dua role.
- E2E kritis: login guru → buat bab/materi → publikasi → siswa baca/selesai → guru buat tugas → siswa submit → guru minta revisi → siswa kirim ulang → guru nilai/publikasi → siswa melihat nilai; guru membuka presensi → siswa check-in → guru menutup sesi → rekap; siswa A mencoba mengakses data/file siswa B dan ditolak.
- Uji boundary deadline (sebelum, tepat, sesudah), concurrent submit/check-in, akun nonaktif, draft/hidden, kosong, file invalid, reset token expired, kegagalan Go/Redis, ekspor dan restore.
- CI: install dari lockfile, lint, typecheck, test, build image, migration test DB kosong. Pisahkan DB test dari DB pengguna; jangan menjalankan destructive migration pada production.
- Done berarti fitur nyata terhubung API/DB, semua AC lulus, tidak ada placeholder/dummy produksi, error/loading/empty state tersedia, role/accessibility/responsiveness diuji, docs dan OpenAPI diperbarui, serta hasil test aktual dilaporkan. Jangan mengklaim test lulus bila belum dijalankan.

## 14. Keputusan terbuka dan asumsi
Wajib dari pemilik: scope satu mata pelajaran, dua role, daftar fitur, Laravel + Go + React TS + PostgreSQL + Docker, identitas ungu/putih beserta palet, inspirasi ETHOL. Usulan yang masih dapat disesuaikan: monorepo dan library tambahan, bahasa Indonesia, timezone default, formula metrik, struktur DB/API, aturan arsip, import policy, pengingat, batas file, arsitektur Go internal, SMTP, versi dependency, target performa/RPO/RTO, retensi data, domain dan hosting. Nama mata pelajaran, nama guru, logo resmi, jumlah siswa, alamat email pengirim dan kapasitas server belum ditentukan; gunakan konfigurasi atau seed dev yang jelas, jangan mengarang data production. Presensi tanpa GPS/QR/biometrik sebagai default. Preview Word/PPT memerlukan viewer tambahan bila diwajibkan. Tidak ada audit repository, pengujian aplikasi atau verifikasi ETHOL langsung pada penyusunan dokumen ini; PRD adalah spesifikasi, bukan bukti implementasi.

## 15. Instruksi penggunaan untuk Codex
Baca `docs/PRD.md` dan `AGENTS.md` sebelum bekerja. Pada repository kosong mulai dari M0. Pada repository yang sudah ada, identifikasi gap dan pertahankan kode yang valid. Buat `docs/implementation-plan.md` berisi task kecil, dependensi, status dan acceptance criteria. Dokumentasikan keputusan arsitektur; jangan menambah service/library tanpa kebutuhan. Jangan membuat UI statis yang berpura-pura terintegrasi, jangan menggunakan mock production, dan jangan menghapus data atau menjalankan deployment tanpa instruksi eksplisit. Gunakan mock hanya pada test/dev dengan label yang jelas. Setelah setiap milestone, laporkan file berubah, command dijalankan, hasil aktual, keterbatasan dan langkah berikutnya. Jika kebutuhan tidak jelas, gunakan default usulan PRD untuk keputusan reversibel dan dokumentasikan; eskalasikan perubahan scope, keamanan, data loss, dan keputusan yang sulit dibalik.
