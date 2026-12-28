let solicitudStatus = null;
let secuenciaStatus = 0;

$(document).ready(function () {

    // MOSTRAR LOGOTIPO INSTITUCIONAL

    function mostrarLogo() {

        const logo = $("#logoSM")[0];

        if (logo && logo.naturalWidth > 0) {

            $("#logoSM").prop("hidden", false);
            $("#logoRespaldo").prop("hidden", true);
        }
    }

    $("#logoSM").on("load", mostrarLogo);

    mostrarLogo();

    // ACTUALIZAR AÑO

    $("#anioStatus").text(new Date().getFullYear());

    // CONTROLAR MODAL DE ARTÍCULOS

    $("#cerrarModalArticulo").on("click", function () {

        cerrarModalArticuloStatus();
    });

    $("#modalArticuloStatus").on("click", function (e) {

        if (e.target === this) {

            cerrarModalArticuloStatus();
        }
    });

    $("#modalArticuloStatus").on("close", function () {

        $("body").removeClass("modal-abierto");
    });

    // ACTUALIZAR INFORMACIÓN

    $("#btnActualizar").on("click", function () {

        consultarStatus();
    });

    // ESCUCHAR CAMBIOS DEL CÓDIGO QR ANTERIOR

    $(window).on("hashchange", function () {

        consultarStatus();
    });

    // CONSULTAR ESTADO DEL PORTAL

    consultarStatus();

});

// RECUPERAR PARÁMETROS DEL CÓDIGO QR

// RECUPERAR PARÁMETROS DEL CÓDIGO QR

function obtenerParametrosStatus(ubicacion = window.location) {

    const actuales = new URLSearchParams(
        ubicacion.search
    );

    const anteriores = new URLSearchParams(
        ubicacion.hash.substring(1)
    );

    const consulta = Array.from(actuales.entries());
    const fragmento = Array.from(anteriores.entries());

    // EVITAR PARÁMETROS AMBIGUOS

    if (consulta.length && fragmento.length) {

        return {
            estado: "invalido"
        };
    }

    const entradas = consulta.length
        ? consulta
        : fragmento;

    if (!entradas.length) {

        return {
            estado: "inicio"
        };
    }

    if (entradas.length !== 1) {

        return {
            estado: "invalido"
        };
    }

    const [parametro, token] = entradas[0];

    // NORMALIZAR TIPO DE CONSULTA

    let tipo = "";

    if (["ticket", "v"].includes(parametro)) {

        tipo = "ticket";

    } else if (["item", "p"].includes(parametro)) {

        tipo = "item";
    }

    // VALIDAR TIPO DE CONSULTA Y TOKEN

    if (
        !tipo ||
        !/^[A-Za-z0-9_-]{22}$/.test(token)
    ) {

        return {
            estado: "invalido"
        };
    }

    return {

        estado: "ok",
        tipo: tipo,
        token: token
    };
}

// CONSULTAR CÓDIGO QR

function consultarStatus() {

    document.title = "Portal de consulta | SM Corp";

    const secuencia = ++secuenciaStatus;

    if (solicitudStatus) {

        solicitudStatus.abort();

        solicitudStatus = null;
    }

    // LIMPIAR CONSULTA ANTERIOR

    cerrarModalArticuloStatus();

    $("#vistaVenta, #vistaProducto").prop("hidden", true);

    $("#btnActualizar").prop("hidden", true);

    $("#listaArticulos, #listaPagos, #imagenProductoQR").empty();

$(
    "#folioVenta, " +
    "#saldoVenta, " +
    "#totalVenta, " +
    "#pagadoVenta, " +
    "#modalidadVenta, " +
    "#formaPagoVenta, " +
    "#tipoPagoVenta"
).text("");

    $("#saludoCliente, #mensajeBienvenida").text("");

    $("#portal").attr("aria-busy", "false");

    const qr = obtenerParametrosStatus();

    // PORTAL SIN CÓDIGO QR

    if (qr.estado === "inicio") {

        mostrarAvisoStatus(
            "inicio",
            "Portal de consulta",
            "Escanea el código QR de tu nota de venta, ticket o producto para consultar su información."
        );

        return;
    }

    // CÓDIGO QR NO VÁLIDO

    if (qr.estado !== "ok") {

        mostrarAvisoStatus(
            "error",
            "Código QR no válido",
            "Escanea nuevamente el código QR para consultar su información."
        );

        return;
    }

    // IDENTIFICAR TIPO DE CONSULTA

    const esProducto = qr.tipo === "item";

    // MOSTRAR ESTADO DE CARGA

    $("#btnActualizar").prop({

        hidden: false,
        disabled: true
    });

    $("#portal").attr("aria-busy", "true");

    mostrarAvisoStatus(

        "cargando",

        esProducto
            ? "Consultando producto"
            : "Consultando tu compra",

        esProducto
            ? "Estamos recuperando el precio y la información del producto."
            : "Estamos recuperando la información actualizada de tu comprobante."
    );

    // CONSULTAR INFORMACIÓN DEL SERVIDOR

    solicitudStatus = $.ajax({

        url: "php/status.php",
        type: "POST",
        dataType: "json",
        timeout: 15000,
        cache: false,

        data: {

            action: esProducto
                ? "consultarProductoQR"
                : "consultarVentaQR",

            token: qr.token
        },

        success: function (json) {

            if (secuencia !== secuenciaStatus) {
                return;
            }

            if (
                json &&
                json.status === "ok" &&
                json.results
            ) {

                if (esProducto) {

                    mostrarProductoStatus(json.results);

                } else {

                    mostrarVentaStatus(json.results);
                }

            } else {

                mostrarErrorStatus(
                    json ? json.code || 500 : 500,
                    qr.tipo
                );
            }
        },

        error: function (xhr, estado) {

            if (
                secuencia !== secuenciaStatus ||
                estado === "abort"
            ) {
                return;
            }

            mostrarErrorStatus(
                estado === "parsererror" ? 500 : xhr.status,
                qr.tipo
            );
        },

        complete: function () {

            if (secuencia !== secuenciaStatus) {
                return;
            }

            solicitudStatus = null;

            $("#btnActualizar").prop("disabled", false);

            $("#portal").attr("aria-busy", "false");
        }
    });
}

// MOSTRAR AVISO DEL PORTAL

function mostrarAvisoStatus(estado, titulo, descripcion) {

    $("#vistaVenta, #vistaProducto").prop("hidden", true);

    $("#vistaAviso")
        .attr("data-estado", estado)
        .prop("hidden", false);

    $("#tituloStatus").text(titulo);

    $("#descripcionStatus").text(descripcion);

    const cargando = estado === "cargando";

    $("#spinnerStatus").prop(
        "hidden",
        !cargando
    );

    $("#simboloAviso")
        .prop("hidden", cargando)
        .text(estado === "error" ? "!" : "⌗");
}

// MOSTRAR ERRORES DE CONSULTA
function mostrarErrorStatus(codigo, tipo = "ticket") {

    const esProducto = tipo === "item";

    let titulo = esProducto

        ? "No pudimos consultar el producto"

        : "No pudimos consultar tu compra";

    let descripcion =
        "Intenta actualizar la página dentro de unos momentos.";

    switch (Number(codigo)) {

        case 400:

            titulo = "Código QR no válido";

            descripcion =
                "Escanea nuevamente el código QR.";

            break;

        case 404:

            titulo = esProducto

                ? "Producto no disponible"

                : "Comprobante no disponible";

            descripcion = esProducto

                ? "No encontramos un producto disponible para este código QR."

                : "No encontramos un comprobante disponible para este código QR.";

            break;

        case 409:

            titulo = "Información en revisión";

            descripcion =
                "Por el momento no podemos verificar esta información.";

            break;

        case 0:

            titulo = "No se pudo conectar";

            descripcion =
                "Verifica tu conexión a internet e intenta actualizar.";

            break;
    }

    mostrarAvisoStatus(
        "error",
        titulo,
        descripcion
    );
}

// MOSTRAR INFORMACIÓN DE LA VENTA

function mostrarVentaStatus(datos) {

    const estados = {

        PAGADA: "Pagada",
        PENDIENTE: "Pendiente de pago",
        PARCIAL: "Pago parcial",
        CANCELADA: "Cancelada"
    };

    if (
        !datos ||
        !Object.prototype.hasOwnProperty.call(
            estados,
            datos.estado
        )
    ) {

        mostrarErrorStatus(500);

        return;
    }

    $("#tipoVenta").text(datos.tipo);

    $("#folioVenta").text(
        datos.folio || "Sin folio"
    );

    $("#fechaVenta").text(
        formatearFechaStatus(datos.fecha)
    );

    $("#estadoVenta").text(
        estados[datos.estado]
    );

    $("#resumenVenta").attr(
        "data-estado",
        datos.estado
    );

    const cancelada = datos.estado === "CANCELADA";

    // PERSONALIZAR BIENVENIDA

    const nombreCliente = String(
        datos.nombre_cliente || ""
    ).trim();

    $("#saludoCliente").text(

    cancelada

        ? "Consulta de tu comprobante"

        : nombreCliente

            ? "¡Hola, " + nombreCliente + "!"

            : "¡Hola, estimado cliente!"

);

    $("#mensajeBienvenida").text(

        cancelada

            ? "Consulta el estado actual de esta operación."

            : nombreCliente

                ? "Gracias por tu compra. Aquí tienes los detalles de tu comprobante."

                : "Aquí puedes consultar los detalles de tu comprobante."
    );

    $("#bloqueImportes").prop("hidden", cancelada);
    $("#detallesVenta").prop("hidden", cancelada);
    $("#avisoCancelada").prop("hidden", !cancelada);

    // MOSTRAR IMPORTES DE LA VENTA

    if (!cancelada) {

        const total = Number(datos.total);
        const pagado = Number(datos.pagado);
        const saldo = Number(datos.saldo);

        if (
            !Number.isFinite(total) ||
            !Number.isFinite(pagado) ||
            !Number.isFinite(saldo) ||
            total <= 0 ||
            pagado < 0 ||
            saldo < 0 ||
            pagado > total ||
            saldo > total ||
            !Array.isArray(datos.articulos) ||
            !Array.isArray(datos.pagos)
        ) {

            mostrarErrorStatus(500);

            return;
        }

        $("#monedaVenta").text(datos.moneda);

        $("#saldoVenta").text(
            formatearMonedaStatus(
                datos.saldo,
                datos.moneda
            )
        );

        $("#totalVenta").text(
            formatearMonedaStatus(
                datos.total,
                datos.moneda
            )
        );

        $("#pagadoVenta").text(
            formatearMonedaStatus(
                datos.pagado,
                datos.moneda
            )
        );

        // INFORMACIÓN DEL PAGO

$("#modalidadVenta").text(
    datos.pago_condicion || "No registrada"
);

$("#formaPagoVenta").text(
    datos.pago_forma || "No registrada"
);

$("#tipoPagoVenta").text(
    datos.pago_tipo || "No registrado"
);

        // PROGRESO DE PAGO

        const porcentaje = Math.min(
            100,
            Math.max(0, (pagado / total) * 100)
        );

        $("#progresoVenta").val(porcentaje);

        $("#porcentajeVenta").text(

            datos.estado === "PAGADA"
                ? "100% pagado"
                : Math.min(99, Math.floor(porcentaje)) + "% pagado"
        );

        // MOSTRAR ARTÍCULOS Y PAGOS

        mostrarArticulosStatus(
            datos.articulos,
            datos.moneda
        );

        mostrarPagosStatus(
            datos.pagos,
            datos.moneda
        );
    }

    // ÚLTIMA ACTUALIZACIÓN

    $("#ultimaActualizacion").text(

        "Información consultada a las " +

        new Date().toLocaleTimeString("es-MX", {

            hour: "2-digit",
            minute: "2-digit"
        })
    );

    $("#vistaAviso").prop("hidden", true);

    $("#vistaVenta").prop("hidden", false);
}

// MOSTRAR ARTÍCULOS DE LA VENTA

// MOSTRAR PRODUCTOS Y SERVICIOS DE LA VENTA

function mostrarArticulosStatus(articulos, moneda) {

    const lista = $("#listaArticulos").empty();

    $("#contadorArticulos").text(
        articulos.length
    );

    articulos.forEach(function (articulo) {

        const cantidad = new Intl.NumberFormat("es-MX", {

            maximumFractionDigits: 6

        }).format(Number(articulo.cantidad));

        const unidad = articulo.unidad

            ? " " + articulo.unidad

            : "";

        const descripcion = cantidad + unidad + " × " +

            formatearMonedaStatus(
                articulo.precio,
                moneda,
                4
            );

        // CREAR ARTÍCULO

        const fila = $("<li>", {

            class: "articulo-status"
        });

        const boton = $("<button>", {

            type: "button",

            class: "articulo-boton",

            "aria-haspopup": "dialog"
        });

        // MOSTRAR FOTOGRAFÍA

        const foto = $("<span>", {

            class: "articulo-foto"
        });

        foto.appendTo(boton);

        cargarImagenStatus(
            foto,
            articulo.image_path,
            articulo.nombre,
            true
        );

        // INFORMACIÓN DEL ARTÍCULO

        const texto = $("<span>", {

            class: "articulo-texto"
        });

        $("<strong>").text(
            articulo.nombre
        ).appendTo(texto);

        $("<small>").text(
            descripcion
        ).appendTo(texto);

        texto.appendTo(boton);

        // IMPORTE

        $("<span>", {

            class: "articulo-importe"

        }).text(

            formatearMonedaStatus(
                articulo.importe,
                moneda
            )

        ).appendTo(boton);

        // INDICADOR DE DETALLE

        $("<span>", {

            class: "articulo-flecha",

            "aria-hidden": "true"

        }).text("›").appendTo(boton);

        // ABRIR MODAL

        boton.on("click", function () {

            abrirModalArticuloStatus(
                articulo,
                moneda
            );
        });

        boton.appendTo(fila);

        fila.appendTo(lista);
    });
}

// MOSTRAR CAMPO OPCIONAL DE INFORMACIÓN

function mostrarCampoStatus(selector, valor) {

    const texto = String(valor ?? "").trim();

    $(selector)
        .text(texto)
        .closest("div")
        .prop("hidden", !texto);
}


// ABRIR DETALLE DEL ARTÍCULO

function abrirModalArticuloStatus(articulo, moneda) {

    const modal = $("#modalArticuloStatus")[0];

    if (!modal || modal.open) {
        return;
    }

    $("#modalNombreArticulo").text(
        articulo.nombre || "Artículo"
    );

    $("#modalMarcaArticulo")
        .text(articulo.marca || "")
        .prop("hidden", !articulo.marca);

    mostrarCampoStatus(
        "#modalCodigoArticulo",
        articulo.codigo
    );

    mostrarCampoStatus(
        "#modalBarcodeArticulo",
        articulo.barcode
    );

    const cantidad = new Intl.NumberFormat("es-MX", {

        maximumFractionDigits: 6

    }).format(Number(articulo.cantidad));

    $("#modalCantidadArticulo").text(

        cantidad + (

            articulo.unidad
                ? " " + articulo.unidad
                : ""
        )
    );

    $("#modalPrecioArticulo").text(

        formatearMonedaStatus(
            articulo.precio,
            moneda,
            4
        )
    );

    $("#modalImporteArticulo").text(

        formatearMonedaStatus(
            articulo.importe,
            moneda
        )
    );

    const descripcion = String(
        articulo.descripcion || ""
    ).trim();

    $("#modalDescripcionArticulo").text(descripcion);

    $("#bloqueDescripcionArticulo").prop(
        "hidden",
        !descripcion
    );

    cargarImagenStatus(
        "#modalImagenArticulo",
        articulo.image_path,
        articulo.nombre
    );

    // MOSTRAR VENTANA

    modal.showModal();

    $("body").addClass("modal-abierto");
}


// CERRAR DETALLE DEL ARTÍCULO

function cerrarModalArticuloStatus() {

    const modal = $("#modalArticuloStatus")[0];

    if (modal && modal.open) {

        modal.close();
    }

    $("body").removeClass("modal-abierto");
}

// MOSTRAR HISTORIAL DE PAGOS

function mostrarPagosStatus(pagos, moneda) {

    const lista = $("#listaPagos").empty();

    $("#contadorPagos").text(pagos.length);

    if (!pagos.length) {

        $("<li>", {

            class: "lista-vacia"

        }).text(

            "Todavía no hay pagos registrados para esta venta."

        ).appendTo(lista);

        return;
    }

    pagos.forEach(function (pago) {

        let titulo = "Abono registrado";

        if (pago.tipo === "INICIAL") {

            titulo = "Pago inicial";

        } else if (pago.tipo === "PAGO") {

            titulo = "Pago registrado";
        }

        const fila = $("<li>", {

            class: "movimiento"
        });

        $("<div>", {

            class: "pago-icono",
            "aria-hidden": "true"

        }).text("✓").appendTo(fila);

        const texto = $("<div>", {

            class: "movimiento-texto"
        });

        $("<strong>").text(
            titulo
        ).appendTo(texto);

        $("<span>").text(

            formatearMetodoStatus(pago.metodo) + " · " +
            formatearFechaStatus(pago.fecha)

        ).appendTo(texto);

        texto.appendTo(fila);

        $("<div>", {

            class: "movimiento-importe pago-importe"

        }).text(

            "+" + formatearMonedaStatus(
                pago.importe,
                moneda
            )

        ).appendTo(fila);

        fila.appendTo(lista);

    });
}

// FORMATEAR IMPORTES

function formatearMonedaStatus(
    importe,
    moneda,
    decimales = 2
) {

    const valor = Number(importe);

    if (!Number.isFinite(valor)) {
        return "—";
    }

    try {

        return new Intl.NumberFormat("es-MX", {

            style: "currency",
            currency: moneda,
            minimumFractionDigits: 2,
            maximumFractionDigits: decimales

        }).format(valor);

    } catch (error) {

        return valor.toFixed(2) + " " + moneda;
    }
}

// FORMATEAR FECHAS

function formatearFechaStatus(fecha) {

    if (!fecha) {
        return "Fecha no disponible";
    }

    const valor = new Date(
        String(fecha).replace(" ", "T")
    );

    if (Number.isNaN(valor.getTime())) {
        return "Fecha no disponible";
    }

    return valor.toLocaleDateString("es-MX", {

        day: "numeric",
        month: "short",
        year: "numeric"

    });
}

// FORMATEAR MÉTODOS DE PAGO

function formatearMetodoStatus(metodo) {

    const metodos = {

        EFECTIVO: "Efectivo",
        CHEQUE: "Cheque nominativo",
        TRANSFERENCIA: "Transferencia electrónica",
        TARJETA_CREDITO: "Tarjeta de crédito",
        TARJETA_DEBITO: "Tarjeta de débito",
        MONEDERO_ELECTRONICO: "Monedero electrónico",
        DINERO_ELECTRONICO: "Dinero electrónico",
        TARJETA_SERVICIOS: "Tarjeta de servicios",
        INTERMEDIARIO_PAGO: "Intermediario de pago",
        CREDITO: "Crédito",
        PARCIALIDADES: "Parcialidades"

    };

    return Object.prototype.hasOwnProperty.call(
        metodos,
        metodo
    ) ? metodos[metodo] : "No especificado";

}

// CARGAR FOTOGRAFÍA DEL PRODUCTO

function cargarImagenStatus(contenedor, ruta, nombre = "", miniatura = false) {

    const elemento = $(contenedor).empty();

    // PREPARAR IMAGEN DE RESPALDO

    const respaldo = $("<span>", {

        class: "imagen-respaldo",

        "aria-hidden": "true"

    }).text("Sin foto");

    respaldo.appendTo(elemento);

    // NORMALIZAR RUTA

    const rutaImagen = typeof ruta === "string"

        ? ruta.trim()

        : "";

    if (!rutaImagen) {

        return;
    }

    // VALIDAR NOMBRES DE ARCHIVOS NUEVOS Y ANTERIORES

    const coincidencia = /^uploads\/(products|productos)\/[A-Za-z0-9_-]{1,180}\.(?:jpe?g|png|webp|gif|avif)$/i.exec(
        rutaImagen
    );

    if (!coincidencia) {

        console.warn(
            "Formato de ruta de fotografía no reconocido."
        );

        return;
    }

    // DETERMINAR UBICACIÓN DE LA FOTOGRAFÍA

    const rutaRelativa = coincidencia[1].toLowerCase() === "products"

        ? "../backend/" + rutaImagen

        : rutaImagen;

    const urlImagen = new URL(
        rutaRelativa,
        window.location.href
    ).href;

    // PREPARAR FOTOGRAFÍA

    const imagen = $("<img>", {

        alt: miniatura ? "" : nombre,

        loading: miniatura ? "lazy" : "eager",

        decoding: "async"
    });

    // MOSTRAR FOTOGRAFÍA CARGADA

    imagen.on("load", function () {

        $(this).addClass("imagen-cargada");

        respaldo.prop("hidden", true);
    });

    // MANEJAR ERROR DE CARGA

    imagen.on("error", function () {

        $(this).remove();

        respaldo.prop("hidden", false);

        console.warn(
            "No fue posible cargar la fotografía:",
            urlImagen
        );
    });

    imagen.appendTo(elemento);

    imagen.attr("src", urlImagen);
}

// MOSTRAR INFORMACIÓN PÚBLICA DEL PRODUCTO

function mostrarProductoStatus(datos) {

    if (
        !datos ||
        typeof datos.nombre !== "string" ||
        !datos.nombre.trim() ||
        !/^[A-Z]{3}$/.test(datos.moneda)
    ) {

        mostrarErrorStatus(500, "item");

        return;
    }

    const precioFijo = datos.precio !== null &&
        datos.precio !== undefined &&
        String(datos.precio).trim() !== "" &&
        Number.isFinite(Number(datos.precio)) &&
        Number(datos.precio) > 0;

    // MOSTRAR INFORMACIÓN PRINCIPAL

    $("#tipoProductoQR").text(

        datos.tipo_producto === "SERVICIO"

            ? "Servicio"

            : "Producto"
    );

    $("#nombreProductoQR").text(datos.nombre);

    $("#marcaProductoQR")
        .text(datos.marca || "")
        .prop("hidden", !datos.marca);

    // MOSTRAR PRECIO PÚBLICO

    $("#precioProductoQR").text(

        precioFijo

            ? formatearMonedaStatus(
                datos.precio,
                datos.moneda
            )

            : "Consultar precio"
    );

    $("#unidadPrecioQR").text(

        precioFijo

            ? datos.moneda + (
                datos.unidad ? " / " + datos.unidad : ""
            )

            : "Precio sujeto a cotización"
    );

    // MOSTRAR DISPONIBILIDAD

    const disponibilidad = datos.disponibilidad ||
        "Consultar disponibilidad";

    $("#disponibilidadProductoQR")
        .text(disponibilidad)
        .attr(
            "data-disponible",
            disponibilidad === "Disponible"
                ? "true"
                : "false"
        );

    // MOSTRAR ESPECIFICACIONES

    mostrarCampoStatus(
        "#codigoProductoQR",
        datos.codigo
    );

    mostrarCampoStatus(
        "#barcodeProductoQR",
        datos.barcode
    );

    mostrarCampoStatus(
        "#unidadProductoQR",
        datos.unidad
    );

    // MOSTRAR DESCRIPCIÓN

    const descripcion = String(
        datos.descripcion || ""
    ).trim();

    $("#descripcionProductoQR").text(descripcion);

    $("#bloqueDescripcionProducto").prop(
        "hidden",
        !descripcion
    );

    // MOSTRAR FOTOGRAFÍA

    cargarImagenStatus(
        "#imagenProductoQR",
        datos.image_path,
        datos.nombre
    );

    // ÚLTIMA CONSULTA

    $("#actualizacionProductoQR").text(

        "Información consultada a las " +

        new Date().toLocaleTimeString("es-MX", {

            hour: "2-digit",
            minute: "2-digit"
        })
    );

    // MOSTRAR VISTA DEL PRODUCTO

    $("#vistaAviso, #vistaVenta").prop("hidden", true);

    $("#vistaProducto").prop("hidden", false);

    document.title = datos.nombre + " | SM Corp";
}