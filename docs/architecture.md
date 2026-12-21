# Arsitektur NuzulEdu

## Integrasi M5–M6

Laravel menentukan cakupan siswa, kelas dan publikasi untuk dashboard, kalender, notifikasi dan pencarian. Worker Go menghitung statistik dari sampel numerik. Jika worker tidak tersedia, UI menampilkan pemberitahuan kegagalan metrik. Nilai nol tetap dibedakan dari metrik yang belum tersedia.

Data identitas situs dapat dibaca publik melalui Laravel. Hanya admin dapat menulis versi baru. React menggunakan logo SVG lokal saat logo khusus belum tersedia. Tema dan preferensi gerakan berada di akun pengguna.

Untuk impor, Laravel memeriksa unggahan lalu meneruskan isi berkas ke endpoint internal Go untuk dibaca. Laravel memvalidasi ulang baris saat konfirmasi dan menulis per akun dalam transaksi. Kegagalan satu baris tidak membatalkan akun yang sudah dibuat. Email dan nomor siswa mencegah pembuatan ulang.

Untuk ekspor, Laravel mencatat kunci permintaan per akun, memeriksa ulang pemilik di antrean dan menyusun data sesuai filter. Go menerima baris laporan yang dapat berisi data pribadi melalui jaringan internal dan menghasilkan CSV atau XLSX tanpa akses langsung ke tabel domain. Laravel menyimpan hasil pada volume privat exports. Unduhan memeriksa pemilik, status dan kedaluwarsa. Scheduler membersihkan file setelah 24 jam. Job gagal dapat diulang oleh pemilik.

## Topologi M0

```mermaid
flowchart LR
    Browser -->|HTTP same-origin| Nginx
    Nginx -->|Vite dan HMR| React
    Nginx -->|FastCGI| Laravel
    Laravel -->|SQL| PostgreSQL
    Laravel -->|cache dan sesi| Redis
    Laravel -->|HTTP internal, bearer dan request ID| Go
    Queue --> Redis
    Queue --> PostgreSQL
    Scheduler --> Redis
    Scheduler --> PostgreSQL
```

Nginx menerbitkan satu port aplikasi melalui loopback. Jaringan `edge` menghubungkan Nginx dengan Vite. Jaringan `backend` bersifat internal dan menghubungkan Nginx dengan PHP-FPM serta proses backend. Browser memakai URL relatif `/api/v1`. Proxy menolak URL internal Go dan akses langsung ke berkas PHP. Compose development menjalankan PHP-FPM, queue dan scheduler dengan image Laravel yang sama.

| Komponen | Tanggung jawab M0 |
| --- | --- |
| React dan TypeScript | Menampilkan kesiapan aktual dengan status memuat, siap, gagal, dan tindakan periksa ulang. Inter dan Plus Jakarta Sans disajikan dari aplikasi. |
| Laravel | REST JSON, health/readiness, satu-satunya pemilik migrasi dan penulis domain. Akun PostgreSQL aplikasi terbatas pada DB NuzulEdu. Akun bootstrap tetap di kontainer PostgreSQL. |
| Go | Menyediakan liveness lokal dan probe internal terautentikasi. Worker belum memerlukan akses DB, Redis atau volume. |
| PostgreSQL dan Redis | Persistensi dasar, cache, sesi dan antrean di jaringan internal. Named volume menyimpan data saat kontainer berhenti. |
| Queue dan scheduler Laravel | Queue mengonsumsi job Redis. Scheduler berjalan sebagai proses tersendiri. Tugas terjadwal domain dimulai pada milestone pemilik fiturnya. |
| File | Volume terpisah untuk file privat dan ekspor, dikelola Laravel. Kedua disk berada di luar web root. |

## Pemeriksaan kesiapan

- `GET /up` memeriksa bootstrap Laravel. `GET /api/v1/health` menjalankan query PostgreSQL, ping Redis, dan memanggil `GET /internal/health` di Go.
- Go menolak token kosong atau salah dengan `401`. Untuk token valid, respons internal `204` menggemakan ID permintaan yang diterbitkan Laravel. Probe kontainer Go memakai `/livez`; path ini tetap di jaringan internal.
- Laravel hanya menerima `204` dengan ID yang cocok. Kegagalan menghasilkan `503` generik dengan ID permintaan dan tanpa cache. Log Laravel menyimpan nama dependensi serta tipe kegagalan, dengan konteks yang dibatasi agar token dan isi respons upstream tidak terekam.
- HTTP client internal memakai batas waktu koneksi 1 detik dan total 2 detik. Probe bersifat baca-saja dan tidak melakukan retry otomatis. UI memberi aksi periksa lagi dan membatasi waktu tunggu. Detail respons publik ada di [OpenAPI](openapi.yaml).

## Identitas dan akses M1

- Sanctum menerbitkan cookie CSRF di `/sanctum/csrf-cookie`. Laravel memakai guard sesi `web` dan middleware CSRF untuk semua rute identitas. Rute API terproteksi mengembalikan JSON `401` untuk permintaan tanpa sesi yang sah, termasuk permintaan yang tidak mengirim header JSON. Sesi disimpan di Redis. Cookie sesi memakai HttpOnly dan SameSite Lax. Konfigurasi development memakai loopback, sedangkan cookie secure dan TLS mengikuti deployment produksi. [Dokumentasi Sanctum](https://laravel.com/php/docs/13.x/sanctum)
- Laravel menyimpan `session_version` di akun dan di sesi. Setiap permintaan autentikasi memeriksa status akun dan versi. Nonaktivasi, perubahan email, pengarsipan, dan perubahan password menaikkan versi. Perubahan password dari profil merotasi sesi saat ini. Gate admin melindungi pengelolaan siswa dan kelas. Pemilik akun membaca data pribadinya lewat `/me`.
- Broker Laravel menyimpan hash token reset selama 30 menit. Transaksi dengan penguncian baris akun menserialisasi penerbitan dan konsumsi token. Email dikirim melalui antrean terenkripsi dan menaruh token di fragmen URL. Mailpit menyediakan email uji lokal. [Dokumentasi broker password](https://laravel.com/php/docs/13.x/passwords)
- Data M1 mencakup atribut identitas di `users`, tabel `classes`, pivot `class_students`, dan `account_events`. Migrasi bersifat aditif. Indeks unik menjaga email tanpa membedakan huruf besar dan kecil serta nomor siswa bila diisi. Kelas beranggota menolak pengarsipan. Arsip mempertahankan relasi dan histori akun. Riwayat akun hanya berisi jenis tindakan, waktu, dan aktor.
- Foto profil JPEG, PNG, atau WebP disimpan pada disk privat dengan nama acak. Laravel menyajikannya melalui rute milik sesi. Permintaan mutasi menolak atribut profil di luar daftar yang diizinkan.
- React Router memisahkan UI admin dan siswa, dengan sidebar desktop, ikon compact di tablet, dan drawer di mobile. Dashboard memakai profil serta kelas dari `/me`. Data waktu disimpan dalam UTC dan ditampilkan menggunakan Asia/Jakarta.

## Evolusi setelah M1

- M2–M4 menempatkan aturan bisnis, kebijakan akses, transaksi, dan migrasi di Laravel. Rancang detail skema serta kontrak modul sebelum menambah endpoint.
- M5–M6 memberikan akses baca Go hanya pada data yang diperlukan untuk agregat dan ekspor. Laravel mengotorisasi permintaan, mengelola status job, dan menangani fallback saat analitik tidak tersedia. Area ekspor menjadi satu-satunya volume yang dapat dibagikan ke Go jika diperlukan.
- M7 mencakup Compose produksi, TLS/CSP, migrasi sebagai job tunggal, backup DB dan file terpisah, pemulihan, rollback, dan verifikasi rilis. Rincian pengarsipan, retensi dan SMTP mengikuti keputusan yang relevan sebelum rilis.

## Modul pembelajaran M2

learning_items menyatukan publikasi bab, materi dan tugas melalui kind. FK chapter_id dan material_id menunjuk induk. Akses siswa merupakan irisan publikasi dan target learning_targets seluruh induk. Arsip mempertahankan FK. material_progress unik per materi dan siswa, mencatat waktu buka terakhir untuk melanjutkan bacaan pribadi. Kolom penyelesaian lama dipertahankan sebagai histori tanpa digunakan untuk metrik. submissions unik per tugas, siswa dan versi serta per kunci retry. Penguncian baris tugas menyerialkan kiriman. learning_files menghubungkan berkas privat dengan konten atau versi. Waktu UTC, input UI WIB.

## Integrasi M5

AcademicScope menyatukan kebijakan baca Laravel untuk materi, tugas dan kegiatan. Dashboard, monitoring, kalender dan notifikasi menghitung ulang cakupan menggunakan akun dari sesi. Filter student_id hanya diterapkan untuk guru. Kalender membaca interval tanggal WIB maksimal 42 hari dan tidak menggandakan sumber agenda.

Progress menyiapkan jumlah tugas, kiriman pertama, ketepatan, sesi final dan skor terbit terbaru untuk setiap siswa. Laravel meneruskan angka tanpa nama atau ID ke POST /internal/metrics di jaringan privat. Go memeriksa bearer token, meneruskan ID permintaan dan menghitung persentase serta rata-rata. Jika tidak ada penyebut, metrik bernilai null. Laravel membatasi waktu koneksi dan respons. Kegagalan Go mengosongkan metrik turunan tanpa menutup akses konten. Monitoring menggunakan sepuluh siswa per halaman.

Notifikasi dalam aplikasi dibentuk dari sumber yang masih dapat diakses. Kunci stabil menggabungkan kategori, jenis, ID dan versi peristiwa. notice_reads memiliki kunci gabungan akun dan peristiwa. Pembacaan ulang tidak membuat notifikasi baru. Preferensi muted_notices hanya berlaku untuk akun sendiri. Riwayat pembatalan berasal dari academic_notifications. Pengingat dihitung ketika aplikasi mengambil daftar. Tidak ada pengiriman email akademik. Daftar tidak menyimpan salinan isi privat setelah akses dicabut.

## Operasional akademik M4

Laravel menyimpan jadwal, pengumuman dan sesi di academic_entries. academic_targets menghubungkan entri ke kelas. Perubahan jadwal dan pengumuman memerlukan nomor versi terakhir. academic_events mencatat pelaku, waktu dan rincian perubahan. Pengarsipan mempertahankan riwayat.

Scheduler memeriksa sesi setiap menit. API juga menyelaraskan sesi sebelum operasi presensi. Saat membuka sesi, transaksi mengunci baris sesi dan mencatat peserta aktif dari irisan target sesi dan jadwal di attendance_records. Pasangan sesi dan siswa unik. Perubahan kelas berikutnya tidak menulis ulang peserta. Check-in harus sebelum waktu tutup. Tepat pada batas keterlambatan masih tepat waktu. Permohonan yang menunggu keputusan saat penutupan diberi hasil alfa sementara dan tetap dapat disetujui kemudian.

Persentase memakai jumlah hadir dan terlambat dibagi seluruh sesi final peserta. Bukti dan lampiran tersimpan pada disk privat dengan nama acak. Validasi memeriksa ekstensi, MIME, ukuran dan isi dasar. Pemindaian malware belum dikonfigurasi.

academic_notifications mencatat peristiwa unik per jadwal, versi dan jenis. Perubahan menonaktifkan pengingat lama. Kalender dan pusat notifikasi lintas modul mengikuti M5, ekspor mengikuti M6.

## Penilaian M3

Setiap penyimpanan membuat baris grades baru dengan submission_id, skor, batas skor saat penilaian, umpan balik, aturan revisi, aktor dan waktu. Urutan id per kiriman membentuk audit nilai lama dan baru. Publikasi hanya mengisi publisher_id dan published_at sekali. Transaksi yang sama membuat grade_notifications dengan grade_id unik dan penerima pemilik pekerjaan. Pusat notifikasi lintas modul mengikuti M5.

Laravel mengunci tugas sebagaimana pengiriman M2. Hanya versi pekerjaan terakhir dan draf terakhir yang dapat diterbitkan. Jika batas skor berubah, guru harus menyimpan ulang draf tersebut. Pengiriman revisi memakai keputusan terbit terakhir dari versi sebelumnya. FK unik submissions.revision_grade_id menautkan revisi pada keputusan asal. Tenggat revisi inklusif menggantikan pembatasan kirim ulang untuk satu versi, sementara keterlambatan terhadap tenggat tugas tetap dicatat.

GET /grades memakai cakupan tugas M2. Untuk siswa, filter pemilik dan waktu publikasi diterapkan di SQL sebelum pagination. Tampilan menghitung satu skor terbit terbaru yang tidak null per pasangan siswa dan tugas. Skor dibagi batas skor historis lalu dikalikan 100. Nilai nol ikut dihitung, sementara umpan balik tanpa skor tidak menggantikan skor terbit terdahulu. Halaman memuat seluruh halaman hasil dalam cakupan pengguna untuk menghitung ringkasan. Agregasi dashboard lintas modul mengikuti M5.

