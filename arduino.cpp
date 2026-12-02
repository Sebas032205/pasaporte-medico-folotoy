// ============================================================================
// Estación Lectora NFC del Consultorio - Arduino Uno + Módulo PN532 (I2C)
// Envía el UID detectado por USB (115200 baudios) en formato JSON
// ============================================================================

#include <Wire.h>
#include <Adafruit_PN532.h>

// Pines de control requeridos por la librería (no es necesario cablearlos en I2C)
#define PN532_IRQ   2
#define PN532_RESET 3

// LED integrado en el pin 13 del Arduino Uno
#define LED_CONFIRMACION LED_BUILTIN

Adafruit_PN532 nfc(PN532_IRQ, PN532_RESET);

String ultimoUid = "";
unsigned long tiempoUltimaLectura = 0;
const unsigned long TIEMPO_ESPERA_MS = 3000; // Evita lecturas repetidas mientras se sostiene la tarjeta

void setup() {
  pinMode(LED_CONFIRMACION, OUTPUT);
  digitalWrite(LED_CONFIRMACION, LOW);

  // Debe coincidir exactamente con los 115200 baudios de nfc_monitor.js
  Serial.begin(115200);
  while (!Serial) {
    delay(10);
  }

  nfc.begin();

  uint32_t versiondata = nfc.getFirmwareVersion();
  if (!versiondata) {
    Serial.println("{\"status\":\"ERR\",\"msg\":\"No se detecta el modulo PN532. Revisa cables SDA/SCL e interruptores I2C.\"}");
    // Parpadeo rápido continuo para avisar error de cableado
    while (1) {
      digitalWrite(LED_CONFIRMACION, HIGH);
      delay(150);
      digitalWrite(LED_CONFIRMACION, LOW);
      delay(150);
    }
  }

  // Configurar el chip PN532 para leer tarjetas ISO14443A (como NTAG213 del FoloToy)
  nfc.SAMConfig();

  // Destello inicial indicando que el lector está listo
  digitalWrite(LED_CONFIRMACION, HIGH);
  delay(200);
  digitalWrite(LED_CONFIRMACION, LOW);

  Serial.println("{\"status\":\"READY\",\"msg\":\"Lector PN532 listo\"}");
}

void loop() {
  uint8_t uid[7] = {0};   // Búfer para UID de hasta 7 bytes (NTAG213 usa 7 bytes)
  uint8_t uidLength = 0;

  // Buscar etiqueta NFC con espera máxima de 100 ms
  bool detectado = nfc.readPassiveTargetID(PN532_MIFARE_ISO14443A, uid, &uidLength, 100);

  if (detectado && uidLength > 0) {
    // Construir cadena hexadecimal en mayúsculas separada por dos puntos (ej. 04:20:E0:DA:E4:24:91)
    String uidFormateado = "";
    for (uint8_t i = 0; i < uidLength; i++) {
      if (i > 0) {
        uidFormateado += ":";
      }
      if (uid[i] < 0x10) {
        uidFormateado += "0";
      }
      uidFormateado += String(uid[i], HEX);
    }
    uidFormateado.toUpperCase();

    unsigned long ahora = millis();

    // Enviar solo si es una tarjeta distinta o ya pasaron 3 segundos desde la última lectura
    if (uidFormateado != ultimoUid || (ahora - tiempoUltimaLectura) > TIEMPO_ESPERA_MS) {
      ultimoUid = uidFormateado;
      tiempoUltimaLectura = ahora;

      // Enviar JSON exacto que escucha assets/js/nfc_monitor.js
      Serial.print("{\"nfc_uid\":\"");
      Serial.print(uidFormateado);
      Serial.println("\"}");

      // Encender LED integrado del Arduino Uno como confirmación visual
      digitalWrite(LED_CONFIRMACION, HIGH);
      delay(350);
      digitalWrite(LED_CONFIRMACION, LOW);
    }
  } else {
    // Si se retiró el dispositivo, permitir volver a leerlo de inmediato al acercarlo otra vez
    if ((millis() - tiempoUltimaLectura) > 1000) {
      ultimoUid = "";
    }
  }
}