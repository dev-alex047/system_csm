/* ==========================================
   SERVICIO DE IMPRESIÓN TÉRMICA - SM CORP
========================================== */

const CSM_PRINT_WINDOWS = /Win/i.test(
    navigator.userAgentData?.platform ||
    navigator.platform ||
    ""
);

const CSM_PLUGIN_IMPRESION = CSM_PRINT_WINDOWS
    ? "http://localhost:8765"
    : "http://localhost:8000";

const CSM_SERIAL_IMPRESION = "";

const CSM_COMANDOS_IMPRESION = {

    INICIAR: "Iniciar",
    ESCRIBIR: "EscribirTexto",

    CORTE: "Corte",
    CORTE_PARCIAL: "CorteParcial",

    ALINEACION: "EstablecerAlineacion",
    TAMANO_FUENTE: "EstablecerTamañoFuente",
    FUENTE: "EstablecerFuente",
    ENFASIS: "EstablecerEnfatizado",

    AVANCE: "Feed",

    QR: "ImprimirCodigoQr",
    IMAGEN: "ImprimirImagenEnBase64",

    PULSO: "Pulso",

    IZQUIERDA: 0,
    CENTRO: 1,
    DERECHA: 2,

    FUENTE_A: 0,
    FUENTE_B: 1

};

/* ==========================================
   OPERACIONES DE IMPRESIÓN
========================================== */

class OperacionTicket {

    constructor(nombre, argumentos = []) {

        if (
            typeof nombre !== "string" ||
            !nombre.trim() ||
            !Array.isArray(argumentos)
        ) {

            throw new Error(
                "La operación de impresión no es válida."
            );

        }

        this.nombre = nombre;
        this.argumentos = argumentos;

    }

}

/* ==========================================
   CONTROLADOR DE IMPRESORAS
========================================== */

class Impresora {

    constructor() {

        this.operaciones = [];
        this.enviando = false;

    }

    // COMUNICACIÓN CON EL SERVICIO LOCAL

        static peticion(ruta, datos = null, tiempo = 15000) {

        return new Promise(function(resolve, reject) {

            $.ajax({

                url: CSM_PLUGIN_IMPRESION + ruta,
                type: datos === null ? "GET" : "POST",
                dataType: "json",

                data: datos === null
                    ? undefined
                    : JSON.stringify(datos),

                processData: false,

                contentType: datos === null
                    ? false
                    : CSM_PRINT_WINDOWS
                        ? "application/json; charset=UTF-8"
                        : "text/plain; charset=UTF-8",

                headers: CSM_PRINT_WINDOWS && datos !== null
                    ? {"X-SMCorp-Print": "1"}
                    : {},

                crossDomain: true,
                global: false,
                cache: false,
                timeout: tiempo,

                xhrFields: {
                    withCredentials: false
                }

            }).done(function(respuesta) {

                resolve(respuesta);

            }).fail(function(xhr, estado) {

                let mensaje = "";

                if (estado === "timeout") {

                    mensaje = "El servicio de impresión excedió " +
                        "el tiempo de respuesta.";

                } else if (estado === "abort") {

                    mensaje = "La solicitud de impresión fue cancelada.";

                } else if (xhr.status === 0) {

                    mensaje = CSM_PRINT_WINDOWS
                        ? "No se pudo conectar con SM Corp Print. " +
                            "Verifica que esté abierto y que Chrome tenga permiso de acceso local."
                        : "No se pudo conectar con el servicio local. " +
                            "Verifica que esté abierto y tenga los permisos necesarios.";

                } else if (estado === "parsererror") {

                    mensaje = "El servicio devolvió una respuesta inválida.";

                } else {

                    mensaje = xhr.responseJSON?.message ||
                        "Error HTTP del servicio de impresión: " +
                        xhr.status + ".";

                }

                const error = new Error(mensaje);

                if (
                    CSM_PRINT_WINDOWS &&
                    xhr.responseJSON?.sinEnvio === true
                ) {

                    error.sinEnvio = true;

                }

                reject(error);

            });

        });

    }

        // IDENTIFICAR EL SERVICIO SM CORP PRINT

    static async verificarServicioPropio() {

        try {

            const salud = await Impresora.peticion(
                "/salud", null, 10000
            );

            if (
                salud?.ok !== true ||
                salud.servicio !== "SM Corp Print" ||
                salud.api !== 1
            ) {

                throw new Error(
                    "El servicio no es SM Corp Print o su versión es incompatible."
                );

            }

            return salud;

        } catch (error) {

            error.sinEnvio = true;
            throw error;

        }

    }

    // CONSULTAR IMPRESORAS DISPONIBLES

    static async obtenerImpresoras() {

        if (CSM_PRINT_WINDOWS) {

            await Impresora.verificarServicioPropio();

        }

        const respuesta = await Impresora.peticion(
            "/impresoras"
        );

        if (!Array.isArray(respuesta)) {

            throw new Error(
                "El servicio devolvió una lista inválida de impresoras."
            );

        }

        const impresoras = new Map();

        respuesta.forEach(function(item) {

            // IMPRESORAS INSTALADAS EN EL SISTEMA

            if (typeof item === "string" && item.trim()) {

                impresoras.set(item, {
                    id: item,
                    nombre: item,
                    tipo: "SISTEMA"
                });

                return;

            }

            // IMPRESORAS BLUETOOTH

            if (
                item &&
                typeof item.mac === "string" &&
                /^([A-F0-9]{2}:){5}[A-F0-9]{2}$/i.test(item.mac)
            ) {

                const mac = item.mac.toUpperCase();

                impresoras.set(mac, {
                    id: mac,
                    nombre: String(
                        item.name || "Impresora Bluetooth"
                    ),
                    tipo: "BLUETOOTH"
                });

            }

        });

        return Array.from(impresoras.values());

    }

    // AGREGAR OPERACIONES

    agregar(nombre, ...argumentos) {

        this.operaciones.push(
            new OperacionTicket(nombre, argumentos)
        );

        return this;

    }

    // INICIALIZAR IMPRESORA

    iniciar() {

        return this.agregar(
            CSM_COMANDOS_IMPRESION.INICIAR
        );

    }

    // ESCRIBIR TEXTO

    escribir(texto) {

        return this.agregar(
            CSM_COMANDOS_IMPRESION.ESCRIBIR,
            String(texto ?? "")
        );

    }

    escribirLinea(texto = "") {

        return this.escribir(
            String(texto) + "\n"
        );

    }

    // ESTABLECER ALINEACIÓN

    alinear(alineacion) {

        if (![0, 1, 2].includes(alineacion)) {

            throw new Error(
                "La alineación no es válida."
            );

        }

        return this.agregar(
            CSM_COMANDOS_IMPRESION.ALINEACION,
            alineacion
        );

    }

    // ESTABLECER FUENTE

    fuente(fuente) {

        if (![0, 1].includes(fuente)) {

            throw new Error(
                "La fuente no es válida."
            );

        }

        return this.agregar(
            CSM_COMANDOS_IMPRESION.FUENTE,
            fuente
        );

    }

    // ESTABLECER TAMAÑO DE FUENTE

    tamanoFuente(ancho = 1, alto = 1) {

        if (
            !Number.isInteger(ancho) ||
            !Number.isInteger(alto) ||
            ancho < 1 ||
            ancho > 8 ||
            alto < 1 ||
            alto > 8
        ) {

            throw new Error(
                "El tamaño de fuente no es válido."
            );

        }

        return this.agregar(
            CSM_COMANDOS_IMPRESION.TAMANO_FUENTE,
            ancho,
            alto
        );

    }

    // ACTIVAR O DESACTIVAR NEGRITA

    enfatizar(activo = true) {

        if (typeof activo !== "boolean") {

            throw new Error(
                "El valor de énfasis no es válido."
            );

        }

        return this.agregar(
            CSM_COMANDOS_IMPRESION.ENFASIS,
            activo
        );

    }

    // AVANZAR PAPEL

    avanzar(lineas = 1) {

        if (
            !Number.isInteger(lineas) ||
            lineas < 1 ||
            lineas > 255
        ) {

            throw new Error(
                "La cantidad de líneas no es válida."
            );

        }

        return this.agregar(
            CSM_COMANDOS_IMPRESION.AVANCE,
            lineas
        );

    }

    // IMPRIMIR CÓDIGO QR

    qr(contenido, ancho = 200, correccion = 1, algoritmo = 0) {

        if (
            typeof contenido !== "string" ||
            !contenido.trim() ||
            !Number.isInteger(ancho) ||
            ancho <= 0 ||
            ![0, 1, 2, 3].includes(correccion) ||
            ![0, 1, 2].includes(algoritmo)
        ) {

            throw new Error(
                "La configuración del código QR no es válida."
            );

        }

        return this.agregar(
            CSM_COMANDOS_IMPRESION.QR,
            contenido,
            ancho,
            correccion,
            algoritmo
        );

    }

    // IMPRIMIR IMAGEN O LOGOTIPO

    imagen(base64, ancho = 112, algoritmo = 0, dithering = false) {

        if (
            typeof base64 !== "string" ||
            !base64.trim() ||
            !Number.isInteger(ancho) ||
            ancho <= 0 ||
            ![0, 1, 2].includes(algoritmo) ||
            typeof dithering !== "boolean"
        ) {

            throw new Error(
                "La configuración de la imagen no es válida."
            );

        }

        return this.agregar(
            CSM_COMANDOS_IMPRESION.IMAGEN,
            base64,
            ancho,
            algoritmo,
            dithering
        );

    }

    // CORTE COMPLETO

corte(lineas = 1) {

    if (
        !Number.isInteger(lineas) ||
        lineas < 0 ||
        lineas > 255
    ) {

        throw new Error(
            "El avance para el corte no es válido."
        );

    }

    return this.agregar(
        CSM_COMANDOS_IMPRESION.CORTE,
        lineas
    );

}

    // CORTE PARCIAL

    corteParcial() {

        return this.agregar(
            CSM_COMANDOS_IMPRESION.CORTE_PARCIAL
        );

    }

    // APERTURA DEL CAJÓN DE DINERO

    abrirCajon() {

        return this.agregar(
            CSM_COMANDOS_IMPRESION.PULSO,
            48,
            60,
            120
        );

    }

    // ENVIAR OPERACIONES AL SERVICIO

        // ENVIAR OPERACIONES AL SERVICIO

    static async imprimir(impresora, operaciones) {

        if (
            typeof impresora !== "string" ||
            !impresora.trim()
        ) {

            throw new Error(
                "Selecciona una impresora válida."
            );

        }

        if (
            !Array.isArray(operaciones) ||
            !operaciones.length ||
            !operaciones.every(function(operacion) {

                return operacion &&
                    typeof operacion.nombre === "string" &&
                    operacion.nombre.trim() !== "" &&
                    Array.isArray(operacion.argumentos);

            })
        ) {

            throw new Error(
                "Las operaciones de impresión no son válidas."
            );

        }

        let datos;

        if (CSM_PRINT_WINDOWS) {

            try {

                // GENERAR COMANDOS ESC/POS

                const bytes = await ImpresoraDirecta.codificar(
                    operaciones
                );

                // CONVERTIR LOS COMANDOS A BASE64

                let binario = "";

                for (let i = 0; i < bytes.length; i += 8192) {

                    binario += String.fromCharCode(
                        ...bytes.subarray(i, i + 8192)
                    );

                }

                datos = {
                    nombreImpresora: impresora,
                    datosBase64: btoa(binario)
                };

                // VERIFICAR EL SERVICIO LOCAL

                await Impresora.verificarServicioPropio();

            } catch (error) {

                error.sinEnvio = true;
                throw error;

            }

        } else {

            // COMPATIBILIDAD CON EL SERVICIO ANTERIOR

            datos = {
                serial: CSM_SERIAL_IMPRESION,
                nombreImpresora: impresora,
                operaciones: operaciones
            };

        }

        // ENVIAR EL TRABAJO DE IMPRESIÓN

        const respuesta = await Impresora.peticion(
            "/imprimir",
            datos,
            90000
        );

        if (
            !respuesta ||
            respuesta.ok !== true ||
            (CSM_PRINT_WINDOWS && (
                !Number.isSafeInteger(respuesta.jobId) ||
                respuesta.jobId <= 0
            ))
        ) {

            const error = new Error(
                typeof respuesta?.message === "string"
                    ? respuesta.message
                    : "El servicio no confirmó el envío del ticket."
            );

            if (
                CSM_PRINT_WINDOWS &&
                respuesta?.sinEnvio === true
            ) {

                error.sinEnvio = true;

            }

            throw error;

        }

        return respuesta;

    }

    // IMPRIMIR EN LA IMPRESORA SELECCIONADA

    async imprimirEnImpresora(nombreImpresora) {

        if (this.enviando) {

            throw new Error(
                "Ya existe una impresión en proceso."
            );

        }

        this.enviando = true;

        try {

            return await Impresora.imprimir(
                nombreImpresora,
                this.operaciones
            );

        } finally {

            this.enviando = false;

        }

    }

}

/* ==========================================
   IMPRESIÓN DIRECTA DESDE EL NAVEGADOR
========================================== */

class ImpresoraDirecta {

    static disponible(modo) {

        return window.isSecureContext && (
            modo === "SERIAL" ? Boolean(navigator.serial) :
            modo === "USB" ? Boolean(navigator.usb) : false
        );

    }

    // SELECCIONAR IMPRESORA

    static async seleccionar(modo) {

        if (!this.disponible(modo)) {

            throw new Error(
                "Esta conexión requiere HTTPS y un navegador compatible."
            );

        }

        const equipo = modo === "SERIAL"
            ? await navigator.serial.requestPort()
            : await navigator.usb.requestDevice({
                filters: [{classCode: 7}]
            });

        // COMPROBAR ACCESO REAL AL DISPOSITIVO USB

        if (modo === "USB") {

            await this.comprobarUSB(equipo);

        }

        return {modo, equipo};

    }

    // IDENTIFICAR EL DISPOSITIVO

    static firma(dispositivo) {

        if (!dispositivo?.equipo) return null;

        const equipo = dispositivo.equipo;

        if (dispositivo.modo === "SERIAL") {

            const info = equipo.getInfo();

            const datos = [
                info.usbVendorId ?? null,
                info.usbProductId ?? null,
                info.bluetoothServiceClassId ?? null
            ];

            if (datos.every(valor => valor === null)) {
                return null;
            }

            return JSON.stringify(datos);

        }

        if (dispositivo.modo === "USB") {

            if (!equipo.serialNumber) return null;

            return JSON.stringify([
                equipo.vendorId,
                equipo.productId,
                equipo.serialNumber
            ]);

        }

        return null;

    }

    // RECUPERAR IMPRESORA AUTORIZADA

    static async recuperar(config) {

        if (
            !config ||
            !config.firma ||
            !this.disponible(config.modo)
        ) return null;

        try {

            if (config.modo === "SERIAL") {

                const puertos = await navigator.serial.getPorts();

                if (
                    puertos.length !== 1 ||
                    puertos[0].connected === false
                ) return null;

                const dispositivo = {
                    modo: "SERIAL",
                    equipo: puertos[0]
                };

                return this.firma(dispositivo) === config.firma
                    ? dispositivo
                    : null;

            }

            if (config.modo === "USB") {

                const equipos = await navigator.usb.getDevices();

                const candidatos = equipos
                    .map(equipo => ({
                        modo: "USB",
                        equipo
                    }))
                    .filter(d =>
                        this.firma(d) === config.firma
                    );

                return candidatos.length === 1
                    ? candidatos[0]
                    : null;

            }

        } catch (error) {

            console.warn(
                "No se pudo recuperar la impresora:",
                error
            );

        }

        return null;

    }

    // CONVERTIR IMÁGENES A FORMATO ESC/POS

    static async raster(base64, ancho) {

        const datos = Uint8Array.from(
            atob(base64),
            c => c.charCodeAt(0)
        );

        const imagen = await createImageBitmap(
            new Blob([datos])
        );

        try {

            const w = Math.ceil(ancho / 8) * 8;

            const h = Math.max(
                1,
                Math.round(imagen.height * ancho / imagen.width)
            );

            if (w > 576 || h > 2048) {

                throw new Error(
                    "La imagen excede el tamaño permitido."
                );

            }

            const canvas = document.createElement("canvas");

            canvas.width = w;
            canvas.height = h;

            const ctx = canvas.getContext("2d");

            ctx.fillStyle = "#fff";
            ctx.fillRect(0, 0, w, h);
            ctx.imageSmoothingEnabled = false;

            ctx.drawImage(imagen, 0, 0, ancho, h);

            const rgba = ctx.getImageData(0, 0, w, h).data;
            const stride = w / 8;
            const bloques = [];

            for (let y = 0; y < h; y += 128) {

                const filas = Math.min(128, h - y);

                const b = new Uint8Array(
                    8 + stride * filas
                );

                b.set([
                    0x1D, 0x76, 0x30, 0,
                    stride & 255, stride >> 8,
                    filas & 255, filas >> 8
                ]);

                for (let r = 0; r < filas; r++) {

                    for (let x = 0; x < w; x++) {

                        const i = ((y + r) * w + x) * 4;

                        const gris = rgba[i] * 0.299 +
                            rgba[i + 1] * 0.587 +
                            rgba[i + 2] * 0.114;

                        if (gris < 128) {

                            b[8 + r * stride + (x >> 3)] |=
                                0x80 >> (x & 7);

                        }

                    }

                }

                bloques.push(b);

            }

            return bloques;

        } finally {

            imagen.close();

        }

    }

    // GENERAR COMANDOS BINARIOS ESC/POS

    static async codificar(operaciones) {

        const C = CSM_COMANDOS_IMPRESION;
        const partes = [];

        const agregar = (...bytes) => {

            partes.push(
                Uint8Array.of(...bytes)
            );

        };

        for (const op of operaciones) {

            const a = op.argumentos;

            switch (op.nombre) {

                case C.INICIAR:

                    agregar(0x1B, 0x40);
                    break;

                case C.ESCRIBIR:

                    if (/[^\x20-\x7E\n]/.test(a[0])) {

                        throw new Error(
                            "Texto no compatible con impresión directa."
                        );

                    }

                    partes.push(
                        new TextEncoder().encode(a[0])
                    );

                    break;

                case C.ALINEACION:

                    agregar(0x1B, 0x61, a[0]);
                    break;

                case C.FUENTE:

                    agregar(0x1B, 0x4D, a[0]);
                    break;

                case C.ENFASIS:

                    agregar(0x1B, 0x45, a[0] ? 1 : 0);
                    break;

                case C.TAMANO_FUENTE:

                    agregar(
                        0x1D,
                        0x21,
                        ((a[0] - 1) << 4) | (a[1] - 1)
                    );

                    break;

                case C.AVANCE:

                    agregar(0x1B, 0x64, a[0]);
                    break;

                case C.IMAGEN:

                    partes.push(
                        ...await this.raster(a[0], a[1])
                    );

                    break;

                case C.CORTE:

    if (a[0] > 0) {

        agregar(0x1B, 0x64, a[0]);

    }

    agregar(0x1D, 0x56, 0);
    break;

                case C.CORTE_PARCIAL:

                    agregar(0x1D, 0x56, 1);
                    break;

                default:

                    throw new Error(
                        "Operación directa no admitida: " + op.nombre
                    );

            }

        }

        const total = partes.reduce(
            (n, b) => n + b.length, 0
        );

        if (!total || total > 10 * 1024 * 1024) {

            throw new Error(
                "Tamaño de trabajo no válido."
            );

        }

        const resultado = new Uint8Array(total);

        let posicion = 0;

        for (const parte of partes) {

            resultado.set(parte, posicion);
            posicion += parte.length;

        }

        return resultado;

    }

    // ENVIAR POR SERIAL O BLUETOOTH SPP

    static async enviarSerial(puerto, datos, velocidad) {

        await puerto.open({
            baudRate: velocidad,
            dataBits: 8,
            stopBits: 1,
            parity: "none",
            flowControl: "none"
        });

        let escritor;

        try {

            escritor = puerto.writable.getWriter();

            for (let i = 0; i < datos.length; i += 1024) {

                await escritor.write(
                    datos.subarray(i, i + 1024)
                );

            }

        } finally {

            if (escritor) {
                escritor.releaseLock();
            }

            await puerto.close();

        }

    }

    // ENVIAR POR USB DIRECTO

        // COMPROBAR CONEXIÓN USB SIN IMPRIMIR

    static async comprobarUSB(equipo) {

        const comprobar = () => this.enviarUSB(equipo, null);

        if (!navigator.locks) {

            return comprobar();

        }

        return navigator.locks.request(
            "csm-ticket-impresion",
            {ifAvailable: true},
            async function(lock) {

                if (!lock) {

                    throw new Error(
                        "Otra pestaña está utilizando la impresora."
                    );

                }

                return comprobar();

            }
        );

    }

    // ENVIAR POR USB DIRECTO

    static async enviarUSB(equipo, datos = null) {

        let abierto = false;
        let envioIniciado = false;
        let fallo = null;

        try {

            const opciones = [];

            for (const c of equipo.configurations) {

                for (const i of c.interfaces) {

                    for (const a of i.alternates) {

                        if (a.interfaceClass !== 7) continue;

                        for (const e of a.endpoints) {

                            if (
                                e.direction === "out" &&
                                e.type === "bulk"
                            ) {

                                opciones.push({

                                    config: c.configurationValue,
                                    interfaz: i.interfaceNumber,
                                    alternativa: a.alternateSetting,
                                    endpoint: e.endpointNumber

                                });

                            }

                        }

                    }

                }

            }

            if (opciones.length !== 1) {

                throw new Error(
                    "La interfaz USB requiere un perfil específico."
                );

            }

            if (equipo.opened) {

                throw new Error(
                    "El dispositivo USB está ocupado."
                );

            }

            const p = opciones[0];

            // ABRIR DISPOSITIVO

            await equipo.open();

            abierto = true;

            if (
                equipo.configuration?.configurationValue !== p.config
            ) {

                await equipo.selectConfiguration(p.config);

            }

            await equipo.claimInterface(p.interfaz);

            const interfaz = equipo.configuration.interfaces.find(
                i => i.interfaceNumber === p.interfaz
            );

            if (
                interfaz.alternate.alternateSetting !== p.alternativa
            ) {

                await equipo.selectAlternateInterface(
                    p.interfaz,
                    p.alternativa
                );

            }

            // SI NO HAY DATOS, SOLO COMPROBAR CONEXIÓN

            if (datos !== null) {

                for (let i = 0; i < datos.length; i += 1024) {

                    const bloque = datos.subarray(i, i + 1024);

                    envioIniciado = true;

                    const r = await equipo.transferOut(
                        p.endpoint,
                        bloque
                    );

                    if (
                        r.status !== "ok" ||
                        r.bytesWritten !== bloque.length
                    ) {

                        throw new Error(
                            "Transferencia USB incompleta."
                        );

                    }

                }

            }

        } catch (error) {

            const plataforma =
                navigator.userAgentData?.platform ||
                navigator.platform ||
                "";

            const windows = /Win/i.test(plataforma);

            const accesoDenegado =
                /access denied|acceso denegado|not allowed/i.test(
                    error.message || ""
                ) ||
                ["SecurityError", "NotAllowedError"]
                    .includes(error.name);

            fallo = new Error(

                !envioIniciado && accesoDenegado

                    ? windows

                        ? "Windows no permite el acceso USB directo. " +
                          "Selecciona Servicio local y conserva el " +
                          "controlador de la impresora."

                        : "El sistema no permite abrir la impresora USB. " +
                          "Comprueba el controlador y que no esté ocupada."

                    : error.message ||
                        "No fue posible acceder al dispositivo USB."

            );

            fallo.codigo = envioIniciado
                ? "USB_TRANSFERENCIA"
                : "USB_NO_DISPONIBLE";

            fallo.sinEnvio = !envioIniciado;

        } finally {

            // LIBERAR EL DISPOSITIVO USB

            if (abierto) {

                try {

                    await equipo.close();

                } catch (error) {

                    if (!fallo) {

                        fallo = new Error(
                            "No se pudo cerrar la conexión USB."
                        );

                        fallo.codigo = envioIniciado
                            ? "USB_TRANSFERENCIA"
                            : "USB_NO_DISPONIBLE";

                        fallo.sinEnvio = !envioIniciado;

                    }

                }

            }

        }

        if (fallo) throw fallo;

    }

    // EJECUTAR TRABAJO DE IMPRESIÓN

    static async imprimir(dispositivo, operaciones, config) {

        if (
            !dispositivo ||
            dispositivo.modo !== config.modo
        ) {

            throw new Error(
                "Vincula la impresora desde Integraciones."
            );

        }

        const datos = await this.codificar(operaciones);

        if (config.modo === "SERIAL") {

            await this.enviarSerial(
                dispositivo.equipo,
                datos,
                config.velocidad
            );

        } else if (config.modo === "USB") {

            await this.enviarUSB(
                dispositivo.equipo,
                datos
            );

        } else {

            throw new Error(
                "Método de impresión no válido."
            );

        }

        return {ok: true};

    }

}