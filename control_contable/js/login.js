let pasoLogin = 1;
let enviandoLogin = false;
let csrfLogin = "";

const recuperacionLogin = {
    correo: "",
    solicitud: "",
    ticket: "",
    expira: 0,
    reenviarDesde: 0,
    reloj: null
};

let csrfRegistro = "";

const registroLogin = {
    correo: "",
    solicitud: "",
    ticket: ""
};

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
        if (!enviandoLogin) cambiarPasoLogin(1);
    });

    $("#btnVerClave").on("click", function() {
        alternarClaveLogin($("#clave"), $(this));
    });

    $("#clave").on("input", function() {
        mostrarErrorLogin("");
    });

    $("#btnAbrirRegistro").on("click", function() {
        if (enviandoLogin) return;

        $("#regCorreo").val($("#correo").val());
        cambiarPasoLogin(8);
    });

    $("#regVerClave").on("change", function() {
        $("#regClave, #regConfirmacion").attr(
            "type",
            this.checked ? "text" : "password"
        );
    });

    $(".js-reg-volver").on("click", function() {
        if (enviandoLogin) return;

        registroLogin.correo = "";
        registroLogin.solicitud = "";
        registroLogin.ticket = "";

        $("#regCodigo, #regClave, #regConfirmacion").val("");

        cambiarPasoLogin(1);
    });

    $("#regCodigo").on("input", function() {
        this.value = this.value.replace(/\D/g, "").slice(0, 6);
    });

    $("#formAcceso").on("submit", async function(e) {
        e.preventDefault();

        if (enviandoLogin) return;

        if (pasoLogin === 1) {
            $("#btnSiguienteCorreo").trigger("click");
            return;
        }

        if (pasoLogin === 4) return solicitarCodigoLogin();
        if (pasoLogin === 5) return verificarCodigoLogin();
        if (pasoLogin === 6) return restablecerClaveLogin();
        if ([8, 9, 10].includes(pasoLogin)) {
            return ejecutarRegistroLogin();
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

    $("#btnRegistroOtroCodigo").on("click", function() {
        if (enviandoLogin) return;

        registroLogin.solicitud = "";
        registroLogin.ticket = "";

        $("#regCodigo, #regClave, #regConfirmacion").val("");

        cambiarPasoLogin(8);
    });

    iniciarEventosRecuperacionLogin();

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
        timeout: [
    "solicitarRecuperacion",
    "restablecerPassword"
].includes(datos.action) ? 45000 : 20000,
        headers: {
            "X-CSRF-Token": csrfLogin
        }
    });
}

function solicitarRegistro(datos) {
    const formData = new FormData();

    Object.entries(datos).forEach(function([campo, valor]) {
        formData.append(campo, valor);
    });

    return $.ajax({
        type: "POST",
        url: "php/register.php",
        dataType: "json",
        data: formData,
        processData: false,
        contentType: false,
        cache: false,
        timeout: 30000,
        headers: {
            "X-CSRF-Token": csrfRegistro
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

        $boton.append($icono, $informacion, $flecha);

        $boton.on("click", async function() {
            if (enviandoLogin || sucursal.habilitada !== true) return;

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

    const vistas = {
        1: "#vistaCorreo",
        2: "#vistaClave",
        3: "#vistaSucursal",
        4: "#vistaRecuperar",
        5: "#vistaCodigo",
        6: "#vistaNuevaClave",
        7: "#vistaClaveActualizada",
        8: "#vistaRegistro",
        9: "#vistaRegistroCodigo",
        10: "#vistaRegistroClave"
    };

    Object.entries(vistas).forEach(function([numero, selector]) {
        $(selector).prop("hidden", Number(numero) !== paso);
    });

    const titulos = {
        1: "Bienvenido de nuevo",
        2: "Introduce tu contraseña",
        3: "Selecciona tu sucursal",
        4: "Recuperar contraseña",
        5: "Verifica tu correo",
        6: "Crea una nueva contraseña",
        7: "Contraseña actualizada",
        8: "Crea tu cuenta empresarial",
        9: "Verifica tu correo",
        10: "Establece tu contraseña"
    };

    const descripciones = {
        1: "Introduce tu correo para acceder al sistema.",
        2: "Ingresa tu contraseña para continuar.",
        3: "Elige la sucursal donde vas a trabajar.",
        4: "Te enviaremos un código de seguridad si el correo está registrado.",
        5: "Si el correo está registrado, recibirás un código de seis dígitos.",
        6: "Establece la contraseña que utilizarás para iniciar sesión.",
        7: "",
        8: "Registra tu empresa y comienza a gestionar tus operaciones.",
        9: "Introduce el código enviado a tu correo y establece tu contraseña.",
        10: "Crea la contraseña con la que accederás a tu cuenta empresarial."
    };

    $("#tituloLogin").text(titulos[paso]);
    $("#mensajePaso")
        .text(descripciones[paso])
        .prop("hidden", !descripciones[paso]);

    mostrarErrorLogin("");

    if (paso !== 2) {
    $("#clave").val("").attr("type", "password");

    actualizarIconoClaveLogin($("#btnVerClave"), false);
}

    if (paso !== 6) {
        limpiarClavesRecuperacionLogin();
    }

    detenerRelojRecuperacionLogin();
    actualizarControlesRecuperacionLogin();

    if (paso === 1) {
        actualizarCorreoLogin();
        $("#correo").trigger("focus");

    } else if (paso === 2) {
        $("#correoElegido").text($("#correo").val());
        $("#clave").trigger("focus");

    } else if (paso === 3) {
        const $sucursal = $("#listaSucursales button:not(:disabled)").first();
        ($sucursal.length ? $sucursal : $("#btnCancelarAcceso")).trigger("focus");

    } else if (paso === 4) {
        $("#recCorreo").trigger("focus");

    } else if (paso === 5) {
        iniciarRelojRecuperacionLogin();
        $("#recCodigo input").first().trigger("focus");

    } else if (paso === 6) {
        iniciarRelojRecuperacionLogin();
        $("#recClave").trigger("focus");

    } else if (paso === 7) {
        $("#btnVolverAlLogin").trigger("focus");
    } else if (paso === 8) {
        $("#regEmpresa").trigger("focus");

    } else if (paso === 9) {
        $("#regCodigo").trigger("focus");
    }else if (paso === 10) {
        $("#regClave").trigger("focus");
    }

    if (paso !== 10) {
        $("#regClave, #regConfirmacion")
            .val("")
            .attr("type", "password");

        $("#regVerClave").prop("checked", false);
    }
}

// VALIDAR CORREO Y MOSTRAR CONTRASEÑAS

function correoValidoLogin(input) {
    if (!input) return false;

    const valor = input.value.trim();

    return valor.length <= 190 &&
        input.checkValidity() &&
        /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(valor);
}

function actualizarCorreoLogin() {
    $("#btnSiguienteCorreo").prop(
        "disabled",
        !correoValidoLogin($("#correo")[0]) || enviandoLogin
    );
}

function actualizarIconoClaveLogin($boton, visible = false) {
    const icono = visible
        ? `<svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M3 3l18 18"/>
                <path d="M10.6 10.7a2 2 0 0 0 2.7 2.7"/>
                <path d="M9.9 5.2A11 11 0 0 1 12 5c6 0 10 7 10 7a18 18 0 0 1-3 3.7"/>
                <path d="M6.4 6.4C3.5 8.3 2 12 2 12s4 7 10 7a10 10 0 0 0 4.6-1.1"/>
           </svg>`
        : `<svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M2 12C5 7 8.3 5 12 5s7 2 10 7c-3 5-6.3 7-10 7S5 17 2 12Z"/>
                <circle cx="12" cy="12" r="3"/>
           </svg>`;

    const etiqueta = visible
        ? "Ocultar contraseña"
        : "Mostrar contraseña";

    $boton
        .html(icono)
        .attr("aria-pressed", String(visible))
        .attr("aria-label", etiqueta)
        .attr("title", etiqueta);
}

function alternarClaveLogin($campos, $boton) {
    const visible = $campos.first().attr("type") === "text";

    $campos.attr(
        "type",
        visible ? "password" : "text"
    );

    actualizarIconoClaveLogin($boton, !visible);
}

// MOSTRAR MENSAJES

function mostrarErrorLogin(mensaje) {
    $("#errorLogin")
        .text(mensaje || "")
        .prop("hidden", !mensaje);
}

// RECUPERACIÓN DE CONTRASEÑA

function iniciarEventosRecuperacionLogin() {

    $("#btnRecuperarClave").on("click", function() {
        if (enviandoLogin) return;

        abrirRecuperacionLogin($("#correo").val());
    });

    $(".js-rec-cancelar").on("click", function() {
        if (enviandoLogin) return;

        limpiarRecuperacionLogin();
        cambiarPasoLogin(2);
    });

    $(".js-rec-otro-correo").on("click", function() {
        if (enviandoLogin) return;

        abrirRecuperacionLogin(recuperacionLogin.correo);
    });

    $("#btnVolverAlLogin").on("click", function() {
        if (enviandoLogin) return;

        limpiarRecuperacionLogin();
        cambiarPasoLogin(2);
    });

    $("#recCorreo").on("input", function() {
        mostrarErrorLogin("");
        actualizarControlesRecuperacionLogin();
    });

    $("#btnReenviarCodigo").on("click", function() {
        solicitarCodigoLogin(true);
    });

   $("#btnVerNuevaClave").on("click", function() {
    alternarClaveLogin($("#recClave"), $(this));
});

$("#btnVerConfirmacion").on("click", function() {
    alternarClaveLogin($("#recConfirmacion"), $(this));
});

    $("#recClave, #recConfirmacion").on("input", function() {
        mostrarErrorLogin("");
        actualizarControlesRecuperacionLogin();
    });

    const $digitos = $("#recCodigo input");

    $digitos.on("focus", function() {
        this.select();
    });

    $digitos.on("input", function() {
        if (enviandoLogin || pasoLogin !== 5) return;

        const indice = $digitos.index(this);
        const texto = this.value.replace(/[^0-9]/g, "");

        mostrarErrorLogin("");

        if (texto.length > 1) {
            colocarCodigoLogin(texto, indice);
            return;
        }

        this.value = texto;
        $(this).toggleClass("rec-lleno", Boolean(texto));

        if (texto && indice < 5) {
            $digitos.eq(indice + 1).trigger("focus");
        }

        comprobarCodigoCompletoLogin();
    });

    $digitos.on("paste", function(e) {
        if (enviandoLogin || pasoLogin !== 5) return;

        e.preventDefault();

        const texto = (e.originalEvent.clipboardData?.getData("text") || "")
            .replace(/[^0-9]/g, "");

        if (texto) {
            mostrarErrorLogin("");
            colocarCodigoLogin(texto, $digitos.index(this));
        }
    });

    $digitos.on("keydown", function(e) {
        if (enviandoLogin) return;

        const indice = $digitos.index(this);

        if (e.key === "Backspace" && !this.value && indice > 0) {
            e.preventDefault();

            $digitos.eq(indice - 1)
                .val("")
                .removeClass("rec-lleno")
                .trigger("focus");

            mostrarErrorLogin("");
            actualizarControlesRecuperacionLogin();

        } else if (e.key === "ArrowLeft" && indice > 0) {
            e.preventDefault();
            $digitos.eq(indice - 1).trigger("focus");

        } else if (e.key === "ArrowRight" && indice < 5) {
            e.preventDefault();
            $digitos.eq(indice + 1).trigger("focus");
        }
    });
}

function abrirRecuperacionLogin(correo) {
    limpiarRecuperacionLogin();
    $("#recCorreo").val(correo || "");
    cambiarPasoLogin(4);
}

function limpiarCodigoLogin() {
    $("#recCodigo input").val("").removeClass("rec-lleno");
}

function limpiarClavesRecuperacionLogin() {
    $("#recClave, #recConfirmacion")
        .val("")
        .attr("type", "password");

    actualizarIconoClaveLogin($("#btnVerNuevaClave"), false);
    actualizarIconoClaveLogin($("#btnVerConfirmacion"), false);

    $("#recCoincidencia")
        .text("")
        .removeClass("rec-correcto rec-incorrecto");

    $("#recAyudaClave")
        .text("")
        .removeClass("rec-correcto rec-incorrecto")
        .prop("hidden", true);
}

function limpiarRecuperacionLogin() {
    detenerRelojRecuperacionLogin();

    Object.assign(recuperacionLogin, {
        correo: "",
        solicitud: "",
        ticket: "",
        expira: 0,
        reenviarDesde: 0
    });

    limpiarCodigoLogin();
    limpiarClavesRecuperacionLogin();
    $("#recCorreo").val("");
    $("#recCuentaCodigo").text("");
}

function obtenerCodigoLogin() {
    return $("#recCodigo input").map(function() {
        return this.value;
    }).get().join("");
}

function colocarCodigoLogin(texto, indice) {
    const digitos = texto.replace(/[^0-9]/g, "").slice(0, 6);
    const inicio = digitos.length === 6 ? 0 : indice;
    const $campos = $("#recCodigo input");

    $campos.slice(inicio).val("").removeClass("rec-lleno");

    for (let i = 0; i < digitos.length && inicio + i < 6; i++) {
        $campos.eq(inicio + i).val(digitos[i]).addClass("rec-lleno");
    }

    $campos.eq(Math.min(inicio + digitos.length, 5)).trigger("focus");
    comprobarCodigoCompletoLogin();
}

function comprobarCodigoCompletoLogin() {
    actualizarControlesRecuperacionLogin();

    if (/^[0-9]{6}$/.test(obtenerCodigoLogin())) {
        verificarCodigoLogin();
    }
}

// TEMPORIZADORES Y ESTADO DE LOS CONTROLES

function segundosRestantesLogin(fecha) {
    return Math.max(0, Math.ceil((fecha - Date.now()) / 1000));
}

function formatoTiempoLogin(segundos) {
    return String(Math.floor(segundos / 60)).padStart(2, "0") +
        ":" + String(segundos % 60).padStart(2, "0");
}

function iniciarRelojRecuperacionLogin() {
    detenerRelojRecuperacionLogin();
    actualizarControlesRecuperacionLogin();

    recuperacionLogin.reloj = setInterval(
        actualizarControlesRecuperacionLogin, 1000
    );
}

function detenerRelojRecuperacionLogin() {
    if (recuperacionLogin.reloj !== null) {
        clearInterval(recuperacionLogin.reloj);
        recuperacionLogin.reloj = null;
    }
}

function claveNuevaValidaLogin(clave) {
    return clave.length > 0 &&
        new TextEncoder().encode(clave).length <= 72 &&
        !clave.includes("\0");
}

function actualizarControlesRecuperacionLogin() {
    const vigente = segundosRestantesLogin(recuperacionLogin.expira);
    const espera = segundosRestantesLogin(recuperacionLogin.reenviarDesde);

    $("#btnEnviarCodigo").prop(
        "disabled",
        enviandoLogin || !correoValidoLogin($("#recCorreo")[0])
    );

    if (pasoLogin === 5) {

        $("#recVigenciaCodigo").text(vigente
            ? "Código válido durante " + formatoTiempoLogin(vigente)
            : "El código ha expirado. Solicita uno nuevo."
        );

        $("#btnVerificarCodigo").prop(
            "disabled",
            enviandoLogin || !vigente ||
            !/^[0-9]{6}$/.test(obtenerCodigoLogin())
        );

        $("#recCodigo input").prop("disabled", enviandoLogin || !vigente);

        $("#btnReenviarCodigo")
            .prop("disabled", enviandoLogin || espera > 0)
            .text(enviandoLogin ? $("#btnReenviarCodigo").text() :
                (espera ? "Reenviar en " + formatoTiempoLogin(espera) :
                    "Reenviar código"));
    }

    if (pasoLogin === 6) {
        const clave = $("#recClave").val();
        const confirmacion = $("#recConfirmacion").val();
        const cumple = claveNuevaValidaLogin(clave);
        const coincide = clave === confirmacion;

        $("#recVigenciaClave").text(vigente
            ? "Tiempo para guardar: " + formatoTiempoLogin(vigente)
            : "La autorización ha expirado. Solicita otro código."
        );

       $("#recAyudaClave")
    .removeClass("rec-correcto")
    .toggleClass("rec-incorrecto", Boolean(clave) && !cumple)
    .prop("hidden", !clave || cumple)
    .text(
        clave && !cumple
            ? "La contraseña contiene caracteres no válidos o supera el límite permitido."
            : ""
    );

        $("#recCoincidencia")
            .removeClass("rec-correcto rec-incorrecto")
            .text("");

        if (confirmacion) {
            $("#recCoincidencia")
                .addClass(coincide ? "rec-correcto" : "rec-incorrecto")
                .text(coincide ? "Las contraseñas coinciden." :
                    "Las contraseñas aún no coinciden.");
        }

        $("#btnRestablecerClave").prop(
            "disabled",
            enviandoLogin || !vigente || !cumple || !coincide
        );
    }
}

// PETICIONES DE RECUPERACIÓN: REUTILIZAR EL CSRF Y LA API DE LOGIN

async function peticionRecuperacionLogin(datos, selectorBoton, texto) {
    if (enviandoLogin) return null;

    enviandoLogin = true;
    mostrarErrorLogin("");

    const $boton = $(selectorBoton);
    const html = $boton.html();

    $(".rec-vista :input").prop("disabled", true);
    $boton.text(texto);

    try {

        if (!csrfLogin) {
            const estado = await solicitarLogin({ action: "estado" });

            procesarEstadoLogin(estado);

            if (
                estado.results?.autenticado ||
                estado.results?.requiere_sucursal
            ) {
                limpiarRecuperacionLogin();
                return null;
            }

            if (!csrfLogin) {
                throw new Error("No se pudo iniciar la recuperación. Intenta nuevamente.");
            }
        }

        const respuesta = await solicitarLogin(datos);

        if (!respuesta || respuesta.status !== "ok") {
            throw new Error(
                respuesta?.answer || "No fue posible completar la recuperación."
            );
        }

        return respuesta;

    } finally {

        enviandoLogin = false;
        $(".rec-vista :input").prop("disabled", false);
        $boton.html(html);

        actualizarCorreoLogin();
        actualizarControlesRecuperacionLogin();
    }
}

function errorRecuperacionLogin(error) {
    if (error.status === 403 || error.status === 410) {

        const correo = recuperacionLogin.correo || $("#recCorreo").val();

        if (error.status === 403) csrfLogin = "";

        abrirRecuperacionLogin(correo);
    }

    mostrarErrorLogin(
        error.responseJSON?.answer ||
        (error instanceof Error ? error.message : "") ||
        (error.statusText === "timeout"
            ? "El servidor tardó demasiado. Intenta nuevamente."
            : "No fue posible conectar con el servidor.")
    );
}

function idRecuperacionValidoLogin(valor) {
    return typeof valor === "string" && /^[a-f0-9]{64}$/.test(valor);
}

// SOLICITAR O REENVIAR EL CÓDIGO

async function solicitarCodigoLogin(reenviar = false) {

    if (
        enviandoLogin ||
        pasoLogin !== (reenviar ? 5 : 4) ||
        (reenviar && segundosRestantesLogin(recuperacionLogin.reenviarDesde))
    ) return;

    const correo = reenviar
        ? recuperacionLogin.correo
        : $("#recCorreo").val().trim().toLowerCase();

    if (!reenviar) {
        $("#recCorreo").val(correo);

        if (!correoValidoLogin($("#recCorreo")[0])) {
            mostrarErrorLogin("Introduce un correo electrónico válido.");
            $("#recCorreo").trigger("focus");
            return;
        }
    }

    try {

        const respuesta = await peticionRecuperacionLogin({
            action: "solicitarRecuperacion",
            correo: correo
        }, reenviar ? "#btnReenviarCodigo" : "#btnEnviarCodigo",
        "Solicitando código...");

        if (!respuesta) return;

        const datos = respuesta.results;
        const vigencia = Number(datos?.vigencia);
        const demora = Number(datos?.reenviar_en);

        if (
            !idRecuperacionValidoLogin(datos?.solicitud) ||
            !Number.isFinite(vigencia) || vigencia <= 0 ||
            !Number.isFinite(demora) || demora < 0
        ) {
            throw new Error("No se pudo iniciar la solicitud. Reintenta.");
        }

        Object.assign(recuperacionLogin, {
            correo: correo,
            solicitud: datos.solicitud,
            ticket: "",
            expira: Date.now() + vigencia * 1000,
            reenviarDesde: Date.now() + demora * 1000
        });

        $("#recCuentaCodigo").text(correo);
        limpiarCodigoLogin();
        cambiarPasoLogin(5);

    } catch (error) {
        errorRecuperacionLogin(error);
    }
}

// VERIFICAR AUTOMÁTICAMENTE CUANDO HAY SEIS DÍGITOS

async function verificarCodigoLogin() {
    if (enviandoLogin || pasoLogin !== 5) return;

    if (!segundosRestantesLogin(recuperacionLogin.expira)) {
        mostrarErrorLogin("El código ha expirado. Solicita uno nuevo.");
        return;
    }

    const codigo = obtenerCodigoLogin();

    if (!/^[0-9]{6}$/.test(codigo)) {
        mostrarErrorLogin("Introduce los seis dígitos del código.");
        return;
    }

    try {

        const respuesta = await peticionRecuperacionLogin({
            action: "verificarCodigoRecuperacion",
            solicitud: recuperacionLogin.solicitud,
            codigo: codigo
        }, "#btnVerificarCodigo", "Verificando código...");

        if (!respuesta) return;

        const datos = respuesta.results;
        const vigencia = Number(datos?.vigencia);

        if (
            !idRecuperacionValidoLogin(datos?.ticket) ||
            !Number.isFinite(vigencia) || vigencia <= 0
        ) {
            throw new Error("La autorización no es válida. Solicita otro código.");
        }

        recuperacionLogin.ticket = datos.ticket;
        recuperacionLogin.expira = Date.now() + vigencia * 1000;

        limpiarCodigoLogin();
        limpiarClavesRecuperacionLogin();
        cambiarPasoLogin(6);

    } catch (error) {

        if (error.status === 422) {
            limpiarCodigoLogin();
            actualizarControlesRecuperacionLogin();
            $("#recCodigo input").first().trigger("focus");
        }

        errorRecuperacionLogin(error);
    }
}

// RESTABLECER CONTRASEÑA

async function restablecerClaveLogin() {
    if (enviandoLogin || pasoLogin !== 6) return;

    if (!segundosRestantesLogin(recuperacionLogin.expira)) {
        const correo = recuperacionLogin.correo;
        abrirRecuperacionLogin(correo);
        mostrarErrorLogin("La autorización ha expirado. Solicita otro código.");
        return;
    }

    const clave = $("#recClave").val();
    const confirmacion = $("#recConfirmacion").val();

    if (!claveNuevaValidaLogin(clave)) {
    mostrarErrorLogin("Introduce una contraseña válida.");
    $("#recClave").trigger("focus");
    return;
}

    if (clave !== confirmacion) {
        mostrarErrorLogin("Las contraseñas no coinciden.");
        $("#recConfirmacion").trigger("focus");
        return;
    }

    try {

        const respuesta = await peticionRecuperacionLogin({
            action: "restablecerPassword",
            solicitud: recuperacionLogin.solicitud,
            ticket: recuperacionLogin.ticket,
            clave: clave,
            confirmacion: confirmacion
        }, "#btnRestablecerClave", "Guardando contraseña...");

        if (!respuesta) return;

        const correo = recuperacionLogin.correo;

        limpiarRecuperacionLogin();
        csrfLogin = "";

        $("#correo").val(correo);

        actualizarCorreoLogin();
        cambiarPasoLogin(7);

    } catch (error) {
        errorRecuperacionLogin(error);
    }
}

async function ejecutarRegistroLogin() {

    if (enviandoLogin || ![8, 9, 10].includes(pasoLogin)) return;

    const paso = pasoLogin;
    let datos;

    if (paso === 8) {

        const empresa = $("#regEmpresa").val().trim();
        const nombre = $("#regNombre").val().trim();
        const apellidos = $("#regApellidos").val().trim();
        const correo = $("#regCorreo").val().trim().toLowerCase();
        const pais = $("#regPais").val();
        const lada = $("#regLada").val();

        const whatsapp = $("#regWhatsApp").val()
            .replace(/[\s()-]/g, "");

        const modelos = $("#regModelos input:checked").map(function() {
            return this.value;
        }).get();

        $("#regCorreo").val(correo);

        if (!empresa || !nombre || !apellidos) {
            return mostrarErrorLogin("Completa los datos de tu empresa.");
        }

        if (Array.from(nombre + " " + apellidos).length > 170) {
            return mostrarErrorLogin("El nombre completo es demasiado largo.");
        }

        if (!correoValidoLogin($("#regCorreo")[0]) || correo.length > 150) {
            $("#regCorreo").trigger("focus");
            return mostrarErrorLogin("Introduce un correo electrónico válido.");
        }

        if (
            !/^[0-9]{7,12}$/.test(whatsapp) ||
            ((lada === "+52" || lada === "+1") && whatsapp.length !== 10) ||
            (lada + whatsapp).length > 16
        ) {
            $("#regWhatsApp").trigger("focus");
            return mostrarErrorLogin("Introduce un número de WhatsApp válido.");
        }

        if (!modelos.length) {
            return mostrarErrorLogin("Selecciona al menos un modelo de negocio.");
        }

        if (!$("#regAutorizacion").prop("checked")) {
            return mostrarErrorLogin("Confirma que tienes autorización para administrar la empresa.");
        }

        datos = {
            action: "solicitarRegistroEmpresa",
            empresa,
            nombre,
            apellidos,
            correo,
            pais,
            lada,
            whatsapp,
            modelos: JSON.stringify(modelos),
            autorizacion: "1"
        };

    } else if (paso === 9) {

        const codigo = $("#regCodigo").val();

        if (!/^[0-9]{6}$/.test(codigo)) {
            return mostrarErrorLogin("Introduce el código de seis dígitos.");
        }

        if (!idRecuperacionValidoLogin(registroLogin.solicitud)) {
            return mostrarErrorLogin("La solicitud ha expirado. Inicia nuevamente.");
        }

        datos = {
            action: "verificarCodigoRegistro",
            solicitud: registroLogin.solicitud,
            codigo
        };

    } else {

        const clave = $("#regClave").val();
        const confirmacion = $("#regConfirmacion").val();

        if (!claveNuevaValidaLogin(clave)) {
            return mostrarErrorLogin("Introduce una contraseña válida.");
        }

        if (clave !== confirmacion) {
            return mostrarErrorLogin("Las contraseñas no coinciden.");
        }

        if (
            !idRecuperacionValidoLogin(registroLogin.solicitud) ||
            !idRecuperacionValidoLogin(registroLogin.ticket)
        ) {
            return mostrarErrorLogin("La autorización no es válida.");
        }

        datos = {
            action: "confirmarRegistroEmpresa",
            solicitud: registroLogin.solicitud,
            ticket: registroLogin.ticket,
            clave,
            confirmacion
        };
    }

    const botones = {
        8: "#btnSolicitarRegistro",
        9: "#btnVerificarRegistro",
        10: "#btnConfirmarRegistro"
    };

    const mensajes = {
        8: "Solicitando código...",
        9: "Verificando correo...",
        10: "Creando empresa..."
    };

    const $boton = $(botones[paso]);
    const html = $boton.html();

    const $controles = $(
        "#vistaRegistro :input, " +
        "#vistaRegistroCodigo :input, " +
        "#vistaRegistroClave :input"
    );

    enviandoLogin = true;
    mostrarErrorLogin("");

    $controles.prop("disabled", true);
    $boton.text(mensajes[paso]);

    try {

        if (!csrfRegistro) {

            const estado = await solicitarRegistro({
                action: "estado"
            });

            csrfRegistro = estado.results?.csrf || "";

            if (!csrfRegistro) {
                throw new Error("No fue posible iniciar el registro.");
            }
        }

        const respuesta = await solicitarRegistro(datos);

        if (!respuesta || respuesta.status !== "ok") {
            throw new Error(
                respuesta?.answer || "No fue posible completar el registro."
            );
        }

        if (paso === 8) {

            const solicitud = respuesta.results?.solicitud;

            if (!idRecuperacionValidoLogin(solicitud)) {
                throw new Error("No fue posible crear la solicitud.");
            }

            registroLogin.correo = datos.correo;
            registroLogin.solicitud = solicitud;
            registroLogin.ticket = "";

            $("#regCorreoDestino").text(datos.correo);
            $("#regCodigo").val("");

            cambiarPasoLogin(9);

        } else if (paso === 9) {

            const ticket = respuesta.results?.ticket;

            if (!idRecuperacionValidoLogin(ticket)) {
                throw new Error("No fue posible verificar el correo.");
            }

            registroLogin.ticket = ticket;
            $("#regCodigo").val("");

            cambiarPasoLogin(10);

        } else {

            $("#correo").val(registroLogin.correo);

            registroLogin.correo = "";
            registroLogin.solicitud = "";
            registroLogin.ticket = "";
            csrfRegistro = "";

            $("#regEmpresa, #regNombre, #regApellidos, #regCorreo").val("");
            $("#regCodigo, #regClave, #regConfirmacion, #regWhatsApp").val("");
            $("#regModelos input, #regAutorizacion, #regVerClave")
                .prop("checked", false);

            $("#regPais").val("MX");
            $("#regLada").val("+52");

            cambiarPasoLogin(1);

            $("#mensajePaso").text(
                "¡Tu empresa ha sido registrada correctamente! Inicia sesión para comenzar."
            );
        }

    } catch (error) {

        if (error.status === 403) csrfRegistro = "";

        if (error.status === 410) {
            registroLogin.solicitud = "";
            registroLogin.ticket = "";
            cambiarPasoLogin(8);
        }

        mostrarErrorLogin(
            error.responseJSON?.answer ||
            error.message ||
            "No fue posible completar el registro."
        );

    } finally {

        enviandoLogin = false;

        $controles.prop("disabled", false);
        $boton.html(html);

        actualizarCorreoLogin();

        const focos = {
            8: "#regEmpresa",
            9: "#regCodigo",
            10: "#regClave"
        };

        if (focos[pasoLogin]) {
            $(focos[pasoLogin]).trigger("focus");
        }
    }
}

