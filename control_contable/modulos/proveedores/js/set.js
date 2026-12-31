// ELEMENTOS DEL FORMULARIO

const formulario = document.getElementById(
    "formProveedor"
);

const campos = document.getElementById(
    "camposProveedor"
);

const guardar = document.getElementById(
    "btnGuardarProveedor"
);

const identificador = new URLSearchParams(
    window.location.search
).get("id");

let id = 0;
let version = "";
let firmaOriginal = "";

let listo = false;
let guardando = false;
let incierto = false;
let salidaAutorizada = false;

// DETECTAR CAMBIOS DEL FORMULARIO

function firmaFormulario() {

    return JSON.stringify(
        Array.from(
            new FormData(formulario).entries()
        )
    );
}

function tieneCambios() {

    return listo &&
        firmaFormulario() !== firmaOriginal;
}

// VALIDAR ESTADO ANTES DE CERRAR

window.proveedoresEstadoSalida = function() {

    if (guardando) {

        return "OPERANDO";
    }

    if (incierto) {

        return "INCIERTO";
    }

    if (!salidaAutorizada && tieneCambios()) {

        return "CAMBIOS";
    }

    return "LIBRE";
};

window.proveedoresConfirmarSalida = function() {

    salidaAutorizada = true;
};

// PROTEGER CAMBIOS SIN GUARDAR

window.addEventListener(
    "beforeunload",
    function(evento) {

        if (salidaAutorizada) return;

        if (guardando || incierto || tieneCambios()) {

            evento.preventDefault();

            evento.returnValue = "";
        }
    }
);

// ACTUALIZAR CONTROLES

function actualizarControles() {

    campos.disabled =
        !listo || guardando || incierto;

    guardar.disabled =
        !listo || guardando || incierto;

    guardar.textContent = guardando
        ? "Guardando..."
        : (
            id > 0
                ? "Guardar cambios"
                : "Guardar proveedor"
        );

    formulario.setAttribute(
        "aria-busy",
        guardando ? "true" : "false"
    );

    document.querySelectorAll(".js-volver").forEach(
        function(boton) {

            boton.setAttribute(
                "aria-disabled",
                guardando ? "true" : "false"
            );
        }
    );
}

// CONSULTAR PROVEEDOR EN EDICIÓN

async function iniciarProveedor() {

    try {

        contextoProveedor();

        if (identificador !== null) {

            if (
                !/^[1-9][0-9]*$/.test(identificador) ||
                Number(identificador) > 2147483647
            ) {

                throw new Error(
                    "Identificador del proveedor inválido."
                );
            }

            id = Number(identificador);

            document.getElementById(
                "tituloProveedor"
            ).textContent = "Editar proveedor";

            document.getElementById(
                "descripcionProveedor"
            ).textContent =
                "Actualiza la información de tu proveedor.";

            mostrarMensajeProveedor(
                "mensajeProveedor",
                "Consultando proveedor..."
            );

            const proveedor = await apiProveedor(
                "getProveedor",
                {
                    id: id
                }
            );

            if (
                !proveedor ||
                Number(proveedor.id) !== id ||
                typeof proveedor.version !== "string" ||
                !/^[a-f0-9]{64}$/.test(proveedor.version)
            ) {

                throw new Error(
                    "La información recibida no es válida."
                );
            }

            // LLENAR FORMULARIO

            campos.querySelectorAll("[name]").forEach(
                function(control) {

                    if (
                        !Object.prototype.hasOwnProperty.call(
                            proveedor,
                            control.name
                        )
                    ) {

                        throw new Error(
                            "La información recibida está incompleta."
                        );
                    }

                    control.value =
                        proveedor[control.name] ?? "";
                }
            );

            version = proveedor.version;
        }

        listo = true;

        actualizarControles();

        firmaOriginal = firmaFormulario();

        mostrarMensajeProveedor(
            "mensajeProveedor"
        );

        if (id === 0) {

            formulario.elements
                .namedItem("name")
                .focus();
        }

    } catch (error) {

        listo = false;

        actualizarControles();

        mostrarMensajeProveedor(
            "mensajeProveedor",
            errorProveedor(error),
            "error"
        );
    }
}

// VOLVER AL CATÁLOGO

document.querySelectorAll(".js-volver").forEach(
    function(enlace) {

        enlace.addEventListener(
            "click",
            function(evento) {

                evento.preventDefault();

                if (guardando) return;

                if (incierto || tieneCambios()) {

                    const mensaje = incierto
                        ? "No se pudo confirmar el guardado. " +
                          "¿Deseas volver para verificarlo?"
                        : "Tienes cambios sin guardar. " +
                          "¿Deseas descartarlos?";

                    if (!window.confirm(mensaje)) {

                        return;
                    }
                }

                salidaAutorizada = true;

                window.location.replace("get.html");
            }
        );
    }
);

// GUARDAR PROVEEDOR

formulario.addEventListener(
    "submit",
    async function(evento) {

        evento.preventDefault();

        if (
            !listo ||
            guardando ||
            incierto
        ) {
            return;
        }

        const nombre = formulario.elements.namedItem(
            "name"
        );

        nombre.value = nombre.value.trim();

        if (!formulario.reportValidity()) return;

        // RECUPERAR DATOS DEL FORMULARIO

        const datos = Object.fromEntries(
            new FormData(formulario)
        );

        datos.id = id;

        datos.version = version;

        const esNuevo = id === 0;

        guardando = true;

        actualizarControles();

        mostrarMensajeProveedor(
            "mensajeProveedor",
            "Guardando información del proveedor..."
        );

        try {

            const resultado = await apiProveedor(
                "guardarProveedor",
                datos
            );

            if (
                !resultado ||
                !Number.isSafeInteger(
                    Number(resultado.id)
                ) ||
                Number(resultado.id) <= 0
            ) {

                throw new Error(
                    "No fue posible confirmar el guardado."
                );
            }

            // NOTIFICAR ACTUALIZACIÓN DEL CATÁLOGO

            notificarCambioProveedor();

            salidaAutorizada = true;

            // REGRESAR AL LISTADO

            window.location.replace(
                "get.html?guardado=" +
                (esNuevo ? "1" : "2")
            );

        } catch (error) {

            incierto =
                proveedorResultadoIncierto(error);

            if (incierto) {

                notificarCambioProveedor();
            }

            guardando = false;

            actualizarControles();

            mostrarMensajeProveedor(
                "mensajeProveedor",
                incierto
                    ? "No se pudo confirmar el guardado. " +
                      "Verifica el catálogo antes de intentar nuevamente."
                    : errorProveedor(error),
                "error"
            );

            document.getElementById(
                "mensajeProveedor"
            ).scrollIntoView({
                block: "nearest",
                behavior: "auto"
            });
        }
    }
);

// INICIAR FORMULARIO

iniciarProveedor();