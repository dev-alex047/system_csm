/* ==========================================
   SERVICIO DE IMPRESIÓN TÉRMICA - SM CORP
========================================== */

const CSM_PLUGIN_IMPRESION = "http://localhost:8000";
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
                    : "text/plain; charset=UTF-8",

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

                    mensaje = "No se pudo conectar con el servicio local. " +
                        "Verifica que esté abierto y tenga los permisos necesarios.";

                } else if (estado === "parsererror") {

                    mensaje = "El servicio devolvió una respuesta inválida.";

                } else {

                    mensaje = xhr.responseJSON?.message ||
                        "Error HTTP del servicio de impresión: " +
                        xhr.status + ".";

                }

                reject(new Error(mensaje));

            });

        });

    }

    // CONSULTAR IMPRESORAS DISPONIBLES

    static async obtenerImpresoras() {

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

    corte() {

        return this.agregar(
            CSM_COMANDOS_IMPRESION.CORTE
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

        const respuesta = await Impresora.peticion(
            "/imprimir",
            {
                serial: CSM_SERIAL_IMPRESION,
                nombreImpresora: impresora,
                operaciones: operaciones
            },
            90000
        );

        if (!respuesta || respuesta.ok !== true) {

            throw new Error(
                typeof respuesta?.message === "string"
                    ? respuesta.message
                    : "El servicio no confirmó el envío del ticket."
            );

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