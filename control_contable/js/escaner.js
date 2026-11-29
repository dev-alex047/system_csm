/* ==========================================
   ESCÁNER UNIVERSAL DE CÓDIGOS
========================================== */

const estadoEscanerCSM = {
    abierto: false
};


function normalizarCodigoEscaneado(valor) {

    const codigo = String(valor ?? "").trim();

    if (!/^[A-Za-z0-9._-]{1,50}$/.test(codigo)) {
        return "";
    }

    return codigo;

}


async function escanearCodigoCSM(opciones = {}) {

    if (estadoEscanerCSM.abierto) return null;

    const configuracion = {

        titulo: "Escanear código",

        descripcion:
            "Coloca el código de barras frente a la cámara.",

        target: document.body,

        ...opciones

    };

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

    let stream = null;
    let controles = null;
    let video = null;
    let popup = null;
    let cerrado = false;
    let codigoLeido = null;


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

                    <p class="csm-escaner-instruccion"></p>

                    <div class="csm-escaner-estado"
                         role="status"
                         aria-live="polite">

                        Iniciando cámara...

                    </div>

                </div>

            `,

            width: 500,

            showConfirmButton: false,

            showCancelButton: true,

            cancelButtonText: "Cancelar escaneo",

            cancelButtonColor: "#64748b",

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

                elemento.querySelector(
                    ".csm-escaner-instruccion"
                ).textContent = configuracion.descripcion;

                try {

                    const camara =
                        await navigator.mediaDevices.getUserMedia({

                            audio: false,

                            video: {

                                facingMode: {
                                    ideal: "environment"
                                },

                                width: {
                                    ideal: 1280
                                },

                                height: {
                                    ideal: 720
                                }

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

                    const lector =
                        new ZXingBrowser.BrowserMultiFormatReader();

                    estado.textContent =
                        "Buscando código de barras...";

                    const control =
                        await lector.decodeFromStream(

                            stream,

                            video,

                            function(resultado) {

                                if (
                                    cerrado ||
                                    codigoLeido !== null ||
                                    !resultado
                                ) return;

                                const codigo =
                                    normalizarCodigoEscaneado(
                                        resultado.getText()
                                    );

                                if (!codigo) {

                                    estado.textContent =
                                        "El código no tiene un " +
                                        "formato comercial compatible.";

                                    return;

                                }

                                codigoLeido = codigo;

                                if (navigator.vibrate) {

                                    try {

                                        navigator.vibrate(100);

                                    } catch (error) {}

                                }

                                Swal.close();

                            }

                        );

                    controles = control;

                    if (cerrado) {

                        liberarCamara();

                    }

                } catch (error) {

                    liberarCamara();

                    if (cerrado) return;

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

                        "No fue posible iniciar la cámara.";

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