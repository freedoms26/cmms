#ifndef SECRETS_H
#define SECRETS_H

// Salin file ini menjadi "secrets.h" lalu isi dengan kredensial asli sebelum Upload di Arduino IDE.
// File secrets.h sudah masuk .gitignore sehingga tidak akan ikut ter-commit ke GitHub.

#define SECRET_WIFI_SSID     "NAMA_WIFI_ANDA"
#define SECRET_WIFI_PASSWORD "PASSWORD_WIFI_ANDA"

// URL server produksi (Hostinger):
#define SECRET_API_URL       "https://cmms.ptbi.web.id/api/oil-logs"
// Contoh URL lokal saat tes di Laragon / php artisan serve:
// #define SECRET_API_URL    "http://192.168.1.100:8000/api/oil-logs"

// Isi dengan nilai yang sama persis seperti ESP32_OIL_API_TOKEN pada file .env di server.
#define SECRET_API_KEY       "ISI_DENGAN_ESP32_OIL_API_TOKEN_DARI_ENV"

#endif
