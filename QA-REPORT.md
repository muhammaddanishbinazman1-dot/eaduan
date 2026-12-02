# Ringkasan Sistem E-Aduan dan Pengurusan Aset ICT majlis daerah marang

**Tarikh semakan** 29 November 2026  
**Keputusan** Semua fungsi sistem berfungsi dan Lulus bagi skop ujian sebelum production.

## Versi sistem

| Komponen | Versi |
| --- | --- |
| Backend | PHP 8.3.37, Laravel 13.44.1 |
| Server dan pangkalan data | Apache 2.4.58 (XAMPP), MariaDB 10.11.20 |
| Build frontend | Node.js 26.13.0, npm 11.20.0, Vite 8.3.7 |
| Antara muka | Bootstrap 5.3.8, SweetAlert2 11.26.25 |
| Masa nyata | Laravel Reverb 1.13.0, Laravel Echo 2.6.3, Pusher JS 8.6.0 |
| Ujian dan PDF | PHPUnit 12.5.40, Dompdf 3.1.6 |

## Keputusan ujian semasa development

| Skop | Hasil |
| --- | --- |
| Regresi aplikasi | **366 ujian PHP lulus** dengan 2,788 asersi. **41 ujian JavaScript lulus** dan build Vite berjaya. |
| Keserasian MariaDB | **4 senario dan 83 asersi lulus pada setiap versi**, 10.4.32 dan 10.11.20, menggunakan struktur jadual dan data rekaan yang sama. Liputan merangkumi log masuk, peranan staf, aduan, aset, penyelenggaraan, pelupusan, lesen, notis dan PDF. |
| Integriti pangkalan data | **26 jadual InnoDB dan 23 foreign key** disemak. Tiada migrasi tertunggak atau rekod anak tanpa induk dikesan. |
| Desktop dan mobile | Sembilan halaman lulus semakan Chrome pada 320, 390 dan 1440 px tanpa limpahan mendatar, imej rosak atau ralat JavaScript yang dikesan. |
| Reverb pada LAN | Sambungan WebSocket lulus. Telah disah kiraan aduan dan notis dikemas kini secara langsung, serta kemas kini senarai aduan dan aset berfungsi seperti biasa. |

Kod aplikasi dan skema sedia ada sesuai dikekalkan pada MariaDB 10.11.20. Semua ujian yang menyimpan data menggunakan pangkalan data berasingan dengan rekod rekaan.
