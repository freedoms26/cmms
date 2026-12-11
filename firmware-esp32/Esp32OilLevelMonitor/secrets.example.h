#ifndef SECRETS_H
#define SECRETS_H

// File lokal (masuk .gitignore, tidak akan ter-push ke GitHub).
// Untuk tes ke server Hostinger, ganti komentar SECRET_API_URL dan samakan SECRET_API_KEY dengan .env Hostinger.

#define SECRET_WIFI_SSID     "Galaxy Tab A11 4258"
#define SECRET_WIFI_PASSWORD "00oop98kl"

// Mode lokal (aktif sekarang):
// #define SECRET_API_URL       "http://10.221.19.19:8000/api/oil-logs"
// Mode produksi Hostinger (uncomment baris di bawah & comment baris lokal di atas saat siap deploy):
#define SECRET_API_URL    "https://cmms.ptbi.web.id/api/oil-logs"

#define SECRET_API_KEY       "rahasia-oil-wwd-2026"

#endif
