/* ==========================================
   ADMINISTRACIÓN DE COMISIONES
========================================== */

function bindComisiones() {

    const $modal = $("#cmModal");

    if (!$modal.length || $modal.data("cm-inicializado")) {
        return;
    }

    $modal.data("cm-inicializado", true);

    const modal = bootstrap.Modal.getOrCreateInstance(
        $modal[0]
    );

    const $form = $("#cmFormulario");

    let comisiones = [];
    let consultado = false;
    let ocupado = false;
    let comisionEliminar = null;
    let catalogoModificado = false;

    const formatoPorcentaje = new Intl.NumberFormat("es-MX", {
        minimumFractionDigits: 0,
        maximumFractionDigits: 4
    });

    const formatoMoneda = new Intl.NumberFormat("es-MX", {
        style: "currency",
        currency: "MXN",
        minimumFractionDigits: 2,
        maximumFractionDigits: 4
    });


    /* ==========================================
       NAVEGACIÓN Y MENSAJES
    ========================================== */

    function mostrarPanel(panel) {

        $("#cmListadoPanel").toggleClass(
            "d-none", panel !== "listado"
        );

        $("#cmFormularioPanel").toggleClass(
            "d-none", panel !== "formulario"
        );

        $("#cmEliminarPanel").toggleClass(
            "d-none", panel !== "eliminar"
        );

        $modal.find(".modal-body").scrollTop(0);

    }


    function mostrarMensaje(texto = "", tipo = "danger") {

    if (!texto) return;

    const configuraciones = {
        success: {
            icon: "success",
            title: "¡Operación exitosa!"
        },
        danger: {
            icon: "error",
            title: "Ocurrió un error"
        },
        warning: {
            icon: "warning",
            title: "Aviso"
        },
        info: {
            icon: "info",
            title: "Información"
        }
    };

    const config = configuraciones[tipo] ||
                   configuraciones.danger;

    return Swal.fire({

        icon: config.icon,
        title: config.title,
        text: texto,

        target: $modal[0],

        confirmButtonText: "Aceptar",
        confirmButtonColor: "#086b47",

        allowOutsideClick: false,
        keydownListenerCapture: true

    });

}


    /* ==========================================
       PETICIONES AL BACKEND
    ========================================== */

    async function solicitar(action, datos = {}) {

        let respuesta;

        try {

            respuesta = await $.ajax({
                type: "POST",
                url: "php/index.php",
                dataType: "json",
                timeout: 15000,

                data: {
                    ...datos,
                    action: action
                }
            });

        } catch (xhr) {

            const esModificacion = [
                "guardarComision",
                "eliminarComision"
            ].includes(action);

            const mensaje = xhr?.responseJSON?.answer ||

                (esModificacion
                    ? "No fue posible confirmar la operación. " +
                      "Consulta el listado antes de volver a intentarlo."
                    : "No fue posible consultar las comisiones.");

            throw new Error(mensaje);

        }

        if (!respuesta || respuesta.status !== "ok") {

            throw new Error(
                respuesta?.answer ||
                "No fue posible completar la operación."
            );

        }

        return respuesta;

    }

    async function ejecutar(tarea) {

        if (ocupado || !window.CSM_ES_ADMIN) return;

        ocupado = true;

        $modal.find(".js-cm-control")
            .prop("disabled", true);

        $modal.find(".modal-content")
            .attr("aria-busy", "true");

        let foco = null;

        try {

            foco = await tarea();

        } catch (error) {

             await mostrarMensaje(
        error.message || "Ocurrió un error inesperado.",
        "danger"
    );

        } finally {

            ocupado = false;

            $modal.find(".js-cm-control")
                .prop("disabled", false);

            $modal.find(".modal-content")
                .removeAttr("aria-busy");

            if (foco) {
                $(foco).trigger("focus");
            }

        }

    }


    /* ==========================================
       MOSTRAR LISTADO
    ========================================== */

    function renderComisiones() {

        const $tabla = $("#cmTabla").empty();

        const normalizar = valor => String(valor || "")
            .normalize("NFD")
            .replace(/[\u0300-\u036f]/g, "")
            .toLowerCase()
            .trim();

        const buscar = normalizar(
            $("#cmBuscar").val()
        );

        const registros = comisiones.filter(function(item) {

            return normalizar(item.nombre).includes(buscar);

        });


        // ESTADOS VACÍOS

        if (!consultado || !registros.length) {

            let icono = "bi-percent";
            let titulo = "Todavía no hay comisiones";
            let descripcion = "Agrega una comisión para comenzar.";

            if (!consultado) {

                icono = "bi-cloud-arrow-down";
                titulo = "Listado no disponible";
                descripcion = "Utiliza el botón de actualizar.";

            } else if (buscar) {

                icono = "bi-search";
                titulo = "No encontramos resultados";
                descripcion = "Intenta buscar con otro nombre.";

            }

            const $vacio = $("<div>", {
                class: "cm-estado-vacio"
            });

            $("<i>", {
                class: "bi " + icono,
                "aria-hidden": "true"
            }).appendTo($vacio);

            $("<strong>")
                .text(titulo)
                .appendTo($vacio);

            $("<small>")
                .text(descripcion)
                .appendTo($vacio);

            $("<tr>").append(
                $("<td>", {
                    colspan: 3
                }).append($vacio)
            ).appendTo($tabla);

        } else {

            const fragmento = document.createDocumentFragment();

            registros.forEach(function(item) {

                const id = Number(item.id);

                const porcentaje = Number(item.porcentaje);
                const extra = Number(item.monto_extra);

                const tarifas = [];

                if (porcentaje > 0) {

                    tarifas.push(
                        formatoPorcentaje.format(porcentaje) + "%"
                    );

                }

                if (extra > 0 || porcentaje === 0) {

                    tarifas.push(
                        formatoMoneda.format(extra)
                    );

                }

                const $nombre = $("<div>", {
                    class: "cm-comision-nombre"
                });

                const $icono = $("<span>", {
                    class: "cm-comision-icono",
                    "aria-hidden": "true"
                }).append(
                    $("<i>", {
                        class: "bi bi-percent"
                    })
                );

                $nombre.append(

    $icono,

    $("<div>").append(

        $("<strong>").text(item.nombre),

        $("<small>", {
            class: "d-block text-secondary mt-1"
        }).text(
            item.tipo_aplicacion === "RECARGO"
                ? "Recargo al cliente"
                : "Gasto de la empresa"
        )

    )

);

                const $acciones = $("<div>", {
                    class: "cm-acciones"
                });

                const $editar = $("<button>", {

                    type: "button",

                    class: "btn cm-btn-editar " +
                           "js-cm-editar js-cm-control",

                    title: "Editar comisión",

                    "aria-label": "Editar " + item.nombre

                }).attr("data-id", id).append(
                    $("<i>", {
                        class: "bi bi-pencil-square",
                        "aria-hidden": "true"
                    })
                );

                const $eliminar = $("<button>", {

                    type: "button",

                    class: "btn cm-btn-eliminar " +
                           "js-cm-eliminar js-cm-control",

                    title: "Eliminar comisión",

                    "aria-label": "Eliminar " + item.nombre

                }).attr("data-id", id).append(
                    $("<i>", {
                        class: "bi bi-trash3",
                        "aria-hidden": "true"
                    })
                );

                $acciones.append($editar, $eliminar);

                $("<tr>").append(

                    $("<td>").append($nombre),

                    $("<td>").append(
                        $("<span>", {
                            class: "cm-tarifa"
                        }).text(tarifas.join(" + "))
                    ),

                    $("<td>", {
                        class: "text-end"
                    }).append($acciones)

                ).appendTo(fragmento);

            });

            $tabla.append(fragmento);

        }


        // INFORMACIÓN DEL LISTADO

        let conteo = "";

        if (consultado) {

            if (buscar) {

                conteo = registros.length + " de " +
                    comisiones.length + " comisiones";

            } else {

                conteo = comisiones.length +
                    (comisiones.length === 1
                        ? " comisión registrada"
                        : " comisiones registradas");

            }

        }

        $("#cmConteo").text(conteo);

        // Mantener bloqueadas las acciones mientras
        // exista una petición en proceso.

        $tabla.find(".js-cm-control")
            .prop("disabled", ocupado);

    }


    /* ==========================================
       CONSULTAR COMISIONES
    ========================================== */

    async function cargarComisiones(mensajeExito = "") {

        consultado = false;
        comisiones = [];

        $("#cmConteo").text("Consultando comisiones...");

        $("#cmTabla").empty().append(

            $("<tr>").append(

                $("<td>", {
                    colspan: 3,
                    class: "text-center py-5 text-secondary"
                }).append(

                    $("<span>", {
                        class: "spinner-border spinner-border-sm me-2",
                        "aria-hidden": "true"
                    }),

                    document.createTextNode(
                        "Consultando comisiones..."
                    )

                )

            )

        );

        try {

            const respuesta = await solicitar(
                "getComisiones"
            );

            if (!Array.isArray(
                respuesta.results?.comisiones
            )) {

                throw new Error(
                    "El servidor devolvió un catálogo no válido."
                );

            }

            comisiones = respuesta.results.comisiones;
            consultado = true;

            renderComisiones();

            if (mensajeExito) {

                await mostrarMensaje(
        mensajeExito,
        "success"
    );

            }

        } catch (error) {

            renderComisiones();

            await mostrarMensaje(

    mensajeExito
        ? mensajeExito + " " +
          "No fue posible actualizar el listado."
        : error.message,

    mensajeExito ? "warning" : "danger"

);

        }

    }

    function abrirFormulario(comision = null) {

        $form[0].reset();

        $("#cmPorcentaje")[0].setCustomValidity("");

        const editar = comision !== null;

        $("#cmId").val(
            editar ? comision.id : 0
        );

        $("#cmNombre").val(
            editar ? comision.nombre : ""
        );

        $("#cmPorcentaje").val(
            editar ? comision.porcentaje : "0"
        );

        $("#cmMontoExtra").val(editar ? comision.monto_extra : "0.00");

        $("#cmTipoAplicacion").val(editar ? comision.tipo_aplicacion : "GASTO").trigger("change");

        $("#cmTituloFormulario").text(
            editar ? "Editar comisión" : "Nueva comisión"
        );

        $("#cmDescripcionFormulario").text(

            editar
                ? "Actualiza los datos de la tarifa de pago."
                : "Configura una nueva tarifa de pago."

        );

        $("#cmTextoGuardar").text(
            editar ? "Guardar cambios" : "Guardar comisión"
        );

        mostrarPanel("formulario");

        if (!ocupado) {
            $("#cmNombre").trigger("focus");
        }

    }


    /* ==========================================
       ABRIR MÓDULO
    ========================================== */

    $("#btnComisiones").on("click", function() {

        if (!window.CSM_ES_ADMIN || ocupado) return;

        $("#cmBuscar").val("");

        comisionEliminar = null;
        
        mostrarPanel("listado");

        modal.show();

        ejecutar(cargarComisiones);

    });

    $("#cmBuscar").on("input", function() {

        if (!ocupado) {
            renderComisiones();
        }

    });

    $("#cmActualizar").on("click", function() {

        ejecutar(cargarComisiones);

    });

    $("#cmNuevo").on("click", function() {

        if (!ocupado) {

            abrirFormulario();

        }

    });

    $modal.on("click", ".js-cm-editar", function() {

        const id = Number($(this).attr("data-id"));

        if (!Number.isSafeInteger(id) || id <= 0) {
            return;
        }

        ejecutar(async function() {

            const respuesta = await solicitar(
                "getComisiones",
                { id: id }
            );

            const comision = respuesta.results?.comision;

            if (!comision || Number(comision.id) !== id) {

                throw new Error(
                    "La comisión no está disponible."
                );

            }

            abrirFormulario(comision);

            return "#cmNombre";

        });

    });


    $("#cmPorcentaje").on("input", function() {

        this.setCustomValidity("");

    });

    $("#cmTipoAplicacion").on("change", function() {

    const recargo = this.value === "RECARGO";

    $("#cmAyudaAplicacion").text(
        recargo
            ? "La comisión se sumará automáticamente al total de la venta."
            : "La empresa absorbe la comisión. El total de la venta no cambia."
    );

});


    $form.on("submit", function(e) {

        e.preventDefault();

        if (ocupado || !window.CSM_ES_ADMIN) return;

        const id = Number($("#cmId").val());

        const nombre = $("#cmNombre").val().trim();

        const porcentaje = $("#cmPorcentaje").val().trim();

        const extra = $("#cmMontoExtra").val().trim();

        const campoPorcentaje = $("#cmPorcentaje")[0];

        if (!Number.isSafeInteger(id) || id < 0) {

            mostrarMensaje(
                "El identificador de la comisión no es válido."
            );

            return;

        }

        if (!nombre) {

    mostrarMensaje(
        "Escribe el nombre de la comisión.",
        "warning"
    ).then(function() {

        $("#cmNombre").trigger("focus");

    });

    return;

}

        if (
            !Number.isFinite(Number(porcentaje)) ||
            Number(porcentaje) < 0 ||
            Number(porcentaje) > 100
        ) {

            campoPorcentaje.setCustomValidity(
                "El porcentaje debe estar entre 0 y 100."
            );

            campoPorcentaje.reportValidity();

            return;

        }

        if (!$form[0].reportValidity()) return;

        const datos = {
    id: id,
    nombre: nombre,
    porcentaje: porcentaje,
    monto_extra: extra || "0",
    tipo_aplicacion: $("#cmTipoAplicacion").val()
};

        ejecutar(async function() {

            const respuesta = await solicitar(
                "guardarComision",
                datos
            );

            catalogoModificado = true;

            // Mostrar la comisión guardada aunque
            // existiera una búsqueda previa.

            $("#cmBuscar").val("");

            mostrarPanel("listado");

            await cargarComisiones(respuesta.answer);

            return "#cmBuscar";

        });

    });


    /* ==========================================
       PREPARAR ELIMINACIÓN
    ========================================== */

    $modal.on("click", ".js-cm-eliminar", function() {

        if (ocupado) return;

        const id = Number($(this).attr("data-id"));

        const comision = comisiones.find(function(item) {

            return Number(item.id) === id;

        });

        if (!comision) return;

        comisionEliminar = comision;

        $("#cmNombreEliminar").text(
            comision.nombre
        );

        mostrarPanel("eliminar");

        $("#cmCancelarEliminar").trigger("focus");

    });


    /* ==========================================
       CONFIRMAR ELIMINACIÓN LÓGICA
    ========================================== */

    $("#cmConfirmarEliminar").on("click", function() {

        if (ocupado || !comisionEliminar) return;

        const id = Number(comisionEliminar.id);

        if (!Number.isSafeInteger(id) || id <= 0) {
            return;
        }

        ejecutar(async function() {

            const respuesta = await solicitar(
                "eliminarComision",
                { id: id }
            );

            catalogoModificado = true;

            comisionEliminar = null;

            mostrarPanel("listado");

            await cargarComisiones(respuesta.answer);

            return "#cmBuscar";

        });

    });

    $modal.on("click", ".js-cm-volver", function() {

        if (ocupado) return;

        comisionEliminar = null;

        mostrarPanel("listado");

        $("#cmBuscar").trigger("focus");

    });

    $modal.on("shown.bs.modal", function() {

        if (!ocupado) {

            $("#cmBuscar").trigger("focus");

        }

    });


    $modal.on("hide.bs.modal", function(e) {

        if (ocupado) {

            e.preventDefault();

        }

    });


    $modal.on("hidden.bs.modal", function() {

    $form[0].reset();

    $("#cmPorcentaje")[0].setCustomValidity("");

    $("#cmBuscar").val("");

    $("#cmTabla").empty();

    $("#cmConteo").text("");

    comisiones = [];
    consultado = false;
    comisionEliminar = null;

    mostrarPanel("listado");

    // ACTUALIZAR CATÁLOGO DE UNA VENTA ABIERTA

    if (catalogoModificado) {

        catalogoModificado = false;

        if (
            state.moduloActual === "ventas" &&
            state.submoduloActual === "captura" &&
            $("#formVentaNota").length &&
            !state.ventaNota.tipoBloqueado &&
            !state.guardandoVentaNota &&
            !state.guardandoVentaRapida
        ) {

            cargarContextoComercialVenta();

        }

    }

});

}