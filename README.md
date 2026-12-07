# Sistem e-Aduan dan Pengurusan Aset ICT MDM

Sistem Majlis Daerah Marang untuk menerima aduan kerosakan ICT, mengurus aset dan penyelenggaraan, menghantar notis staf serta menjana laporan KEW.PA-10.

## Persediaan pembangunan tempatan

Persekitaran projek yang direkodkan menggunakan **PHP 8.3.37**, **Laravel 13.44.1**, **MariaDB 10.11.20** dan **Vite 8.3.7**. Versi persekitaran dan hasil ujian ada dalam [QA-REPORT.md](QA-REPORT.md).

1. Sediakan PHP dengan `pdo_mysql` dan `pdo_sqlite`, Composer, MariaDB serta Node.js yang serasi dengan Vite. Pasang kebergantungan dengan `composer install` dan `npm ci`.
2. Untuk pemasangan baharu, salin `.env.example` ke `.env` dan jalankan `php artisan key:generate`. Untuk pemasangan sedia ada, kekalkan `.env` dan `APP_KEY`.
3. Tetapkan `DB_CONNECTION=mariadb` dan butiran sambungan MariaDB tempatan (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` dan `DB_PASSWORD`) dalam `.env`. Jika konfigurasi pernah dicache, jalankan `php artisan config:clear` selepas mengubah `.env`.
4. Untuk pangkalan data pembangunan baharu, cipta pangkalan data yang benar-benar kosong dan sahkan `DB_DATABASE` menunjuk kepadanya. Pastikan klien `mariadb` tersedia dalam `PATH`, kemudian jalankan `php artisan migrate --database=mariadb --no-interaction`. Laravel memuatkan [skema MariaDB](database/schema/mariadb-schema.sql) dan menjalankan migrasi yang belum direkodkan dalam skema. Semak hasilnya dengan `php artisan migrate:status --database=mariadb --no-interaction`. Skema ini tidak menyediakan data aplikasi atau akaun staf.

   Pada XAMPP Windows, klien biasanya berada dalam `C:\xampp\mysql\bin`. Untuk menambahnya ke `PATH` bagi terminal PowerShell semasa, jalankan `$env:PATH = "C:\xampp\mysql\bin;$env:PATH"` sebelum arahan migration. Jangan import fail skema secara manual ke pangkalan data sedia ada kerana fail itu mengandungi arahan `DROP TABLE`.

   Untuk pangkalan data sedia ada, sahkan sambungan dan semak status migration dahulu; jangan bina semula pangkalan data yang mengandungi data penting. Sambungan `mysql` juga dikekalkan: pemasangan baharu yang memilih `DB_CONNECTION=mysql` menggunakan klien `mysql`, [skema MySQL](database/schema/mysql-schema.sql) dan pilihan `--database=mysql` pada arahan migration.
5. Jalankan `php artisan serve`, `npm run dev` dan `php artisan reverb:start` dalam terminal berasingan. Jika menggunakan Apache XAMPP untuk melayan Laravel, gunakan Apache bagi menggantikan `php artisan serve`. Jika PowerShell menyekat skrip npm, gunakan `npm.cmd`.

## Aliran kod

Permintaan masuk melalui [routes/web.php](routes/web.php). Middleware menyemak sesi staf dan akses portal. Controller mengendalikan permintaan, mengesahkan input dan membaca atau menyimpan data, kebanyakannya melalui **Laravel Query Builder**. Blade menyediakan HTML dan JavaScript mengendalikan interaksi seperti penapis, dialog serta maklum balas SweetAlert2. Modul aset juga menggunakan [kelas pertanyaan](app/Queries/) untuk bacaan dan [AssetOperations.php](app/Services/AssetOperations.php) untuk operasi kemas kini aset.

## Modul dan fungsi

| Modul | Fungsi utama | Rujukan kod |
| --- | --- | --- |
| Halaman utama | Akses ke borang aduan dan log masuk staf. | [Blade halaman utama](resources/views/mainpage.blade.php) |
| Pengesahan staf | Log masuk, log keluar, sesi dan kebenaran peranan Pentadbir Utama, Pentadbir serta Staf. | [AuthController](app/Http/Controllers/AuthController.php), [middleware sesi](app/Http/Middleware/EnsureStaffSession.php), [kebenaran peranan](app/Providers/AppServiceProvider.php) |
| Dashboard | Ringkasan aduan, penyelenggaraan dan aset, termasuk senarai aduan terkini. | [DashboardController](app/Http/Controllers/DashboardController.php) |
| Aduan | Hantar aduan melalui borang awam. Staf boleh menyemak dan menapis senarai aduan dalam portal. | [ComplaintController](app/Http/Controllers/ComplaintController.php), [Blade aduan](resources/views/complaint/) |
| Aset ICT | Urus aset utama, rangkaian, pelayan dan lesen perisian. Rekod penyelenggaraan mengikut kod aduan, termasuk status dan kos. Modul ini turut mengurus pelupusan dan pembaharuan lesen. | [AssetController](app/Http/Controllers/AssetController.php), [Blade aset](resources/views/asset/) |
| Staf | Urus maklumat staf mengikut kebenaran peranan dan hantar notis kepada penerima. | [StaffController](app/Http/Controllers/StaffController.php), [Blade staf](resources/views/staff/) |
| Notis | Baca notis serta lihat atau muat turun lampiran gambar dan PDF. Lampiran disimpan dalam `storage/app/private/notice-attachments/`. | [NoticeController](app/Http/Controllers/NoticeController.php), [Blade notis](resources/views/notice/) |
| Notifikasi | Paparkan kiraan belum dibaca, muatkan senarai dan tandakan notifikasi sebagai dibaca. | [NotificationController](app/Http/Controllers/NotificationController.php), [portal-notifications.js](resources/js/portal-notifications.js) |
| Laporan dan analisis | Jana, buka, cetak dan muat turun KEW.PA-10 dalam PDF menggunakan Dompdf. Panel analisis memaparkan statistik aduan dan aset menggunakan Chart.js. | [GeneratedReportController](app/Http/Controllers/GeneratedReportController.php), [ReportController](app/Http/Controllers/ReportController.php), [Blade laporan](resources/views/report/) |

## CSS, JavaScript dan Vite

- **CSS biasa** ialah gaya utama untuk desktop dan mudah alih. [Entri CSS](resources/css/entries/) menyusun import mengikut halaman, [gaya halaman](resources/css/pages/) menyimpan gaya khusus dan [gaya bersama](resources/css/shared/) mengandungi komponen seperti navigasi mudah alih. [app.css](resources/css/app.css) menetapkan asas tema portal.
- **Bootstrap CSS** digunakan pada [log masuk](resources/css/entries/login.css) dan [borang aduan](resources/css/entries/complaint-form.css). Kedua-dua entri memuatkan Bootstrap sebelum gaya projek. Interaksi borang dikendalikan oleh JavaScript projek dan SweetAlert2.
- **Tailwind CSS** tersedia pada peringkat pakej dan konfigurasi plugin Vite sahaja.
- **JavaScript** menggunakan [app.js](resources/js/app.js) untuk portal dan [public-feedback.js](resources/js/public-feedback.js) untuk maklum balas borang awam. [Vite](vite.config.js) memuatkan aset melalui `@vite` dalam Blade dan menghasilkan binaan produksi dalam `public/build/`.

## Fungsi masa nyata dan peringatan lesen

Reverb menghantar isyarat kemas kini notifikasi, notis, aduan dan aset melalui [saluran peribadi staf](routes/channels.php). [Laravel Echo](resources/js/echo.js) menerima isyarat daripada Reverb dan [skrip portal](resources/js/portal-notifications.js) memuatkan data terkini. Panel dan kiraan notifikasi serta notis disemak setiap 15 saat ketika tab aktif, termasuk apabila sambungan Reverb terganggu. Untuk ujian melalui LAN, pastikan hos dan port `VITE_REVERB_*` boleh dicapai oleh telefon. Mulakan semula Vite selepas menukar nilai tersebut.

Peringatan tamat lesen berjalan melalui Laravel Scheduler pada 08:00 setiap hari. Gunakan `php artisan schedule:work` jika mahu menguji jadual secara tempatan. [Jadual Laravel](bootstrap/app.php) · [Arahan peringatan lesen](app/Console/Commands/NotifyExpiringLicenses.php)

## Ujian dan binaan

```powershell
php artisan test --compact
node --test tests/asset-interactions.test.js tests/system-alerts.test.js
npm run build
```

PHPUnit menggunakan SQLite dalam memori seperti ditetapkan dalam [phpunit.xml](phpunit.xml). Jalankan semakan manual MariaDB, Reverb, PDF serta paparan desktop dan mudah alih dalam persekitaran dengan data ujian berasingan.

Sebelum deploy, semak `APP_DEBUG=false`, document root `public/`, aset dalam `public/build/` dan ketiadaan `public/hot` dalam pakej deployment. Sahkan proses Reverb, penjadual dan sandaran MariaDB serta storan lampiran.
