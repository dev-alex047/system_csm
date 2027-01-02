// CONFIGURACIÓN DEL MÓDULO

const OC_API = "./php/index.php";
const OC_LOGIN = "../../php/login.php";
const OC_PAGINA_LOGIN = "../../login.html";
// TIPO DE OPERACIÓN DEL MÓDULO

const OC_TIPO_OPERACION = new URLSearchParams(
    window.location.search
).get("tipo_operacion") === "compras_inventario"
    ? "compras_inventario"
    : "ordenes_compra";

const OC_ES_INVENTARIO =
    OC_TIPO_OPERACION === "compras_inventario";

// GENERAR RUTAS DEL MÓDULO

function ocRuta(pagina, id = 0) {

    const parametros = new URLSearchParams();

    parametros.set(
        "tipo_operacion",
        OC_TIPO_OPERACION
    );

    if (Number.isInteger(Number(id)) && Number(id) > 0) {

        parametros.set("id", Number(id));

    }

    return pagina + "?" + parametros.toString();

}


// VALIDAR SESIÓN DEL COLABORADOR

function ocValidarSesion(callback) {

    $.ajax({
        url: OC_LOGIN,
        type: "POST",
        dataType: "json",
        cache: false,
        timeout: 15000,
        data: {
            action: "estado"
        }
    }).done(function(r) {

        if (
            !r ||
            r.status !== "ok" ||
            !r.results ||
            !r.results.autenticado ||
            !r.results.csrf ||
            !r.results.tokenColaborador
        ) {
            ocRedirigirLogin();
            return;
        }

        window.CSM_CSRF = r.results.csrf;
        window.CSM_TOKEN = r.results.tokenColaborador;
        window.CSM_MODO_AUTH = r.results.modo_auth || "jwt";

        window.CSM_CORP_ID = String(r.results.corp_id);

        window.CSM_CORP_MATRIZ_ID = String(
            r.results.corp_matriz_id || r.results.corp_id
        );

        window.CSM_ES_ADMIN =
            Number(r.results.role_id) === 1;

        window.CSM_NOMBRE_OPERADOR =
            r.results.nombre ||
            r.results.username ||
            "Usuario";

        if (typeof callback === "function") {
            callback(r.results);
        }

    }).fail(function(xhr) {

        if (xhr.status === 401) {
            ocRedirigirLogin();
            return;
        }

        ocAviso(
            "No fue posible verificar tu sesión. Recarga la página.",
            "danger"
        );

    });
}


// PETICIONES AJAX DEL MÓDULO

function ocAjax(
    action,
    datos,
    correcto,
    error,
    timeout = 20000
) {

    if (!window.CSM_TOKEN || !window.CSM_CSRF) {
        ocRedirigirLogin();
        return null;
    }

    const parametros = $.extend({}, datos || {}, {
        action: action,
        tipo_operacion: OC_TIPO_OPERACION,
        tokenColaborador: window.CSM_TOKEN
    });

    return $.ajax({
        url: OC_API,
        type: "POST",
        dataType: "json",
        cache: false,
        timeout: timeout,
        headers: {
            "X-CSRF-Token": window.CSM_CSRF
        },
        data: parametros

    }).done(function(r) {

        if (r && r.status === "ok") {

            if (typeof correcto === "function") {
                correcto(r.results, r);
            }

            return;
        }

        if (Number(r && r.code) === 401) {
            ocRedirigirLogin();
            return;
        }

        const mensaje = r && r.answer
            ? r.answer
            : "No fue posible completar la operación.";

        if (typeof error === "function") {

            error(mensaje, Number(r && r.code) || 0, r);

        } else {

            ocAviso(mensaje, "danger");

        }

    }).fail(function(xhr, status) {

        if (status === "abort") return;

        if (xhr.status === 401) {
            ocRedirigirLogin();
            return;
        }

        let mensaje = xhr.responseJSON &&
            xhr.responseJSON.answer
            ? xhr.responseJSON.answer
            : "No fue posible conectar con el servidor.";

        if (status === "timeout") {
            mensaje = "La solicitud tardó demasiado.";
        }

        if (typeof error === "function") {

            error(mensaje, xhr.status, xhr.responseJSON);

        } else {

            ocAviso(mensaje, "danger");

        }

    });
}


// MENSAJES DEL MÓDULO

function ocAviso(mensaje, tipo = "danger", selector = "#ocAviso") {

    const $aviso = $(selector);

    $aviso
        .removeClass(
            "alert-success alert-danger alert-warning alert-info"
        )
        .addClass("alert alert-" + tipo)
        .text(mensaje || "")
        .prop("hidden", !mensaje)
        .toggleClass("d-none", !mensaje);

}

function ocLimpiarAviso(selector = "#ocAviso") {

    ocAviso("", "info", selector);

}


// ESCAPAR CONTENIDO HTML

function ocEscapar(valor) {

    return $("<div>")
        .text(valor == null ? "" : String(valor))
        .html()
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#39;");

}


// FORMATO DE MONEDA

function ocMoneda(valor, moneda = "MXN") {

    if (
        valor === null ||
        valor === undefined ||
        valor === ""
    ) {
        return "—";
    }

    const cantidad = Number(valor);

    if (!Number.isFinite(cantidad)) return "—";

    return new Intl.NumberFormat("es-MX", {
        style: "currency",
        currency: moneda || "MXN",
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    }).format(cantidad);

}


// FORMATO DE CANTIDADES

function ocCantidad(valor) {

    const cantidad = Number(valor);

    if (!Number.isFinite(cantidad)) return "—";

    return new Intl.NumberFormat("es-MX", {
        minimumFractionDigits: 0,
        maximumFractionDigits: 8
    }).format(cantidad);

}


// FORMATO DE FECHAS

function ocFecha(valor) {

    if (!valor) return "—";

    const partes = String(valor)
        .substring(0, 10)
        .split("-");

    if (partes.length !== 3) return valor;

    return partes[2] + "/" +
        partes[1] + "/" +
        partes[0];

}


// VALIDAR DECIMALES

function ocDecimal(valor, decimales = 8) {

    valor = String(valor == null ? "" : valor).trim();

    const expresion = new RegExp(
        "^\\d+(?:\\.\\d{1," + decimales + "})?$"
    );

    return expresion.test(valor) &&
        Number.isFinite(Number(valor));

}


// IDENTIFICADOR ÚNICO DE SOLICITUD

function ocSolicitudId() {

    const bytes = new Uint8Array(16);

    window.crypto.getRandomValues(bytes);

    let solicitud = "";

    $.each(bytes, function(i, valor) {

        solicitud += valor
            .toString(16)
            .padStart(2, "0");

    });

    return solicitud;

}


// MOSTRAR ESTADOS DE LAS ÓRDENES

function ocEstado(estado) {

    const estados = {
        REGISTRADA: {
            nombre: "Registrada",
            clase: "success"
        },
        BORRADOR: {
            nombre: "Borrador",
            clase: "secondary"
        },
        PENDIENTE: {
            nombre: "Pendiente de autorización",
            clase: "warning"
        },
        AUTORIZADA: {
            nombre: "Autorizada",
            clase: "success"
        },
        ENVIADA: {
            nombre: "Enviada al proveedor",
            clase: "primary"
        },
        PARCIAL: {
            nombre: "Recepción parcial",
            clase: "info"
        },
        RECIBIDA: {
            nombre: "Recibida",
            clase: "success"
        },
        CERRADA: {
            nombre: "Cerrada",
            clase: "secondary"
        },
        RECHAZADA: {
            nombre: "Rechazada",
            clase: "danger"
        },
        CANCELADA: {
            nombre: "Cancelada",
            clase: "danger"
        },
        EN_TRANSITO: {
            nombre: "En tránsito",
            clase: "warning"
        },
        VINCULANDO: {
            nombre: "Generando compra",
            clase: "secondary"
        },
        APLICANDO: {
            nombre: "Procesando recepción",
            clase: "info"
        },
        APLICADA: {
            nombre: "Recibida",
            clase: "success"
        },
        CANCELANDO: {
            nombre: "Procesando cancelación",
            clase: "warning"
        },
    };

    const actual = estados[estado] || {
        nombre: estado || "Sin estado",
        clase: "secondary"
    };

    return `
        <span class="badge rounded-pill text-bg-${actual.clase}">
            ${ocEscapar(actual.nombre)}
        </span>
    `;

}


// CARGAR OPCIONES DE UN SELECT

function ocOpciones(selector, registros, textoInicial, etiqueta) {

    const $select = $(selector);

    $select.empty();

    $select.append(
        $("<option>", {
            value: "",
            text: textoInicial || "Selecciona una opción"
        })
    );

    $.each(registros || [], function(i, registro) {

        $select.append(
            $("<option>", {
                value: registro.id,
                text: etiqueta(registro)
            })
        );

    });

}


// SELECCIONAR UN REGISTRO EXISTENTE

function ocSeleccionar(selector, valor, etiqueta) {

    const $select = $(selector);

    valor = String(valor == null ? "" : valor);

    if (!valor) {
        $select.val("");
        return;
    }

    const existe = $select.find("option").filter(function() {
        return this.value === valor;
    }).length > 0;

    if (!existe) {

        $select.append(
            $("<option>", {
                value: valor,
                text: etiqueta || "Registro no disponible"
            }).attr("data-no-disponible", "1")
        );

    }

    $select.val(valor);

}


// PREPARAR PDF RECIBIDO EN BASE64

function ocCrearPdf(documento) {

    if (!documento || !documento.contenido) {
        throw new Error("No se recibió el documento PDF.");
    }

    const contenido = atob(documento.contenido);
    const bytes = new Uint8Array(contenido.length);

    for (let i = 0; i < contenido.length; i++) {
        bytes[i] = contenido.charCodeAt(i);
    }

    const archivo = new Blob([bytes], {
        type: "application/pdf"
    });

    return {
        url: URL.createObjectURL(archivo),
        nombre: documento.nombre || "orden-compra.pdf"
    };

}


// DESCARGAR DOCUMENTO

function ocDescargarPdf(pdf) {

    if (!pdf || !pdf.url) return;

    const enlace = $("<a>", {
        href: pdf.url,
        download: pdf.nombre
    }).appendTo("body");

    enlace[0].click();
    enlace.remove();

}

// REDIRIGIR AL LOGIN DEL SISTEMA PRINCIPAL

function ocRedirigirLogin() {

    const destino = new URL(
        OC_PAGINA_LOGIN,
        window.location.href
    ).href;

    if (window.self !== window.top) {

        window.top.location.replace(destino);

    } else {

        window.location.replace(destino);

    }

}