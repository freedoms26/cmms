# Delivery Gate: versi machine learning dan tab Model (2026-12-09)

Reading this as: halaman data dan model untuk admin maintenance yang menilai prediksi sebelum dipercaya, mengikuti DESIGN.md, dial ENERGY 2 / RHYTHM 2 / MOTION 1.

Cakupan: pilihan versi (Statistical dan Machine learning) di tab Prediction, `problem-predictor-ml.blade.php`, tab Model dengan sub-tampilan Overview, Training data, Testing data, partial metrik, unduhan CSV.

## Bukti jalan
Server lokal dengan SQLite berisi salinan data asli (nama orang diganti). Python mengambil dataset lewat API, melatih, dan mengirim hasilnya ke server itu (run tersimpan, 16 detik). Chromium headless pada 360, 820, 1440 px. Salinan dihapus setelah dicek.
- Statistical ke Machine learning dan kembali: URL berpindah, `aria-current` benar.
- Daftar mesin ML: 20 kartu, infinite scroll sampai 40, filter tipe 20 kartu, nomor mesin tak dikenal: empty state.
- Tab Model: Overview, Training data (50 baris per halaman, infinite scroll, filter "hanya yang tercatat" 264 baris), Testing data (25 PM per halaman).
- Unduh CSV: BOM, 2178 baris, kolom sesuai.
- Overflow halaman 0 px, tombol dan kolom isian minimal 44 px di semua halaman dan lebar. Tab kunci: fokus dengan outline terlihat. Console error: tidak ada.
- Uji ini menemukan dua bug yang lolos dari test kecil: validasi yang melewati batas waktu 30 detik pada hasil sungguhan, dan kolom hasil yang dibuang validasi. Keduanya diperbaiki dan dikunci dengan test.

Tidak diklik: tombol Reset di samping Filter (URL sama dengan Reset filters), tombol coba lagi milik komponen infinite-scroll bersama. Tema gelap tidak diperiksa (belum diaktifkan di `DESIGN.md`). Workflow GitHub Actions belum dijalankan di GitHub.

## Block 1: Hard Gate
- R-02 PASS: pencarian em dash pada file baru tidak menemukan apa pun.
- R-03 PASS: pengukuran lebar di atas. Tabel lebar discroll di dalam wadahnya.
- R-17, R-18, R-36, R-38 PASS: semua angka berasal dari hasil yang dikirim Python. Halaman menyebut model belum terbukti ketika syaratnya belum lolos, dan tidak memakai kata "akurat" tanpa angka uji.
- R-23 PASS: tidak ada aset baru.
- R-24, R-26 PASS: tiap tautan dan tombol punya tujuan.
- R-25 PASS dengan catatan: badge dan teks memakai token yang sudah ada (AA menurut `DESIGN.md`); kontras tidak diukur ulang.
- R-27 PASS: empty state (belum ada pelatihan, pelatihan terakhir gagal beserta alasannya, filter tanpa hasil), loading dan error ditangani komponen infinite-scroll bersama.
- R-28 PASS: tidak ada FAQ.
- R-32 PASS: kontrol native, outline fokus terlihat.
- R-33, R-34 PASS: ditulis di source; tidak ada sakelar tema baru.
- R-35 PASS dengan pengecualian tertulis di atas.
- R-37 PASS: arah dari `DESIGN.md`.
- R-39 PASS: kolom isian berlabel terlihat, tabel punya `caption` dan `scope`, progres punya `role` dan label, kontrol native, tanpa gerak baru.
- R-40 PASS: tanpa media atau script baru; performa halaman tidak diukur.

## Block 2: Purpose-Gate
- R-01, R-04, R-06, R-07, R-08, R-10, R-12, R-13, R-19, R-22 PASS: tidak ada gradasi, ikon, pola, panah, blur, glow, bayangan tambahan, animasi, atau ilustrasi. Batang progres kesiapan data memakai warna solid.
- R-09 PASS: badge "Passed", "Not passed", "Recorded", "Chosen" menandai status nyata, selalu bersama teks.
- R-14 PASS: kartu mesin sengaja sama bentuk karena sama jenis catatan.

## Block 3: Liveliness
PASS. Dial dari `DESIGN.md`. Titik fokus tab Prediction: daftar mesin, dengan status dan ringkasan akurasi di atasnya agar tidak tertutup pemuatan baris. Satu aksen: amber hanya untuk status "belum terbukti" dan temuan oil. Motif: huruf signage untuk persen, seperti halaman lain.

## Block 4: Craftsmanship dan Quality Locks
C-1 sampai C-5, R-05, R-11, R-15, R-16, R-20, R-21, R-29, R-30, R-31: PASS. Sub-tampilan Training dan Testing dipisah supaya tiap halaman hanya punya satu daftar panjang di bawah. Tombol menyebut aksinya.
