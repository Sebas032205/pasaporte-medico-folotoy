// ============================================================================
// Monitor Automático de Lector NFC del Consultorio (Web Serial API)
// Ruta: C:\xampp\htdocs\expediente\assets\js\nfc_monitor.js
// ============================================================================

document.addEventListener('DOMContentLoaded', () => {
    const btnConectar = document.getElementById('btnConectarLector');
    const estadoBox   = document.getElementById('estadoLector');

    if (!btnConectar || !estadoBox) return;

    const CLAVE_STORAGE_USB = 'nfc_lector_usb_info';
    const VENDOR_ESP32_C3   = 0x303A; // Identificador USB de Espressif (FoloToy)

    let puertoSerial = null;
    let lectorActivo = false;
    let reader       = null;

    function actualizarEstado(mensajeHTML, tipoAlerta) {
        estadoBox.className = 'alerta ' + tipoAlerta;
        estadoBox.innerHTML = mensajeHTML;
    }

    // Verificar soporte de Web Serial API en el navegador
    if (!('serial' in navigator)) {
        btnConectar.disabled = true;
        actualizarEstado(
            'Tu navegador no soporta <strong>Web Serial API</strong>. Abre este sistema en <strong>Google Chrome</strong> o <strong>Microsoft Edge</strong>.',
            'alerta-error'
        );
        return;
    }

    // Extrae el UID limpio desde una línea enviada por el Arduino Uno + PN532
    function extraerUidDeLinea(linea) {
        const texto = linea.trim();
        if (!texto) return '';

        // Soporta formato JSON: {"nfc_uid":"04:20:E0:DA:E4:24:91"}
        if (texto.startsWith('{')) {
            try {
                const obj = JSON.parse(texto);
                const raw = obj.nfc_uid || obj.uid || '';
                return String(raw).trim().toUpperCase();
            } catch (e) {
                return '';
            }
        }

        // Soporta formato texto: UID:04:20:E0:DA:E4:24:91
        if (texto.toUpperCase().startsWith('UID:')) {
            return texto.substring(4).trim().toUpperCase();
        }

        return '';
    }

    async function cerrarPuertoActual() {
        lectorActivo = false;
        if (reader) {
            try { await reader.cancel(); } catch (e) {}
            try { reader.releaseLock(); } catch (e) {}
            reader = null;
        }
        if (puertoSerial) {
            try { await puertoSerial.close(); } catch (e) {}
            puertoSerial = null;
        }
        btnConectar.textContent = 'Conectar Lector NFC (USB)';
        btnConectar.className = 'btn btn-peligro';
    }

    async function leerBucleSerial() {
        const decoder = new TextDecoderStream();
        const inputDone = puertoSerial.readable.pipeTo(decoder.writable);
        reader = decoder.readable.getReader();

        let buffer = '';

        try {
            while (lectorActivo) {
                const { value, done } = await reader.read();
                if (done) break;
                if (value) {
                    buffer += value;
                    const lineas = buffer.split(/\r?\n/);
                    // Conservar el último fragmento si aún no termina en salto de línea
                    buffer = lineas.pop();

                    for (const linea of lineas) {
                        const uid = extraerUidDeLinea(linea);
                        if (uid !== '') {
                            actualizarEstado(
                                `<strong>¡Tarjeta NFC detectada!</strong> UID: <code>${uid}</code>. Abriendo ficha de emergencia...`,
                                'alerta-exito'
                            );
                            // Redirigir automáticamente al expediente en modo emergencia
                            window.location.href = '/expediente/pacientes/ver.php?nfc=' + encodeURIComponent(uid) + '&emergencia=1';
                            return;
                        }
                    }
                }
            }
        } catch (error) {
            if (lectorActivo) {
                await cerrarPuertoActual();
                actualizarEstado(
                    'Se perdió la conexión con el lector NFC. Esperando reconexión automática...',
                    'alerta-advertencia'
                );
            }
        } finally {
            if (reader) {
                try { reader.releaseLock(); } catch (e) {}
            }
            await inputDone.catch(() => {});
        }
    }

    // Abre el puerto elegido o detectado y comienza la escucha continua
    async function abrirYEscucharPuerto(puerto, esAutomatico = false) {
        if (lectorActivo) return;

        await puerto.open({ baudRate: 115200 });
        puertoSerial = puerto;
        lectorActivo = true;

        // Guardar la huella USB del lector NFC para identificarlo automáticamente en futuras visitas
        const info = puertoSerial.getInfo();
        if (info && info.usbVendorId) {
            localStorage.setItem(CLAVE_STORAGE_USB, JSON.stringify({
                usbVendorId: info.usbVendorId,
                usbProductId: info.usbProductId || null
            }));
        }

        btnConectar.textContent = 'Lector Activo (Cambiar / Desconectar)';
        btnConectar.className = 'btn btn-secundario';

        const etiquetaModo = esAutomatico ? 'Conectado automáticamente' : 'Conectado';
        actualizarEstado(
            `Estado del lector: <strong>${etiquetaModo} (115200 baudios)</strong>. Acerca el FoloToy al módulo PN532...`,
            'alerta-exito'
        );

        leerBucleSerial();
    }

    // Busca entre los puertos USB ya autorizados por el navegador sin mostrar ventana
    async function intentarConexionAutomatica() {
        if (lectorActivo) return;

        try {
            const puertos = await navigator.serial.getPorts();
            if (puertos.length === 0) {
                actualizarEstado(
                    'Estado del lector: <strong>Sin permiso guardado</strong>. Haz clic una sola vez en <em>Conectar Lector NFC (USB)</em> para vincular tu Arduino Uno.',
                    'alerta-advertencia'
                );
                return;
            }

            let puertoElegido = null;
            let infoGuardada = null;

            try {
                const raw = localStorage.getItem(CLAVE_STORAGE_USB);
                if (raw) infoGuardada = JSON.parse(raw);
            } catch (e) {}

            // 1. Buscar coincidencia exacta con el Arduino Uno guardado previamente
            if (infoGuardada && infoGuardada.usbVendorId) {
                puertoElegido = puertos.find(p => {
                    const info = p.getInfo();
                    return info.usbVendorId === infoGuardada.usbVendorId &&
                           (!infoGuardada.usbProductId || info.usbProductId === infoGuardada.usbProductId);
                }) || null;
            }

            // 2. Si aún no hay huella guardada, elegir cualquier puerto autorizado que NO sea el FoloToy (0x303A)
            if (!puertoElegido) {
                puertoElegido = puertos.find(p => p.getInfo().usbVendorId !== VENDOR_ESP32_C3) || null;
            }

            if (!puertoElegido) {
                actualizarEstado(
                    'Estado del lector: <strong>Desconectado</strong>. Conecta tu Arduino Uno o selecciónalo una vez en el botón rojo.',
                    'alerta-advertencia'
                );
                return;
            }

            await abrirYEscucharPuerto(puertoElegido, true);
        } catch (error) {
            actualizarEstado(
                'Lector detectado pero el puerto está ocupado (cierra Arduino IDE si está abierto). Reintentando al reconectar...',
                'alerta-advertencia'
            );
        }
    }

    // Reconexión automática si desconectas y vuelves a conectar el cable USB del Arduino
    navigator.serial.addEventListener('connect', () => {
        setTimeout(() => intentarConexionAutomatica(), 300);
    });

    navigator.serial.addEventListener('disconnect', async (evento) => {
        if (puertoSerial && evento.target === puertoSerial) {
            await cerrarPuertoActual();
            actualizarEstado(
                'Cable USB del lector desconectado. Se reconectará automáticamente al volverlo a enchufar.',
                'alerta-advertencia'
            );
        }
    });

    // Botón manual (solo necesario la primera vez o si cambias de placa Arduino)
    btnConectar.addEventListener('click', async () => {
        if (lectorActivo) {
            await cerrarPuertoActual();
            localStorage.removeItem(CLAVE_STORAGE_USB);
            actualizarEstado(
                'Lector desconectado manualmente. Haz clic en <strong>Conectar Lector NFC (USB)</strong> para volver a vincularlo.',
                'alerta-advertencia'
            );
            return;
        }

        try {
            const puertoSeleccionado = await navigator.serial.requestPort();
            await abrirYEscucharPuerto(puertoSeleccionado, false);
        } catch (error) {
            actualizarEstado(
                'No se pudo abrir el puerto USB del lector: ' + error.message,
                'alerta-error'
            );
        }
    });

    // Iniciar detección automática en cuanto carga la página
    intentarConexionAutomatica();
});