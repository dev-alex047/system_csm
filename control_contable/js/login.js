let pasoLogin = 1;
let enviandoLogin = false;
let csrfLogin = "";

// INICIALIZACIÓN

$(document).ready(function() {

    $("#correo").on("input", function() {
        actualizarCorreoLogin();
        mostrarErrorLogin("");
    });

    $("#correo").on("keydown", function(e) {
        if (e.key === "Enter") {
            e.preventDefault();
            $("#btnSiguienteCorreo").trigger("click");
        }
    });

    $("#btnSiguienteCorreo").on("click", function() {
        if (enviandoLogin || $(this).prop("disabled")) return;

        $("#correo").val(
            $("#correo").val().trim().toLowerCase()
        );

        cambiarPasoLogin(2);
    });

    $("#btnVolver").on("click", function() {
        if (enviandoLogin) return;

        cambiarPasoLogin(1);
    });

    $("#btnVerClave").on("click", function() {
        const visible = $("#clave").attr("type") === "text";

        $("#clave").attr(
            "type",
            visible ? "password" : "text"
        );

        $(this)
            .text(visible ? "Mostrar" : "Ocultar")
            .attr("aria-pressed", String(!visible))
            .attr(
                "aria-label",
                visible ? "Mostrar contraseña" : "Ocultar contraseña"
            );
    });

    $("#clave").on("input", function() {
        mostrarErrorLogin("");
    });

    $("#formAcceso").on("submit", async function(e) {
        e.preventDefault();

        if (enviandoLogin) return;

        if (pasoLogin === 1) {
            $("#btnSiguienteCorreo").trigger("click");
            return;
        }

        if (pasoLogin !== 2) return;

        const correo = $("#correo").val().trim();
        const clave = $("#clave").val();

        if (!clave) {
            mostrarErrorLogin("Introduce tu contraseña.");
            $("#clave").trigger("focus");
            return;
        }

        await ejecutarAccesoLogin({
            action: "entrar",
            correo: correo,
            clave: clave,
            flujo_sucursales: "1"
        });
    });

    $("#btnCancelarAcceso").on("click", async function() {
        const resultado = await ejecutarAccesoLogin({
            action: "cancelarAcceso"
        });

        if (resultado) {
            $("#correo").val("");
            cambiarPasoLogin(1);
        }
    });

    cambiarPasoLogin(1);
    actualizarCorreoLogin();
    comprobarEstadoLogin();
});

// PETICIONES AL SERVIDOR

function solicitarLogin(datos) {
    const formData = new FormData();

    Object.entries(datos).forEach(function([campo, valor]) {
        formData.append(campo, valor);
    });

    return $.ajax({
        type: "POST",
        url: "php/login.php",
        dataType: "json",
        data: formData,
        processData: false,
        contentType: false,
        cache: false,
        timeout: 20000,
        headers: {
            "X-CSRF-Token": csrfLogin
        }
    });
}

async function comprobarEstadoLogin() {
    if (enviandoLogin) return;

    enviandoLogin = true;
    actualizarCorreoLogin();

    try {
        const respuesta = await solicitarLogin({
            action: "estado"
        });

        procesarEstadoLogin(respuesta);

    } catch (xhr) {
        mostrarErrorLogin(
            xhr.responseJSON?.answer ||
            "No fue posible conectar con el servidor."
        );

    } finally {
        enviandoLogin = false;
        actualizarCorreoLogin();
    }
}

async function ejecutarAccesoLogin(datos) {
    if (enviandoLogin) return false;

    enviandoLogin = true;
    mostrarErrorLogin("");

    $("#btnEntrar")
        .prop("disabled", true)
        .text("Verificando acceso...");

    try {
        if (!csrfLogin) {
            const estado = await solicitarLogin({
                action: "estado"
            });

            procesarEstadoLogin(estado);

            if (
                estado.results?.autenticado ||
                estado.results?.requiere_sucursal
            ) {
                return false;
            }
        }

        const respuesta = await solicitarLogin(datos);

        if (!respuesta || respuesta.status !== "ok") {
            throw new Error(
                respuesta?.answer || "No fue posible iniciar sesión."
            );
        }

        procesarEstadoLogin(respuesta);

        return true;

    } catch (xhr) {
        const mensaje = xhr.responseJSON?.answer ||
            (xhr instanceof Error ? xhr.message : "") ||
            "No fue posible completar el acceso.";

        if (
            datos.action !== "entrar" &&
            (xhr.status === 401 || xhr.status === 403)
        ) {
            csrfLogin = "";
            cambiarPasoLogin(1);
        }

        if (datos.action === "entrar") {
            $("#clave").val("").trigger("focus");

            if (xhr.status === 403) {
                csrfLogin = "";
            }
        }

        mostrarErrorLogin(mensaje);

        return false;

    } finally {
        enviandoLogin = false;
        actualizarCorreoLogin();

        $("#btnEntrar")
            .prop("disabled", false)
            .html('Iniciar sesión <span aria-hidden="true">→</span>');
    }
}

// PROCESAR EL ESTADO DE AUTENTICACIÓN

function procesarEstadoLogin(respuesta) {
    const datos = respuesta?.results;

    if (!datos) {
        throw new Error("Respuesta de autenticación no válida.");
    }

    csrfLogin = datos.csrf || "";

    if (datos.autenticado === true) {
        $("#clave").val("");

        window.location.replace("index.html");
        return;
    }

    if (datos.requiere_sucursal === true) {
        $("#clave").val("");

        renderSucursalesLogin(datos.sucursales || []);
        cambiarPasoLogin(3);
    }
}

// SUCURSALES AUTORIZADAS

function renderSucursalesLogin(sucursales) {
    const $lista = $("#listaSucursales").empty();

    sucursales.forEach(function(sucursal) {

        const $boton = $("<button>", {
            type: "button",
            class: "boton-sucursal"
        });

        $boton.prop(
            "disabled",
            sucursal.habilitada !== true
        );

        const $icono = $("<span>", {
            class: "sucursal-icono"
        }).html(
            '<svg viewBox="0 0 24 24" aria-hidden="true">' +
                '<path d="M3 9l2-5h14l2 5"/>' +
                '<path d="M3 9v3a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0V9"/>' +
                '<path d="M5 15v6h14v-6M10 21v-5h4v5"/>' +
            '</svg>'
        );

        const $informacion = $("<span>", {
            class: "sucursal-informacion"
        });

        $("<strong>")
            .text(sucursal.nombre)
            .appendTo($informacion);

        $("<small>")
            .text(
                sucursal.habilitada !== true
                    ? "Pendiente de habilitación"
                    : (sucursal.es_matriz ? "Matriz" : "Sucursal")
            )
            .appendTo($informacion);

        const $flecha = $("<span>", {
            class: "sucursal-flecha",
            "aria-hidden": "true"
        }).text("›");

        $boton.append(
            $icono,
            $informacion,
            $flecha
        );

        $boton.on("click", async function() {
            if (
                enviandoLogin ||
                sucursal.habilitada !== true
            ) return;

            await ejecutarAccesoLogin({
                action: "seleccionarSucursal",
                corp_id: String(sucursal.corp_id)
            });
        });

        $lista.append($boton);
    });
}

// CAMBIAR PASO

function cambiarPasoLogin(paso) {
    pasoLogin = paso;

    $("#vistaCorreo").prop("hidden", paso !== 1);
    $("#vistaClave").prop("hidden", paso !== 2);
    $("#vistaSucursal").prop("hidden", paso !== 3);

    const titulos = {
        1: "Bienvenido de nuevo",
        2: "Introduce tu contraseña",
        3: "Selecciona tu sucursal"
    };

    const descripciones = {
        1: "Introduce tu correo para acceder al sistema.",
        2: "Ingresa tu contraseña para continuar.",
        3: "Elige la sucursal donde vas a trabajar."
    };

    $("#tituloLogin").text(titulos[paso]);
    $("#mensajePaso").text(descripciones[paso]);

    mostrarErrorLogin("");

    if (paso === 2) {
        $("#correoElegido").text($("#correo").val());
        $("#clave").trigger("focus");

    } else {
        $("#clave")
            .val("")
            .attr("type", "password");

        $("#btnVerClave")
            .text("Mostrar")
            .attr("aria-pressed", "false")
            .attr("aria-label", "Mostrar contraseña");

        if (paso === 1) {
            $("#correo").trigger("focus");
        } else {
            const $sucursal = $("#listaSucursales button:not(:disabled)").first();

            if ($sucursal.length) {
                $sucursal.trigger("focus");
            } else {
                $("#btnCancelarAcceso").trigger("focus");
            }
        }
    }
}

// VALIDAR CORREO

function actualizarCorreoLogin() {
    const correo = $("#correo")[0];
    const valor = correo.value.trim();

    const valido = correo.checkValidity() &&
        /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(valor);

    $("#btnSiguienteCorreo").prop(
        "disabled",
        !valido || enviandoLogin
    );
}

// MOSTRAR MENSAJES

function mostrarErrorLogin(mensaje) {
    $("#errorLogin")
        .text(mensaje || "")
        .prop("hidden", !mensaje);
}