#include <Wire.h>
#include <Adafruit_GFX.h>
#include <Adafruit_SH110X.h>

// ===== KONFIGURASI OLED 128x64 (DRIVER SH1106) =====
#define SCREEN_WIDTH  128
#define SCREEN_HEIGHT 64
#define OLED_RESET    -1
#define OLED_ADDRESS  0x3C   // Ganti ke 0x3D jika tidak terdeteksi

Adafruit_SH1106G display = Adafruit_SH1106G(SCREEN_WIDTH, SCREEN_HEIGHT, &Wire, OLED_RESET);

// ===== KONFIGURASI PIN =====
#define TRIG_PIN   27   // ke RX (Trig) AJ-SR04M
#define ECHO_PIN   26   // ke TX (Echo) AJ-SR04M
#define RELAY_PIN  32   // ke IN1 Relay Module

// ===== KONFIGURASI TESTING =====
const float BATAS_ALARM_CM = 40.0;
const bool RELAY_ACTIVE_LOW = true;

void setRelay(bool nyala) {
  if (RELAY_ACTIVE_LOW) {
    digitalWrite(RELAY_PIN, nyala ? LOW : HIGH);
  } else {
    digitalWrite(RELAY_PIN, nyala ? HIGH : LOW);
  }
}

// Mengembalikan nilai RAW rata-rata dalam mikrodetik (us)
long bacaRawMikrodetik() {
  long totalDurasi = 0;
  int validCount = 0;

  Serial.print("Raw sampel (us): [");
  for (int i = 0; i < 5; i++) {
    digitalWrite(TRIG_PIN, LOW);
    delayMicroseconds(5);
    digitalWrite(TRIG_PIN, HIGH);
    delayMicroseconds(20);
    digitalWrite(TRIG_PIN, LOW);

    long durasi = pulseIn(ECHO_PIN, HIGH, 30000); // Timeout 30.000 us (~500 cm)

    Serial.print(durasi);
    if (i < 4) Serial.print(", ");

    if (durasi > 0) {
      totalDurasi += durasi;
      validCount++;
    }
    delay(60);
  }
  Serial.print("] -> ");

  if (validCount == 0) {
    return -1;
  }
  return totalDurasi / validCount;
}

void setup() {
  Serial.begin(115200);

  pinMode(TRIG_PIN, OUTPUT);
  pinMode(ECHO_PIN, INPUT);
  pinMode(RELAY_PIN, OUTPUT);
  setRelay(false);

  // Inisialisasi I2C (SDA = D21, SCL = D22)
  Wire.begin(21, 22);
  delay(250); // Beri jeda sebentar agar OLED SH1106 siap setelah power-on

  if (!display.begin(OLED_ADDRESS, true)) {
    Serial.println("ERROR: OLED SH1106 tidak terdeteksi! Cek wiring/alamat I2C.");
    for (;;);
  }

  display.clearDisplay();
  display.setTextColor(SH110X_WHITE);
  display.setTextSize(1);
  display.setCursor(10, 22);
  display.println("OIL LEVEL MONITOR");
  display.setCursor(22, 38);
  display.println("SH1106 READY...");
  display.display();
  delay(1500);
}

void loop() {
  long rawUs = bacaRawMikrodetik();
  float jarak = (rawUs > 0) ? (rawUs * 0.0343) / 2.0 : -1.0;
  bool alarmAktif = false;

  if (jarak > BATAS_ALARM_CM) {
    alarmAktif = true;
    setRelay(true);
  } else {
    alarmAktif = false;
    setRelay(false);
  }

  // ===== OUTPUT SERIAL MONITOR =====
  if (rawUs < 0) {
    Serial.println("Avg Raw: 0 us | Jarak: NO ECHO");
  } else {
    Serial.print("Avg Raw: ");
    Serial.print(rawUs);
    Serial.print(" us | Jarak: ");
    Serial.print(jarak, 1);
    Serial.print(" cm | Relay: ");
    Serial.println(alarmAktif ? "ON" : "OFF");
  }

  // ===== OUTPUT OLED SH1106 =====
  display.clearDisplay();
  display.setTextSize(1);
  display.setCursor(0, 0);
  display.println("OIL LEVEL TEST");
  display.drawLine(0, 10, 127, 10, SH110X_WHITE);

  if (rawUs < 0) {
    display.setTextSize(2);
    display.setCursor(0, 22);
    display.println("NO ECHO");
    display.setTextSize(1);
    display.setCursor(0, 46);
    display.println("Cek jarak > 25cm");
  } else {
    display.setTextSize(2);
    display.setCursor(0, 16);
    display.print(jarak, 1);
    display.println(" cm");

    display.setTextSize(1);
    display.setCursor(0, 38);
    display.print("Raw  : ");
    display.print(rawUs);
    display.println(" us");

    display.setCursor(0, 52);
    display.print("Relay: ");
    display.println(alarmAktif ? "ON (ALARM)" : "OFF (NORMAL)");
  }

  display.display();
  delay(300);
}