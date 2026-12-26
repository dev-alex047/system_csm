var estadoPrecio = {
    producto: null,
    xhr: null,
    temporizador: null,
    version: 0,
    camara: null,
    iniciandoCamara: false,
    versionCamara: 0,
    ultimoCodigo: "",
    ultimoEscaneo: 0,
    generandoPdf: false,
    temporizadorEscaner: null,
    zoomDigital: 1,
    cambiandoZoom: false,
    audio: null
};
// INICIALIZACIÓN
$(document).ready(function() {

    $("#buscarPrecio").on("input", function() {

        var buscar = this.value.trim();

        cancelarConsultaPrecio();
        limpiarResultadoPrecio();

        $("#listaPrecios").empty().addClass("d-none");

        if (buscar.length < 2) {
            mensajePrecio("Escribe al menos 2 caracteres.");
            return;
        }

        estadoPrecio.temporizador = setTimeout(function() {
            buscarPrecios("TEXTO", buscar);
        }, 350);

    });

    $("#formConsultaPrecio").on("submit", function(e) {
        e.preventDefault();

        var buscar = $("#buscarPrecio").val().trim();

        if (buscar.length < 2) {
            mensajePrecio("Introduce el nombre o código del producto.");
            return;
        }

        buscarPrecios("TEXTO", buscar, true);
    });

    $("#listaPrecios").on("click", ".js-seleccionar-precio", function() {
        buscarPrecios("DETALLE", String($(this).data("id")));
    });

    $("#btnNuevaConsulta").on("click", function() {

        cancelarConsultaPrecio();
        limpiarResultadoPrecio();

        estadoPrecio.ultimoCodigo = "";

        $("#buscarPrecio").val("");
        $("#listaPrecios").empty().addClass("d-none");

        mensajePrecio("Escanea o busca otro producto.");

        if (!estadoPrecio.camara) {
            $("#buscarPrecio").trigger("focus");
        }

    });

    $("#btnCamaraPrecio").on("click", function() {

        if (estadoPrecio.camara) {
            detenerCamaraPrecio();
        } else {
            prepararAudioPrecio();
            iniciarCamaraPrecio();
        }

    });

    $("#btnPdfPrecio").on("click", generarPdfPrecio);

    $(window).on("pagehide", function() {
        detenerCamaraPrecio();
        cancelarConsultaPrecio();
    });

    if (window.matchMedia("(pointer: fine)").matches) {
        $("#buscarPrecio").trigger("focus");
    }

    $("#controlesZoomPrecio").on("click", ".js-zoom-precio", function() {
        cambiarZoomPrecio(Number($(this).data("zoom")));
    });

});

function cancelarConsultaPrecio() {

    estadoPrecio.version++;

    clearTimeout(estadoPrecio.temporizador);
    estadoPrecio.temporizador = null;

    if (estadoPrecio.xhr) {
        estadoPrecio.xhr.abort();
        estadoPrecio.xhr = null;
    }

}

function buscarPrecios(modo, buscar, confirmar) {

    cancelarConsultaPrecio();
    limpiarResultadoPrecio();

    var version = estadoPrecio.version;
    var datos = new FormData();

    datos.append("action", "consultarPreciosPublicos");
    datos.append("modo", modo);
    datos.append("buscar", buscar);

    $("#listaPrecios").empty().addClass("d-none");

    mensajePrecio("Consultando productos...");

    estadoPrecio.xhr = $.ajax({
        type: "POST",
        url: "php/consultar_precios.php",
        data: datos,
        dataType: "json",
        processData: false,
        contentType: false,
        timeout: 10000

    }).done(function(r) {

        if (version !== estadoPrecio.version) return;

        if (!r || r.status !== "ok" || !Array.isArray(r.results)) {
            mensajePrecio(
                r && r.answer ? r.answer : "No fue posible consultar los productos.",
                true
            );
            return;
        }

        var productos = r.results;

        if (!productos.length) {
            mensajePrecio(
                modo === "BARCODE"
                ? "No se encontró un producto con el código de barras " + buscar + "."
                : "No se encontraron productos.",
                true
            );
            return;
        }

        // MOSTRAR EL PRODUCTO SELECCIONADO
        if (modo === "DETALLE") {
            mostrarResultadoPrecio(productos[0]);
            return;
        }

        // LECTURA EXACTA DESDE LA CÁMARA
        if (modo === "BARCODE" && productos.length === 1) {
            mostrarResultadoPrecio(productos[0]);
            sonidoEscanerPrecio();
            return;
        }

        // LECTOR USB O BÚSQUEDA CONFIRMADA CON ENTER
        if (modo === "TEXTO" && confirmar) {

            var exactos = productos.filter(function(p) {
                return coincidenciaExactaPrecio(p, buscar);
            });

            if (exactos.length === 1) {
                buscarPrecios("DETALLE", String(exactos[0].id));
                return;
            }

            if (productos.length === 1) {
                buscarPrecios("DETALLE", String(productos[0].id));
                return;
            }

        }

        renderListaPrecios(productos);

        mensajePrecio(
            modo === "BARCODE"
                ? "Hay más de un producto con ese código. Selecciona el correcto."
                : "Selecciona un producto de los resultados."
        );

    }).fail(function(xhr, status, error) {

        if (version !== estadoPrecio.version || status === "abort") return;

        console.error("Error en consulta de precios:", {
            modo: modo,
            buscar: buscar,
            codigoHttp: xhr.status,
            estado: status,
            error: error,
            respuesta: xhr.responseText
        });

        var respuesta = xhr.responseJSON || {};
        var mensaje = respuesta.answer || "No fue posible conectar con el servidor.";

        if (status === "timeout") {
            mensaje = "La consulta tardó demasiado. Intenta nuevamente.";
        }

        mensajePrecio(mensaje, true);

    }).always(function() {

        if (version === estadoPrecio.version) {
            estadoPrecio.xhr = null;
        }

    });
}

function coincidenciaExactaPrecio(p, buscar) {

    var codigo = String(p.codigo || "").toLowerCase();
    var barcode = String(p.barcode || "");
    var alternativo = buscar;

    if (/^[0-9]{12}$/.test(buscar)) {
        alternativo = "0" + buscar;
    } else if (/^0[0-9]{12}$/.test(buscar)) {
        alternativo = buscar.substring(1);
    }

    return codigo === buscar.toLowerCase() ||
        barcode === buscar ||
        barcode === alternativo;

}

function mensajePrecio(mensaje, error) {
    $("#estadoBusqueda")
        .text(mensaje || "")
        .toggleClass("text-danger", Boolean(error))
        .toggleClass("text-secondary", !error);
}

function renderListaPrecios(productos) {

    var $lista = $("#listaPrecios").empty();

    productos.forEach(function(p) {

        var $item = $("<button>", {
            type: "button",
            class: "list-group-item list-group-item-action js-seleccionar-precio py-3"
        }).data("id", p.id);

        var $fila = $("<div>", {
            class: "d-flex align-items-center gap-3"
        });

        var rutaImagen = rutaImagenPrecio(p.image_path);

        if (rutaImagen) {

            $("<img>", {
                src: rutaImagen,
                alt: "",
                class: "pc-miniatura rounded border",
                loading: "lazy"
            }).on("error", function() {
                $(this).remove();
            }).appendTo($fila);

        }

        var $informacion = $("<div>", {
            class: "flex-grow-1"
        });

        $("<div>", {
            class: "fw-semibold"
        }).text(p.nombre).appendTo($informacion);

        $("<div>", {
            class: "small text-secondary mt-1"
        }).text("Código: " + (p.codigo || "Sin código"))
            .appendTo($informacion);

        $fila.append($informacion);

        var $precio = $("<div>", {
            class: "text-end flex-shrink-0"
        });

        $("<div>", {
            class: "fw-bold text-success"
        }).text(monedaPrecio(p)).appendTo($precio);

        if (
            tieneImportePrecio(p) &&
            p.requiere_confirmacion === true
        ) {

            $("<div>", {
                class: "small text-warning-emphasis"
            }).text("Precio de referencia").appendTo($precio);

        }

        $fila.append($precio);

        $item.append($fila).appendTo($lista);

    });

    $lista.removeClass("d-none");

}

function mostrarResultadoPrecio(p) {

    estadoPrecio.producto = p;

    $("#listaPrecios").empty().addClass("d-none");

    $("#nombrePrecio").text(p.nombre);
    $("#marcaPrecio").text(p.marca || "");
    $("#codigoPrecio").text(p.codigo || "Sin código");
    $("#barcodePrecio").text(p.barcode || "No registrado");
    $("#presentacionPrecio").text(p.unidad || "No especificada");

    // DETERMINAR LAS CONDICIONES DEL PRECIO

    var tienePrecio = tieneImportePrecio(p);

    var precioReferencial =
        tienePrecio &&
        p.requiere_confirmacion === true;

    // ETIQUETA DEL PRECIO

    $("#etiquetaPrecio").text(
        precioReferencial
            ? "Precio de referencia"
            : "Precio al público"
    );

    // MOSTRAR IMPORTE

    $("#importePrecio")
        .text(monedaPrecio(p))
        .toggleClass("fs-3", !tienePrecio);

    $("#unidadPrecio").text(
        tienePrecio
            ? p.moneda + " / " + p.unidad
            : "Consulta el precio vigente con nuestro equipo de ventas."
    );

        // DETERMINAR TIPO DE AVISO COMERCIAL

    $("#tituloAvisoPrecioVariable").text(
        p.precio_variable === true
            ? "Precio variable · Alta volatilidad"
            : "Precio sujeto a confirmación"
    );

    $("#textoAvisoPrecioVariable").text(
        p.precio_variable === true
            ? "El importe mostrado es de referencia y puede cambiar con frecuencia. Confirma el precio vigente con nuestro equipo de ventas."
            : "El importe mostrado es de referencia. Confirma el precio vigente con nuestro equipo de ventas."
    );

    $("#avisoPrecioVariable").toggleClass(
        "d-none",
        !precioReferencial
    );

    // ACTUALIZAR CONTACTO POR WHATSAPP

    actualizarWhatsAppPrecio(p);

    $("#disponibilidadPrecio")
        .text(p.disponibilidad || "")
        .toggleClass("text-success", p.disponibilidad === "Disponible")
        .toggleClass("text-secondary", p.disponibilidad !== "Disponible");

    $("#descripcionPrecio").text(
        p.descripcion || "No hay una descripción registrada."
    );

    $("#fechaPrecio").text(p.fecha_consulta || "");

    var ruta = rutaImagenPrecio(p.image_path);
    var $imagen = $("#imagenPrecio");

    $imagen.off(".precio").addClass("d-none").removeAttr("src");
    $("#imagenPrecioVacia").removeClass("d-none");

    if (ruta) {

        $imagen.on("load.precio", function() {
            $(this).removeClass("d-none");
            $("#imagenPrecioVacia").addClass("d-none");
        });

        $imagen.on("error.precio", function() {
            $(this).addClass("d-none");
            $("#imagenPrecioVacia").removeClass("d-none");
        });

        $imagen.attr("src", ruta);

    }

    $("#btnPdfPrecio").prop(
        "disabled",
        !puedeCotizarPrecio(p) ||
        estadoPrecio.generandoPdf
    );

    $("#resultadoVacio").addClass("d-none");
    $("#resultadoPrecio").removeClass("d-none");

    mensajePrecio("Producto consultado correctamente.");

    if (estadoPrecio.camara) {
        $("#buscarPrecio").trigger("blur");
    } else if (window.matchMedia("(pointer: fine)").matches) {
        $("#buscarPrecio").trigger("focus").select();
    }

}

function limpiarResultadoPrecio() {

    estadoPrecio.producto = null;
    actualizarWhatsAppPrecio(null);

    $("#resultadoPrecio").addClass("d-none");
    $("#resultadoVacio").removeClass("d-none");

    $("#imagenPrecio")
        .off(".precio")
        .addClass("d-none")
        .removeAttr("src");

    $("#btnPdfPrecio").prop("disabled", true);

}

function tieneImportePrecio(p) {

    return Boolean(
        p &&
        p.precio !== null &&
        p.precio !== undefined &&
        p.precio !== "" &&
        Number.isFinite(Number(p.precio)) &&
        Number(p.precio) > 0
    );

}

function puedeCotizarPrecio(p) {

    return tieneImportePrecio(p) &&
        p.requiere_confirmacion === false;

}

function monedaPrecio(p) {

    if (!tieneImportePrecio(p)) {
        return "Por confirmar";
    }

    return new Intl.NumberFormat("es-MX", {
        style: "currency",
        currency: p.moneda || "MXN"
    }).format(Number(p.precio));

}

function rutaImagenPrecio(valor) {

    var ruta = String(valor || "").trim();

    // CATÁLOGO COMPARTIDO
    if (/^uploads\/products\/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$/i.test(ruta)) {
        return "../backend/" + ruta;
    }

    // IMÁGENES DEL SISTEMA CONTABLE
    if (/^uploads\/productos\/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$/i.test(ruta)) {
        return ruta;
    }

    return "";

}

async function iniciarCamaraPrecio() {

    if (estadoPrecio.iniciandoCamara || estadoPrecio.camara) return;

    if (
        !window.ZXingBrowser ||
        !navigator.mediaDevices ||
        !navigator.mediaDevices.getUserMedia
    ) {
        $("#estadoCamara").text("La cámara no está disponible en este navegador.");
        return;
    }

    estadoPrecio.iniciandoCamara = true;
    estadoPrecio.ultimoCodigo = "";
    estadoPrecio.ultimoEscaneo = 0;

    var version = ++estadoPrecio.versionCamara;
    var video = document.getElementById("videoPrecio");

    $("#buscarPrecio").trigger("blur");

    $("#btnCamaraPrecio").prop("disabled", true);
    $("#estadoCamara").text("Solicitando acceso a la cámara...");

    $("#camaraVacia").addClass("d-none");
    $("#videoPrecio").removeClass("d-none");

    try {

        // SOLICITAR CÁMARA DE MAYOR RESOLUCIÓN

        var flujo = await navigator.mediaDevices.getUserMedia({
            audio: false,
            video: {
                facingMode: {ideal: "environment"},
                width: {ideal: 1920},
                height: {ideal: 1080},
                frameRate: {ideal: 30}
            }
        });

        if (version !== estadoPrecio.versionCamara) {

            flujo.getTracks().forEach(function(track) {
                track.stop();
            });

            return;
        }

        estadoPrecio.camara = flujo;

        video.srcObject = flujo;

        await video.play();

        if (version !== estadoPrecio.versionCamara) return;

        var track = flujo.getVideoTracks()[0];

        // ACTIVAR ENFOQUE Y EXPOSICIÓN AUTOMÁTICOS

        try {

            var capacidades = typeof track.getCapabilities === "function"
                ? track.getCapabilities() : {};

            var ajustes = [];

            if (
                Array.isArray(capacidades.focusMode) &&
                capacidades.focusMode.includes("continuous")
            ) {
                ajustes.push({focusMode: "continuous"});
            }

            if (
                Array.isArray(capacidades.exposureMode) &&
                capacidades.exposureMode.includes("continuous")
            ) {
                ajustes.push({exposureMode: "continuous"});
            }

            if (ajustes.length) {

                var restricciones = track.getConstraints();

                restricciones.advanced = (
                    restricciones.advanced || []
                ).concat(ajustes);

                await track.applyConstraints(restricciones);

            }

        } catch (error) {

            console.warn("No fue posible ajustar el enfoque:", error);

        }

        if (version !== estadoPrecio.versionCamara) return;

        // PREPARAR LECTOR

        var lector = new ZXingBrowser.BrowserMultiFormatReader();

        if (typeof lector.decodeFromCanvas !== "function") {
            throw new Error("ZXing no admite lectura desde canvas.");
        }

        var canvas = document.createElement("canvas");

        var ctx = canvas.getContext("2d", {
            willReadFrequently: true
        });

        if (!ctx) {
            throw new Error("No fue posible preparar el lector.");
        }

        $("#lineaEscaner, #controlesZoomPrecio").removeClass("d-none");

        // ACERCAMIENTO INICIAL

        await cambiarZoomPrecio(1.5);

        if (version !== estadoPrecio.versionCamara) return;

        $("#btnCamaraPrecio")
            .removeClass("btn-success")
            .addClass("btn-outline-danger")
            .html('<i class="bi bi-camera-video-off me-2"></i>Detener cámara');

        $("#estadoCamara").text(
            "Cámara activa. Centra el código dentro del recuadro."
        );

        console.log(
            "Resolución de cámara:",
            video.videoWidth + "x" + video.videoHeight
        );

        // LECTURA CONTINUA

        var fotogramasSinCodigo = 0;

        function escanear() {

            if (
                version !== estadoPrecio.versionCamara ||
                estadoPrecio.camara !== flujo
            ) return;

            try {

                if (
                    document.hidden ||
                    estadoPrecio.cambiandoZoom ||
                    estadoPrecio.generandoPdf ||
                    estadoPrecio.xhr ||
                    estadoPrecio.temporizador !== null ||
                    document.activeElement === document.getElementById("buscarPrecio") ||
                    video.readyState < 2 ||
                    !video.videoWidth ||
                    !video.videoHeight
                ) return;

                // RECORTAR LA IMAGEN SEGÚN EL ZOOM Y EL RECUADRO

                var relacion = 16 / 9;

                var anchoVista = Math.min(
                    video.videoWidth,
                    video.videoHeight * relacion
                ) / estadoPrecio.zoomDigital;

                var altoVista = anchoVista / relacion;

                var ancho = Math.max(1, Math.floor(anchoVista * 0.84));
                var alto = Math.max(1, Math.floor(altoVista * 0.60));

                if (canvas.width !== ancho) canvas.width = ancho;
                if (canvas.height !== alto) canvas.height = alto;

                ctx.drawImage(
                    video,
                    (video.videoWidth - ancho) / 2,
                    (video.videoHeight - alto) / 2,
                    ancho,
                    alto,
                    0,
                    0,
                    ancho,
                    alto
                );

                // BUSCAR CÓDIGO EN LA REGIÓN SELECCIONADA

                var resultado = null;

                try {

                    resultado = lector.decodeFromCanvas(canvas);

                } catch (error) {
                    // NO SE DETECTÓ UN CÓDIGO EN ESTE FOTOGRAMA
                }

                if (!resultado) {

                    fotogramasSinCodigo++;

                    if (fotogramasSinCodigo >= 8) {
                        estadoPrecio.ultimoCodigo = "";
                        fotogramasSinCodigo = 0;
                    }

                    return;
                }

                fotogramasSinCodigo = 0;

                var codigo = String(resultado.getText() || "").trim();
                var ahora = Date.now();

                if (
                    !/^[A-Za-z0-9._-]{1,50}$/.test(codigo) ||
                    codigo === estadoPrecio.ultimoCodigo ||
                    ahora - estadoPrecio.ultimoEscaneo < 1500
                ) return;

                estadoPrecio.ultimoCodigo = codigo;
                estadoPrecio.ultimoEscaneo = ahora;

                $("#buscarPrecio").val(codigo);

                $("#estadoCamara").text("Código leído: " + codigo);

                buscarPrecios("BARCODE", codigo, true);

            } catch (error) {

                console.error("Error de escaneo:", error);

                detenerCamaraPrecio();

                $("#estadoCamara").text(
                    "No fue posible continuar la lectura."
                );

            } finally {

                if (
                    version === estadoPrecio.versionCamara &&
                    estadoPrecio.camara === flujo
                ) {

                    estadoPrecio.temporizadorEscaner = setTimeout(
                        escanear,
                        250
                    );

                }

            }

        }

        // DETECTAR DESCONEXIÓN DE LA CÁMARA

        track.addEventListener("ended", function() {

            if (version === estadoPrecio.versionCamara) {

                detenerCamaraPrecio();

                $("#estadoCamara").text("La cámara se desconectó.");

            }

        });

        escanear();

    } catch (error) {

        if (version === estadoPrecio.versionCamara) {

            console.error("Error al iniciar cámara:", error);

            detenerCamaraPrecio();

            $("#estadoCamara").text(
                error.name === "NotAllowedError"
                    ? "Permite el acceso a la cámara."
                    : "No fue posible activar la cámara. Utiliza la búsqueda manual."
            );

        }

    } finally {

        estadoPrecio.iniciandoCamara = false;

        $("#btnCamaraPrecio").prop("disabled", false);

    }

}

function detenerCamaraPrecio() {

    estadoPrecio.versionCamara++;

    clearTimeout(estadoPrecio.temporizadorEscaner);

    estadoPrecio.temporizadorEscaner = null;

    var flujo = estadoPrecio.camara;

    estadoPrecio.camara = null;

    if (flujo) {

        flujo.getTracks().forEach(function(track) {
            track.stop();
        });

    }

    var video = document.getElementById("videoPrecio");

    if (video) {

        video.pause();
        video.srcObject = null;

        video.style.setProperty("--pc-zoom", 1);

    }

    estadoPrecio.zoomDigital = 1;
    estadoPrecio.cambiandoZoom = false;
    estadoPrecio.ultimoCodigo = "";

    $("#camaraVacia").removeClass("d-none");

    $("#videoPrecio, #lineaEscaner, #controlesZoomPrecio")
        .addClass("d-none");

    $("#btnCamaraPrecio")
        .removeClass("btn-outline-danger")
        .addClass("btn-success")
        .html('<i class="bi bi-camera-video me-2"></i>Activar cámara');

    $("#estadoCamara").text("Cámara desactivada.");

}

function generarPdfPrecio() {

    var p = estadoPrecio.producto;

    if (
        !puedeCotizarPrecio(p) ||
        estadoPrecio.generandoPdf
    ) return;

    estadoPrecio.generandoPdf = true;

    var $boton = $("#btnPdfPrecio");
    var datos = new FormData();
    var peticionPdf = null;

    datos.append("action", "generarPdfCotizacionPublica");
    datos.append("id", p.id);

    $boton.prop("disabled", true).html(
        '<span class="spinner-border spinner-border-sm me-2"></span>Generando cotización...'
    );

    $.ajax({
        type: "POST",
        url: "php/consultar_precios.php",
        data: datos,
        processData: false,
        contentType: false,
        dataType: "binary",
        timeout: 30000,

        xhr: function() {
            peticionPdf = $.ajaxSettings.xhr();
            return peticionPdf;
        },

        xhrFields: {
            responseType: "blob"
        }

    }).done(function(archivo, status, xhr) {

        var tipo = xhr.getResponseHeader("Content-Type") || "";

        if (
            !(archivo instanceof Blob) ||
            !archivo.size ||
            !tipo.toLowerCase().startsWith("application/pdf")
        ) {

            if (estadoPrecio.producto === p) {
                mensajePrecio("El servidor no devolvió un PDF válido.", true);
            }

            return;
        }

        var cabecera = xhr.getResponseHeader("Content-Disposition") || "";
        var coincidencia = cabecera.match(/filename="([a-zA-Z0-9_.-]+)"/i);

        var nombre = coincidencia
            ? coincidencia[1]
            : "SMCorp_Cotizacion_" + p.id + ".pdf";

        var url = null;
        var enlace = null;

        try {

            url = URL.createObjectURL(archivo);

            enlace = document.createElement("a");
            enlace.href = url;
            enlace.download = nombre;

            document.body.appendChild(enlace);
            enlace.click();

            if (estadoPrecio.producto === p) {
                mensajePrecio("Cotización generada correctamente.");
            }

        } catch (error) {

            if (estadoPrecio.producto === p) {
                mensajePrecio("No fue posible descargar la cotización.", true);
            }

        } finally {

            if (enlace && enlace.parentNode) {
                enlace.parentNode.removeChild(enlace);
            }

            if (url) {
                setTimeout(function() {
                    URL.revokeObjectURL(url);
                }, 60000);
            }

        }

    }).fail(async function() {

        var mensaje = "No fue posible generar la cotización.";

        try {

            if (peticionPdf && peticionPdf.response instanceof Blob) {

                var respuesta = JSON.parse(
                    await peticionPdf.response.text()
                );

                mensaje = respuesta.answer || mensaje;

            }

        } catch (error) {
            // CONSERVAR EL MENSAJE GENERAL
        }

        if (estadoPrecio.producto === p) {
            mensajePrecio(mensaje, true);
        }

    }).always(function() {

        estadoPrecio.generandoPdf = false;

        var actual = estadoPrecio.producto;

        $boton
            .prop("disabled", !puedeCotizarPrecio(actual))
            .html('<i class="bi bi-file-earmark-pdf me-2"></i>Descargar cotización');

    });

}

async function cambiarZoomPrecio(nivel) {

    if (
        [1, 1.5, 2, 3].indexOf(nivel) === -1 ||
        !estadoPrecio.camara ||
        estadoPrecio.cambiandoZoom
    ) return;

    var version = estadoPrecio.versionCamara;
    var track = estadoPrecio.camara.getVideoTracks()[0];

    if (!track) return;

    estadoPrecio.cambiandoZoom = true;

    var $botones = $("#controlesZoomPrecio .js-zoom-precio");

    $botones.prop("disabled", true);

    var digital = nivel;
    var nativo = 1;

    try {

        var capacidades = typeof track.getCapabilities === "function"
            ? track.getCapabilities() : {};

        var rango = capacidades.zoom;
        var actual = Number(track.getSettings().zoom);

        // UTILIZAR ZOOM DE LA CÁMARA CUANDO ESTÉ DISPONIBLE

        if (
            rango &&
            Number.isFinite(rango.min) &&
            Number.isFinite(rango.max) &&
            rango.max > 0 &&
            Number.isFinite(actual) &&
            actual > 0
        ) {

            var base = Math.max(rango.min, Math.min(1, rango.max));
            var objetivo = Math.min(rango.max, base * nivel);

            if (rango.step > 0) {

                objetivo = rango.min + Math.floor(
                    (objetivo - rango.min) / rango.step + 0.000001
                ) * rango.step;

                objetivo = Math.max(
                    rango.min,
                    Math.min(rango.max, Number(objetivo.toFixed(6)))
                );

            }

            try {

                var restricciones = track.getConstraints();

                delete restricciones.zoom;

                restricciones.advanced = (
                    restricciones.advanced || []
                ).map(function(ajuste) {

                    var copia = Object.assign({}, ajuste);

                    delete copia.zoom;

                    return copia;

                });

                restricciones.advanced.push({
                    zoom: objetivo
                });

                await track.applyConstraints(restricciones);

            } catch (error) {
                console.warn("Zoom de cámara no disponible:", error);
            }

            actual = Number(track.getSettings().zoom);

            if (Number.isFinite(actual) && actual > 0) {

                nativo = actual / base;
                digital = Math.max(1, nivel / nativo);

            }

        }

    } catch (error) {

        console.warn("No fue posible ajustar el zoom nativo:", error);

    } finally {

        if (
            version === estadoPrecio.versionCamara &&
            estadoPrecio.camara
        ) {

            estadoPrecio.zoomDigital = digital;

            document.getElementById("videoPrecio")
                .style.setProperty("--pc-zoom", digital);

            $botones.each(function() {

                var activo = Number($(this).data("zoom")) === nivel;

                $(this)
                    .toggleClass("btn-success", activo)
                    .toggleClass("btn-outline-secondary", !activo)
                    .attr("aria-pressed", String(activo));

            });

            var efectivo = Number((nativo * digital).toFixed(2));

            var tipo = nativo > 1.01
                ? (digital > 1.01 ? "combinado" : "de cámara")
                : (digital > 1.01 ? "digital" : "sin acercamiento");

            $("#infoZoomPrecio").text(efectivo + "x · " + tipo);

            estadoPrecio.cambiandoZoom = false;

            $botones.prop("disabled", false);

        }

    }

}

// PREPARAR AUDIO DEL ESCÁNER

function prepararAudioPrecio() {

    try {

        var AudioContext = window.AudioContext || window.webkitAudioContext;

        if (!AudioContext) return;

        if (!estadoPrecio.audio || estadoPrecio.audio.state === "closed") {
            estadoPrecio.audio = new AudioContext();
        }

        if (estadoPrecio.audio.state !== "running") {
            estadoPrecio.audio.resume().catch(function() {});
        }

    } catch (error) {
        console.warn("Audio del escáner no disponible:", error);
    }

}

// PITIDO DE CONFIRMACIÓN

function sonidoEscanerPrecio() {

    var audio = estadoPrecio.audio;

    if (!audio || audio.state !== "running") return;

    try {

        var oscilador = audio.createOscillator();
        var volumen = audio.createGain();
        var ahora = audio.currentTime;

        oscilador.type = "sine";
        oscilador.frequency.setValueAtTime(1800, ahora);

        volumen.gain.setValueAtTime(0.001, ahora);
        volumen.gain.exponentialRampToValueAtTime(0.15, ahora + 0.005);
        volumen.gain.exponentialRampToValueAtTime(0.001, ahora + 0.12);

        oscilador.connect(volumen);
        volumen.connect(audio.destination);

        oscilador.onended = function() {
            oscilador.disconnect();
            volumen.disconnect();
        };

        oscilador.start(ahora);
        oscilador.stop(ahora + 0.12);

    } catch (error) {
        console.warn("No fue posible reproducir el pitido:", error);
    }

}

function enlaceWhatsAppPrecio(p) {

    if (!p) return "";

    var numero = String(p.whatsapp || "");

    // VALIDAR NÚMERO DE WHATSAPP

    if (!/^52[1-9][0-9]{9}$/.test(numero)) {
        return "";
    }

    var mensaje = [
        "Hola, me interesa el siguiente producto:",
        "",
        "*Producto:* " + p.nombre,
        "*Código:* " + (p.codigo || "Sin código")
    ];

    // AGREGAR PRECIO CUANDO ESTÉ DISPONIBLE

    if (tieneImportePrecio(p)) {

        var etiqueta = p.requiere_confirmacion === true
            ? "*Precio de referencia:* "
            : "*Precio al público:* ";

        mensaje.push(
            etiqueta +
            monedaPrecio(p) +
            " " + (p.moneda || "MXN") +
            (p.unidad ? " / " + p.unidad : "")
        );

    }

    mensaje.push("");

    // PERSONALIZAR LA CONSULTA DEL CLIENTE

    if (
        p.requiere_confirmacion === true ||
        !tieneImportePrecio(p)
    ) {

        mensaje.push(
            "¿Podrían confirmarme el precio vigente y su disponibilidad?"
        );

    } else {

        mensaje.push(
            "¿Podrían brindarme más información sobre este producto y su disponibilidad?"
        );

    }

    // AGREGAR ENLACE DE LA FOTOGRAFÍA

    /*var ruta = rutaImagenPrecio(p.image_path);

    if (ruta) {

        var urlImagen = new URL(
            ruta,
            window.location.href
        ).href;

        mensaje.push(
            "",
            "*Fotografía del producto:*",
            urlImagen
        );

    }*/

    mensaje.push("", "¡Gracias!");

    return "https://wa.me/" +
        numero +
        "?text=" +
        encodeURIComponent(mensaje.join("\n"));

}

function actualizarWhatsAppPrecio(p) {

    var $boton = $("#btnWhatsAppPrecio");

    var enlace = enlaceWhatsAppPrecio(p);

    // OCULTAR SI NO EXISTE CONTACTO CONFIGURADO

    if (!enlace) {

        $boton
            .addClass("d-none")
            .removeAttr("href");

        return;

    }

    // PERSONALIZAR TEXTO DEL BOTÓN

    var texto = "Consultar por WhatsApp";

    if (!tieneImportePrecio(p)) {

        texto = "Consultar precio por WhatsApp";

    } else if (p.requiere_confirmacion === true) {

        texto = "Confirmar precio por WhatsApp";

    }

    $("#textoWhatsAppPrecio").text(texto);

    $boton
        .attr("href", enlace)
        .removeClass("d-none");

}