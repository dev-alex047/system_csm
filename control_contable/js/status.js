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

    // CONSULTAR ESTADO DEL PORTAL

    consultarStatus();

});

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

    // COMPATIBILIDAD CON LOS CÓDIGOS QR ANTERIORES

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

    const [tipo, token] = entradas[0];

    // VALIDAR TIPO DE CONSULTA Y TOKEN

    if (
        !["v", "p"].includes(tipo) ||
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

    if (qr.tipo === "p") {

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

            if (json.status === "ok" && json.results) {

                mostrarVentaStatus(json.results);

            } else {

                mostrarErrorStatus(json.code || 500);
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