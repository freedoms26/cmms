#include <WiFi.h>
#include <HTTPClient.h>
#include <WiFiClient.h>
#include <WiFiClientSecure.h>
#include "secrets.h"

// Kredensial Wi-Fi, URL API, dan X-API-Key dimuat dari secrets.h (lihat secrets.example.h).
const char* WIFI_SSID     = SECRET_WIFI_SSID;
const char* WIFI_PASSWORD = SECRET_WIFI_PASSWORD;
const char* API_URL       = SECRET_API_URL;
const char* API_KEY       = SECRET_API_KEY;

// MACHINE_NUMBER harus sama persis dengan nomor mesin yang terdaftar di Machine Master FreeDOMS
// (berlaku untuk area mana pun, tidak terbatas WWD).
// DEVICE_ID adalah label unik perangkat ESP32 yang otomatis tercatat di tabel oil_logs tanpa perlu didaftarkan lebih dulu.
const char* MACHINE_NUMBER = "WWD-NDE-01";
const char* DEVICE_ID      = "ESP32-WWD-01";
const char* OIL_UNIT       = "cm"; // Ubah ke "L" setelah kalibrasi ke Liter

// Pin sensor ultrasonik AJ-SR04M (sama seperti CodeUltrasonicCoba.ino).
const int TRIG_PIN = 27;
const int ECHO_PIN = 26;

// Konstanta kalibrasi tangki (ubah nilai ini sesuai ukuran fisik tangki).
const float TINGGI_TANGKI_CM = 60.0;  // Tinggi penuh tangki dari dasar sampai level maks
const float OFFSET_SENSOR_CM = 0.0;   // Jarak tambahan jika sensor dipasang di atas batas maks tangki

// Jika true, oil_level diisi langsung oleh jarak terukur (praktis untuk tes jarak di meja: 40/30/25 cm).
// Jika false, oil_level dihitung sebagai tinggi oli = TINGGI_TANGKI_CM - (jarak - OFFSET_SENSOR_CM).
const bool MODE_JARAK_LANGSUNG = false;

const unsigned long INTERVAL_KIRIM_MS = 10000;
unsigned long lastSendMillis = 0;

void pastikanWifiTerhubung() {
  if (WiFi.status() == WL_CONNECTED) {
    return;
  }

  Serial.print("Menghubungkan ke Wi-Fi ");
  Serial.println(WIFI_SSID);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  unsigned long startAttempt = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - startAttempt < 15000) {
    delay(500);
    Serial.print(".");
  }
  Serial.println();

  if (WiFi.status() == WL_CONNECTED) {
    Serial.print("Wi-Fi terhubung, IP ESP32: ");
    Serial.println(WiFi.localIP());
  } else {
    Serial.println("Wi-Fi gagal terhubung, akan dicoba lagi di siklus berikutnya.");
  }
}

// Ambil rata-rata 5 pulsa ultrasonik dalam mikrodetik untuk meredam noise pantulan.
long bacaRawMikrodetik() {
  long totalDurasi = 0;
  int validCount = 0;

  for (int i = 0; i < 5; i++) {
    digitalWrite(TRIG_PIN, LOW);
    delayMicroseconds(5);
    digitalWrite(TRIG_PIN, HIGH);
    delayMicroseconds(20);
    digitalWrite(TRIG_PIN, LOW);

    long durasi = pulseIn(ECHO_PIN, HIGH, 30000); // Timeout ~500 cm
    if (durasi > 0) {
      totalDurasi += durasi;
      validCount++;
    }
    delay(60);
  }

  return (validCount == 0) ? -1 : (totalDurasi / validCount);
}

bool kirimDenganClient(WiFiClient& client, const char* payload) {
  HTTPClient http;
  http.setTimeout(5000);

  if (!http.begin(client, API_URL)) {
    Serial.println("Gagal inisialisasi HTTPClient.");
    return false;
  }

  http.addHeader("Content-Type", "application/json");
  http.addHeader("Accept", "application/json");
  http.addHeader("X-API-Key", API_KEY);

  int httpCode = http.POST((uint8_t*)payload, strlen(payload));
  String responseBody = http.getString();
  http.end();

  Serial.print("POST ");
  Serial.print(payload);
  Serial.print(" -> HTTP ");
  Serial.println(httpCode);

  if (httpCode > 0) {
    Serial.println(responseBody);
  } else {
    Serial.print("Error HTTPClient: ");
    Serial.println(http.errorToString(httpCode));
  }

  return httpCode == 201;
}

bool kirimDataOli(float rawJarakCm, float oilLevelCm) {
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("Lewati kirim: Wi-Fi belum terhubung.");
    return false;
  }

  char payload[256];
  snprintf(
    payload,
    sizeof(payload),
    "{\"machine_number\":\"%s\",\"device_id\":\"%s\",\"raw_value\":%.2f,\"oil_level\":%.2f,\"unit\":\"%s\"}",
    MACHINE_NUMBER,
    DEVICE_ID,
    rawJarakCm,
    oilLevelCm,
    OIL_UNIT
  );

  // Gunakan WiFiClientSecure (tanpa verifikasi CA) untuk HTTPS produksi, atau WiFiClient biasa untuk HTTP lokal.
  if (String(API_URL).startsWith("https://")) {
    WiFiClientSecure secureClient;
    secureClient.setInsecure();
    return kirimDenganClient(secureClient, payload);
  }

  WiFiClient plainClient;
  return kirimDenganClient(plainClient, payload);
}

void setup() {
  Serial.begin(115200);
  pinMode(TRIG_PIN, OUTPUT);
  pinMode(ECHO_PIN, INPUT);

  WiFi.mode(WIFI_STA);
  pastikanWifiTerhubung();

  // Memicu pembacaan pertama segera setelah boot tanpa menunggu 10 detik.
  lastSendMillis = millis() - INTERVAL_KIRIM_MS;
}

void loop() {
  pastikanWifiTerhubung();

  unsigned long now = millis();
  if (now - lastSendMillis < INTERVAL_KIRIM_MS) {
    return;
  }
  lastSendMillis = now;

  long rawUs = bacaRawMikrodetik();
  if (rawUs < 0) {
    Serial.println("Sensor NO ECHO (cek kabel Trig/Echo atau jarak minimal ~25 cm AJ-SR04M).");
    return;
  }

  float jarakCm = (rawUs * 0.0343f) / 2.0f;
  float oilLevelCm = MODE_JARAK_LANGSUNG
    ? jarakCm
    : max(0.0f, TINGGI_TANGKI_CM - max(0.0f, jarakCm - OFFSET_SENSOR_CM));

  Serial.printf("Raw: %ld us | Jarak: %.2f cm | Oil Level: %.2f %s\n", rawUs, jarakCm, oilLevelCm, OIL_UNIT);
  kirimDataOli(jarakCm, oilLevelCm);
}
