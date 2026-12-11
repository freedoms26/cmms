# Machine learning Problem Predictor: pasang dan jalankan

Versi machine learning dari AI Machine Problem Predictor dilatih di luar aplikasi, oleh program Python di folder `ml/`. Hostinger shared hosting tidak menjalankan Python, jadi pelatihan berjalan di **GitHub Actions** dan bicara dengan aplikasi lewat dua alamat API.

```
GitHub Actions (Python)                      Aplikasi di Hostinger
  1. GET  /api/ml/problem-predictor/dataset  ->  data PM, oil audit, dll (tanpa nama, nomor mesin, atau teks bebas)
  2. latih 3 algoritma, uji pada PM terbaru
  3. POST /api/ml/problem-predictor/results  ->  disimpan, tampil di tab Prediction dan Model
```

Kedua alamat dijaga satu token rahasia. Selama `ML_API_TOKEN` kosong, API mati dan menolak semua panggilan.

## Yang dikirim ke GitHub
Id mesin, tipe, area, tanggal PM, problem dan finding yang dicatat, tanggal serta kondisi oil audit, tanggal temuan greasing dan predictive. **Tidak** ada nama orang, nomor mesin, nomor order, atau catatan bebas. Data ini ada di memori runner selama pelatihan dan tidak diunggah sebagai artifact. Sebaiknya repository ini **private**.

## 1. Buat token

Di komputer mana pun yang punya PHP:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Hasilnya 64 karakter acak. Simpan di password manager. Token yang sama dipakai di dua tempat (langkah 2 dan 4).

## 2. Pasang di server

1. Tambahkan ke file `.env` di server (lewat File Manager hPanel atau SSH):

   ```
   ML_API_TOKEN=tempel-token-di-sini
   ```

2. Kalau aplikasi memakai cache konfigurasi, muat ulang (lewat SSH, di folder aplikasi):

   ```bash
   php artisan config:clear
   ```

3. Deploy kode terbaru ke server, lalu buat tabel hasilnya. Perintah ini hanya menjalankan satu file migrasi:

   ```bash
   php artisan migrate --path=database/migrations/2026_12_09_000000_create_ai_ml_predictor_tables.php --force
   ```

   Migrasi ini menambah tiga tabel (`ai_ml_runs`, `ai_ml_dataset_rows`, `ai_ml_predictions`). Tidak ada tabel yang sudah ada diubah.

## 3. Uji API dari komputer Anda

Ganti `DOMAIN` dan `TOKEN`:

```bash
curl -s -H "Authorization: Bearer TOKEN" https://DOMAIN/api/ml/problem-predictor/dataset | head -c 300
```

Hasil yang benar diawali `{"schema_version":1,"generated_at":...`.

| Hasil | Artinya |
|---|---|
| `{"message":"Unauthenticated."}` | Token salah, belum ada di `.env`, atau konfigurasi belum dimuat ulang (langkah 2.2) |
| 404 | Kode terbaru belum ter-deploy |
| 500 | Lihat `storage/logs/laravel.log`. Biasanya tabel belum dibuat atau versi PHP berbeda |

## 4. Pasang di GitHub

1. Buka repository di GitHub, **Settings**, **Secrets and variables**, **Actions**, **New repository secret**.
2. Buat dua secret:
   - `ML_API_URL`: alamat aplikasi tanpa garis miring di akhir, misalnya `https://pm.contoh.id`. Harus `https://`.
   - `ML_API_TOKEN`: token dari langkah 1.
3. Pastikan file `.github/workflows/ml-problem-predictor.yml` sudah ada di branch `main` (commit dan push).

## 5. Jalankan pertama kali

1. Buka tab **Actions** di GitHub, pilih workflow **Train Machine Problem Predictor**.
2. Tekan **Run workflow**, pilih branch `main`, lalu **Run workflow**.
3. Tunggu sekitar 2 sampai 4 menit. Langkah **Test the pipeline** menjalankan tes dulu. Kalau tes gagal, pelatihan tidak jalan.
4. Pada langkah **Train and send the result**, log menampilkan ringkasan: pembagian data, hasil tiap algoritma, hasil training dan testing, pemeriksaan tayang, dan baris `Sent to the app: run #...`.
5. Di aplikasi: Maintenance Intelligence Center, AI Machine Problem Predictor, tab **Prediction** (pilih **Machine learning**) dan tab **Model**.

Setelah itu pelatihan berjalan sendiri **tiap Senin 03.00 WIB**. Jadwal GitHub memakai UTC dan kadang tertunda beberapa menit. Repository yang tidak ada aktivitas 60 hari bisa dimatikan jadwalnya oleh GitHub; nyalakan lagi di tab Actions.

## 6. Cara membaca hasilnya

- **Tab Model, Data readiness:** tipe mesin baru diuji dan diprediksi setelah punya 10 PM selesai. Sebelumnya hanya tampil progres.
- **Release check:** empat syarat tetap (jumlah PM uji, recall, average precision, dan kemenangan pada minimal 90% pengambilan ulang sampel) terhadap hitungan frekuensi biasa per tipe mesin. Syarat ini tidak diubah agar model lolos.
- **Prediction, Machine learning:** daftar tetap tampil walau belum lolos, diberi label draf. Bandingkan dengan versi **Statistical**.
- **Training data** adalah baris yang dipelajari model. Angkanya bukan akurasi. **Testing data** adalah PM terbaru yang tidak dipakai melatih maupun memilih model, dan itulah ukuran akurasinya.

## Menjalankan di komputer sendiri

Berguna untuk mencoba tanpa menunggu jadwal. Butuh Python 3.12.

```bash
cd ml
python3 -m venv .venv
source .venv/bin/activate
pip install -r requirements-dev.txt
python -m pytest -q

# Latih dari file, tanpa mengirim apa pun
php ../artisan predictor:export-dataset /tmp/dataset.json
python -m problem_predictor --input /tmp/dataset.json --dry-run

# Latih dari API lalu kirim hasilnya
export ML_API_URL=https://DOMAIN
export ML_API_TOKEN=TOKEN
python -m problem_predictor
```

Token hanya dibaca dari environment, tidak dari argumen perintah, supaya tidak tercatat di riwayat shell.

## Masalah umum

| Gejala | Penyebab dan cara memperbaiki |
|---|---|
| Langkah terakhir gagal: `set ML_API_URL ... and ML_API_TOKEN` | Salah satu secret belum dibuat atau salah nama |
| `answered 401` | Token di GitHub berbeda dengan `.env` server, atau konfigurasi belum dimuat ulang |
| `The API address must start with https://` | `ML_API_URL` memakai `http://` |
| `answered 422` dan daftar kolom | Versi Python dan versi aplikasi tidak cocok. Deploy kode terbaru, lalu jalankan ulang |
| `answered 413` atau 5xx saat mengirim hasil | Batas ukuran kiriman server (`post_max_size`) terlalu kecil. Hasil sekitar 2 sampai 3 MB |
| Status "Could not run" di tab Model | Data belum cukup. Alasannya tertulis di halaman itu |
| Tes gagal di GitHub | Lihat langkah **Test the pipeline**. Pelatihan sengaja tidak jalan bila tes gagal |
