// ============================================================================
// Monitor de Lector NFC del Consultorio mediante Web Serial API (Chrome/Edge)
// Ruta: C:\xampp\htdocs\expediente\assets\js\nfc_monitor.js
// ============================================================================

document.addEventListener('DOMContentLoaded', () => {
    const btnConectar = document.getElementById('btnConectarLector');
    const estadoBox   = document.getElementById('estadoLector');

    if (!btnConectar || !estadoBox) return;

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

    // Extrae el UID limpio desde una línea enviada por el ESP32 lector
    function extraerUidDeLinea(linea) {
        const texto = linea.trim();
        if (!texto) return '';

        // Soporta formato JSON: {"nfc_uid":"04:A2:3B:1C"}
        if (texto.startsWith('{')) {
            try {
                const obj = JSON.parse(texto);
                const raw = obj.nfc_uid || obj.uid || '';
                return String(raw).trim().toUpperCase();
            } catch (e) {
                return '';
            }
        }

        // Soporta formato texto: UID:04:A2:3B:1C
        if (texto.toUpperCase().startsWith('UID:')) {
            return texto.substring(4).trim().toUpperCase();
        }

        return '';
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
                actualizarEstado(
                    'Se perdió la conexión con el lector NFC: ' + error.message,
                    'alerta-error'
                );
            }
        } finally {
            if (reader) {
                try { reader.releaseLock(); } catch (e) {}
            }
            await inputDone.catch(() => {});
        }
    }

    btnConectar.addEventListener('click', async () => {
        if (lectorActivo) {
            // Desconectar manualmente
            lectorActivo = false;
            if (reader) {
                try { await reader.cancel(); } catch (e) {}
            }
            if (puertoSerial) {
                try { await puertoSerial.close(); } catch (e) {}
                puertoSerial = null;
            }
            btnConectar.textContent = 'Conectar Lector NFC (USB)';
            btnConectar.className = 'btn btn-peligro';
            actualizarEstado('Estado del lector: <strong>Desconectado</strong>.', 'alerta-advertencia');
            return;
        }

        try {
            puertoSerial = await navigator.serial.requestPort();
            await puertoSerial.open({ baudRate: 115200 });

            lectorActivo = true;
            btnConectar.textContent = 'Desconectar Lector NFC';
            btnConectar.className = 'btn btn-secundario';
            actualizarEstado(
                'Estado del lector: <strong>Conectado y escuchando (115200 baudios)</strong>. Acerca un FoloToy al módulo PN532...',
                'alerta-exito'
            );

            leerBucleSerial();
        } catch (error) {
            actualizarEstado(
                'No se pudo abrir el puerto USB del lector: ' + error.message,
                'alerta-error'
            );
        }
    });
});