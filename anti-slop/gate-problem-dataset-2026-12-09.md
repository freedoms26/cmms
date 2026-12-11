# Delivery Gate: tab Dataset di AI Machine Problem Predictor (2026-12-09)

Reading this as: halaman data untuk admin maintenance yang memeriksa dataset sebelum model dibuat, mengikuti DESIGN.md, dial ENERGY 2 / RHYTHM 2 / MOTION 1.

Cakupan: `problem-predictor-dataset.blade.php`, navigasi tab `_predictor-tabs.blade.php`, tab di halaman Prediction, route dan controller dataset, unduhan CSV.

## Bukti jalan
Server lokal dengan SQLite berisi salinan data asli (nama orang diganti), Chromium headless, lebar 360, 820, 1440 dan 390 px. Salinan dihapus setelah dicek.
- Tab Prediction ke Dataset dan kembali: berpindah URL, `aria-current` benar.
- Tabel: 50 baris per halaman, infinite scroll sampai 124 baris. Kolom nomor mesin dan header menempel saat digulir (kiri 1 px, header 45 px).
- Filter tipe mesin: 43 baris. Nomor mesin tak dikenal: empty state. Reset filters: kembali 50 baris.
- Sembunyikan kelompok Measurements dan Checklist: kolom turun dari 66 ke 45, kelompok Result tetap ada, pilihan bertahan setelah filter berikutnya.
- Unduh CSV: BOM, 125 baris, 67 kolom, kolom pertama `machine_number`, terakhir `problem_count`.
- Overflow halaman 0 px di semua lebar. Tombol, kolom isian, dan tautan tab minimal 44 px. Tab kunci: fokus pada tombol dengan outline terlihat. Console error: tidak ada.
- Angka tabel dicocokkan dengan SQL terpisah pada data asli: 124 PM, 57 baris dengan data oil, 65 vibration, 0 air leaked, 4 work order, 124 checklist, jumlah replace YES 1468, jumlah baris problem 340. Semua sama.

Diperiksa lewat kode saja, tidak diklik: tombol Reset di samping Filter (URL sama dengan Reset filters), tombol coba lagi milik komponen infinite-scroll bersama. Tema gelap tidak diperiksa (belum diaktifkan di `DESIGN.md`).

## Block 1: Hard Gate
- R-02 PASS: pencarian em dash pada file baru tidak menemukan apa pun.
- R-03 PASS: pengukuran lebar di atas. Tabel lebar discroll di dalam wadahnya.
- R-17, R-18, R-36, R-38 PASS: semua angka berasal dari data atau query; tidak ada testimoni atau klaim. Sel tanpa data dibiarkan kosong, bukan diisi.
- R-23 PASS: tidak ada aset baru.
- R-24, R-26 PASS: tiap tautan dan tombol punya tujuan; semua diklik kecuali dua yang tertulis di atas.
- R-25 PASS dengan catatan: badge dan teks memakai token yang sudah ada (AA menurut `DESIGN.md`); kontras tidak diukur ulang.
- R-27 PASS: empty state (belum ada PM selesai, filter tanpa hasil, sebab dan aksi disebut), loading dan error ditangani komponen infinite-scroll bersama.
- R-28 PASS: tidak ada FAQ.
- R-32 PASS: kontrol native, outline fokus terlihat.
- R-33, R-34 PASS: ditulis di source; tidak ada sakelar tema baru.
- R-35 PASS dengan pengecualian tertulis di atas.
- R-37 PASS: arah dari `DESIGN.md`.
- R-39 PASS: kolom isian berlabel terlihat, tabel punya `scope` kolom dan kelompok, kontrol native, tanpa gerak baru. Cangkang halaman dari layout yang ada.
- R-40 PASS: tanpa media atau script baru; performa tidak diukur.

## Block 2: Purpose-Gate
- R-01, R-04, R-06, R-07, R-08, R-10, R-12, R-13, R-19, R-22 PASS: tidak ada gradasi, ikon, pola, panah, blur, glow, bayangan tambahan, animasi, atau ilustrasi.
- R-09 PASS: badge penanda waktu (saat PM ini, sebelum PM ini, hasil) mempunyai fungsi nyata: menandai kolom yang tidak boleh jadi prediktor PM yang sama. Teksnya selalu menyertai warna.
- R-14 PASS: sepuluh kelompok sengaja berbentuk sama karena sama-sama ukuran kelengkapan.

## Block 3: Liveliness
PASS. Dial dari `DESIGN.md`. Titik fokus: tabel; ringkasan dan filter berada di atasnya dan kelompok kolom dilipat. Satu aksen: batang progres solid biru untuk kelengkapan, tanpa gradasi (gradasi merek hanya untuk logo dan batang progres tunggal). Motif: huruf signage untuk persen, sama seperti halaman lain.

## Block 4: Craftsmanship dan Quality Locks
C-1 sampai C-5, R-05, R-11, R-15, R-16, R-20, R-21, R-29, R-30, R-31: PASS. Susunan mengikuti isi data (ringkasan, filter, tabel). Tombol menyebut aksinya ("Download CSV", "Filter"). Tidak ada kata "AI Powered" atau sejenisnya selain nama modul yang sudah ada.
