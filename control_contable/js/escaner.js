const estadoEscanerCSM = {
    abierto: false
};



let audioEscanerCSM = null;

function prepararAudioEscanerCSM() {

    try {
        const Audio = window.AudioContext || window.webkitAudioContext;

        if (!Audio) return;

        if (!audioEscanerCSM || audioEscanerCSM.state === "closed") {
            audioEscanerCSM = new Audio();
        }

        if (audioEscanerCSM.state !== "running") {
            audioEscanerCSM.resume().catch(function() {});
        }

    } catch (error) {}
}

function sonidoEscanerCSM(tipo = "success") {

    try {
        const audio = audioEscanerCSM;

        if (!audio || audio.state !== "running") return;

        const ahora = audio.currentTime;

        const tonos = tipo === "error"
            ? [
                {frecuencia: 380, inicio: 0, duracion: 0.13},
                {frecuencia: 260, inicio: 0.16, duracion: 0.18}
            ]
            : [
                {frecuencia: 2200, inicio: 0, duracion: 0.11}
            ];

        tonos.forEach(function(tono) {

            const oscilador = audio.createOscillator();
            const volumen = audio.createGain();

            const inicio = ahora + tono.inicio;
            const fin = inicio + tono.duracion;

            oscilador.type = "sine";
            oscilador.frequency.setValueAtTime(tono.frecuencia, inicio);

            volumen.gain.setValueAtTime(0.001, inicio);
            volumen.gain.exponentialRampToValueAtTime(0.18, inicio + 0.008);
            volumen.gain.exponentialRampToValueAtTime(0.001, fin);

            oscilador.connect(volumen);
            volumen.connect(audio.destination);

            oscilador.onended = function() {
                oscilador.disconnect();
                volumen.disconnect();
            };

            oscilador.start(inicio);
            oscilador.stop(fin);

        });

    } catch (error) {}
}

function normalizarCodigoEscaneado(valor) {

    const codigo = String(valor ?? "").trim();

    if (!/^[A-Za-z0-9._-]{1,50}$/.test(codigo)) {
        return "";
    }

    return codigo;

}

function iniciarLecturaZonaCSM(video, visor, obtenerZoom, alDetectar, alEsperar, continuo = false) {

    const lector = new ZXingBrowser.BrowserMultiFormatReader();

    const canvas = document.createElement("canvas");
    const contexto = canvas.getContext("2d", {
        willReadFrequently: true
    });

    if (!contexto || typeof lector.decodeFromCanvas !== "function") {
        throw new Error("El lector de imágenes no está disponible.");
    }

    let activo = true;
    let temporizador = null;
    let inicio = Date.now();
    let ultimoError = "";

    function detener() {
        activo = false;
        clearTimeout(temporizador);
    }

    function leer() {

        if (!activo) return;

        let codigoIncompatible = false;

        if (video.readyState >= 2 && video.videoWidth && video.videoHeight) {

            const anchoVideo = video.videoWidth;
            const altoVideo = video.videoHeight;

            const anchoVisor = visor.clientWidth;
            const altoVisor = visor.clientHeight;

            if (anchoVisor && altoVisor) {

                // CALCULAR LA REGIÓN REALMENTE VISIBLE

                const escala = Math.max(
                    anchoVisor / anchoVideo,
                    altoVisor / altoVideo
                ) * obtenerZoom();

                const anchoRecorte = anchoVisor / escala;
                const altoRecorte = altoVisor / escala;

                const x = (anchoVideo - anchoRecorte) / 2;
                const y = (altoVideo - altoRecorte) / 2;

                // CONSERVAR LA RESOLUCIÓN SIN SOBRECARGAR EL CELULAR

                const factor = Math.min(
                    1,
                    1600 / Math.max(anchoRecorte, altoRecorte)
                );

                const ancho = Math.max(1, Math.round(anchoRecorte * factor));
                const alto = Math.max(1, Math.round(altoRecorte * factor));

                if (canvas.width !== ancho) canvas.width = ancho;
                if (canvas.height !== alto) canvas.height = alto;

                let resultado = null;

                try {
                    contexto.drawImage(
                        video,
                        x, y,
                        anchoRecorte, altoRecorte,
                        0, 0,
                        ancho, alto
                    );

                    resultado = lector.decodeFromCanvas(canvas);

                } catch (error) {

    const tipo = typeof error?.getKind === "function"
        ? error.getKind()
        : error?.name;

    const erroresLectura = [
        "NotFoundException",
        "ChecksumException",
        "FormatException"
    ];

    if (!erroresLectura.includes(tipo)) {

        const mensaje = String(
            error?.message || tipo || "Error desconocido"
        );

        if (ultimoError !== mensaje) {

            ultimoError = mensaje;

            console.warn(
                "CSM - Error del lector de códigos:",
                error
            );

        }

    }

}

                if (resultado) {

    const codigo = normalizarCodigoEscaneado(
        resultado.getText()
    );

    if (!codigo) {

        codigoIncompatible = true;

    } else {

        if (!continuo) {

            detener();

            alDetectar(codigo);

            return;

        }

        alDetectar(codigo);

    }

}

            }
        }

       if (typeof alEsperar === "function") {

    alEsperar(
        Date.now() - inicio,
        codigoIncompatible
    );

}

        if (activo) {
            temporizador = setTimeout(leer, 150);
        }
    }

    temporizador = setTimeout(leer, 150);

    return {
        stop: detener
    };
}

async function escanearCodigoCSM(opciones = {}) {

    if (estadoEscanerCSM.abierto) return null;

    const configuracion = {

    titulo: "Escanear código",

    descripcion:
        "Coloca el código de barras frente a la cámara.",

    target: document.body,

    continuo: false,

    alCodigo: null,

    ...opciones

};

if (
    configuracion.continuo &&
    typeof configuracion.alCodigo !== "function"
) {

    throw new Error(
        "El escáner continuo requiere una función de procesamiento."
    );

}

    if (!window.isSecureContext ||
        !navigator.mediaDevices?.getUserMedia) {

        await Swal.fire({

            target: configuracion.target,

            icon: "warning",

            title: "Cámara no disponible",

            text:
                "Abre el sistema mediante HTTPS " +
                "desde un navegador compatible.",

            confirmButtonColor: "#086b47"

        });

        return null;

    }

    if (!window.ZXingBrowser?.BrowserMultiFormatReader) {

        await Swal.fire({

            target: configuracion.target,

            icon: "error",

            title: "Escáner no disponible",

            text:
                "No se pudo cargar el lector de códigos.",

            confirmButtonColor: "#086b47"

        });

        return null;

    }

   estadoEscanerCSM.abierto = true;

prepararAudioEscanerCSM();

    let stream = null;
    let controles = null;
    let video = null;
    let popup = null;
    let cerrado = false;
    let codigoLeido = null;

    // CONTROL DE LECTURAS CONTINUAS

let procesandoCodigo = false;

let ultimoCodigo = "";

let ultimaClave = "";

let lecturasCorrectas = 0;

const productosDetectados = new Set();


    // LIBERAR LOS RECURSOS DE LA CÁMARA

    function liberarCamara() {

        if (controles) {

            const lector = controles;

            controles = null;

            try {

                Promise.resolve(lector.stop())
                    .catch(function() {});

            } catch (error) {}

        }

        if (stream) {

            stream.getTracks().forEach(function(track) {

                track.stop();

            });

            stream = null;

        }

        if (video) {

            video.pause();
            video.srcObject = null;

        }

    }


    function cerrarEscaner() {

        cerrado = true;

        liberarCamara();

    }


    function salirPagina() {

        cerrarEscaner();

        if (popup && Swal.getPopup() === popup) {
            Swal.close();
        }

    }


    window.addEventListener("pagehide", salirPagina);


    try {

        await Swal.fire({

            target: configuracion.target,

            titleText: configuracion.titulo,

            html: `

                <div class="csm-escaner">

                    <div class="csm-escaner-visor">

                        <video
                            class="csm-escaner-video"
                            autoplay
                            muted
                            playsinline>
                        </video>

                        <div class="csm-escaner-marco">

                            <span></span>
                            <span></span>
                            <span></span>
                            <span></span>

                            <div class="csm-escaner-linea">
                            </div>

                        </div>

                    </div>

                    <div class="csm-escaner-herramientas">

    <div class="csm-escaner-zoom" aria-label="Ampliación de cámara">

        <button type="button" data-zoom="1" aria-pressed="false">
            1×
        </button>

        <button type="button" data-zoom="1.5"
                class="active" aria-pressed="true">
            1.5×
        </button>

        <button type="button" data-zoom="2" aria-pressed="false">
            2×
        </button>

    </div>

    <button type="button"
        class="csm-escaner-linterna"
        title="Linterna"
        aria-label="Linterna"
        aria-pressed="false"
        disabled>

    <i class="bi bi-lightning-charge"></i>

</button>

</div>

                    <small class="csm-escaner-linterna-estado"
       role="status"
       aria-live="polite">
</small>

<p class="csm-escaner-instruccion"></p>

<div class="csm-escaner-estado"
     role="status"
     aria-live="polite">

    Iniciando cámara...

</div>

                    ${configuracion.continuo ? `

    <div class="csm-escaner-resumen">

        <div class="csm-escaner-indicador">

            <strong class="csm-escaner-total">0</strong>

            <small>Lecturas agregadas</small>

        </div>

        <div class="csm-escaner-indicador">

            <strong class="csm-escaner-distintos">0</strong>

            <small>Productos distintos</small>

        </div>

    </div>

    <button type="button"
            class="btn btn-outline-success csm-escaner-repetir"
            disabled>

        <i class="bi bi-plus-circle"></i>

        <span>Otra unidad del último código</span>

    </button>

    <small class="csm-escaner-ayuda">

        Escanea otro producto o utiliza el botón
        para agregar otra unidad del mismo artículo.

    </small>

` : ""}

                </div>

            `,

            width: 520,

customClass: {
    popup: "csm-escaner-popup"
},

            showConfirmButton: false,

            showCancelButton: true,

            cancelButtonText: configuracion.continuo

    ? "Terminar escaneo"

    : "Cancelar escaneo",

cancelButtonColor: configuracion.continuo

    ? "#086b47"

    : "#64748b",


            allowOutsideClick: false,

            allowEscapeKey: true,

            keydownListenerCapture: true,

            returnFocus: true,

            didOpen: async function(elemento) {

                popup = elemento;

                video = elemento.querySelector(
                    ".csm-escaner-video"
                );

                const estado = elemento.querySelector(
                    ".csm-escaner-estado"
                );

                const instruccion = elemento.querySelector(
    ".csm-escaner-instruccion"
);

if (instruccion) {
    instruccion.textContent = configuracion.descripcion;
}

                try {

                    const camara = await navigator.mediaDevices.getUserMedia({

    audio: false,

    video: {
        facingMode: {ideal: "environment"},
        width: {ideal: 1920},
        height: {ideal: 1080},
        frameRate: {ideal: 30, max: 30}
    }

});


                    // EL USUARIO PUDO CERRAR EL ESCÁNER
                    // MIENTRAS AUTORIZABA LA CÁMARA

                    if (cerrado) {

                        camara.getTracks().forEach(function(track) {

                            track.stop();

                        });

                        return;

                    }

                    stream = camara;

const visor = elemento.querySelector(".csm-escaner-visor");
const track = stream.getVideoTracks()[0];
const btnLinterna = elemento.querySelector(".csm-escaner-linterna");

let capacidades = {};
let zoom = 1.5;
let linternaActiva = false;

try {
    capacidades = track.getCapabilities?.() || {};
} catch (error) {}


// ENFOQUE AUTOMÁTICO CONTINUO

const enfoque = Array.isArray(capacidades.focusMode) &&
    capacidades.focusMode.includes("continuous");

if (enfoque) {

    try {
        await track.applyConstraints({
            advanced: [{focusMode: "continuous"}]
        });
    } catch (error) {}
}

if (cerrado) return;


// CONFIGURAR EL VISOR

video.muted = true;
video.playsInline = true;
video.srcObject = stream;

video.style.setProperty("--csm-zoom", zoom);

await video.play();

if (cerrado) return;


// CONTROLES DE ZOOM

elemento.querySelectorAll("[data-zoom]").forEach(function(boton) {

    boton.addEventListener("click", function() {

        if (cerrado) return;

        zoom = Number(this.dataset.zoom);

        video.style.setProperty("--csm-zoom", zoom);

        elemento.querySelectorAll("[data-zoom]").forEach(function(b) {

            const activo = Number(b.dataset.zoom) === zoom;

            b.classList.toggle("active", activo);
            b.setAttribute("aria-pressed", String(activo));

        });

    });

});


// LINTERNA

/* ==========================================
   CONTROL DE LINTERNA
========================================== */

const estadoLinterna = elemento.querySelector(
    ".csm-escaner-linterna-estado"
);

// VOLVER A CONSULTAR CAPACIDADES
// DESPUÉS DE INICIAR EL VIDEO

try {

    capacidades = track.getCapabilities?.() || {};

} catch (error) {

    console.warn("CSM - Capacidades de cámara:", error);

}

const torch = capacidades.torch;

const soportaLinterna = torch === true ||

    (
        Array.isArray(torch) &&
        torch.includes(true) &&
        torch.includes(false)
    );

const ajustesCamara = track.getSettings?.() || {};


// DIAGNÓSTICO DE COMPATIBILIDAD

console.info("CSM - Diagnóstico de linterna:", {

    orientacion: ajustesCamara.facingMode,

    torch: torch,

    soportada: soportaLinterna,

    ancho: ajustesCamara.width,

    alto: ajustesCamara.height

});


if (btnLinterna) {

    btnLinterna.hidden = false;

    btnLinterna.disabled = !soportaLinterna;

    btnLinterna.title = soportaLinterna

        ? "Encender linterna"

        : "Linterna no disponible";


    if (!soportaLinterna) {

        if (estadoLinterna) {

            estadoLinterna.textContent =

                "La cámara o el navegador no permite controlar la linterna.";

        }

    } else {

        btnLinterna.addEventListener("click", async function() {

            if (cerrado || this.disabled) return;

            this.disabled = true;

            const nueva = !linternaActiva;

            try {

                const ajustes = {
                    torch: nueva
                };

                if (enfoque) {

                    ajustes.focusMode = "continuous";

                }

                // CONSERVAR LA CONFIGURACIÓN DE LA CÁMARA

                const actuales = track.getConstraints?.() || {};

                const avanzados = (actuales.advanced || [])
                    .map(function(config) {

                        const copia = {...config};

                        delete copia.torch;

                        return copia;

                    })
                    .filter(function(config) {

                        return Object.keys(config).length > 0;

                    });

                delete actuales.torch;

                await track.applyConstraints({

                    ...actuales,

                    advanced: [
                        ...avanzados,
                        ajustes
                    ]

                });

                if (cerrado) return;

                linternaActiva = nueva;

                this.classList.toggle(
                    "active",
                    linternaActiva
                );

                this.setAttribute(
                    "aria-pressed",
                    String(linternaActiva)
                );

                const etiqueta = linternaActiva

                    ? "Apagar linterna"

                    : "Encender linterna";

                this.title = etiqueta;

                this.setAttribute("aria-label", etiqueta);

                const icono = this.querySelector("i");

                if (icono) {

                    icono.className = linternaActiva

                        ? "bi bi-lightning-charge-fill"

                        : "bi bi-lightning-charge";

                }

                const confirmado = track.getSettings?.().torch;

                if (estadoLinterna) {

                    estadoLinterna.textContent =

                        confirmado === nueva

                            ? (
                                nueva
                                    ? "Linterna encendida"
                                    : ""
                            )

                            : "Cambio solicitado. Verifica la iluminación.";

                }

            } catch (error) {

                console.warn(
                    "CSM - Error de linterna:",
                    error
                );

                if (!cerrado && estadoLinterna) {

                    estadoLinterna.textContent =
                        "No fue posible controlar la linterna.";

                }

            } finally {

                if (!cerrado) {

                    this.disabled = false;

                }

            }

        });

    }

}

/* ==========================================
   PROCESAMIENTO DE LECTURAS CONTINUAS
========================================== */

const btnRepetir = elemento.querySelector(
    ".csm-escaner-repetir"
);

const contadorTotal = elemento.querySelector(
    ".csm-escaner-total"
);

const contadorDistintos = elemento.querySelector(
    ".csm-escaner-distintos"
);


function lecturaVigente() {

    return !cerrado &&
        popup &&
        Swal.getPopup() === popup;

}


async function procesarLecturaContinua(
    codigo,
    repetir = false
) {

    if (
        !lecturaVigente() ||
        procesandoCodigo ||
        !codigo
    ) return;


    // NORMALIZAR UPC-A Y EAN-13 CON CERO INICIAL
    // ÚNICAMENTE PARA CONTROLAR REPETICIONES

    const clave = codigo.replace(
        /^0(?=\d{12}$)/,
        ""
    );


    // EVITAR LEER INDEFINIDAMENTE EL MISMO PRODUCTO

    if (!repetir && clave === ultimaClave) {

        return;

    }

    ultimoCodigo = codigo;

    ultimaClave = clave;

    procesandoCodigo = true;

    if (btnRepetir) {
        btnRepetir.disabled = true;
    }

    estado.dataset.estado = "loading";

    estado.textContent = "Buscando producto: " + codigo;

    visor.classList.remove("csm-escaner-detectado");

    let correcto = false;

    try {

        const resultado = await configuracion.alCodigo(

            codigo,

            lecturaVigente

        );

        if (!lecturaVigente()) return;

        correcto = resultado?.ok === true;

        if (correcto) {

            lecturasCorrectas++;

            productosDetectados.add(
                String(resultado.id || clave)
            );

            if (contadorTotal) {

                contadorTotal.textContent =
                    lecturasCorrectas;

            }

            if (contadorDistintos) {

                contadorDistintos.textContent =
                    productosDetectados.size;

            }

            sonidoEscanerCSM("success");

            if (navigator.vibrate) {

                try {

                    navigator.vibrate(100);

                } catch (error) {}

            }

            visor.classList.add("csm-escaner-detectado");

            estado.dataset.estado = "success";

        } else {

            sonidoEscanerCSM("error");

            estado.dataset.estado = "error";

        }

        estado.textContent = resultado?.mensaje ||

            (correcto

                ? "Producto agregado correctamente."

                : "No se encontró el producto.");

    } catch (error) {

        if (!lecturaVigente()) return;

        sonidoEscanerCSM("error");

        estado.dataset.estado = "error";

        estado.textContent =

            error.message ||

            "No fue posible consultar el producto.";

    } finally {

        procesandoCodigo = false;

        if (lecturaVigente() && btnRepetir) {

            btnRepetir.disabled = false;

            btnRepetir.querySelector("span").textContent =

                correcto

                    ? "Otra unidad del último código"

                    : "Reintentar último código";

        }

    }

}


// PERMITIR AGREGAR OTRA UNIDAD DEL MISMO PRODUCTO

if (btnRepetir) {

    btnRepetir.addEventListener("click", function() {

        if (ultimoCodigo) {

            procesarLecturaContinua(
                ultimoCodigo,
                true
            );

        }

    });

}


// INICIAR LECTURA

estado.textContent = "Buscando código de barras...";

controles = iniciarLecturaZonaCSM(

    video,

    visor,

    function() {
        return zoom;
    },

    function(codigo) {

    if (cerrado) return;

    // MODALIDAD DE VENTAS

    if (configuracion.continuo) {

        procesarLecturaContinua(codigo);

        return;

    }

    // MODALIDAD DE REGISTRO DE PRODUCTOS

    if (codigoLeido !== null) return;

        codigoLeido = codigo;

        sonidoEscanerCSM("success");

        if (navigator.vibrate) {

            try {
                navigator.vibrate(100);
            } catch (error) {}

        }

        visor.classList.add("csm-escaner-detectado");

        estado.textContent = "Código detectado: " + codigo;

        liberarCamara();

        if (popup && Swal.getPopup() === popup) {
            Swal.close();
        }

    },

   function(tiempo, codigoIncompatible = false) {

    if (cerrado || procesandoCodigo) return;

    if (codigoIncompatible) {

        estado.dataset.estado = "error";

        estado.textContent =
            "Código detectado, pero no contiene un " +
            "identificador de producto compatible.";

        return;

    }

    if (configuracion.continuo && ultimoCodigo) return;

    delete estado.dataset.estado;

    if (tiempo > 20000) {

            estado.textContent =
                "Prueba otro nivel de zoom, mejora la iluminación " +
                "o aleja ligeramente el producto.";

        } else if (tiempo > 8000) {

            estado.textContent =
                "Mantén el código completo dentro del visor " +
                "y espera a que la cámara enfoque.";

        }

    },

    configuracion.continuo

);

                } catch (error) {

    liberarCamara();

    if (cerrado) return;

    console.error(
        "CSM - No fue posible iniciar el escáner:",
        error
    );

    sonidoEscanerCSM("error");

    const mensajes = {

                        NotAllowedError:
                            "Debes permitir el acceso a la cámara.",

                        NotFoundError:
                            "No se encontró una cámara disponible.",

                        NotReadableError:
                            "La cámara está ocupada o no está disponible.",

                        OverconstrainedError:
                            "La cámara no admite esta configuración."

                    };

                    estado.textContent =

                        mensajes[error.name] ||

                        (error.message ||
    "No fue posible iniciar el escáner.");

                }

            },

            willClose: cerrarEscaner,

            didDestroy: cerrarEscaner

        });

        return codigoLeido;

    } finally {

        cerrarEscaner();

        window.removeEventListener(
            "pagehide",
            salirPagina
        );

        estadoEscanerCSM.abierto = false;

    }

}