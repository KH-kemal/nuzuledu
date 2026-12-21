# Rencana implementasi NuzulEdu

Baseline produk adalah [PRD](PRD.md). M0 hingga alur utama M6 telah diverifikasi. M7 belum dimulai.

| Milestone | Status | Lingkup dan dependensi | Gate |
| --- | --- | --- | --- |
| M0 Foundation | Lulus 14 Desember 2026 | Kontrak kesehatan, scaffold tiga aplikasi, jaringan Compose, PostgreSQL, Redis, pekerja antrean, scheduler, token UI, dokumentasi dan CI | Semua layanan sehat melalui Compose, lint/build/test lulus, database pengujian terisolasi, repo tanpa kredensial |
| M1 Identity & shell | Lulus 15 Desember 2026 | FR-01/02 inti dan profil FR-14. Sanctum, akun admin/siswa, kelas, shell responsif | Login, logout, reset, akun nonaktif, role, isolasi profil dan navigasi diuji |
| M2 Learning | Alur utama lulus 20 Desember 2026 | FR-04/05. Bab, materi, publikasi, file privat, progres, tugas dan versi pengumpulan | Alur publish–baca–submit lulus E2E, deadline, retry, kelas dan kepemilikan diuji |
| M3 Assessment | Alur utama lulus 20 Desember 2026 | FR-06 inti. Skor, feedback, histori, revisi dan publikasi | Skor dibatasi, draft privat, audit tercatat, revisi terkait versi |
| M4 Academic operations | Alur utama lulus 20 Desember 2026 | FR-07/08/10. Jadwal, presensi dan pengumuman | Check-in konkuren, alfa, persetujuan, koreksi, jadwal batal dan publikasi teruji |
| M5 Integration & analytics | Alur utama lulus 20 Desember 2026 | FR-03/09/11/12. Kalender berbasis sumber, dashboard dan agregat Go, notifikasi idempoten | Angka cocok dengan fixture, event tanpa duplikasi, fallback Go dan isolasi data teruji |
| M6 Reporting & settings | Alur utama lulus 20 Desember 2026 | FR-02/06 lanjutan dan FR-13/14. Impor, bobot nilai, ekspor async, branding, tema | Ekspor sesuai filter, akses unduh aman, impor idempoten, tema tersimpan |
| M7 Release | Menunggu M0–M6 | E2E dua role, WCAG 2.2 AA, keamanan, performa, Compose produksi, backup/restore | Seluruh AC yang disetujui lulus dan tanpa bug penghalang rilis |

## Rencana M5 dan M6

Penyederhanaan alur materi atas permintaan pengguna (22 Desember 2026): guru membuat materi langsung dengan judul bebas; daftar materi ditampilkan berurutan tanpa pengelompokan bab. Pilihan bab pada tugas, monitoring dan laporan dihilangkan dari UI. Relasi bab lama tetap tersimpan dan aturan akses induk tetap berlaku agar publikasi dan target kelas lama tidak berubah. Endpoint lama tetap kompatibel.

Verifikasi pembaruan: PHPUnit 29 tes/381 asersi, Pint 74 file, ESLint, TypeScript, Vite, validasi OpenAPI, Vitest 6 tes dan satu E2E alur guru/siswa lulus. Pemeriksaan E2E awal mencari indikator progres bab yang telah dihilangkan, lalu diperbarui untuk memeriksa status selesai pada materi. Aplikasi development telah dibangun ulang dan health API berstatus ready.

Pembaruan materi berikutnya (22 Desember 2026): materi menjadi bahan baca tanpa status wajib/tambahan atau penyelesaian. Dashboard menghitung materi tersedia. Monitoring dan laporan progres menggunakan pengumpulan tugas, nilai dan presensi. Laporan materi mencatat konten yang tersedia untuk siswa, termasuk tanggal publikasi. Riwayat penyelesaian lama tetap tersimpan dan tidak digunakan; pembukaan terakhir digunakan untuk tombol lanjutkan bacaan pribadi.

Verifikasi: PHPUnit 29 tes/391 asersi, Pint 74 file, Go vet dan Go test, ESLint, TypeScript, build Vite, validasi OpenAPI, Vitest 6 tes, serta satu E2E guru/siswa lulus. E2E memeriksa bahwa materi bisa dibaca tanpa tombol selesai, tugas tetap dikumpulkan, dan metrik penyelesaian materi tidak muncul. Laravel dan Go development telah dibangun ulang; health API ready.

1. M5 memakai cakupan akses M2–M4, agregasi Go tanpa data identitas, dashboard dan monitoring.
2. Tambahkan kalender dari sumber dan notifikasi dengan tanda baca per akun. Uji kegagalan Go, isolasi, metrik dan browser sebelum M6.
3. M6 menambahkan preferensi, branding, bobot nilai, impor dengan pratinjau dan laporan CSV/XLSX melalui antrean.
   Terapkan referensi visual pengguna pada login, sidebar dan dashboard. Gunakan logo buku-infiniti, pencarian sesuai akses, tema tersimpan dan angka nyata. Periksa di desktop dan ponsel.
4. Verifikasi filter, keamanan unduhan, pengulangan impor dan ekspor, lalu dokumentasikan status.

## Verifikasi M5

Migrasi overview diterapkan di Compose uji dan development. PHPUnit lulus 24 tes dan 333 asersi termasuk fallback Go, isolasi dan pengulangan status baca. Pint lulus 67 file. Go vet dan go test lulus. Build TypeScript/Vite, ESLint, OpenAPI dan enam tes Vitest lulus. Ketujuh tes Chromium lulus pada PostgreSQL uji. Fixture siswa menghasilkan rata-rata 85, progres 100% dan kehadiran 100%. Kalender, status baca serta pencarian monitoring diverifikasi. Satu permintaan Notifikasi development sempat gagal sebelum migrasi notice_reads diterapkan.

## Verifikasi M6 dan desain

Pembaruan navigasi berdasarkan video pengguna menempatkan notifikasi pada panel kanan yang dibuka melalui lonceng. Menu Pengumuman, Kalender dan Notifikasi dihapus dari sidebar, beserta pintasan kalender dan kartu pengumuman dashboard. Rute lama dipertahankan untuk tautan yang tersimpan dan data historis. Filter kategori pada panel berlaku untuk halaman notifikasi yang dimuat.

Logo buku dan pita infiniti digambar ulang sebagai SVG. Halaman masuk dan dashboard mengikuti tiga referensi pengguna. Grafik memakai data API. Kolom tenggat menampilkan daftar tanggal nyata. Opsi ingat email bersifat lokal dan tidak mengubah sesi.

- Laravel lulus 28 tes dengan 372 asersi, termasuk hak akses pengaturan, pembatasan unduhan ke pemilik, kedaluwarsa, pengulangan pekerjaan, bobot dan duplikat impor. Pint memeriksa 74 file. Go vet dan tes Go mencakup pekerja spreadsheet.
- ESLint, TypeScript, Vite dan validasi OpenAPI lulus. Vitest lulus enam tes dengan satu worker setelah satu tes kesehatan melewati batas waktu saat beberapa proses berjalan bersamaan.
- Playwright lulus tujuh tes regresi dan satu tes M6 menggunakan PostgreSQL terpisah. Tes M6 memeriksa tema setelah reload, impor CSV, penolakan duplikat, pencarian dan unduh CSV terfilter serta header ZIP XLSX. Setelah perapian tampilan, empat tes status dan tes M6 lulus lagi. Lebar dashboard diuji pada 360, 768, 1024 dan 1440 piksel.
- Saat pengujian awal, pencarian filter sempat menerima 504. Halaman laporan kini memuat bab melalui API materi hanya ketika relevan. Uji beban, audit aksesibilitas lengkap dan pengujian berbagai aplikasi spreadsheet belum dilakukan.

## Urutan kerja M0

1. Tetapkan kontrak OpenAPI kesehatan dan batas jaringan.
2. Pin runtime, buat scaffold Laravel/React/Go dan kunci dependensi.
3. Hubungkan Nginx → React/Laravel dan Laravel → PostgreSQL/Redis/Go. Tambahkan queue, scheduler, volume dev dan environment setup.
4. Sajikan halaman kesehatan berbahasa Indonesia dengan token PRD, status aktual, timeout dan aksi coba ulang.
5. Jalankan lint, build, tes tiap layanan, serta smoke test Compose dari browser/proxy dengan database uji terisolasi.
6. Dokumentasikan hasil aktual dan tahan M1 bila gate M0 belum terpenuhi.

## Verifikasi M0

| Area | Pemeriksaan yang dijalankan | Hasil |
| --- | --- | --- |
| Docker dan Nginx | `compose config --quiet`, `up --build --wait`, `ps`, `nginx -t` | Delapan layanan sehat di stack uji dan development. Endpoint development mengembalikan `200 ready` melalui port loopback 8080. |
| Laravel | `composer validate --strict`, `composer lint`, PHPUnit | 7 tes dan 44 assertion lulus. Tes memastikan konfigurasi SQLite di memori serta driver cache, queue, sesi, dan email uji terisolasi dari variabel Compose. |
| Go | `gofmt -l cmd`, `go vet ./...`, `go test -v ./...`, build image | Lulus dengan Go 1.27.5 di Linux. Lima skenario meliputi liveness, token sah, token kosong, token salah, dan path tidak tersedia. |
| React dan kontrak API | `npm run lint`, `npm run typecheck`, `npm test`, `npm run build`, `npm run lint:api` | Seluruh perintah lulus. Vitest menjalankan 3 tes. OpenAPI 3.1 valid. |
| Integrasi PostgreSQL dan Redis | `artisan migrate --force`, `php tests/Smoke/queue.php`, `artisan schedule:list`, pemeriksaan volume | Tiga migrasi dasar lulus pada database uji kosong. Pekerja Laravel memproses job nyata melalui Redis. Scheduler aktif dan kedua volume file dapat ditulis oleh Laravel. |
| Browser dengan stack uji | `npm run test:e2e` | 5 tes Chromium lulus. Pemeriksaan mencakup kontrak HTTP, akses keyboard dan viewport 360, 768, 1024, serta 1440 px. |
| Pemulihan layanan | Hentikan dan jalankan ulang Go di proyek uji | Laravel mengembalikan `503` generik dengan ID permintaan saat Go berhenti. Setelah dipulihkan, browser berhasil mendapatkan status siap melalui tombol **Periksa lagi**. |
| Kredensial | Pemindaian pola kredensial pada file sumber dan inspeksi template environment | Pemindaian bersih. Skrip inisialisasi membuat kredensial lokal acak di file yang dikecualikan dari Git. |

Docker Desktop sempat belum menyediakan daemon Linux saat pemeriksaan awal. Setelah daemon aktif, build dan pengujian lokal selesai. Proyek uji memakai volume terpisah dan dihentikan setelah verifikasi dengan data tetap tersimpan. Stack development berjalan di [localhost:8080](http://localhost:8080).

Workflow GitHub Actions sudah disiapkan. Hasil di atas berasal dari eksekusi lokal. Penerapan Compose produksi dan uji pemulihan data tercakup di M7.

## Urutan kerja M1

1. Tetapkan kontrak API identitas dan skema tambahan yang mempertahankan migrasi M0.
2. Selesaikan alur login, logout dan dashboard untuk kedua role melalui sesi Laravel/Sanctum, CSRF, dan shell responsif. Uji akses lintas role sebelum mengembangkan manajemen akun.
3. Hubungkan alur aktivasi, perubahan password, pemulihan via SMTP, dan avatar privat. Uji pencabutan sesi, token kedaluwarsa atau sudah dipakai, pembatasan permintaan, dan akses foto.
4. Tambahkan manajemen siswa/kelas, pencarian, filter, pagination dan histori akun. Uji batas role, keunikan identitas, arsip, dan pengelompokan opsional.
5. Ulangi pemeriksaan M0, jalankan pengujian M1 pada database terisolasi, dan catat hasil. Dashboard akademik dan impor tetap mengikuti milestone pada tabel.

Admin pertama dibuat melalui perintah Artisan interaktif. Siswa menerima tautan pengaturan password via email. Sesi Redis membawa versi otorisasi akun agar nonaktivasi, pengarsipan, dan penggantian password membatalkan sesi lama. Email profil dikelola admin dan perubahan alamat mencabut reset token serta sesi lama. ID numerik bawaan M0 dipertahankan. Riwayat M1 mencatat tindakan akun, dengan modul akademik mengisi riwayat belajar pada milestone terkait.

## Verifikasi M1

| Area | Pemeriksaan yang dijalankan | Hasil |
| --- | --- | --- |
| Laravel | `composer validate --strict`, `composer lint`, `php vendor/bin/phpunit --fail-on-warning` | 13 tes dan 142 assertion lulus di Compose. Mencakup pembatasan role, avatar privat, reset sekali pakai, perubahan password, isolasi kelas dan akun, serta respons `401` setelah logout. |
| React dan OpenAPI | `npm run lint`, `npm run typecheck`, `npm test`, `npm run build`, `npm run lint:api` | Seluruh perintah lulus, termasuk 3 tes Vitest dan validasi OpenAPI 3.1. |
| Integrasi browser | `npm run test:e2e` serial terhadap proyek uji terpisah | 7 tes Chromium lulus dalam 59,6 detik. Admin membuat kelas dan siswa. Email dari worker Laravel diterima Mailpit, siswa mengatur password, mengubah profil, mengunggah avatar, dan kehilangan akses saat dinonaktifkan. CSRF, cookie HttpOnly, akses lintas role, logout, serta navigasi pada 360–1440 px teruji. |
| Docker dan PostgreSQL | `compose config --quiet`, `up --wait`, `artisan migrate --force`, `nginx -t` | Dua migrasi tambahan diterapkan di PostgreSQL uji dan development. Sembilan layanan development sehat, termasuk Mailpit. Nginx melayani status `200`, cookie CSRF `204`, dan profil anonim `401` pada port 8080. |
| Regresi Go | `go vet ./...` dan `go test -v ./...` | Lima skenario rute Go lulus pada image Go 1.27.5. |

Percobaan browser paralel pertama mengalami timeout dan penolakan akun fixture. Putaran serial memverifikasi alur SMTP dan menemukan respons pascalogout `500` pada permintaan tanpa header JSON. Pengaturan redirect Laravel diperbaiki dan tes regresi mengunci respons `401`. Semua hasil di atas berasal dari eksekusi lokal.

Stack development tersedia di [NuzulEdu](http://localhost:8080/login). Kotak email uji tersedia di [Mailpit](http://localhost:8025). Admin pertama diinisialisasi melalui prosedur pada [README](../README.md).

Pemeliharaan 20 Desember 2026 memperjelas pesan validasi pada perintah pembuatan admin interaktif. Dua tes regresi dengan 10 assertion lulus di Compose menggunakan SQLite sementara. Image Laravel development telah dibangun ulang.

## M2 Learning · 20 Desember 2026

1. Kontrak OpenAPI, migrasi dan batas akses publikasi, induk serta kelas.
2. Pengelolaan bab dan materi, urutan, lampiran privat dan progres wajib.
3. Tugas, peserta, batas file, tenggat inklusif dan versi dengan kunci retry.
4. Pengujian Laravel dan browser dengan akun uji terpisah, lalu verifikasi development.

Migrasi learning diterapkan pada PostgreSQL uji dan development. Konfigurasi Nginx development lulus nginx -t dan dimuat ulang. PHPUnit SQLite sementara lulus 17 tes dan 189 asersi, termasuk 37 asersi M2. Driver pdo_sqlite diaktifkan per proses PHP Windows. Pint dan validasi OpenAPI lulus. Build TypeScript/Vite berhasil dan Vitest lulus 3 tes. ESLint tidak melaporkan temuan.

Playwright serial lulus 7 dari 7 pada Chromium dengan PostgreSQL dan Mailpit uji. Tes identitas mencakup guru menerbitkan bab, materi dan tugas untuk satu kelas, siswa membaca pada lebar 360 piksel, menandai selesai dan mengirim jawaban, kemudian guru membaca kiriman. Pemeriksaan halaman status mencakup 360, 768, 1024 dan 1440 piksel. Chromium memakai PLAYWRIGHT_BROWSERS_PATH dari .cache/playwright. Pencarian kontrol status diperbaiki setelah timeout awal. PHPUnit di image Laravel mengonfirmasi 17 tes dan 189 asersi, Pint 55 file lulus, sembilan layanan development sehat.

Pengujian tambahan Playwright pada skenario guru dan siswa lulus. Dua POST serentak dengan request_key yang sama menghasilkan dua respons HTTP 204 dan hanya satu versi tersimpan di riwayat PostgreSQL uji.

Keputusan sementara mencakup satu lampiran per konten atau versi, maksimum 25 MB, format teks terbatas dan unduhan Office. Pemindaian malware belum aktif. Seluruh format berkas belum diuji satu per satu.

## Rencana M4

1. Kontrak, migrasi, akses per kelas dan histori jadwal serta pengumuman.
2. Snapshot peserta, buka dan tutup otomatis atau manual, presensi serentak dan alfa.
3. Izin dan sakit, bukti privat, persetujuan, koreksi, rekap dan audit.
4. Halaman dua peran, regresi Laravel, pengujian PostgreSQL dan Chromium.

### Verifikasi M4 · 20 Desember 2026

- Migrasi academic sudah diterapkan di PostgreSQL uji dan development. Sembilan layanan development sehat. artisan schedule:list menampilkan attendance-sync setiap menit.
- PHPUnit dengan SQLite sementara di Docker lulus 23 tes dan 311 asersi. Cakupan M4 meliputi snapshot kelas, batas waktu, alfa, persetujuan dan penolakan, koreksi beserta audit, akses bukti, jadwal batal, pengingat, publikasi dan pin. Pint lulus 61 file setelah perbaikan format.
- OpenAPI valid setelah perbaikan YAML. ESLint tanpa temuan, build TypeScript/Vite berhasil dan Vitest lulus 6 tes termasuk rekap serta perpindahan tanggal WIB.
- Playwright Chromium serial lulus 7 tes di Compose uji. Guru menerbitkan jadwal dan pengumuman lalu membuka sesi. Siswa menerima dua respons 204 untuk check-in serentak. Setelah guru menutup sesi, rekap menunjukkan satu catatan hadir dan siswa melihat 100%.
- Pengingat muncul ketika daftar jadwal dimuat dalam 30 menit sebelum mulai. Kalender dan pusat notifikasi mengikuti M5, ekspor mengikuti M6. Pemindaian malware belum aktif.

## M3 Assessment

1. Kontrak dan migrasi versi penilaian, audit, relasi revisi dan notifikasi unik.
2. Simpan draf guru, terbitkan versi tertentu, uji akses, batas skor dan idempotensi.
3. Kaitkan revisi dengan pengumpulan, tampilkan histori dan statistik per peran.
4. Uji alur guru dan siswa di PostgreSQL terisolasi, dokumentasikan hasil.

### Verifikasi M3 · 20 Desember 2026

- Migrasi assessment berhasil di PostgreSQL uji dan development. Sembilan layanan development sehat.
- PHPUnit SQLite di Docker lulus 18 tes dengan 231 asersi. Skenario M3 mencakup 42 asersi untuk akses, validasi skor, kerahasiaan draf, publikasi berulang, audit, revisi dan tenggat. Pint lulus 57 file.
- OpenAPI valid, build Vite dengan TypeScript berhasil. Vitest lulus 4 tes pada dua file setelah nama tes disesuaikan dengan pola .test.tsx. Tes rata-rata mencakup nol, draf, koreksi, umpan balik tanpa skor dan data kosong.
- Playwright Chromium serial lulus 7 tes. Skenario dua peran mencakup revisi tanpa skor, pengiriman ulang, pemeriksaan bahwa komentar draf belum muncul, publikasi skor 85, rata-rata 85 dan histori revisi. Pengujian menggunakan akun sementara di Compose uji.
- Publikasi mencatat notifikasi unik di database. Pusat notifikasi dan agregasi dashboard tetap pada M5. Bobot dan ekspor tetap pada M6. Belum ada pengukuran performa untuk histori berskala besar.
