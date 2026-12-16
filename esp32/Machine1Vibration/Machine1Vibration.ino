#include <HTTPClient.h>
#include <WiFi.h>
#include "secrets.h"

// One ESP32 reads one digital vibration sensor per machine.
// Change these GPIOs to match the actual wiring. The sensor modules below
// are configured as active-low; set vibrationIsLow=false for active-high boards.
const uint8_t machineCount = 4;
const uint8_t machineIds[machineCount] = {1, 2, 3, 4};
const uint8_t vibrationPins[machineCount] = {25, 26, 27, 32};
const bool vibrationIsLow = true;


const unsigned long debounceMs = 10;
const unsigned long vibrationStopMs = 1500;
const unsigned long telemetryEveryMs = 5000;
const unsigned long wifiRetryMs = 10000;
const unsigned long statusLogEveryMs = 10000;

struct SensorState {
  bool candidateActive;
  bool stableActive;
  bool cycleActive;
  bool telemetryPending;
  unsigned long candidateChangedMs;
  unsigned long lastVibrationMs;
  unsigned long lastTelemetryMs;
};

SensorState sensors[machineCount] = {};
unsigned long lastWifiAttemptMs = 0;
unsigned long lastStatusLogMs = 0;
bool wifiAttempted = false;
portMUX_TYPE stateMux = portMUX_INITIALIZER_UNLOCKED;

bool readVibrationActive(uint8_t index) {
  const int raw = digitalRead(vibrationPins[index]);
  return vibrationIsLow ? raw == LOW : raw == HIGH;
}

void sampleSensors(unsigned long now) {
  for (uint8_t i = 0; i < machineCount; i++) {
    const bool rawActive = readVibrationActive(i);
    if (rawActive != sensors[i].candidateActive) {
      sensors[i].candidateActive = rawActive;
      sensors[i].candidateChangedMs = now;
    }

    if (sensors[i].candidateActive != sensors[i].stableActive
        && now - sensors[i].candidateChangedMs >= debounceMs) {
      sensors[i].stableActive = sensors[i].candidateActive;
      if (sensors[i].stableActive) sensors[i].lastVibrationMs = now;
    }

    // Supports both sensor boards that hold their output during vibration and
    // boards that emit short pulses. A quiet period marks the end of a cycle.
    const bool active = sensors[i].stableActive
      || (sensors[i].lastVibrationMs != 0 && now - sensors[i].lastVibrationMs < vibrationStopMs);

    if (active != sensors[i].cycleActive) {
      portENTER_CRITICAL(&stateMux);
      sensors[i].cycleActive = active;
      sensors[i].telemetryPending = true;
      portEXIT_CRITICAL(&stateMux);
      Serial.printf("Machine %u vibration %s\n", machineIds[i], active ? "STARTED" : "STOPPED");
    }
  }
}

bool sendTelemetry(uint8_t index, bool active) {
  WiFiClient wifiClient;
  HTTPClient http;
  http.setConnectTimeout(1500);
  http.setTimeout(3000);
  if (!http.begin(wifiClient, telemetryUrl)) return false;

  http.addHeader("Content-Type", "application/json");
  http.addHeader("X-Device-Key", deviceApiKey);
  const String body = String("{\"machine_id\":") + machineIds[index]
    + ",\"vibration_active\":" + (active ? "true}" : "false}");
  const int responseCode = http.POST(body);
  if (responseCode >= 200 && responseCode < 300) {
    Serial.printf("Machine %u telemetry accepted: %s\n", machineIds[index], active ? "VIBRATING" : "QUIET");
    http.end();
    return true;
  }

  if (responseCode < 0) {
    Serial.printf("Machine %u telemetry connection failed (%d): %s\n",
      machineIds[index], responseCode, http.errorToString(responseCode).c_str());
  } else {
    Serial.printf("Machine %u telemetry failed (HTTP %d): %s\n",
      machineIds[index], responseCode, http.getString().c_str());
  }
  http.end();
  return false;
}

void telemetryTask(void* parameter) {
  (void) parameter;
  for (;;) {
    const unsigned long now = millis();
    if (WiFi.status() != WL_CONNECTED) {
      if (!wifiAttempted || now - lastWifiAttemptMs >= wifiRetryMs) {
        wifiAttempted = true;
        lastWifiAttemptMs = now;
        Serial.println("Connecting to Wi-Fi...");
        WiFi.begin(wifiSsid, wifiPassword);
      }
      vTaskDelay(pdMS_TO_TICKS(250));
      continue;
    }

    for (uint8_t i = 0; i < machineCount; i++) {
      bool active;
      bool pending;
      unsigned long lastSent;
      portENTER_CRITICAL(&stateMux);
      active = sensors[i].cycleActive;
      pending = sensors[i].telemetryPending;
      lastSent = sensors[i].lastTelemetryMs;
      portEXIT_CRITICAL(&stateMux);

      if (!pending && now - lastSent < telemetryEveryMs) continue;
      const bool sent = sendTelemetry(i, active);
      portENTER_CRITICAL(&stateMux);
      if (sent) {
        sensors[i].telemetryPending = false;
        sensors[i].lastTelemetryMs = millis();
      } else {
        sensors[i].telemetryPending = true;
      }
      portEXIT_CRITICAL(&stateMux);
    }
    vTaskDelay(pdMS_TO_TICKS(50));
  }
}

void setup() {
  Serial.begin(115200);
  const unsigned long now = millis();
  for (uint8_t i = 0; i < machineCount; i++) {
    pinMode(vibrationPins[i], INPUT);
    sensors[i].candidateActive = readVibrationActive(i);
    sensors[i].stableActive = false;
    sensors[i].candidateChangedMs = now;
    sensors[i].lastTelemetryMs = 0;
  }

  WiFi.mode(WIFI_STA);
  Serial.println("Four-machine vibration monitor ready.");
  Serial.println("Check GPIO mapping and sensor output polarity before the demo.");
  xTaskCreatePinnedToCore(telemetryTask, "machineTelemetry", 6144, nullptr, 1, nullptr, 0);
}

void loop() {
  const unsigned long now = millis();
  sampleSensors(now);

  if (now - lastStatusLogMs >= statusLogEveryMs) {
    lastStatusLogMs = now;
    for (uint8_t i = 0; i < machineCount; i++) {
      Serial.printf("Machine %u | GPIO %u | %s | RAW=%s\n",
        machineIds[i], vibrationPins[i], sensors[i].cycleActive ? "VIBRATING" : "QUIET",
        readVibrationActive(i) ? "ACTIVE" : "IDLE");
    }
  }
  delay(2);
}
