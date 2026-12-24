<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Ongkir, pembayaran, dan reservasi

- Ongkir checkout dihitung ulang melalui endpoint `calculate/domestic-cost` RajaOngkir Komerce API v1 menggunakan tujuan hasil pencarian provider, berat keranjang, kurir, dan layanan yang dipilih. Tanpa tarif dari API, checkout tidak memakai tarif simulasi.
- Atur `RAJAONGKIR_API_KEY` dengan API key dari dashboard RajaOngkir/Komerce yang baru dan `RAJAONGKIR_ORIGIN_CITY_ID` dengan ID kecamatan/kelurahan asal dari API Komerce. Jangan gunakan ID kota dari daftar lokal/legacy RajaOngkir.
- Base URL default RajaOngkir adalah `https://rajaongkir.komerce.id/api/v1`. Jika sebelumnya `RAJAONGKIR_BASE_URL` disetel ke `https://api.rajaongkir.com/starter`, hapus nilainya atau ganti dengan base URL tersebut. Setelah mengubah `.env`, jalankan `php artisan config:clear`.
- Pembayaran otomatis memakai Midtrans Snap. Atur `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, dan `MIDTRANS_IS_PRODUCTION`, lalu daftarkan URL notifikasi Midtrans ke `https://<domain-aplikasi>/midtrans/notification`.
- Snap menampilkan kanal pembayaran yang telah diaktifkan pada akun merchant Midtrans. Aktivasi bank/e-wallet, konfigurasi notifikasi, dan kredensial produksi harus diselesaikan pada dashboard penyedia sebelum pembayaran live.
- Form reservasi tersedia untuk tamu tanpa login di `/reservasi`. Tamu tetap mengisi nama, nomor WhatsApp, dan bukti DP; riwayat reservasi tetap hanya terlihat oleh pemilik akun yang login.
- Notifikasi email dikirim untuk OTP registrasi/reset password, pembuatan reservasi dan perubahan status/pembayaran, pembatalan reservasi pelanggan ke outlet, pembuatan pesanan Beans/Merchandise kepada pelanggan dan seluruh akun Manager, serta pembaruan status/resi kepada pelanggan. Isi `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, `MAIL_FROM_ADDRESS`, dan `MAIL_FROM_NAME` pada `.env` sesuai penyedia SMTP; jangan commit kredensial. Gunakan port 587 dan TLS atau 465 dan SSL sesuai petunjuk provider, lalu jalankan `php artisan config:clear`. Kegagalan kirim dicatat di log dan ditampilkan sebagai peringatan tanpa menghapus reservasi/pesanan yang sudah tersimpan.
- Email alur HR memakai alamat pada akun terkait: pengajuan jadwal, maintenance, briefing, izin, dan pengecualian presensi masuk ke SPV aktif yang ditugaskan ke outlet; hasil approval dikirim kembali ke Leader atau akun staf pengaju. Pengajuan SP dari SPV dikirim ke Manager/Admin, lalu keputusan dikirim kembali ke SPV. Pastikan penugasan outlet SPV dan email akun Leader/staf sudah benar. Kegagalan atau belum adanya penerima menampilkan peringatan pada halaman operasional.

## Pelacakan resi

- Untuk timeline tracking otomatis, atur `TRACKING_17TRACK_API_KEY` dari dashboard API 17TRACK. Jangan masukkan key ke kode atau browser.
- Daftarkan webhook `https://<domain-aplikasi>/api/webhooks/17track` pada dashboard 17TRACK agar pembaruan status masuk otomatis. Webhook membutuhkan HTTPS yang dapat diakses dari internet; pada server lokal, pembeli bisa menekan **Perbarui status pelacakan** untuk mengambil snapshot.
- Data timeline berasal dari event kurir yang diteruskan 17TRACK. Peta hanya muncul bila event menyertakan koordinat; pin menandai event/scan, bukan posisi GPS kendaraan yang bergerak.
- Kuota 17TRACK berlaku untuk nomor resi yang didaftarkan. Periksa kuota dan ketentuan akun sebelum penggunaan produksi.

## Pemenuhan pesanan beans dan merchandise melalui WhatsApp

- Checkout menyediakan pickup di Zocco Coffee Sulfat, kurir untuk luar kota, dan ojol untuk dalam kota. Satu metode pemenuhan berlaku untuk seluruh isi keranjang, termasuk keranjang campuran.
- Setelah checkout produk, pelanggan otomatis diarahkan ke WhatsApp dengan detail pesanan yang sudah terisi. Jika memakai Midtrans, proses pembayaran dibuka terlebih dahulu; setelah ditutup atau selesai, pelanggan diarahkan ke WhatsApp. Pelanggan tetap perlu menekan tombol Kirim agar admin menerima pesan.
- Atur `WHATSAPP_ADMIN_PHONE` pada `.env` dengan nomor Indonesia admin, misalnya format `08...` atau `62...`. Fitur tautan ini tidak memerlukan access token, template Cloud API, atau worker antrean.
- Pesanan ojol tercatat tanpa ongkir dan pembayaran awal; admin mengonfirmasi ongkir serta total melalui WhatsApp sebelum pelanggan membayar.

## HR dan operasional

- Jalankan `php artisan migrate --seed` untuk membuat tabel staf, divisi, jadwal, pengajuan, presensi, SP, dan payroll. Seeder dapat dijalankan ulang tanpa membuat ulang akun dengan email yang sama.
- Manager dan SPV dapat mengelola beans dan merchandise dari panel operasional. Manager juga dapat memeriksa pesanan dan foto bukti transfer, mengonfirmasi pembayaran manual/WhatsApp setelah pemeriksaan, menolak pesanan dengan alasan yang tersimpan dan terlihat oleh pelanggan, lalu mengatur status pemenuhan; pembayaran Midtrans tetap dikonfirmasi oleh webhook. Katalog beans serta data nama/kategori/harga merchandise dipakai bersama; akses stok merchandise SPV dibatasi pada outlet yang ditugaskan, sedangkan Manager dapat mengelola semua outlet.
- Akun Leader, Supervisor, dan Manager diarahkan ke dashboard operasional dengan menu berdasarkan role. Admin dapat menautkan akun login ber-role `user` ke data karyawan dari menu staf agar karyawan dapat mengajukan izin.
- Jadwal shift yang dibuat atau diubah Leader tersimpan sebagai draft dan belum berlaku sampai diajukan serta disetujui SPV untuk outlet terkait. Jadwal tetap dikelola per bulan dan Leader mengajukannya per minggu (Senin–Minggu); pengajuan minggu berikutnya memperbarui data bulanan yang sama, bukan membuat pengajuan kedua. Jadwal yang menunggu keputusan tidak diajukan ulang. SPV dapat melihat detail shift di menu Approval, lalu menyetujui atau menolak pengajuan. Perubahan jadwal yang sudah aktif menggantikan jadwal lama sambil menunggu approval; jadwal yang dibuat Admin langsung aktif.
- Penolakan pengajuan jadwal, maintenance, briefing, izin, atau pengecualian presensi wajib disertai alasan. Alasan tersimpan dan dapat dilihat kembali pada riwayat approval atau status pengajuan.
- Import presensi menerima TXT mentah mesin fingerprint, CSV, XLS, dan XLSX. TXT `GLogData_*.txt` dibaca sebagai binary dan didekode dengan XOR `0xD7` bila diperlukan; format tab-separated mesin mendukung header `Mchn` maupun `TMNo`. Workbook sheet `Log` mendukung laporan bulanan biasa dan matriks cutoff dengan tanggal 26 bulan sebelumnya sampai tanggal 25 bulan pilihan.
- Konfirmasi manual bahwa juru kunci terlambat pada tanggal tertentu mengecualikan keterlambatan staf shift 1 pada outlet/tanggal tersebut. Catatan pengecualian tampil di riwayat presensi, dan perubahan jam juru kunci menghitung ulang presensi serta draft payroll.
- Preview matriks menampilkan dua baris per karyawan untuk periode tanggal 26 bulan sebelumnya sampai tanggal 25 periode pilihan. Tap dengan rentang minimal 30 menit menjadi jam masuk/pulang; tap yang kurang lengkap ditandai `TIDAK FINGER`, tanggal tanpa log ditandai `OFF`, dan keterlambatan terhadap awal shift terjadwal diberi highlight.
- Preview dan impor menggunakan profil karyawan yang terdaftar pada outlet pilihan serta membuat profil sementara berstatus `pending_assignment` untuk nama berlog yang belum memiliki profil. Profil baru ditempatkan di outlet pilihan dengan gaji nol dan ID fingerprint disimpan hanya jika belum dipakai profil lain. Profil yang sudah terdaftar di outlet lain tidak dipindahkan atau dicocokkan; baris tanpa nama dan pemetaan ambigu dilewati.
- Outlet impor mengikuti filter outlet yang sedang dipilih, atau outlet dari impor terakhir yang masih berada dalam cakupan akses, agar file presensi tidak terikat ke outlet yang keliru.
- Seeder `AttendanceReportEmployeeSeeder` memuat 18 nama dari laporan `09MON.XLS` sebagai profil sementara dengan nomor laporan di `employee_number`, status `pending_assignment`, outlet/divisi kosong, dan gaji Rp0. Profil ini bisa dicocokkan untuk import presensi, tetapi tidak ikut payroll sampai Admin melengkapi penempatan, status kerja, dan gaji melalui menu Tim. Jalankan `php artisan migrate --seed` untuk migrasi dan seeding.
- SP yang diajukan Supervisor menunggu persetujuan Manager sebelum diterbitkan dan memengaruhi payroll. Supervisor dapat mengubah atau menghapus pengajuan pending; perubahan atau pencabutan SP terbit juga harus disetujui Manager. Payroll yang sudah disetujui/dibayar dilindungi, dan pencabutan SP3 memulihkan status kerja/login yang tersimpan saat SP3 diterbitkan.
- Payroll dibuat sebagai draft dari log presensi, komponen manual diverifikasi sebelum approval, dan status pembayaran hanya dapat diubah setelah approval. Tombol cetak menggunakan layout slip dua kolom.
- Pastikan storage publik tersedia (`php artisan storage:link`) agar bukti pengajuan dan foto briefing dapat ditampilkan. Akun demo hanya dibuat pada environment `local` dan `testing`.
