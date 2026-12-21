# NuzulEdu

NuzulEdu adalah LMS berbahasa Indonesia untuk satu mata pelajaran dengan peran guru/admin dan siswa. M1 menyediakan autentikasi, profil pribadi, pengelolaan siswa dan kelas, serta dashboard sesuai peran.

- [PRD](docs/PRD.md)
- [Rencana dan status implementasi](docs/implementation-plan.md)
- [Arsitektur](docs/architecture.md)
- [OpenAPI](docs/openapi.yaml)

## Dashboard dan pengaturan M5–M6

Setelah masuk, gunakan pencarian dengan minimal dua karakter. Hasil mengikuti hak akses akun. Kartu dashboard membuka daftar terkait. Diagram cincin menunjukkan bagian pengumpulan yang telah diperiksa. Bilah kelas membandingkan jumlah siswa di tiga kelas yang ditampilkan.

Ikon bulan dan matahari menyimpan tema per akun. Di **Profil** pengguna dapat mengurangi gerakan. Guru dapat mengganti nama situs, logo, mata pelajaran dan informasi guru. Logo kustom bersifat publik. Opsi **Ingat email** pada layar masuk hanya menyimpan email di browser setelah login berhasil. Hindari opsi ini pada perangkat bersama.

Guru dapat membuka **Siswa → Impor siswa**, mengunduh template CSV, mengisi kolom `name,email,student_number,class`, lalu memeriksa pratinjau. Gunakan nama kelas yang sudah ada. Nomor dan kelas boleh kosong. Gunakan CSV UTF-8 atau XLSX sederhana tanpa rumus pada lembar pertama, maksimal 500 siswa dan 2 MiB. Perbaiki baris yang tidak valid sebelum konfirmasi. Akun baru menerima tautan untuk mengatur password.

Di **Laporan**, pilih tipe rekap, filter dan format CSV atau XLSX. Antrean memproses permintaan. Unduh hasil dari riwayat akun pembuat selama 24 jam. Gunakan **Coba lagi** jika pekerjaan gagal. Tanggal menggunakan WIB. Progres merupakan ringkasan saat laporan diproses. Bobot nilai per tugas adalah 1 secara default.

Durasi penyimpanan dapat diubah dengan `REPORT_RETENTION_HOURS` di `.env` sebelum membuat ulang container API, queue dan scheduler. Nilai minimum satu jam. Perubahan hanya berlaku untuk ekspor baru.

## Pembelajaran M2

Setelah migrasi, masuk sebagai guru dan buka **Materi**. Klik **Tambah Materi**, isi judul (misalnya Bab 1 - Pengenalan Algoritma), isi materi dan pilih status **Terbit**. Isi urutan untuk menyusun materi. Siswa dapat langsung membuka dan membaca materi tanpa status wajib atau selesai. Waktu terbit kosong berarti sekarang. Jadwal menggunakan WIB. Siswa harus memenuhi target kelas pada materi dan semua induknya. Tanpa pilihan kelas, konten berlaku global dalam cakupan induknya.

Di **Tugas**, isi instruksi, tenggat, aturan kirim ulang dan ekstensi berkas. Siswa dapat mengirim teks, tautan HTTP(S) atau berkas. Buka judul tugas untuk memeriksa versi pekerjaan dan peserta yang belum mengumpulkan. Penilaian dan permintaan revisi mengikuti M3.

Setiap konten dan versi pekerjaan mendukung satu lampiran hingga 25 MB. PDF, PNG, JPEG, MP4 dan WebM mendukung pratinjau sesuai browser. DOCX dan PPTX diunduh. Pemeriksaan struktur Office menggunakan unzip dalam image Laravel. Pemindai malware belum dikonfigurasi. Isi ditampilkan sebagai teks dengan **tebal** dan _miring_ terbatas, tanpa menjalankan HTML. YouTube dibuka melalui tautan.

## Pembelajaran M2

Setelah migrasi, masuk sebagai guru dan buka **Materi**. Klik **Tambah Materi**, isi judul (misalnya Bab 1 - Pengenalan Algoritma), isi materi dan pilih status **Terbit**. Isi urutan untuk menyusun materi. Siswa dapat langsung membuka dan membaca materi tanpa status wajib atau selesai. Waktu terbit kosong berarti sekarang. Jadwal menggunakan WIB. Siswa harus memenuhi target kelas pada materi dan semua induknya. Tanpa pilihan kelas, konten berlaku global dalam cakupan induknya.

Di **Tugas**, isi instruksi, tenggat, aturan kirim ulang dan ekstensi berkas. Siswa dapat mengirim teks, tautan HTTP(S) atau berkas. Buka judul tugas untuk memeriksa versi pekerjaan dan peserta yang belum mengumpulkan. Penilaian dan permintaan revisi mengikuti M3.

Setiap konten dan versi pekerjaan mendukung satu lampiran hingga 25 MB. PDF, PNG, JPEG, MP4 dan WebM mendukung pratinjau sesuai browser. DOCX dan PPTX diunduh. Pemeriksaan struktur Office menggunakan unzip dalam image Laravel. Pemindai malware belum dikonfigurasi. Isi ditampilkan sebagai teks dengan **tebal** dan _miring_ terbatas, tanpa menjalankan HTML. YouTube dibuka melalui tautan.

## Penilaian M3

Guru membuka **Tugas**, memilih judul dan membaca pekerjaan terbaru tiap siswa. Isi skor atau centang **Minta revisi** dan tulis umpan balik. Tenggat revisi menggunakan WIB. Jika kosong, siswa dapat mengirim satu revisi tanpa batas waktu. Simpan draf dan periksa isinya sebelum menekan **Terbitkan draf tersimpan**. Perubahan yang belum disimpan tidak ikut terbit.

Siswa membuka **Nilai** untuk melihat skor terbit, grafik, umpan balik dan histori. Pilih **Lihat pekerjaan** untuk mengirim revisi. Nilai terbit sebelumnya tetap ada selama revisi diperiksa. Guru dapat menyaring riwayat menurut tugas. Pengaturan bobot dan ekspor mengikuti M6.

## Integrasi M5

Dashboard menampilkan data sesuai akun. Buka **Monitoring** sebagai guru atau **Progres** sebagai siswa untuk melihat rincian. Kalender memakai WIB dan mendukung periode bulanan, mingguan serta harian. Di **Notifikasi**, pilih kategori yang ingin diterima dan tandai satu atau semua sebagai dibaca.

Pengingat dalam aplikasi memakai DEADLINE_REMINDER_MINUTES (1440) dan SCHEDULE_REMINDER_MINUTES (30). Bila statistik belum tersedia, periksa kesehatan worker dan gunakan **Coba lagi**. Perubahan kode Go membutuhkan build ulang layanan worker.

## Operasional akademik M4

Guru membuat jadwal dalam WIB, menentukan target kelas, lalu memilih status Terbit. Pembatalan mengeluarkan jadwal dari daftar siswa dan membatalkan sesi terkait yang belum final. Pengingat tampil saat daftar dimuat dalam 30 menit sebelum jadwal dimulai.

Di **Presensi**, buat sesi dengan waktu mulai dan selesai. Jadwal terkait dan batas tepat waktu bersifat opsional. Gunakan **Buka sekarang** untuk memulai lebih awal. Siswa membuka **Presensi saya** untuk hadir atau mengajukan izin dan sakit. Guru membuka **Lihat peserta** untuk memeriksa permohonan, mengoreksi hasil dengan alasan dan melihat rekap. **Tutup sesi** menetapkan alfa bagi peserta tanpa hasil. Gunakan **Muat ulang** untuk melihat perubahan dari pengguna lain.

Di **Pengumuman**, atur status, waktu terbit, prioritas dan opsi sematkan. Lampiran dan bukti permohonan berupa satu PDF, JPEG atau PNG hingga 5 MB. Bukti hanya dapat diunduh guru atau siswa pemiliknya.

## Mulai development

Siapkan Docker Engine dengan kontainer Linux dan Docker Compose v2 atau lebih baru. Jalankan perintah dari root repositori. PHP CLI dibutuhkan untuk membuat konfigurasi lokal. Alternatifnya, jalankan skrip itu dengan image Docker PHP yang sama seperti API.

```sh
php infrastructure/scripts/init-env.php
docker compose -f compose.yaml -f compose.dev.yaml up --build --wait --wait-timeout 180
docker compose -f compose.yaml -f compose.dev.yaml exec -T api php artisan migrate --force
docker compose -f compose.yaml -f compose.dev.yaml exec -T nginx nginx -s reload
docker compose -f compose.yaml -f compose.dev.yaml ps
```

Jika PHP CLI belum terpasang, jalankan perintah berikut dari PowerShell atau shell POSIX untuk menggantikan langkah pertama.

```sh
docker run --rm --volume "${PWD}:/project" --workdir /project php:8.4.27-fpm-bookworm php infrastructure/scripts/init-env.php
```

Buat akun guru/admin pertama dari terminal interaktif. Perintah meminta nama dan password melalui prompt tanpa menampilkan password. Gunakan minimal 12 karakter dan maksimal 72 byte, lalu ketik ulang password yang sama.

```sh
docker compose -f compose.yaml -f compose.dev.yaml exec api php artisan identity:create-admin guru@contoh.test
```

Buka [NuzulEdu lokal](http://localhost:8080), [status layanan](http://localhost:8080/status), atau [endpoint kesiapan](http://localhost:8080/api/v1/health). Nginx menerbitkan port aplikasi ke loopback. Ubah `APP_PORT` di `.env` jika port 8080 sudah dipakai. Vite memuat ulang perubahan di `apps/web/src` dan `index.html`. Bangun ulang image saat kode Laravel, Go, atau dependensi frontend berubah.

Dev Compose mengirim email pengaturan dan reset password ke [Mailpit lokal](http://localhost:8025). Aplikasi memakai SMTP internal port 1025. Antarmuka Mailpit hanya terikat ke loopback dan dapat diubah melalui `MAILPIT_PORT`. Untuk SMTP yang dikonfigurasi pada lingkungan lain, set `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, kredensial dan alamat pengirim melalui environment layanan. Pengiriman reset diproses worker antrean Laravel.

Skrip menghasilkan kredensial acak untuk PostgreSQL, Redis, Laravel, dan Go. Simpan `.env` secara lokal. Skrip mempertahankan file yang sudah ada. PostgreSQL membaca konfigurasi bootstrap saat volume pertama dibuat. Mengubah kata sandi setelah itu memerlukan rotasi role PostgreSQL yang sesuai, kemudian memperbarui konfigurasi layanan.

Perintah berikut menghentikan stack dan mempertahankan data serta file.

```sh
docker compose -f compose.yaml -f compose.dev.yaml stop
```

## Verifikasi lokal

Pengujian integrasi memakai proyek dan volume Compose tersendiri. `.env.test` memakai port aplikasi 18080 dan port Mailpit 18025. Jalankan inisialisasi hanya pada penggunaan pertama untuk proyek uji tersebut. Tambahkan `MAILPIT_PORT=18025` pada `.env.test` yang dibuat sebelum M1.

```sh
php infrastructure/scripts/init-env.php test
docker compose --env-file .env.test -p nuzuledu-m0-test -f compose.yaml -f compose.dev.yaml config --quiet
docker compose --env-file .env.test -p nuzuledu-m0-test -f compose.yaml -f compose.dev.yaml up --build --wait --wait-timeout 180
docker compose --env-file .env.test -p nuzuledu-m0-test -f compose.yaml -f compose.dev.yaml exec -T api php artisan migrate --force
docker compose --env-file .env.test -p nuzuledu-m0-test -f compose.yaml -f compose.dev.yaml exec -T api php tests/Smoke/queue.php
docker compose --env-file .env.test -p nuzuledu-m0-test -f compose.yaml -f compose.dev.yaml exec -T scheduler php artisan schedule:list
docker compose --env-file .env.test -p nuzuledu-m0-test -f compose.yaml -f compose.dev.yaml exec -T api composer lint
docker compose --env-file .env.test -p nuzuledu-m0-test -f compose.yaml -f compose.dev.yaml exec -T api composer test
```

Jalankan verifikasi frontend dari `apps/web` dengan Node 24.13.1.

```sh
npm ci
npm run lint
npm run typecheck
npm test
npm run build
npm run lint:api
npx playwright install chromium
npm run test:e2e
```

Gunakan `npx playwright install --with-deps chromium` jika distribusi Linux belum memiliki library browser. Tes Laravel menggunakan SQLite di memori, sedangkan migrasi dan smoke test membaca PostgreSQL serta Redis di Compose. Tes E2E memakai akun sementara di proyek `nuzuledu-m0-test` dan membaca email uji dari Mailpit. Atur `NUZULEDU_TEST_URL` dan `NUZULEDU_MAIL_URL` bila port uji diubah.

Jalankan verifikasi worker dari `services/worker` dengan Go 1.27.5.

```sh
gofmt -l cmd
go vet ./...
go test ./...
go build ./...
```

Gunakan `docker compose ps` dan `docker compose logs api worker queue mailpit` dengan argumen proyek yang sama untuk memeriksa layanan yang belum siap. Respons kegagalan menampilkan ID permintaan. Compose development menggunakan HTTP loopback. Operasi deployment dan pemulihan produksi dijadwalkan pada M7.
