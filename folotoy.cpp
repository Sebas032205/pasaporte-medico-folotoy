// ============================================================================
// Firmware FoloToy AI Passport (ESP32-C3) - Fase 2 Completa
// Incluye: Web Serial USB + Foto 64x64 + Batería + Wi-Fi STA + Sync XAMPP
// ============================================================================

#include <SPI.h>
#include <Wire.h>
#include <WiFi.h>
#include <HTTPClient.h>
#include <WebServer.h>
#include <Preferences.h>
#include <FS.h>
#include <LittleFS.h>
#include <ArduinoJson.h>
#include "mbedtls/base64.h"
#include <Adafruit_GFX.h>
#include <Adafruit_ST7789.h>

// Pines exactos del FoloToy AI Passport (bsp_pins.h)
#define TFT_CS       1
#define TFT_DC       20
#define TFT_RST      -1
#define TFT_MOSI     9
#define TFT_SCLK     8
#define TFT_BL       21
#define BTN_PIN      0

// Bus I2C y medidor de batería CW2017
#define I2C_SDA_PIN  10
#define I2C_SCL_PIN  7
#define CW2017_ADDR  0x63

// Archivos en memoria interna LittleFS
#define FOTO_ANCHO      64
#define FOTO_ALTO       64
#define FOTO_BYTES      (FOTO_ANCHO * FOTO_ALTO * 2)
#define RUTA_FOTO       "/foto.bin"
#define RUTA_CONSULTAS  "/consultas.json"
#define MAX_CONSULTAS   5

// Colores personalizados (RGB565)
#define COLOR_DARK_BG   0x10A2
#define COLOR_CARD_BG   0x2124
#define COLOR_HEADER_RD 0xB800
#define COLOR_HEADER_BL 0x0353
#define COLOR_WARN_BG   0xFD20

Adafruit_ST7789 tft = Adafruit_ST7789(&SPI, TFT_CS, TFT_DC, TFT_RST);
WebServer server(80);
Preferences prefs;

// Estructura de datos del paciente y configuración de red/servidor
struct Paciente {
  String nfcId;
  String nombre;
  String edad;
  String sexo;
  String sangre;
  String alergias;
  String enfermedades;
  String medicacion;
  String contactoNombre;
  String contactoTel;
  String notas;
  String devUid;
  String apiToken;
  String apiUrl;
  String wifiSsid;
  String wifiPass;
} paciente;

// Estructura para las consultas médicas descargadas desde XAMPP
struct Consulta {
  String fecha;
  String motivo;
  String diagnostico;
  String tratamiento;
};

Consulta consultas[MAX_CONSULTAS];
int totalConsultas = 0;
int consultaActual = 0;
String estadoSync = "Sin sincronizar";

// Variables de estado de pantalla, batería y foto
int pantallaActual = 0; // 0: Emergencia, 1: Clinico, 2: NFC, 3: Consultas
const int TOTAL_PANTALLAS = 4;
bool modoWifi = false;

uint8_t fotoBuffer[FOTO_BYTES];
size_t fotoBytesRecibidos = 0;
bool tieneFoto = false;

int porcentajeBateria = -1;
unsigned long ultimaLecturaBat = 0;
String bufferSerial = "";

// Variables para lectura de botones
int ultimoBoton = 0;
unsigned long tiempoPresionado = 0;
bool accionLargaEjecutada = false;

// ============================================================================
// Inicialización del panel ST7789P3
// ============================================================================
void initPanelST7789P3() {
  uint8_t b2[] = {0x05, 0x05, 0x00, 0x33, 0x33};
  uint8_t b7[] = {0x35};
  uint8_t bb[] = {0x21};
  uint8_t c0[] = {0x2C};
  uint8_t c2[] = {0x01};
  uint8_t c3[] = {0x0B};
  uint8_t c4[] = {0x20};
  uint8_t c6[] = {0x0F};
  uint8_t d0[] = {0xA4, 0xA1};
  uint8_t d6[] = {0xA1};
  uint8_t e0[] = {0xD0, 0x04, 0x08, 0x0A, 0x09, 0x05, 0x2D, 0x43, 0x49, 0x09, 0x16, 0x15, 0x26, 0x2B};
  uint8_t e1[] = {0xD0, 0x03, 0x09, 0x0A, 0x0A, 0x06, 0x2E, 0x44, 0x40, 0x3A, 0x15, 0x15, 0x26, 0x2A};

  tft.sendCommand(0xB2, b2, sizeof(b2));
  tft.sendCommand(0xB7, b7, sizeof(b7));
  tft.sendCommand(0xBB, bb, sizeof(bb));
  tft.sendCommand(0xC0, c0, sizeof(c0));
  tft.sendCommand(0xC2, c2, sizeof(c2));
  tft.sendCommand(0xC3, c3, sizeof(c3));
  tft.sendCommand(0xC4, c4, sizeof(c4));
  tft.sendCommand(0xC6, c6, sizeof(c6));
  tft.sendCommand(0xD0, d0, sizeof(d0));
  tft.sendCommand(0xD6, d6, sizeof(d6));
  tft.sendCommand(0xE0, e0, sizeof(e0));
  tft.sendCommand(0xE1, e1, sizeof(e1));
  delay(10);
}

// Normaliza acentos para la fuente estándar de la pantalla TFT
String limpiarTextoTFT(String s) {
  s.replace("á", "a"); s.replace("é", "e"); s.replace("í", "i");
  s.replace("ó", "o"); s.replace("ú", "u"); s.replace("ñ", "n");
  s.replace("Á", "A"); s.replace("É", "E"); s.replace("Í", "I");
  s.replace("Ó", "O"); s.replace("Ú", "U"); s.replace("Ñ", "N");
  return s;
}

// Imprime texto con salto de línea limpio dentro de un margen
void dibujarTextoAjustado(String texto, int x, int y, int maxCaracteres, uint8_t tamano, uint16_t color, int maxLineas = 3) {
  texto = limpiarTextoTFT(texto);
  tft.setTextSize(tamano);
  tft.setTextColor(color);
  int linea = 0;
  int altoLinea = tamano * 9;

  while (texto.length() > 0 && linea < maxLineas) {
    String fragmento;
    if ((int)texto.length() <= maxCaracteres) {
      fragmento = texto;
      texto = "";
    } else {
      int corte = texto.lastIndexOf(' ', maxCaracteres);
      if (corte <= 0) corte = maxCaracteres;
      fragmento = texto.substring(0, corte);
      texto = texto.substring(corte);
      texto.trim();
    }
    tft.setCursor(x, y + (linea * altoLinea));
    tft.print(fragmento);
    linea++;
  }
}

// ============================================================================
// Lectura de batería mediante I2C (Chip CW2017 en dirección 0x63)
// ============================================================================
uint8_t leerRegistroI2C(uint8_t addr, uint8_t reg, bool &ok) {
  Wire.beginTransmission(addr);
  Wire.write(reg);
  if (Wire.endTransmission(false) != 0) {
    ok = false;
    return 0;
  }
  if (Wire.requestFrom(addr, (uint8_t)1) != 1) {
    ok = false;
    return 0;
  }
  ok = true;
  return Wire.read();
}

void actualizarLecturaBateria() {
  bool ok1 = false, ok2 = false;
  uint8_t modo = leerRegistroI2C(CW2017_ADDR, 0x08, ok1);
  if (!ok1) {
    porcentajeBateria = -1;
    return;
  }

  if (modo == 0x30) {
    Wire.beginTransmission(CW2017_ADDR);
    Wire.write(0x08);
    Wire.write(0x00);
    Wire.endTransmission();
    delay(5);
  }

  uint8_t soc = leerRegistroI2C(CW2017_ADDR, 0x04, ok2);
  if (ok2 && soc >= 1 && soc <= 100) {
    porcentajeBateria = soc;
    return;
  }

  uint8_t v_hi = leerRegistroI2C(CW2017_ADDR, 0x02, ok1);
  uint8_t v_lo = leerRegistroI2C(CW2017_ADDR, 0x03, ok2);
  if (ok1 && ok2) {
    uint16_t raw = ((uint16_t)(v_hi & 0x3F) << 8) | v_lo;
    float mv = raw * 0.3125f;
    int pct = (int)((mv - 3300.0f) * 100.0f / (4200.0f - 3300.0f));
    porcentajeBateria = constrain(pct, 0, 100);
  }
}

// ============================================================================
// Almacenamiento en LittleFS (Foto + Consultas) y Preferences (Ficha)
// ============================================================================
void cargarFotoDeFlash() {
  tieneFoto = false;
  if (LittleFS.exists(RUTA_FOTO)) {
    File f = LittleFS.open(RUTA_FOTO, FILE_READ);
    if (f && f.size() == FOTO_BYTES) {
      if (f.read(fotoBuffer, FOTO_BYTES) == FOTO_BYTES) {
        tieneFoto = true;
      }
    }
    if (f) f.close();
  }
}

bool guardarFotoEnFlash() {
  File f = LittleFS.open(RUTA_FOTO, FILE_WRITE);
  if (!f) return false;
  size_t escritos = f.write(fotoBuffer, FOTO_BYTES);
  f.close();
  if (escritos == FOTO_BYTES) {
    tieneFoto = true;
    return true;
  }
  return false;
}

void cargarConsultasDeFlash() {
  totalConsultas = 0;
  consultaActual = 0;
  if (!LittleFS.exists(RUTA_CONSULTAS)) return;

  File f = LittleFS.open(RUTA_CONSULTAS, FILE_READ);
  if (!f) return;

  JsonDocument doc;
  DeserializationError err = deserializeJson(doc, f);
  f.close();
  if (err) return;

  JsonArray arr = doc.as<JsonArray>();
  for (JsonObject item : arr) {
    if (totalConsultas >= MAX_CONSULTAS) break;
    consultas[totalConsultas].fecha       = item["fecha"]       | "";
    consultas[totalConsultas].motivo      = item["motivo"]      | "";
    consultas[totalConsultas].diagnostico = item["diagnostico"] | "";
    consultas[totalConsultas].tratamiento = item["tratamiento"] | "";
    totalConsultas++;
  }
}

void guardarConsultasEnFlash() {
  JsonDocument doc;
  JsonArray arr = doc.to<JsonArray>();
  for (int i = 0; i < totalConsultas; i++) {
    JsonObject obj = arr.add<JsonObject>();
    obj["fecha"]       = consultas[i].fecha;
    obj["motivo"]      = consultas[i].motivo;
    obj["diagnostico"] = consultas[i].diagnostico;
    obj["tratamiento"] = consultas[i].tratamiento;
  }
  File f = LittleFS.open(RUTA_CONSULTAS, FILE_WRITE);
  if (f) {
    serializeJson(doc, f);
    f.close();
  }
}

void cargarDatos() {
  prefs.begin("medcard", true);
  paciente.nfcId          = prefs.getString("nfc_id", "04:20:E0:DA:E4:24:91");
  paciente.nombre         = prefs.getString("nombre", "Carlos Mendoza R.");
  paciente.edad           = prefs.getString("edad", "32 anos");
  paciente.sexo           = prefs.getString("sexo", "M");
  paciente.sangre         = prefs.getString("sangre", "O+");
  paciente.alergias       = prefs.getString("alergias", "Penicilina, AINEs");
  paciente.enfermedades   = prefs.getString("enferm", "Asma controlada");
  paciente.medicacion     = prefs.getString("medic", "Salbutamol (rescate)");
  paciente.contactoNombre = prefs.getString("cont_nom", "Ana Mendoza (Esposa)");
  paciente.contactoTel    = prefs.getString("cont_tel", "55-1234-5678");
  paciente.notas          = prefs.getString("notas", "Seguro Gastos Mayores #8841");
  paciente.devUid         = prefs.getString("dev_uid", "FT-PASSPORT-01");
  paciente.apiToken       = prefs.getString("api_token", "tok_demo_9f8e7d6c5b4a3210fedcba9876543210");
  paciente.apiUrl         = prefs.getString("api_url", "http://192.168.1.100/expediente/api/sincronizar.php");
  paciente.wifiSsid       = prefs.getString("wifi_ssid", "");
  paciente.wifiPass       = prefs.getString("wifi_pass", "");
  prefs.end();
}

void guardarDatos() {
  prefs.begin("medcard", false);
  prefs.putString("nfc_id", paciente.nfcId);
  prefs.putString("nombre", paciente.nombre);
  prefs.putString("edad", paciente.edad);
  prefs.putString("sexo", paciente.sexo);
  prefs.putString("sangre", paciente.sangre);
  prefs.putString("alergias", paciente.alergias);
  prefs.putString("enferm", paciente.enfermedades);
  prefs.putString("medic", paciente.medicacion);
  prefs.putString("cont_nom", paciente.contactoNombre);
  prefs.putString("cont_tel", paciente.contactoTel);
  prefs.putString("notas", paciente.notas);
  prefs.putString("dev_uid", paciente.devUid);
  prefs.putString("api_token", paciente.apiToken);
  prefs.putString("api_url", paciente.apiUrl);
  prefs.putString("wifi_ssid", paciente.wifiSsid);
  prefs.putString("wifi_pass", paciente.wifiPass);
  prefs.end();
}

// ============================================================================
// Dibujo de interfaz gráfica (Barra superior + 4 Pantallas)
// ============================================================================
void dibujarBarraSuperior(String titulo, uint16_t colorFondo, int numPagina) {
  tft.fillRect(0, 0, 240, 32, colorFondo);

  tft.setTextColor(ST77XX_WHITE);
  tft.setTextSize(2);
  tft.setCursor(8, 8);
  tft.print(titulo);

  tft.setTextSize(1);

  String wifiStr = "W:OFF";
  uint16_t wifiCol = 0xCE79;
  if (modoWifi) {
    wifiStr = "W:AP";
    wifiCol = ST77XX_YELLOW;
  } else if (WiFi.status() == WL_CONNECTED) {
    wifiStr = "W:OK";
    wifiCol = ST77XX_GREEN;
  }
  tft.setTextColor(wifiCol);
  tft.setCursor(142, 6);
  tft.print(wifiStr);

  String batStr = (porcentajeBateria >= 0) ? (String(porcentajeBateria) + "%") : "USB";
  uint16_t batCol = ST77XX_GREEN;
  if (porcentajeBateria >= 0 && porcentajeBateria <= 20) batCol = ST77XX_RED;
  else if (porcentajeBateria > 20 && porcentajeBateria <= 45) batCol = ST77XX_YELLOW;

  tft.setTextColor(batCol);
  tft.setCursor(182, 6);
  tft.print(batStr);

  tft.setTextColor(ST77XX_WHITE);
  tft.setCursor(214, 18);
  tft.print(String(numPagina) + "/" + String(TOTAL_PANTALLAS));
}

void dibujarPiePagina(String textoIzq) {
  tft.fillRect(0, 300, 240, 20, 0x0000);
  tft.setTextSize(1);
  tft.setTextColor(0xAD55);
  tft.setCursor(8, 306);
  tft.print(textoIzq);
}

void dibujarPantallaActual() {
  if (modoWifi) {
    tft.fillScreen(COLOR_DARK_BG);
    dibujarBarraSuperior("WI-FI", COLOR_HEADER_BL, 0);

    tft.setTextSize(1);
    tft.setTextColor(ST77XX_CYAN);
    tft.setCursor(12, 46);
    tft.print("1. Conecta tu celular a la red:");

    tft.fillRoundRect(12, 62, 216, 36, 6, COLOR_CARD_BG);
    tft.setTextSize(2);
    tft.setTextColor(ST77XX_YELLOW);
    tft.setCursor(22, 72);
    tft.print("TarjetaMedica-AI");

    tft.setTextSize(1);
    tft.setTextColor(ST77XX_CYAN);
    tft.setCursor(12, 114);
    tft.print("2. Abre en tu navegador:");

    tft.fillRoundRect(12, 130, 216, 36, 6, COLOR_CARD_BG);
    tft.setTextSize(2);
    tft.setTextColor(ST77XX_GREEN);
    tft.setCursor(24, 140);
    tft.print("http://192.168.4.1");

    dibujarTextoAjustado("Configura tu red Wi-Fi y la IP de XAMPP para sincronizar consultas.", 12, 184, 36, 1, ST77XX_WHITE, 3);
    dibujarPiePagina("Manten [OK] 2s para volver");
    return;
  }

  tft.fillScreen(COLOR_DARK_BG);

  if (pantallaActual == 0) {
    // --- PANTALLA 1/4: EMERGENCIA + FOTO MINIATURA 64x64 ---
    dibujarBarraSuperior("EMERGENCIA", COLOR_HEADER_RD, 1);

    tft.drawRoundRect(6, 36, 68, 68, 4, ST77XX_CYAN);
    if (tieneFoto) {
      tft.drawRGBBitmap(8, 38, (uint16_t*)fotoBuffer, FOTO_ANCHO, FOTO_ALTO);
    } else {
      tft.fillRect(8, 38, FOTO_ANCHO, FOTO_ALTO, COLOR_CARD_BG);
      tft.setTextColor(ST77XX_CYAN);
      tft.setTextSize(3);
      tft.setCursor(32, 58);
      String inicial = limpiarTextoTFT(paciente.nombre);
      tft.print(inicial.length() > 0 ? String((char)toupper(inicial[0])) : "P");
    }

    tft.fillRoundRect(80, 36, 56, 28, 5, COLOR_HEADER_RD);
    tft.setTextColor(ST77XX_WHITE);
    tft.setTextSize(2);
    tft.setCursor(paciente.sangre.length() > 2 ? 86 : 96, 42);
    tft.print(limpiarTextoTFT(paciente.sangre));

    dibujarTextoAjustado(paciente.edad, 142, 38, 15, 1, ST77XX_CYAN, 1);
    dibujarTextoAjustado("Sexo: " + paciente.sexo, 142, 50, 15, 1, ST77XX_WHITE, 1);

    dibujarTextoAjustado(paciente.nombre, 80, 70, 12, 2, ST77XX_WHITE, 2);

    tft.fillRoundRect(8, 112, 224, 84, 6, COLOR_WARN_BG);
    tft.setTextColor(ST77XX_BLACK);
    tft.setTextSize(1);
    tft.setCursor(16, 118);
    tft.print("! ALERGIAS CRITICAS:");
    dibujarTextoAjustado(paciente.alergias, 16, 132, 17, 2, ST77XX_BLACK, 3);

    tft.fillRoundRect(8, 204, 224, 88, 6, COLOR_CARD_BG);
    tft.setTextColor(ST77XX_CYAN);
    tft.setTextSize(1);
    tft.setCursor(16, 210);
    tft.print("ENFERMEDADES / CONDICIONES:");
    dibujarTextoAjustado(paciente.enfermedades, 16, 224, 17, 2, ST77XX_WHITE, 3);

    dibujarPiePagina("[Abajo] Sig. | [OK 2s] Wi-Fi");

  } else if (pantallaActual == 1) {
    // --- PANTALLA 2/4: MEDICACION Y CONTACTO ---
    dibujarBarraSuperior("CLINICO", COLOR_HEADER_BL, 2);

    tft.fillRoundRect(8, 40, 224, 78, 6, COLOR_CARD_BG);
    tft.setTextColor(ST77XX_YELLOW);
    tft.setTextSize(1);
    tft.setCursor(16, 46);
    tft.print("MEDICACION ACTUAL:");
    dibujarTextoAjustado(paciente.medicacion, 16, 60, 17, 2, ST77XX_WHITE, 3);

    tft.fillRoundRect(8, 126, 224, 92, 6, 0x0320);
    tft.setTextColor(ST77XX_GREEN);
    tft.setTextSize(1);
    tft.setCursor(16, 132);
    tft.print("CONTACTO DE EMERGENCIA:");
    dibujarTextoAjustado(paciente.contactoNombre, 16, 146, 33, 1, ST77XX_WHITE, 2);
    dibujarTextoAjustado(paciente.contactoTel, 16, 172, 17, 2, ST77XX_YELLOW, 2);

    tft.fillRoundRect(8, 226, 224, 64, 6, COLOR_CARD_BG);
    tft.setTextColor(ST77XX_CYAN);
    tft.setTextSize(1);
    tft.setCursor(16, 232);
    tft.print("SEGURO / NOTAS:");
    dibujarTextoAjustado(paciente.notas, 16, 246, 33, 1, ST77XX_WHITE, 3);

    dibujarPiePagina("[Arriba/Abajo] Navegar | 2/4");

  } else if (pantallaActual == 2) {
    // --- PANTALLA 3/4: EXPEDIENTE NFC Y ESTADO SYNC ---
    dibujarBarraSuperior("ID NFC", COLOR_CARD_BG, 3);

    tft.fillRoundRect(8, 38, 224, 66, 6, COLOR_CARD_BG);
    tft.setTextColor(ST77XX_YELLOW);
    tft.setTextSize(1);
    tft.setCursor(16, 44);
    tft.print("UID ETIQUETA NFC:");
    dibujarTextoAjustado(paciente.nfcId, 16, 60, 22, 1, ST77XX_GREEN, 2);
    dibujarTextoAjustado("Equipo: " + paciente.devUid, 16, 82, 33, 1, ST77XX_CYAN, 1);

    tft.fillRoundRect(8, 112, 224, 74, 6, COLOR_CARD_BG);
    tft.setTextColor(ST77XX_YELLOW);
    tft.setTextSize(1);
    tft.setCursor(16, 118);
    tft.print("ULTIMA SINCRONIZACION:");
    dibujarTextoAjustado(estadoSync, 16, 134, 33, 1, ST77XX_WHITE, 3);

    tft.fillRoundRect(8, 194, 224, 96, 6, 0x2104);
    tft.setTextColor(ST77XX_CYAN);
    tft.setTextSize(1);
    tft.setCursor(16, 200);
    tft.print("ACTUALIZAR POR WI-FI:");
    dibujarTextoAjustado("Manten [OK] 2s para configurar Wi-Fi y sincronizar con XAMPP.", 16, 216, 33, 1, ST77XX_WHITE, 4);

    dibujarPiePagina("[Arriba/Abajo] Navegar | 3/4");

  } else if (pantallaActual == 3) {
    // --- PANTALLA 4/4: ULTIMAS CONSULTAS MEDICAS ---
    dibujarBarraSuperior("CONSULTAS", COLOR_HEADER_BL, 4);

    if (totalConsultas == 0) {
      tft.fillRoundRect(8, 44, 224, 240, 6, COLOR_CARD_BG);
      tft.setTextColor(ST77XX_YELLOW);
      tft.setTextSize(1);
      tft.setCursor(16, 56);
      tft.print("SIN CONSULTAS DESCARGADAS");
      dibujarTextoAjustado("Manten presionado [OK] 2 segundos, configura tu red Wi-Fi y la IP de XAMPP para descargar las consultas.", 16, 80, 33, 1, ST77XX_WHITE, 6);
      dibujarPiePagina("[OK 2s] Configurar Wi-Fi");
    } else {
      if (consultaActual >= totalConsultas) consultaActual = 0;
      Consulta &c = consultas[consultaActual];

      // Sub-barra con número de consulta y fecha
      tft.fillRoundRect(8, 36, 224, 22, 4, 0x0320);
      tft.setTextSize(1);
      tft.setTextColor(ST77XX_GREEN);
      tft.setCursor(14, 43);
      tft.print("C." + String(consultaActual + 1) + "/" + String(totalConsultas));
      tft.setTextColor(ST77XX_WHITE);
      tft.setCursor(62, 43);
      tft.print(c.fecha.substring(0, 16));

      // Motivo
      tft.fillRoundRect(8, 62, 224, 68, 6, COLOR_CARD_BG);
      tft.setTextColor(ST77XX_CYAN);
      tft.setTextSize(1);
      tft.setCursor(14, 67);
      tft.print("MOTIVO:");
      dibujarTextoAjustado(c.motivo, 14, 79, 17, 2, ST77XX_WHITE, 2);

      // Diagnóstico
      tft.fillRoundRect(8, 135, 224, 76, 6, COLOR_CARD_BG);
      tft.setTextColor(ST77XX_YELLOW);
      tft.setTextSize(1);
      tft.setCursor(14, 140);
      tft.print("DIAGNOSTICO:");
      dibujarTextoAjustado(c.diagnostico, 14, 152, 17, 2, ST77XX_WHITE, 3);

      // Tratamiento
      tft.fillRoundRect(8, 216, 224, 78, 6, COLOR_CARD_BG);
      tft.setTextColor(ST77XX_GREEN);
      tft.setTextSize(1);
      tft.setCursor(14, 221);
      tft.print("TRATAMIENTO:");
      dibujarTextoAjustado(c.tratamiento, 14, 233, 17, 2, ST77XX_WHITE, 3);

      dibujarPiePagina("[OK] Sig. consulta | [OK 2s] WiFi");
    }
  }
}

// ============================================================================
// Sincronización con el servidor XAMPP (/expediente/api/sincronizar.php)
// ============================================================================
void mostrarPantallaProgresoSync(String linea1, String linea2) {
  tft.fillScreen(COLOR_DARK_BG);
  dibujarBarraSuperior("SYNC", COLOR_HEADER_BL, 0);
  dibujarTextoAjustado(linea1, 14, 60, 18, 2, ST77XX_YELLOW, 3);
  dibujarTextoAjustado(linea2, 14, 130, 34, 1, ST77XX_WHITE, 5);
}

void sincronizarConServidor(bool mostrarEnPantalla) {
  if (paciente.wifiSsid.length() == 0) {
    estadoSync = "Sin red Wi-Fi configurada";
    return;
  }
  if (paciente.apiUrl.length() == 0 || paciente.apiUrl.indexOf("localhost") >= 0) {
    estadoSync = "URL invalida (usa IP de tu PC, no localhost)";
    if (mostrarEnPantalla) {
      mostrarPantallaProgresoSync("Error URL", estadoSync);
      delay(2500);
    }
    return;
  }

  if (mostrarEnPantalla) {
    mostrarPantallaProgresoSync("Conectando Wi-Fi", "Red: " + paciente.wifiSsid);
  }

  WiFi.mode(WIFI_STA);
  WiFi.begin(paciente.wifiSsid.c_str(), paciente.wifiPass.c_str());

  unsigned long inicio = millis();
  while (WiFi.status() != WL_CONNECTED && (millis() - inicio < 10000)) {
    delay(250);
  }

  if (WiFi.status() != WL_CONNECTED) {
    estadoSync = "No se pudo conectar a Wi-Fi: " + paciente.wifiSsid;
    WiFi.disconnect(true);
    WiFi.mode(WIFI_OFF);
    if (mostrarEnPantalla) {
      mostrarPantallaProgresoSync("Fallo Wi-Fi", estadoSync);
      delay(2500);
    }
    return;
  }

  if (mostrarEnPantalla) {
    mostrarPantallaProgresoSync("Sincronizando...", "Consultando servidor XAMPP");
  }

  HTTPClient http;
  http.begin(paciente.apiUrl);
  http.setTimeout(6000);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Authorization", "Bearer " + paciente.apiToken);

  // Construir JSON de petición
  JsonDocument reqDoc;
  reqDoc["nfc_uid"] = paciente.nfcId;
  reqDoc["api_token"] = paciente.apiToken;
  reqDoc["consultas_pendientes"].to<JsonArray>();

  String cuerpoJson;
  serializeJson(reqDoc, cuerpoJson);

  int codigoHttp = http.POST(cuerpoJson);

  if (codigoHttp == 200) {
    String respuesta = http.getString();
    JsonDocument resDoc;
    DeserializationError err = deserializeJson(resDoc, respuesta);

    if (!err && strcmp(resDoc["status"] | "", "OK") == 0) {
      // 1. Actualizar datos unificados del paciente desde MySQL
      JsonObject pacObj = resDoc["paciente"];
      if (!pacObj.isNull()) {
        paciente.nombre         = pacObj["nombre"]   | paciente.nombre;
        paciente.edad           = pacObj["edad"]     | paciente.edad;
        paciente.sexo           = pacObj["sexo"]     | paciente.sexo;
        paciente.sangre         = pacObj["sangre"]   | paciente.sangre;
        paciente.alergias       = pacObj["alergias"] | paciente.alergias;
        paciente.enfermedades   = pacObj["enferm"]   | paciente.enfermedades;
        paciente.medicacion     = pacObj["medic"]    | paciente.medicacion;
        paciente.contactoNombre = pacObj["c_nom"]    | paciente.contactoNombre;
        paciente.contactoTel    = pacObj["c_tel"]    | paciente.contactoTel;
        paciente.notas          = pacObj["notas"]    | paciente.notas;
        guardarDatos();
      }

      // 2. Actualizar lista de últimas consultas
      JsonArray arrCon = resDoc["ultimas_consultas"].as<JsonArray>();
      if (!arrCon.isNull()) {
        totalConsultas = 0;
        consultaActual = 0;
        for (JsonObject c : arrCon) {
          if (totalConsultas >= MAX_CONSULTAS) break;
          consultas[totalConsultas].fecha       = c["fecha"]       | "";
          consultas[totalConsultas].motivo      = c["motivo"]      | "";
          consultas[totalConsultas].diagnostico = c["diagnostico"] | "";
          consultas[totalConsultas].tratamiento = c["tratamiento"] | "";
          totalConsultas++;
        }
        guardarConsultasEnFlash();
      }

      estadoSync = "OK (" + String(totalConsultas) + " consultas cargadas)";
      if (mostrarEnPantalla) {
        mostrarPantallaProgresoSync("¡Sincronizado!", estadoSync);
        delay(1500);
      }
    } else {
      const char* msgErr = resDoc["msg"] | "Respuesta invalida del servidor";
      estadoSync = String("Error API: ") + msgErr;
      if (mostrarEnPantalla) {
        mostrarPantallaProgresoSync("Error Servidor", estadoSync);
        delay(2500);
      }
    }
  } else {
    estadoSync = "Error HTTP (" + String(codigoHttp) + "). Revisa IP y XAMPP.";
    if (mostrarEnPantalla) {
      mostrarPantallaProgresoSync("Error Red", estadoSync);
      delay(2500);
    }
  }

  http.end();
}

// ============================================================================
// Procesamiento de comandos JSON por cable USB (Web Serial API)
// ============================================================================
void procesarLineaSerial(const String &linea) {
  if (!linea.startsWith("{")) return;

  JsonDocument doc;
  DeserializationError error = deserializeJson(doc, linea);
  if (error) {
    Serial.println("{\"status\":\"ERR\",\"msg\":\"JSON invalido\"}");
    Serial.flush();
    return;
  }

  const char* cmd = doc["cmd"] | "";

  if (strcmp(cmd, "SET_PATIENT") == 0) {
    paciente.nfcId          = doc["nfc_id"]   | paciente.nfcId;
    paciente.nombre         = doc["nombre"]   | paciente.nombre;
    paciente.edad           = doc["edad"]     | paciente.edad;
    paciente.sexo           = doc["sexo"]     | paciente.sexo;
    paciente.sangre         = doc["sangre"]   | paciente.sangre;
    paciente.alergias       = doc["alergias"] | "Ninguna";
    paciente.enfermedades   = doc["enferm"]   | "Ninguna";
    paciente.medicacion     = doc["medic"]    | "Ninguna";
    paciente.contactoNombre = doc["c_nom"]    | "";
    paciente.contactoTel    = doc["c_tel"]    | "";
    paciente.notas          = doc["notas"]    | "";
    paciente.devUid         = doc["dev_uid"]  | paciente.devUid;
    paciente.apiToken       = doc["api_token"]| paciente.apiToken;

    String nuevaUrl = doc["api_url"] | "";
    // Si ya tenías configurada una IP real de LAN, no la sobrescribas con "localhost"
    if (nuevaUrl.length() > 0 && (nuevaUrl.indexOf("localhost") < 0 || paciente.apiUrl.indexOf("localhost") >= 0)) {
      paciente.apiUrl = nuevaUrl;
    }

    guardarDatos();
    Serial.println("{\"status\":\"OK\",\"msg\":\"Ficha medica guardada\"}");
    Serial.flush();

    pantallaActual = 0;
    dibujarPantallaActual();

  } else if (strcmp(cmd, "PHOTO_START") == 0) {
    fotoBytesRecibidos = 0;
    memset(fotoBuffer, 0, FOTO_BYTES);
    Serial.println("{\"status\":\"OK\",\"msg\":\"Iniciando recepcion de foto\"}");
    Serial.flush();

  } else if (strcmp(cmd, "PHOTO_CHUNK") == 0) {
    const char* dataB64 = doc["data"] | "";
    size_t lenB64 = strlen(dataB64);
    size_t bytesDecodificados = 0;

    if (fotoBytesRecibidos < FOTO_BYTES && lenB64 > 0) {
      int res = mbedtls_base64_decode(
        fotoBuffer + fotoBytesRecibidos,
        FOTO_BYTES - fotoBytesRecibidos,
        &bytesDecodificados,
        (const unsigned char*)dataB64,
        lenB64
      );

      if (res == 0) {
        fotoBytesRecibidos += bytesDecodificados;
        Serial.println("{\"status\":\"OK\"}");
        Serial.flush();
      } else {
        Serial.println("{\"status\":\"ERR\",\"msg\":\"Error decodificando Base64\"}");
        Serial.flush();
      }
    } else {
      Serial.println("{\"status\":\"ERR\",\"msg\":\"Buffer de foto lleno o vacio\"}");
      Serial.flush();
    }

  } else if (strcmp(cmd, "PHOTO_END") == 0) {
    if (fotoBytesRecibidos == FOTO_BYTES && guardarFotoEnFlash()) {
      Serial.println("{\"status\":\"OK\",\"msg\":\"Foto 64x64 guardada en LittleFS\"}");
      Serial.flush();

      pantallaActual = 0;
      dibujarPantallaActual();
    } else {
      Serial.println("{\"status\":\"ERR\",\"msg\":\"Tamano de foto incompleto\"}");
      Serial.flush();
    }
  }
}

void leerPuertoSerial() {
  while (Serial.available() > 0) {
    char c = (char)Serial.read();
    if (c == '\n') {
      bufferSerial.trim();
      if (bufferSerial.length() > 0) {
        procesarLineaSerial(bufferSerial);
      }
      bufferSerial = "";
    } else if (c != '\r') {
      bufferSerial += c;
      if (bufferSerial.length() > 4096) {
        bufferSerial = "";
      }
    }
  }
}

// ============================================================================
// Portal Web Local (192.168.4.1) para configurar Wi-Fi y datos
// ============================================================================
String generarPaginaHTML() {
  String html = R"rawliteral(
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>FoloToy - Wi-Fi y Tarjeta Médica</title>
  <style>
    body { font-family: -apple-system, sans-serif; background: #f1f5f9; color: #0f172a; margin: 0; padding: 14px; }
    .card { max-width: 480px; margin: 0 auto 16px; background: #fff; padding: 18px; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
    h2 { margin-top: 0; color: #0284c7; font-size: 19px; }
    h2.rojo { color: #b91c1c; }
    label { display: block; font-size: 13px; font-weight: 600; margin: 10px 0 4px; color: #334155; }
    input { width: 100%; box-sizing: border-box; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 15px; }
    .row { display: flex; gap: 10px; }
    .row > div { flex: 1; }
    .btn { width: 100%; margin-top: 16px; padding: 13px; border: none; border-radius: 8px; font-size: 15px; font-weight: bold; cursor: pointer; color: #fff; }
    .btn-azul { background: #0284c7; }
    .btn-rojo { background: #dc2626; }
    .nota { font-size: 12px; color: #475569; margin: 4px 0 0; }
  </style>
</head>
<body>
  <form action="/guardar" method="POST">
    <div class="card">
      <h2>1. Conexión Wi-Fi y Servidor XAMPP</h2>
      <label>Nombre de tu red Wi-Fi (SSID - solo 2.4 GHz)</label>
      <input type="text" name="wifi_ssid" placeholder="Ej. MiCasa_WiFi" value=")rawliteral" + paciente.wifiSsid + R"rawliteral(">
      <label>Contraseña del Wi-Fi</label>
      <input type="password" name="wifi_pass" placeholder="Contraseña de tu red" value=")rawliteral" + paciente.wifiPass + R"rawliteral(">
      <label>URL API de XAMPP (usa la IP de tu PC, no localhost)</label>
      <input type="text" name="api_url" placeholder="http://192.168.1.75/expediente/api/sincronizar.php" value=")rawliteral" + paciente.apiUrl + R"rawliteral(">
      <p class="nota">Estado actual: )rawliteral" + estadoSync + R"rawliteral(</p>
      <button type="submit" name="accion" value="sincronizar" class="btn btn-azul">Guardar y Sincronizar con XAMPP</button>
    </div>

    <div class="card">
      <h2 class="rojo">2. Edición Rápida de Ficha Médica</h2>
      <label>Nombre completo</label>
      <input type="text" name="nombre" value=")rawliteral" + paciente.nombre + R"rawliteral(" required>
      <div class="row">
        <div>
          <label>Edad</label>
          <input type="text" name="edad" value=")rawliteral" + paciente.edad + R"rawliteral(">
        </div>
        <div>
          <label>Sexo</label>
          <input type="text" name="sexo" value=")rawliteral" + paciente.sexo + R"rawliteral(">
        </div>
        <div>
          <label>Sangre</label>
          <input type="text" name="sangre" value=")rawliteral" + paciente.sangre + R"rawliteral(">
        </div>
      </div>
      <label>Alergias críticas</label>
      <input type="text" name="alergias" value=")rawliteral" + paciente.alergias + R"rawliteral(">
      <label>Enfermedades / Condiciones</label>
      <input type="text" name="enferm" value=")rawliteral" + paciente.enfermedades + R"rawliteral(">
      <label>Medicación actual</label>
      <input type="text" name="medic" value=")rawliteral" + paciente.medicacion + R"rawliteral(">
      <label>Contacto de emergencia</label>
      <input type="text" name="cont_nom" value=")rawliteral" + paciente.contactoNombre + R"rawliteral(">
      <label>Teléfono de emergencia</label>
      <input type="tel" name="cont_tel" value=")rawliteral" + paciente.contactoTel + R"rawliteral(">
      <label>Seguro médico / Notas</label>
      <input type="text" name="notas" value=")rawliteral" + paciente.notas + R"rawliteral(">
      <button type="submit" name="accion" value="guardar" class="btn btn-rojo">Solo Guardar Cambios Locales</button>
    </div>
  </form>
</body>
</html>
)rawliteral";
  return html;
}

void iniciarModoWifi() {
  modoWifi = true;
  WiFi.disconnect(true);
  WiFi.mode(WIFI_AP);
  WiFi.softAP("TarjetaMedica-AI");

  server.on("/", HTTP_GET, []() {
    server.send(200, "text/html", generarPaginaHTML());
  });

  server.on("/guardar", HTTP_POST, []() {
    if (server.hasArg("wifi_ssid")) paciente.wifiSsid = server.arg("wifi_ssid");
    if (server.hasArg("wifi_pass")) paciente.wifiPass = server.arg("wifi_pass");
    if (server.hasArg("api_url"))   paciente.apiUrl   = server.arg("api_url");

    if (server.hasArg("nombre"))    paciente.nombre = server.arg("nombre");
    if (server.hasArg("edad"))      paciente.edad = server.arg("edad");
    if (server.hasArg("sexo"))      paciente.sexo = server.arg("sexo");
    if (server.hasArg("sangre"))    paciente.sangre = server.arg("sangre");
    if (server.hasArg("alergias"))  paciente.alergias = server.arg("alergias");
    if (server.hasArg("enferm"))    paciente.enfermedades = server.arg("enferm");
    if (server.hasArg("medic"))     paciente.medicacion = server.arg("medic");
    if (server.hasArg("cont_nom"))  paciente.contactoNombre = server.arg("cont_nom");
    if (server.hasArg("cont_tel"))  paciente.contactoTel = server.arg("cont_tel");
    if (server.hasArg("notas"))     paciente.notas = server.arg("notas");

    guardarDatos();
    String accion = server.arg("accion");

    if (accion == "sincronizar") {
      server.send(200, "text/html", "<meta charset='UTF-8'><body style='font-family:sans-serif;text-align:center;padding:40px;'><h2>Conectando a Wi-Fi...</h2><p>Mira la pantalla de tu FoloToy para ver el resultado de la sincronización con XAMPP.</p></body>");
      delay(400);
      server.stop();
      WiFi.softAPdisconnect(true);
      modoWifi = false;
      sincronizarConServidor(true);
      pantallaActual = (totalConsultas > 0) ? 3 : 0; // Ir directo a Consultas si descargó datos
      dibujarPantallaActual();
    } else {
      server.send(200, "text/html", "<meta charset='UTF-8'><body style='font-family:sans-serif;text-align:center;padding:40px;'><h2>¡Datos guardados!</h2><p>Mantén presionado [OK] 2 segundos en el dispositivo para volver.</p><a href='/'>Volver</a></body>");
    }
  });

  server.begin();
  dibujarPantallaActual();
}

void detenerModoWifi() {
  server.stop();
  WiFi.softAPdisconnect(true);
  WiFi.mode(WIFI_OFF);
  modoWifi = false;
  pantallaActual = 0;
  dibujarPantallaActual();
}

int leerBoton() {
  uint32_t mv = analogReadMilliVolts(BTN_PIN);
  if (mv < 150)  return 1; // ARRIBA
  if (mv < 447)  return 2; // ABAJO
  if (mv < 1900) return 3; // OK
  return 0;                // NINGUNO
}

void setup() {
  Serial.setRxBufferSize(4096);
  Serial.begin(115200);
  pinMode(BTN_PIN, INPUT);
  pinMode(TFT_BL, OUTPUT);
  digitalWrite(TFT_BL, HIGH);

  Wire.begin(I2C_SDA_PIN, I2C_SCL_PIN);
  actualizarLecturaBateria();

  if (LittleFS.begin(true)) {
    cargarFotoDeFlash();
    cargarConsultasDeFlash();
  }

  SPI.begin(TFT_SCLK, -1, TFT_MOSI, TFT_CS);
  tft.init(240, 320, SPI_MODE0);
  tft.setSPISpeed(40000000);
  initPanelST7789P3();
  tft.invertDisplay(true);
  tft.setRotation(2);

  cargarDatos();

  // Si ya tiene una red Wi-Fi guardada, intentar sincronizar al encender
  if (paciente.wifiSsid.length() > 0 && paciente.apiUrl.length() > 0 && paciente.apiUrl.indexOf("localhost") < 0) {
    sincronizarConServidor(true);
  }

  dibujarPantallaActual();
}

void loop() {
  leerPuertoSerial();

  if (modoWifi) {
    server.handleClient();
  }

  if (millis() - ultimaLecturaBat >= 15000) {
    ultimaLecturaBat = millis();
    int anterior = porcentajeBateria;
    actualizarLecturaBateria();
    if (porcentajeBateria != anterior) {
      dibujarPantallaActual();
    }
  }

  int boton = leerBoton();

  if (boton != 0 && ultimoBoton == 0) {
    tiempoPresionado = millis();
    accionLargaEjecutada = false;
  } else if (boton == 3 && ultimoBoton == 3) {
    if (!accionLargaEjecutada && (millis() - tiempoPresionado >= 2000)) {
      accionLargaEjecutada = true;
      if (modoWifi) {
        detenerModoWifi();
      } else {
        iniciarModoWifi();
      }
    }
  } else if (boton == 0 && ultimoBoton != 0) {
    if (!accionLargaEjecutada && !modoWifi && (millis() - tiempoPresionado > 40)) {
      if (ultimoBoton == 1) { // ARRIBA: pantalla anterior
        pantallaActual = (pantallaActual + TOTAL_PANTALLAS - 1) % TOTAL_PANTALLAS;
        dibujarPantallaActual();
      } else if (ultimoBoton == 2) { // ABAJO: pantalla siguiente
        pantallaActual = (pantallaActual + 1) % TOTAL_PANTALLAS;
        dibujarPantallaActual();
      } else if (ultimoBoton == 3 && pantallaActual == 3 && totalConsultas > 1) {
        // Pulsación corta en OK estando en pantalla 4/4: siguiente consulta
        consultaActual = (consultaActual + 1) % totalConsultas;
        dibujarPantallaActual();
      }
    }
  }

  ultimoBoton = boton;
  delay(15);
}