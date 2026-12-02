# Delivery Gate: temuan audit oli masuk Gearbox Report (2026-12-01)

Reading this as: halaman laporan dan riwayat CMMS untuk PIC dan supervisor maintenance, mengikuti DESIGN.md, dial ENERGY 2 / RHYTHM 2 / MOTION 1.

Cakupan: badge "Gearbox problem" di riwayat audit oli, deskripsi dan empty state Gearbox Report, tone badge baris audit, warna grafik finding, pilihan Innershaft 1/2.

Bukti jalan (server lokal dengan SQLite sementara, Chromium, 1440px dan 375px):
- `/reports/gearbox`: 200, baris audit tampil tanpa tombol edit/hapus, overflow 0. Tema gelap lewat toggle: badge terbaca.
- `/oil-audit-report/{mesin}`: 200, badge tampil, "Edit follow-up" membuka form dengan Innershaft 1 dan Innershaft 2, overflow 0.
- `/reports/oil-audit`: 200, grafik menampilkan Innershaft 1 dengan warnanya, overflow 0.
- Console error: tidak ada. Filter, Reset, Add Record, Delete tidak diklik (tidak diubah). Tema gelap hanya dicek di Gearbox Report.

## Block 1: Hard Gate
- R-02 PASS: tidak ada em dash di baris yang ditambahkan untuk tugas ini.
- R-03 PASS: overflow 0 di tiga halaman pada 375px dan 1440px; di HP badge turun ke bawah tombol "Edit finding".
- R-17, R-18, R-36, R-38 PASS: tidak ada angka, testimoni, atau klaim baru. Data contoh hanya ada di database sementara.
- R-23 PASS: tidak ada aset baru.
- R-24, R-26 PASS: tidak ada link atau kontrol baru.
- R-25 PASS: badge memakai `<x-ui.badge tone="info">`, pasangan warna yang sudah ada di komponen (tidak diukur ulang).
- R-27 PASS: empty state Gearbox Report diperbarui agar menyebut audit oli. Halaman dirender server, tidak ada loading state baru.
- R-28 PASS: tidak ada FAQ.
- R-32, R-39 PASS: tidak ada elemen interaktif baru; opsi baru memakai `<select>` yang sudah berlabel.
- R-33 PASS: perubahan ditulis langsung di source. Skrip pengganti teks hanya dipakai sebagai alat edit sekali jalan, tidak disimpan di repo.
- R-34 PASS: terang dan gelap dicek di Gearbox Report.
- R-35 PASS: lihat bukti jalan di atas.
- R-37 PASS: arah dari DESIGN.md.
- R-40 PASS: tidak ada media atau script baru; performa tidak diukur.

## Block 2: Purpose-Gate
- R-01, R-04, R-06, R-07, R-08, R-10, R-12, R-13, R-14, R-19, R-22 PASS: tidak ada teknik visual baru.
- R-09 PASS: badge menandai status nyata (`gearbox_problem = YES`), agar PIC tahu temuannya masuk laporan gearbox.

## Block 3: Liveliness
- PASS: dial, fokus, whitespace, aksen, dan motif mengikuti halaman yang sudah ada; tidak ada komposisi baru. Design Read ada di atas.

## Block 4: Craftsmanship
- C-1 sampai C-5 PASS: badge dan teks punya fungsi, tidak ada klaim.
- R-05, R-11, R-15, R-16, R-20, R-21, R-30, R-31 PASS: layout dan komponen tidak berubah.
- R-29 PASS: warna tambahan hanya untuk irisan grafik kategori (Innershaft 2 ungu, "Innershaft" lama merah), tiap irisan berlabel di legenda.

## Di luar cakupan (sudah ada sebelumnya, tidak diubah)
- Riwayat audit oli mencampur "Tindakan dilakukan" dan "Hapus" dengan UI berbahasa Inggris.
