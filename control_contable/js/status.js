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

    const secuencia = ++secuenciaStatus;

    if (solicitudStatus) {

        solicitudStatus.abort();

        solicitudStatus = null;
    }

    $("#btnActualizar").prop("hidden", true);

    $("#listaArticulos, #listaPagos").empty();

    $("#folioVenta, #saldoVenta, #totalVenta, #pagadoVenta").text("");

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

    // CONSULTA DE PRODUCTO

    if (qr.tipo === "item") {

        mostrarAvisoStatus(
            "inicio",
            "Consulta de producto",
            "Muy pronto podrás consultar el precio y las especificaciones de este producto."
        );

        return;
    }

    // MOSTRAR ESTADO DE CARGA

    $("#btnActualizar").prop({

        hidden: false,
        disabled: true
    });

    $("#portal").attr("aria-busy", "true");

    mostrarAvisoStatus(
        "cargando",
        "Consultando tu venta",
        "Estamos recuperando la información actualizada de tu comprobante."
    );

    // CONSULTAR INFORMACIÓN DESDE EL SERVIDOR

    solicitudStatus = $.ajax({

        url: "php/status.php",
        type: "POST",
        dataType: "json",
        timeout: 15000,
        cache: false,

        data: {

            action: "consultarVentaQR",
            token: qr.token
        },

        success: function (json) {

            if (secuencia !== secuenciaStatus) {
                return;
            }

            if (json && json.status === "ok" && json.results) {

                mostrarVentaStatus(json.results);

            } else {

                mostrarErrorStatus(
                    json ? json.code || 500 : 500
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

            mostrarErrorStatus(xhr.status);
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

    $("#vistaVenta").prop("hidden", true);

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

function mostrarErrorStatus(codigo) {

    let titulo = "No pudimos consultar tu venta";

    let descripcion =
        "Intenta actualizar la página dentro de unos momentos.";

    switch (Number(codigo)) {

        case 400:

            titulo = "Código QR no válido";

            descripcion =
                "Escanea nuevamente el código de tu comprobante.";

            break;

        case 404:

            titulo = "Venta no disponible";

            descripcion =
                "No encontramos una venta disponible para este código QR.";

            break;

        case 409:

            titulo = "Información en revisión";

            descripcion =
                "Por el momento no podemos verificar los importes de tu comprobante.";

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

        $("#modalidadVenta").text(
            formatearMetodoStatus(datos.modalidad)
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

        const fila = $("<li>", {

            class: "movimiento"
        });

        const texto = $("<div>", {

            class: "movimiento-texto"
        });

        $("<strong>").text(
            articulo.nombre
        ).appendTo(texto);

        $("<span>").text(
            descripcion
        ).appendTo(texto);

        texto.appendTo(fila);

        $("<div>", {

            class: "movimiento-importe"

        }).text(

            formatearMonedaStatus(
                articulo.importe,
                moneda
            )

        ).appendTo(fila);

        fila.appendTo(lista);

    });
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
        TRANSFERENCIA: "Transferencia",
        CREDITO: "Crédito",
        PARCIALIDADES: "Parcialidades"
    };

    return Object.prototype.hasOwnProperty.call(
        metodos,
        metodo
    ) ? metodos[metodo] : "No especificado";
}