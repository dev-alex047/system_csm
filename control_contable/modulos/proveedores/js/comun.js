// VALIDAR CONTEXTO DEL SISTEMA

function contextoProveedor() {

    const sistema = window.parent;

    if (
        sistema === window ||
        !sistema.CSM_ES_ADMIN ||
        !sistema.CSM_CSRF ||
        !sistema.$ ||
        (
            sistema.CSM_MODO_AUTH === "jwt" &&
            !sistema.CSM_TOKEN
        )
    ) {

        const error = new Error(
            "Abre el catálogo desde Configuración de SM Corp."
        );

        error.rechazoLocal = true;

        throw error;
    }

    return sistema;
}

// PETICIONES AJAX

async function apiProveedor(action, datos = {}) {

    const sistema = contextoProveedor();

    const parametros = Object.assign({}, datos, {
        action: action
    });

    if (sistema.CSM_MODO_AUTH === "jwt") {

        parametros.tokenColaborador =
            sistema.CSM_TOKEN;
    }

    const respuesta = await sistema.$.ajax({

        url: new URL(
            "php/index.php",
            document.baseURI
        ).href,

        type: "POST",
        dataType: "json",
        cache: false,
        timeout: 20000,

        headers: {
            "X-CSRF-Token": sistema.CSM_CSRF
        },

        data: parametros
    });

    if (!respuesta || respuesta.status !== "ok") {

        throw new Error(
            respuesta?.answer ||
            "La respuesta del servidor no es válida."
        );
    }

    return respuesta.results;
}

// MOSTRAR MENSAJES

function mostrarMensajeProveedor(
    id,
    mensaje = "",
    tipo = "info"
) {

    const elemento = document.getElementById(id);

    if (!elemento) return;

    elemento.className = "mensaje mensaje-" + tipo;

    elemento.textContent = mensaje;

    elemento.hidden = !mensaje;
}

// RECUPERAR ERROR

function errorProveedor(error) {

    return error?.responseJSON?.answer ||
        error?.message ||
        "No fue posible completar la operación.";
}

// CONTROLAR RESULTADOS INCIERTOS

function proveedorResultadoIncierto(error) {

    if (error?.rechazoLocal) return false;

    return !error?.responseJSON ||
        Number(error.status) >= 500;
}

// NOTIFICAR CAMBIOS

function notificarCambioProveedor() {

    if (
        window.parent !== window &&
        typeof window.parent.csmProveedorActualizado === "function"
    ) {

        window.parent.csmProveedorActualizado();
    }
}