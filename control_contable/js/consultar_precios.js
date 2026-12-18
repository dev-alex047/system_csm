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
    generandoPdf: false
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
            mensajePrecio("No se encontraron productos.", true);
            return;
        }

        // MOSTRAR EL PRODUCTO SELECCIONADO
        if (modo === "DETALLE") {
            mostrarResultadoPrecio(productos[0]);
            return;
        }

        // LECTURA EXACTA DESDE LA CÁMARA
        if (modo === "BARCODE" && productos.length === 1) {
            buscarPrecios("DETALLE", String(productos[0].id));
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

    }).fail(function(xhr, status) {

        if (version !== estadoPrecio.version || status === "abort") return;

        var respuesta = xhr.responseJSON || {};

        mensajePrecio(
            respuesta.answer || "No fue posible conectar con el servidor.",
            true
        );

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

        $("<div>", {
            class: "fw-bold text-success text-end flex-shrink-0"
        }).text(monedaPrecio(p)).appendTo($fila);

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

    $("#importePrecio").text(monedaPrecio(p));

    $("#unidadPrecio").text(
        p.precio !== null
            ? p.moneda + " / " + p.unidad
            : "Solicita información en mostrador"
    );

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

    $("#btnPdfPrecio").prop("disabled", p.precio === null || estadoPrecio.generandoPdf);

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

    $("#resultadoPrecio").addClass("d-none");
    $("#resultadoVacio").removeClass("d-none");

    $("#imagenPrecio")
        .off(".precio")
        .addClass("d-none")
        .removeAttr("src");

    $("#btnPdfPrecio").prop("disabled", true);

}

function monedaPrecio(p) {

    if (p.precio === null || p.precio === "") {
        return "Consultar precio";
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

    if (!window.ZXingBrowser || !navigator.mediaDevices) {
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

        var lector = new ZXingBrowser.BrowserMultiFormatReader();

        var controles = await lector.decodeFromConstraints(
            {
                audio: false,
                video: {
                    facingMode: {ideal: "environment"},
                    width: {ideal: 1280},
                    height: {ideal: 720}
                }
            },
            video,
            function(resultado) {

                if (
    !resultado ||
    version !== estadoPrecio.versionCamara ||
    !estadoPrecio.camara ||
    estadoPrecio.temporizador !== null ||
    estadoPrecio.xhr ||
    estadoPrecio.generandoPdf
) return;

                // NO INTERRUMPIR UNA BÚSQUEDA MANUAL
                if (document.activeElement === document.getElementById("buscarPrecio")) {
                    return;
                }

                var codigo = String(resultado.getText() || "").trim();
                var ahora = Date.now();

                if (!/^[A-Za-z0-9._-]{1,50}$/.test(codigo)) return;

                // EVITAR LECTURAS REPETIDAS
                if (
                    codigo === estadoPrecio.ultimoCodigo ||
                    ahora - estadoPrecio.ultimoEscaneo < 1500
                ) return;

                estadoPrecio.ultimoCodigo = codigo;
                estadoPrecio.ultimoEscaneo = ahora;

                $("#buscarPrecio").val(codigo);

                $("#estadoCamara").text(
                    "Cámara activa · Código leído: " + codigo
                );

                buscarPrecios("BARCODE", codigo, true);

            }
        );

        if (version !== estadoPrecio.versionCamara) {
            controles.stop();
            return;
        }

        estadoPrecio.camara = controles;

        $("#lineaEscaner").removeClass("d-none");

        $("#estadoCamara").text(
            "Cámara activa. Puedes escanear productos continuamente."
        );

        $("#btnCamaraPrecio")
            .removeClass("btn-success")
            .addClass("btn-outline-danger")
            .html('<i class="bi bi-camera-video-off me-2"></i>Detener cámara');

    } catch (error) {

        if (version === estadoPrecio.versionCamara) {

            detenerCamaraPrecio();

            $("#estadoCamara").text(
                error.name === "NotAllowedError"
                    ? "Permite el acceso a la cámara para escanear productos."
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

    if (estadoPrecio.camara) {

        try {
            estadoPrecio.camara.stop();
        } catch (error) {
            console.warn("No fue posible detener el lector:", error);
        }

        estadoPrecio.camara = null;

    }

    var video = document.getElementById("videoPrecio");

    if (video && video.srcObject) {

        video.srcObject.getTracks().forEach(function(track) {
            track.stop();
        });

        video.srcObject = null;

    }

    estadoPrecio.ultimoCodigo = "";

    $("#camaraVacia").removeClass("d-none");
    $("#videoPrecio, #lineaEscaner").addClass("d-none");

    $("#btnCamaraPrecio")
        .removeClass("btn-outline-danger")
        .addClass("btn-success")
        .html('<i class="bi bi-camera-video me-2"></i>Activar cámara');

    $("#estadoCamara").text("Cámara desactivada.");

}

function generarPdfPrecio() {

    var p = estadoPrecio.producto;

    if (
        !p ||
        p.precio === null ||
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
            .prop("disabled", !actual || actual.precio === null)
            .html('<i class="bi bi-file-earmark-pdf me-2"></i>Descargar cotización');

    });

}