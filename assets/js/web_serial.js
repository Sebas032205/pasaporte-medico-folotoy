// ============================================================================
// Comunicación Web Serial USB con FoloToy AI Passport (Ficha + Foto RGB565)
// Ruta: C:\xampp\htdocs\expediente\assets\js\web_serial.js
// ============================================================================

document.addEventListener('DOMContentLoaded', () => {
    const btnConectar    = document.getElementById('btnConectarFolotoy');
    const btnEnviar      = document.getElementById('btnEnviarDatos');
    const consola        = document.getElementById('consolaSerial');
    const barraProgreso  = document.getElementById('barraProgreso');
    const canvas         = document.getElementById('canvasMiniatura');
    const selectDisp     = document.getElementById('selectDispositivo');
    const inputApiUrl    = document.getElementById('inputApiUrl');

    if (!btnConectar || !window.PACIENTE_FOLOTOY) return;

    const paciente = window.PACIENTE_FOLOTOY;
    let puerto     = null;
    let writer     = null;
    let reader     = null;
    let tieneFoto  = false;
    let base64Foto = '';

    function log(texto) {
        const hora = new Date().toLocaleTimeString();
        consola.textContent += `\n[${hora}] ${texto}`;
        consola.scrollTop = consola.scrollHeight;
    }

    function setProgreso(porcentaje) {
        barraProgreso.style.width = Math.min(100, Math.max(0, porcentaje)) + '%';
    }

    // Convierte el contenido del canvas 64x64 a formato RGB565 (uint16_t Little-Endian) en Base64
    function prepararMiniaturaRGB565() {
        const ctx = canvas.getContext('2d');
        const imgData = ctx.getImageData(0, 0, 64, 64).data;
        const totalPixeles = 64 * 64; // 4096 píxeles
        const bufferBytes = new Uint8Array(totalPixeles * 2); // 8192 bytes

        for (let i = 0; i < totalPixeles; i++) {
            const r = imgData[i * 4];
            const g = imgData[i * 4 + 1];
            const b = imgData[i * 4 + 2];

            // Conversión estándar de RGB888 (24 bits) a RGB565 (16 bits)
            const rgb565 = ((r & 0xF8) << 8) | ((g & 0xFC) << 3) | (b >> 3);

            // Almacenar en Little-Endian para lectura directa en ESP32-C3
            bufferBytes[i * 2]     = rgb565 & 0xFF;
            bufferBytes[i * 2 + 1] = (rgb565 >> 8) & 0xFF;
        }

        // Convertir Uint8Array a Base64
        let binario = '';
        for (let i = 0; i < bufferBytes.length; i++) {
            binario += String.fromCharCode(bufferBytes[i]);
        }
        base64Foto = btoa(binario);
        tieneFoto = true;
        log(`Miniatura 64x64 lista (${bufferBytes.length} bytes RGB565).`);
    }

    // Cargar y recortar al centro la foto del paciente en el canvas 64x64
    if (paciente.foto_url) {
        const img = new Image();
        img.onload = () => {
            const ctx = canvas.getContext('2d');
            const lado = Math.min(img.width, img.height);
            const sx = (img.width - lado) / 2;
            const sy = (img.height - lado) / 2;
            ctx.drawImage(img, sx, sy, lado, lado, 0, 0, 64, 64);
            prepararMiniaturaRGB565();
        };
        img.onerror = () => {
            log('Aviso: No se pudo cargar la imagen para miniatura; se enviarán solo los datos de texto.');
        };
        img.src = paciente.foto_url;
    } else {
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#1e293b';
        ctx.fillRect(0, 0, 64, 64);
        ctx.fillStyle = '#38bdf8';
        ctx.font = 'bold 28px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText((paciente.nombre || 'P').charAt(0).toUpperCase(), 32, 34);
        log('Paciente sin fotografía: se enviará ficha de texto.');
    }

    // Envía una línea JSON al FoloToy en paquetes de 64 bytes y espera {"status":"OK"}
    async function enviarComandoYEsperarAck(objetoJson, timeoutMs = 5000) {
        const lineaEnvio = JSON.stringify(objetoJson) + '\n';
        const encoder = new TextEncoder();
        const bytes = encoder.encode(lineaEnvio);

        // Enviar en bloques de 64 bytes para no saturar el buffer USB CDC del ESP32-C3
        const paso = 64;
        for (let offset = 0; offset < bytes.length; offset += paso) {
            await writer.write(bytes.slice(offset, offset + paso));
            await new Promise(r => setTimeout(r, 5));
        }

        const decoder = new TextDecoder();
        let respuestaAcumulada = '';
        const inicio = Date.now();

        while (Date.now() - inicio < timeoutMs) {
            let timerId;
            const promesaLectura = reader.read();
            const promesaTiempo = new Promise((_, reject) => {
                timerId = setTimeout(
                    () => reject(new Error('Tiempo de espera agotado (Timeout) esperando respuesta del FoloToy')),
                    timeoutMs - (Date.now() - inicio)
                );
            });

            const { value, done } = await Promise.race([promesaLectura, promesaTiempo]);
            clearTimeout(timerId);

            if (done) throw new Error('El puerto serial se cerró inesperadamente.');

            if (value) {
                respuestaAcumulada += decoder.decode(value, { stream: true });
                const lineas = respuestaAcumulada.split(/\r?\n/);
                respuestaAcumulada = lineas.pop();

                for (const l of lineas) {
                    const limpia = l.trim();
                    if (!limpia.startsWith('{')) continue;
                    try {
                        const resp = JSON.parse(limpia);
                        if (resp.status === 'OK') {
                            return resp;
                        } else if (resp.status === 'ERR') {
                            throw new Error(resp.msg || 'Error reportado por el dispositivo');
                        }
                    } catch (e) {
                        if (e.message && !e.message.includes('JSON')) throw e;
                    }
                }
            }
        }
        throw new Error('No se recibió confirmación (ACK) del FoloToy.');
    }

    if (!('serial' in navigator)) {
        btnConectar.disabled = true;
        log('ERROR: Usa Google Chrome o Microsoft Edge para acceder a Web Serial API.');
        return;
    }

    btnConectar.addEventListener('click', async () => {
        try {
            puerto = await navigator.serial.requestPort();
            await puerto.open({ baudRate: 115200 });

            // Activar señal DTR para que el USB nativo del ESP32-C3 envíe respuestas de vuelta
            await puerto.setSignals({ dataTerminalReady: true, requestToSend: false });
            await new Promise(resolve => setTimeout(resolve, 250));

            writer = puerto.writable.getWriter();
            reader = puerto.readable.getReader();

            btnConectar.disabled = true;
            btnConectar.textContent = 'FoloToy Conectado (USB)';
            btnEnviar.disabled = false;
            setProgreso(10);
            log('Puerto USB conectado correctamente a 115200 baudios (DTR activo).');
        } catch (error) {
            log('Error al conectar puerto USB: ' + error.message);
        }
    });

    btnEnviar.addEventListener('click', async () => {
        if (!writer || !reader) return;

        btnEnviar.disabled = true;
        setProgreso(15);

        try {
            const opcionDisp = selectDisp.options[selectDisp.selectedIndex];
            const apiToken   = opcionDisp ? opcionDisp.value : '';
            const deviceUid  = opcionDisp ? opcionDisp.getAttribute('data-uid') : 'FT-PASSPORT-01';
            const apiUrl     = inputApiUrl.value.trim();

            // 1. Enviar datos médicos y configuración de sincronización
            log('Enviando ficha médica y configuración de sincronización...');
            const payloadDatos = {
                cmd:        'SET_PATIENT',
                nfc_id:     paciente.nfc_id,
                nombre:     paciente.nombre,
                edad:       paciente.edad,
                sexo:       paciente.sexo,
                sangre:     paciente.sangre,
                alergias:   paciente.alergias,
                enferm:     paciente.enferm,
                medic:      paciente.medic,
                c_nom:      paciente.c_nom,
                c_tel:      paciente.c_tel,
                notas:      paciente.notas,
                dev_uid:    deviceUid,
                api_token:  apiToken,
                api_url:    apiUrl
            };

            const respDatos = await enviarComandoYEsperarAck(payloadDatos);
            log('FoloToy respondió: ' + (respDatos.msg || 'Ficha guardada'));
            setProgreso(40);

            // 2. Enviar fotografía miniatura en fragmentos de 512 caracteres Base64
            if (tieneFoto && base64Foto.length > 0) {
                log('Iniciando transferencia de fotografía miniatura (64x64 RGB565)...');
                await enviarComandoYEsperarAck({
                    cmd:  'PHOTO_START',
                    w:    64,
                    h:    64,
                    size: 8192
                });

                const tamanoChunk = 512;
                const totalChunks = Math.ceil(base64Foto.length / tamanoChunk);

                for (let i = 0; i < totalChunks; i++) {
                    const fragmento = base64Foto.slice(i * tamanoChunk, (i + 1) * tamanoChunk);
                    await enviarComandoYEsperarAck({
                        cmd:  'PHOTO_CHUNK',
                        idx:  i,
                        data: fragmento
                    });

                    const avance = 40 + Math.round(((i + 1) / totalChunks) * 55);
                    setProgreso(avance);
                }

                const respFoto = await enviarComandoYEsperarAck({ cmd: 'PHOTO_END' });
                log('FoloToy respondió: ' + (respFoto.msg || 'Foto guardada en memoria'));
            }

            setProgreso(100);
            log('¡COMPLETADO! El dispositivo ya tiene los datos actualizados.');
        } catch (error) {
            log('ERROR durante el envío: ' + error.message);
            log('Verifica que el FoloToy tenga cargado el firmware de la Fase 2 (debe mostrar 1/4 en pantalla).');
        } finally {
            btnEnviar.disabled = false;
        }
    });
});