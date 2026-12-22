// COTIZACIONES COMERCIALES

var estadoCotizaciones = null;

function peticionCotizacion(action, datos) {
    return $.ajax({
        url: "php/index.php",
        type: "POST",
        dataType: "json",
        timeout: 30000,
        data: $.extend({}, datos || {}, {action: action})
    });
}

function vistaCotizacionVigente(vista) {
    return estadoCotizaciones === vista &&
        state.versionVista === vista.version &&
        state.moduloActual === "ventas" &&
        state.submoduloActual === "cotizaciones";
}

function mensajeErrorCotizacion(r) {
    var respuesta = r && (r.responseJSON || r);

    return respuesta && respuesta.answer ||
        "No fue posible completar la operación. Intenta nuevamente.";
}

function campoCotizacion(nombre, etiqueta, tipo, columna, atributos) {
    atributos = atributos || "";

    var control = tipo === "select"
        ? '<select class="form-select" name="' + nombre + '" ' + atributos + '></select>'
        : tipo === "textarea"
            ? '<textarea class="form-control" name="' + nombre + '" rows="3" ' + atributos + '></textarea>'
            : '<input class="form-control" name="' + nombre + '" type="' + tipo + '" ' + atributos + '>';

    return '<div class="cot-campo ' + columna + '">' +
        '<label class="d-block">' +
            '<span class="form-label d-block">' + etiqueta + '</span>' +
            control +
        '</label>' +
    '</div>';
}

function opcionesCotizacion($select, datos, primera, valor) {
    $select.empty();

    if (primera !== null) {
        $select.append(new Option(primera, "0"));
    }

    $.each(datos || [], function(i, dato) {
        $select.append(new Option(dato.nombre, dato.id));
    });

    if (valor !== null && valor !== undefined && valor !== "") {
        if (!$select.find("option").filter(function() {
            return this.value === String(valor);
        }).length) {
            $select.append(new Option("No disponible (" + valor + ")", valor));
        }

        $select.val(String(valor));
    }
}

function estadoVisualCotizacion(estado) {
    var colores = {
        BORRADOR: "bg-secondary-subtle text-secondary",
        PENDIENTE: "bg-warning-subtle text-warning-emphasis",
        ACEPTADA: "bg-success-subtle text-success",
        RECHAZADA: "bg-danger-subtle text-danger",
        CANCELADA: "bg-danger-subtle text-danger",
        CONVERTIDA: "bg-primary-subtle text-primary",
        VENCIDA: "bg-danger-subtle text-danger"
    };

    return '<span class="badge rounded-pill px-3 py-2 ' +
        (colores[estado] || colores.BORRADOR) + '">' +
        vmEscapar(estado || "BORRADOR") +
    '</span>';
}

function renderCotizaciones() {
    estadoCotizaciones = {
        version: state.versionVista,
        solicitud: 0,
        pagina: 1,
        formulario: null,
        filtros: {
            buscar: "",
            estado: "TODAS",
            inicio: "",
            fin: ""
        }
    };

    $("#contenidoModulo").html('<div id="cotPantalla" class="cot-pantalla"></div>');

    renderListadoCotizaciones();
}

function renderListadoCotizaciones() {
    var vista = estadoCotizaciones;

    if (!vista || !vistaCotizacionVigente(vista)) return;

    vista.formulario = null;

    $("#tituloPantalla").text("Cotizaciones");
    $("#descripcionPantalla").text("Crea y administra tus cotizaciones comerciales.");
    $("#iconoPantalla").attr("class", "bi bi-file-earmark-text");

    $("#cotPantalla").html(
        '<section class="nota-bloque cot-panel mb-3">' +
            '<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">' +
                '<div class="nota-seccion-titulo mb-0">' +
                    '<i class="bi bi-file-earmark-text"></i>' +
                    '<div><h2>Historial de cotizaciones</h2>' +
                    '<small>Consulta y administra tus propuestas comerciales.</small></div>' +
                '</div>' +
                '<button type="button" id="cotNueva" class="btn btn-success">' +
                    '<i class="bi bi-plus-lg me-2"></i>Nueva cotización' +
                '</button>' +
            '</div>' +
            '<form id="cotFiltros" class="row g-3 align-items-end">' +
                '<div class="col-lg-7">' +
                    '<label class="form-label" for="cotBuscar">Buscar cotizaciones</label>' +
                    '<input id="cotBuscar" class="form-control" maxlength="100" placeholder="Folio, cliente, vendedor o proyecto">' +
                '</div>' +
                '<div class="col-lg-3">' +
                    '<label class="form-label" for="cotEstado">Estado</label>' +
                    '<select id="cotEstado" class="form-select">' +
                        '<option value="TODAS">Todas las cotizaciones</option>' +
                        '<option value="BORRADOR">Borradores</option>' +
                        '<option value="PENDIENTE">Pendientes</option>' +
                        '<option value="ACEPTADA">Aceptadas</option>' +
                        '<option value="RECHAZADA">Rechazadas</option>' +
                        '<option value="VENCIDA">Vencidas</option>' +
                        '<option value="CANCELADA">Canceladas</option>' +
                        '<option value="CONVERTIDA">Convertidas</option>' +
                    '</select>' +
                '</div>' +
                '<div class="col-lg-2">' +
                    '<button type="submit" class="btn btn-success w-100">' +
                        '<i class="bi bi-search me-2"></i>Buscar' +
                    '</button>' +
                '</div>' +
                '<div class="col-12">' +
                    '<button type="button" class="btn btn-link text-success text-decoration-none px-0" data-bs-toggle="collapse" data-bs-target="#cotMasFiltros">' +
                        '<i class="bi bi-sliders2 me-2"></i>Más filtros' +
                    '</button>' +
                    '<div class="collapse" id="cotMasFiltros">' +
                        '<div class="row g-3 pt-2">' +
                            '<div class="col-md-5">' +
                                '<label class="form-label" for="cotInicio">Desde</label>' +
                                '<input type="date" id="cotInicio" class="form-control">' +
                            '</div>' +
                            '<div class="col-md-5">' +
                                '<label class="form-label" for="cotFin">Hasta</label>' +
                                '<input type="date" id="cotFin" class="form-control">' +
                            '</div>' +
                            '<div class="col-md-2 d-flex align-items-end">' +
                                '<button type="button" id="cotLimpiar" class="btn btn-outline-secondary w-100">Limpiar</button>' +
                            '</div>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</form>' +
        '</section>' +

        '<section class="nota-bloque cot-panel">' +
            '<div class="d-flex justify-content-between align-items-center mb-3">' +
                '<h2 class="h6 fw-bold mb-0">Cotizaciones registradas</h2>' +
                '<span id="cotResultado" class="text-secondary small" aria-live="polite"></span>' +
            '</div>' +
            '<div class="table-responsive">' +
                '<table class="table align-middle mb-0 cot-tabla">' +
                    '<thead><tr>' +
                        '<th>FOLIO</th><th>DESCRIPCIÓN</th><th>ESTADO</th>' +
                        '<th>VENDEDOR</th><th>CLIENTE</th><th class="text-end">TOTAL</th>' +
                    '</tr></thead>' +
                    '<tbody id="cotListado"></tbody>' +
                '</table>' +
            '</div>' +
            '<div id="cotPaginacion" class="d-flex justify-content-center gap-2 align-items-center mt-3"></div>' +
        '</section>'
    );

    $("#cotBuscar").val(vista.filtros.buscar);
    $("#cotEstado").val(vista.filtros.estado);
    $("#cotInicio").val(vista.filtros.inicio);
    $("#cotFin").val(vista.filtros.fin);

    $("#cotNueva").on("click", function() {
        abrirFormularioCotizacion(0);
    });

    $("#cotFiltros").on("submit", function(e) {
        e.preventDefault();

        vista.filtros = {
            buscar: $.trim($("#cotBuscar").val()),
            estado: $("#cotEstado").val(),
            inicio: $("#cotInicio").val(),
            fin: $("#cotFin").val()
        };

        consultarCotizaciones(1);
    });

    $("#cotLimpiar").on("click", function() {
        $("#cotBuscar, #cotInicio, #cotFin").val("");
        $("#cotEstado").val("TODAS");
        $("#cotFiltros").trigger("submit");
    });

    $("#cotPaginacion").on("click", "button[data-pagina]", function() {
        consultarCotizaciones(Number($(this).data("pagina")));
    });

    $("#cotListado").on("click", "[data-accion]", function() {
        var cotizacion = $(this).closest("tr").data("cotizacion");

        accionCotizacion($(this).data("accion"), cotizacion);
    });

    consultarCotizaciones(vista.pagina);
}

function consultarCotizaciones(pagina) {
    var vista = estadoCotizaciones;
    var solicitud = ++vista.solicitud;

    $("#cotResultado").text("Consultando cotizaciones...");
    $("#cotPaginacion").empty();

    $("#cotListado").html(
        '<tr><td colspan="6" class="text-center py-5 text-secondary">' +
        '<span class="spinner-border spinner-border-sm me-2"></span>Cargando cotizaciones...</td></tr>'
    );

    peticionCotizacion("getCotizaciones", $.extend({
        pagina: pagina,
        limite: 25
    }, vista.filtros)).done(function(r) {
        if (!vistaCotizacionVigente(vista) ||
            vista.solicitud !== solicitud || vista.formulario) return;

        if (r.status !== "ok") {
            $("#cotListado").html('<tr><td colspan="6" class="text-center py-4">Consulta no disponible.</td></tr>');
            $("#cotResultado").text("No se pudo cargar el historial");

            return Swal.fire("Aviso", mensajeErrorCotizacion(r), "warning");
        }

        var datos = r.results;
        var $tabla = $("#cotListado").empty();

        vista.pagina = Number(datos.pagina);

        $("#cotResultado").text(datos.total + (Number(datos.total) === 1
            ? " cotización encontrada" : " cotizaciones encontradas"));

        if (!datos.cotizaciones.length) {
            $tabla.html(
                '<tr><td colspan="6" class="text-center text-secondary py-5">' +
                'No se encontraron cotizaciones.</td></tr>'
            );
        }

        $.each(datos.cotizaciones, function(i, q) {
            var $fila = $("<tr>").data("cotizacion", q);
            var estado = q.estado_visual || q.estado;
            var vinculada = q.pedido_id != null || q.venta_id != null;

            var opciones =
                '<button class="dropdown-item" data-accion="ver"><i class="bi bi-eye me-2"></i>Ver cotización</button>' +
                '<button class="dropdown-item" data-accion="pdf"><i class="bi bi-printer me-2"></i>Imprimir / PDF</button>';

            if (!vinculada && ["BORRADOR", "PENDIENTE"].indexOf(q.estado) !== -1) {
                opciones += '<button class="dropdown-item" data-accion="editar"><i class="bi bi-pencil-square me-2"></i>Editar</button>';
            }

            if (!vinculada && estado === "PENDIENTE") {
                opciones += '<button class="dropdown-item text-success" data-accion="ACEPTADA">Marcar como aceptada</button>';
            }

            if (!vinculada && q.estado === "PENDIENTE") {
                opciones += '<button class="dropdown-item" data-accion="RECHAZADA">Marcar como rechazada</button>';
            }

            if (!vinculada && ["BORRADOR", "PENDIENTE", "ACEPTADA"].indexOf(q.estado) !== -1) {
                opciones += '<button class="dropdown-item text-danger" data-accion="CANCELADA">Cancelar cotización</button>';
            }

            $fila.html(
                '<td>' +
                    '<button type="button" class="btn btn-outline-secondary fw-semibold mb-2" data-accion="ver">' +
                        vmEscapar(q.folio) + '<i class="bi bi-arrow-right ms-2"></i>' +
                    '</button>' +
                    '<div class="dropdown">' +
                        '<button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">Acciones</button>' +
                        '<div class="dropdown-menu shadow-sm">' + opciones + '</div>' +
                    '</div>' +
                '</td>' +
                '<td><strong>' + vmEscapar(q.titulo || "Cotización comercial") + '</strong>' +
                    '<small class="text-secondary d-block mt-1">' + vmEscapar(q.fecha_alta) + '</small>' +
                    '<small class="text-secondary d-block">Vigencia: ' + vmEscapar(q.fecha_vencimiento) + '</small>' +
                '</td>' +
                '<td>' + estadoVisualCotizacion(estado) + '</td>' +
                '<td>' + vmEscapar(q.vendedor || "Sin asignar") + '</td>' +
                '<td>' + vmEscapar(q.cliente || "Por definir") + '</td>' +
                '<td class="text-end text-success fw-bold">' + monedaMXN(q.total) + '</td>'
            );

            $tabla.append($fila);
        });

        if (Number(datos.paginas) > 1) {
            $("#cotPaginacion").append(
                $("<button>", {
                    type: "button",
                    class: "btn btn-outline-secondary btn-sm",
                    text: "Anterior",
                    disabled: vista.pagina <= 1
                }).attr("data-pagina", vista.pagina - 1),

                $("<span>", {
                    class: "small text-secondary",
                    text: vista.pagina + " de " + datos.paginas
                }),

                $("<button>", {
                    type: "button",
                    class: "btn btn-outline-secondary btn-sm",
                    text: "Siguiente",
                    disabled: vista.pagina >= Number(datos.paginas)
                }).attr("data-pagina", vista.pagina + 1)
            );
        }

    }).fail(function(xhr) {
        if (!vistaCotizacionVigente(vista) ||
            vista.solicitud !== solicitud || vista.formulario) return;

        $("#cotListado").html('<tr><td colspan="6" class="text-center text-danger py-4">No fue posible consultar las cotizaciones.</td></tr>');
        $("#cotResultado").text("Error de consulta");

        Swal.fire("Aviso", mensajeErrorCotizacion(xhr), "warning");
    });
}

// CAPTURA Y EDICIÓN DE COTIZACIONES

function abrirFormularioCotizacion(id) {
    var vista = estadoCotizaciones;

    if (!vista || !vistaCotizacionVigente(vista)) return;

    var formulario = {
        id: Number(id) || 0,
        version: 0,
        estado: "BORRADOR",
        secuencia: 0,
        versionPrecios: 0,
        timer: null,
        modificado: false,
        ocupado: false,
        pendiente: null,
        contexto: null
    };

    vista.formulario = formulario;

    $("#cotPantalla").html(
        '<div class="nota-bloque text-center py-5">' +
            '<span class="spinner-border text-success me-2"></span>Preparando cotización...' +
        '</div>'
    );

    var consulta = formulario.id
        ? peticionCotizacion("getCotizacion", {id: formulario.id})
        : $.Deferred().resolve({status: "ok", results: null}, "", null).promise();

    $.when(
        peticionCotizacion("getContextoCotizacion"),
        peticionCotizacion("getClientes"),
        consulta
    ).done(function(contexto, clientes, cotizacion) {
        if (!vistaCotizacionVigente(vista) || vista.formulario !== formulario) return;

        var respuestas = [contexto[0], clientes[0], cotizacion[0]];

        for (var i = 0; i < respuestas.length; i++) {
            if (respuestas[i].status !== "ok") {
                renderListadoCotizaciones();

                return Swal.fire("Aviso", mensajeErrorCotizacion(respuestas[i]), "warning");
            }
        }

        var datos = cotizacion[0].results || {};
        var catalogos = contexto[0].results;

        if (formulario.id && !datos.puede_editar) {
            renderListadoCotizaciones();

            return Swal.fire("Aviso", "Esta cotización ya no puede editarse.", "warning");
        }

        formulario.version = Number(datos.version || 0);
        formulario.estado = datos.estado || "BORRADOR";
        formulario.contexto = catalogos;

                $("#tituloPantalla").text(formulario.id ? "Editar cotización" : "Nueva cotización");
        $("#descripcionPantalla").text("Agrega artículos y prepara una propuesta comercial.");
        $("#iconoPantalla").attr("class", "bi bi-file-earmark-plus");

        $("#cotPantalla").html(`
            <form id="formCotizacion">

                <section class="nota-bloque mb-3">
                    <button type="button" id="cotVolver" class="btn btn-link text-secondary text-decoration-none fw-semibold p-0">
                        <i class="bi bi-arrow-left me-2"></i>Volver al listado
                    </button>
                </section>

                <fieldset id="cotCampos">
                    <div class="row g-3">

                        <div class="col-xl-8">

                            <!-- ARTÍCULOS DE LA COTIZACIÓN -->

                            <section class="nota-bloque mb-3">
                                <div class="nota-seccion-titulo">
                                    <i class="bi bi-basket"></i>
                                    <div>
                                        <h2>Artículos de la cotización</h2>
                                        <small>Busca, escanea o captura conceptos manualmente.</small>
                                    </div>
                                </div>

                                <div class="venta-acciones-articulos mb-3">
                                    <button type="button" id="cotCodigoBarras" class="btn btn-outline-success">
                                        <i class="bi bi-upc-scan me-1"></i>
                                        Escanear productos
                                    </button>

                                    <button type="button" id="cotAgregarManual" class="btn btn-success">
                                        <i class="bi bi-plus-lg me-1"></i>
                                        Concepto manual
                                    </button>
                                </div>

                                <div class="input-group mb-3">
                                    <span class="input-group-text">
                                        <i class="bi bi-search"></i>
                                    </span>
                                    <input id="cotBuscarProducto"
                                           class="form-control"
                                           autocomplete="off"
                                           maxlength="100"
                                           placeholder="Buscar por nombre, código o código de barras...">
                                </div>

                                <div class="table-responsive">
                                    <table class="table nota-tabla cot-tabla-articulos align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Código</th>
                                                <th>Descripción del producto</th>
                                                <th>Cantidad</th>
                                                <th>Unidad</th>
                                                <th>Precio unitario</th>
                                                <th>Descuento</th>
                                                <th>Importe</th>
                                                <th></th>
                                            </tr>
                                        </thead>

                                        <tbody id="cotArticulos"></tbody>

                                        <tbody>
                                            <tr id="cotSinArticulos">
                                                <td colspan="8" class="text-center text-secondary py-4">
                                                    <i class="bi bi-basket d-block fs-3 mb-2"></i>
                                                    Agrega un artículo a la cotización.
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                <div id="cotEstadoPrecios" class="small text-secondary mt-3" aria-live="polite"></div>

                                <p class="text-secondary small mt-3 mb-0">
                                    <i class="bi bi-info-circle me-1"></i>
                                    Cotizar productos no modifica sus existencias.
                                </p>
                            </section>

                            <!-- DATOS DE LA COTIZACIÓN -->

                            <section class="nota-bloque mb-3">
                                <div class="nota-seccion-titulo">
                                    <i class="bi bi-person-vcard"></i>
                                    <div>
                                        <h2>Datos de la cotización</h2>
                                        <small>Cliente, vendedor y vigencia de la propuesta.</small>
                                    </div>
                                </div>

                                <div id="cotCabecera">
                                    <div class="row g-3">
                                        ${campoCotizacion("cliente_id", "Cliente o prospecto", "select", "col-md-6")}
                                        ${campoCotizacion("vendedor_id", "Vendedor", "select", "col-md-6")}
                                        ${campoCotizacion("fecha_vencimiento", "Válida hasta *", "date", "col-md-6", "required")}
                                        ${campoCotizacion("condicion_pago", "Condición de pago", "select", "col-md-6")}
                                        ${campoCotizacion("titulo", "Proyecto o descripción", "text", "col-md-8", 'maxlength="200"')}
                                        ${campoCotizacion("referencia", "Referencia", "text", "col-md-4", 'maxlength="100"')}
                                    </div>

                                    <details class="venta-opciones-comerciales mt-3">
                                        <summary>
                                            <i class="bi bi-sliders2 me-2"></i>
                                            Opciones comerciales y entrega
                                        </summary>

                                        <div class="row g-3 mt-1">
                                            ${campoCotizacion("tipo_precio_manual", "Lista de precios", "select", "col-md-6")}
                                            ${campoCotizacion("almacen_id", "Almacén", "select", "col-md-6")}
                                            ${campoCotizacion("destino_id", "Lugar de entrega", "select", "col-md-6")}
                                            ${campoCotizacion("fecha_entrega_estimada", "Entrega estimada", "date", "col-md-6")}
                                            ${campoCotizacion("domicilio_entrega", "Domicilio de entrega", "text", "col-12", 'maxlength="3000"')}
                                            ${campoCotizacion("forma_pago", "Forma de pago propuesta", "text", "col-md-6", 'maxlength="25"')}
                                            ${campoCotizacion("dias_credito", "Días de crédito", "number", "col-md-6", 'min="0" max="32767" step="1"')}
                                            ${campoCotizacion("comision_id", "Comisión o recargo", "select", "col-md-6")}
                                        </div>
                                    </details>

                                    <div class="small text-secondary mt-3">
                                        Lista aplicada:
                                        <strong id="cotListaAplicada">Automática</strong>
                                    </div>
                                </div>
                            </section>

                            <!-- INFORMACIÓN ADICIONAL -->

                            <section class="nota-bloque mb-3">
                                <div class="nota-seccion-titulo">
                                    <i class="bi bi-file-text"></i>
                                    <div>
                                        <h2>Información adicional</h2>
                                        <small>Condiciones y observaciones de la propuesta.</small>
                                    </div>
                                </div>

                                <div id="cotInformacion" class="row g-3">
                                    ${campoCotizacion("terminos_condiciones", "Términos y condiciones", "textarea", "col-12", 'maxlength="12000"')}
                                    ${campoCotizacion("observaciones", "Observaciones para el cliente", "textarea", "col-md-6", 'maxlength="6000"')}
                                    ${campoCotizacion("notas_internas", "Notas internas", "textarea", "col-md-6", 'maxlength="6000"')}
                                </div>
                            </section>

                        </div>

                        <!-- RESUMEN COMERCIAL -->

                        <div class="col-xl-4">
                            <aside class="nota-bloque nota-resumen venta-resumen cot-resumen">
                                <div class="nota-seccion-titulo">
                                    <i class="bi bi-calculator"></i>
                                    <div>
                                        <h2>Resumen de cotización</h2>
                                        <small>Detalle de la propuesta comercial.</small>
                                    </div>
                                </div>

                                <div class="venta-total-principal">
                                    <span>Total de la cotización</span>
                                    <strong id="cotTotal" aria-live="polite">$0.00</strong>
                                    <small>MXN</small>
                                </div>

                                <div class="venta-resumen-detalles mb-4">
                                    <div class="venta-resumen-fila">
                                        <span>Conceptos</span>
                                        <strong id="cotCantidadArticulos">0</strong>
                                    </div>
                                    <div class="venta-resumen-fila">
                                        <span>Subtotal</span>
                                        <strong id="cotSubtotal">$0.00</strong>
                                    </div>
                                    <div class="venta-resumen-fila">
                                        <span>Descuentos</span>
                                        <strong id="cotDescuentos">$0.00</strong>
                                    </div>
                                    <div class="venta-resumen-fila">
                                        <span>IVA</span>
                                        <strong id="cotIVA">$0.00</strong>
                                    </div>
                                    <div class="venta-resumen-fila">
                                        <span>Recargos</span>
                                        <strong id="cotRecargos">$0.00</strong>
                                    </div>
                                </div>

                                <!-- VISTA PREVIA -->

                                <div class="venta-ticket-panel mb-3">
                                    <div class="venta-ticket-encabezado">
                                        <div class="d-flex align-items-center gap-2">
                                            <i class="bi bi-file-earmark-text text-success"></i>
                                            <strong class="small">Documento de cotización</strong>
                                        </div>
                                    </div>

                                    <details class="venta-ticket-desplegable">
                                        <summary class="venta-ticket-toggle">
                                            <i class="bi bi-eye me-2"></i>
                                            <span class="venta-ticket-ver">Ver vista previa</span>
                                            <span class="venta-ticket-ocultar">Ocultar vista previa</span>
                                            <i class="bi bi-chevron-down venta-ticket-flecha"></i>
                                        </summary>

                                        <div class="venta-ticket-contenido">
                                            <div id="cotVistaPreviaContenido" class="cot-documento">
                                                <div class="text-center text-secondary small py-4">
                                                    Agrega artículos para visualizar la cotización.
                                                </div>
                                            </div>
                                        </div>
                                    </details>
                                </div>

                                <div class="d-grid gap-2">
                                    <button type="button" id="cotGuardar" class="btn btn-success">
                                        <i class="bi bi-check-circle me-2"></i>
                                        ${formulario.estado === "PENDIENTE" ? "Guardar cambios" : "Emitir cotización"}
                                    </button>

                                    <button type="button" id="cotGuardarBorrador" class="btn btn-outline-success">
                                        <i class="bi bi-file-earmark me-2"></i>
                                        Guardar borrador
                                    </button>
                                </div>

                                <div class="cot-aviso mt-3">
                                    <i class="bi bi-info-circle"></i>
                                    <small>La cotización no registra una venta ni descuenta inventario.</small>
                                </div>
                            </aside>
                        </div>

                    </div>
                </fieldset>

                <div id="cotReintento" class="alert alert-warning mt-3 d-none">
                    <p class="mb-2">
                        No se pudo confirmar el resultado del guardado.
                        Reintenta la misma solicitud para evitar duplicados.
                    </p>
                    <button type="button" id="cotReintentar" class="btn btn-success">
                        Reintentar guardado
                    </button>
                </div>

            </form>
        `);

        // CLIENTES, VENDEDORES Y CATÁLOGOS COMERCIALES

        var listaClientes = $.map(clientes[0].results || [], function(c) {
            return {
                id: c.id,
                nombre: $.trim([c.nombre || "", c.apellido || ""].join(" ")) +
                    (c.razon_social ? " · " + c.razon_social : "") +
                    (Number(c.tipo) === 0 ? " (Prospecto)" : "")
            };
        });

        opcionesCotizacion(
            $("#cotCabecera [name='cliente_id']"),
            listaClientes, "Seleccionar cliente", datos.cliente_id || 0
        );

        opcionesCotizacion(
            $("#cotCabecera [name='vendedor_id']"),
            $.map(catalogos.vendedores || [], function(v) {
                return {
                    id: v.id,
                    nombre: $.trim([v.nombre || "", v.apellidos || ""].join(" "))
                };
            }),
            "Sin asignar", datos.vendedor_id || 0
        );

        opcionesCotizacion(
            $("#cotCabecera [name='tipo_precio_manual']"),
            catalogos.listas, "Automática según el cliente",
            datos.tipo_precio_manual || 0
        );

        $("#cotCabecera [name='tipo_precio_manual']")
            .prop("disabled", !window.CSM_ES_ADMIN);

        opcionesCotizacion(
            $("#cotCabecera [name='almacen_id']"),
            catalogos.almacenes, "Almacén automático", datos.almacen_id || 0
        );

        opcionesCotizacion(
            $("#cotCabecera [name='destino_id']"),
            [{id: "LIBRE", nombre: "Otro destino"}].concat(catalogos.destinos || []),
            "Recoger en patio",
            Number(datos.entrega_libre) === 1 ? "LIBRE" : datos.destino_id || 0
        );

        opcionesCotizacion(
            $("#cotCabecera [name='comision_id']"),
            catalogos.comisiones, "Sin comisión", datos.comision_id || 0
        );

        $("#cotCabecera [name='condicion_pago']").append(
            new Option("Por definir", ""),
            new Option("Contado", "CONTADO"),
            new Option("Crédito", "CREDITO")
        );

        $("#cotCabecera input[name], #cotCabecera [name='condicion_pago'], #cotInformacion textarea").each(function() {
            $(this).val(datos[this.name] != null ? datos[this.name] : "");
        });

        $("#cotCabecera [name='fecha_vencimiento']")
            .val(datos.fecha_vencimiento || catalogos.fecha_vencimiento);

        $("#cotCabecera [name='dias_credito']")
            .prop("disabled", datos.condicion_pago !== "CREDITO");

        $("#cotGuardarBorrador").toggleClass("d-none", formulario.estado === "PENDIENTE");

        $.each(datos.items_edicion || [], function(i, item) {
            agregarPartidaCotizacion(item);
        });

        // AUTOCOMPLETADO DE PRODUCTOS

        $("#cotBuscarProducto").autocomplete({
            minLength: 2,
            delay: 250,
            appendTo: "body",
            autoFocus: false,

            source: function(request, response) {
                peticionCotizacion("buscarProductosVenta", {
                    buscar: request.term
                }).done(function(r) {
                    if (!vistaCotizacionVigente(vista) ||
                        vista.formulario !== formulario || formulario.ocupado || formulario.pendiente) {
                        return response([]);
                    }

                    response($.map(r.status === "ok" ? r.results || [] : [], function(p) {
                        return {
                            label: p.nombre + (p.codigo ? " · " + p.codigo : "") +
                                (p.modo_precio === "ESPECIAL" ? " · Material especial" : ""),
                            value: p.nombre,
                            producto: p
                        };
                    }));
                }).fail(function() {
                    response([]);
                });
            },

            select: function(e, ui) {
                agregarProductoCotizacion(ui.item.producto);
                $(this).val("");
                return false;
            }
        });

        $("#cotBuscarProducto").on("keydown", function(e) {
            if (e.key === "Enter") e.preventDefault();
        });

        $("#cotCodigoBarras").on("click", function() {
            buscarBarcodeCotizacion();
        });

        $("#cotAgregarManual").on("click", function() {
            agregarPartidaCotizacion({
                origen: "MANUAL",
                product_id: 0,
                nombre: "",
                cantidad: "1",
                unidad: "SERV",
                precio: "",
                descuento: "0",
                tipo_producto: "SERVICIO"
            });

            formulario.modificado = true;
            programarPreciosCotizacion();

            $("#cotArticulos .cot-articulo").last().find("[name='nombre']").trigger("focus");
        });

        $("#cotCabecera, #cotArticulos, #cotInformacion").on("input change", "[name]", function() {
            if (formulario.ocupado || formulario.pendiente) return;

            formulario.modificado = true;

            if (this.name === "condicion_pago") {
                $("#cotCabecera [name='dias_credito']")
                    .prop("disabled", this.value !== "CREDITO");
            }

            if (this.name === "destino_id") {
                $("#cotArticulos .cot-articulo").each(function() {
                    var $fila = $(this);
                    var partida = $fila.data("partida");

                    if (partida) partida.vehiculo_id = 0;

                    $fila.find("[name='vehiculo_id']").val("0");
                });
            }

            programarPreciosCotizacion();
        });

        $("#cotArticulos").on("click", ".cot-quitar", function() {
            if (formulario.ocupado || formulario.pendiente) return;

            $(this).closest(".cot-articulo").remove();

            $("#cotSinArticulos").toggleClass("d-none", $("#cotArticulos .cot-articulo").length > 0);

            formulario.modificado = true;
            programarPreciosCotizacion();
        });

        $("#formCotizacion").on("submit", function(e) {
            e.preventDefault();
        });

        $("#cotGuardarBorrador").on("click", function() {
            revisarCotizacion("BORRADOR");
        });

        $("#cotGuardar").on("click", function() {
            revisarCotizacion("PENDIENTE");
        });

        $("#cotReintentar").on("click", guardarCotizacionComercial);

        $("#cotVolver").on("click", function() {
            if (formulario.ocupado) return;

            if (formulario.pendiente && !window.confirm("El resultado del guardado no se confirmó. ¿Deseas volver al listado para verificarlo?")) return;

            if (!formulario.pendiente && formulario.modificado &&
                !window.confirm("Hay cambios sin guardar. ¿Deseas salir?")) return;

            clearTimeout(formulario.timer);
            renderListadoCotizaciones();
        });

        programarPreciosCotizacion();

    }).fail(function(xhr) {
        if (!vistaCotizacionVigente(vista) || vista.formulario !== formulario) return;

        renderListadoCotizaciones();

        Swal.fire("Aviso", mensajeErrorCotizacion(xhr), "warning");
    });
}

// PRODUCTOS Y CONCEPTOS COTIZADOS

function agregarProductoCotizacion(producto) {
    var formulario = estadoCotizaciones && estadoCotizaciones.formulario;

    if (!formulario || formulario.ocupado || formulario.pendiente) return;

    if (producto.modo_precio === "ESPECIAL" && Number(producto.configurado_venta) !== 1) {
        return Swal.fire("Aviso", "Este material no tiene completa su configuración comercial.", "warning");
    }

    agregarPartidaCotizacion({
        product_id: Number(producto.id),
        origen: "CATALOGO",
        nombre: producto.nombre,
        codigo: producto.codigo,
        unidad: producto.unidad,
        image_path: producto.image_path || "",
        cantidad: "1",
        precio: producto.precio,
        tipo_producto: producto.tipo_producto,
        especial: producto.modo_precio === "ESPECIAL",
        variable: Number(producto.precio_variable) === 1,
        descuento: "0",
        presentacion_id: 0,
        vehiculo_id: 0,
        precio_manual_venta: null
    });

    formulario.modificado = true;
    programarPreciosCotizacion();
}

function buscarBarcodeCotizacion() {
    var vista = estadoCotizaciones;
    var formulario = vista.formulario;

    Swal.fire({
        title: "Buscar código de barras",
        input: "text",
        inputValue: $("#cotBuscarProducto").val(),
        inputPlaceholder: "Escanea o escribe el código",
        showCancelButton: true,
        confirmButtonText: "Buscar",
        cancelButtonText: "Cancelar",
        confirmButtonColor: "#086b47",
        inputValidator: function(valor) {
            if (!$.trim(valor)) return "Ingresa el código de barras.";
        }
    }).then(function(r) {
        if (!r.isConfirmed || !vistaCotizacionVigente(vista) ||
            vista.formulario !== formulario || formulario.ocupado || formulario.pendiente) return;

        peticionCotizacion("buscarProductosVenta", {
            buscar: $.trim(r.value),
            modo: "BARCODE"
        }).done(function(data) {
            if (!vistaCotizacionVigente(vista) || vista.formulario !== formulario) return;

            if (data.status !== "ok") {
                return Swal.fire("Aviso", mensajeErrorCotizacion(data), "warning");
            }

            var productos = data.results || [];

            if (!productos.length) {
                return Swal.fire("Sin resultados", "No se encontró un producto con ese código.", "info");
            }

            if (productos.length === 1) {
                agregarProductoCotizacion(productos[0]);
                $("#cotBuscarProducto").val("");
                return;
            }

            var opciones = {};

            $.each(productos, function(i, producto) {
                opciones[producto.id] = producto.nombre + " · " + producto.codigo;
            });

            Swal.fire({
                title: "Selecciona el producto",
                text: "Hay más de un artículo con este código de barras.",
                input: "select",
                inputOptions: opciones,
                inputPlaceholder: "Seleccionar artículo",
                showCancelButton: true,
                confirmButtonText: "Agregar",
                confirmButtonColor: "#086b47",
                inputValidator: function(valor) {
                    if (!valor) return "Selecciona un artículo.";
                }
            }).then(function(seleccion) {
                if (!seleccion.isConfirmed || !vistaCotizacionVigente(vista) ||
                    vista.formulario !== formulario) return;

                $.each(productos, function(i, producto) {
                    if (String(producto.id) === String(seleccion.value)) {
                        agregarProductoCotizacion(producto);
                        $("#cotBuscarProducto").val("");
                        return false;
                    }
                });
            });

        }).fail(function(xhr) {
            if (vistaCotizacionVigente(vista) && vista.formulario === formulario) {
                Swal.fire("Aviso", mensajeErrorCotizacion(xhr), "warning");
            }
        });
    });
}

function camposFiscalesCotizacion(prefijo, titulo) {
    return '<details class="mt-3">' +
        '<summary class="text-secondary small">' + titulo + '</summary>' +
        '<div class="row g-3 mt-1">' +
            campoCotizacion(prefijo + "clave_prod_serv_sat", "Clave SAT", "text", "col-md-4", 'maxlength="8"') +
            campoCotizacion(prefijo + "clave_unidad_sat", "Clave unidad SAT", "text", "col-md-4", 'maxlength="3"') +
            campoCotizacion(prefijo + "objeto_impuesto_sat", "Objeto de impuesto", "text", "col-md-4", 'maxlength="2"') +
            campoCotizacion(prefijo + "tipo_iva", "Tipo de IVA", "select", "col-md-4") +
            campoCotizacion(prefijo + "tasa_iva", "Tasa de IVA (%)", "number", "col-md-4", 'min="0" max="100" step="0.0001"') +
            campoCotizacion(prefijo + "precios_incluyen_impuestos", "Precio incluye IVA", "select", "col-md-4") +
        '</div>' +
    '</details>';
}

function agregarPartidaCotizacion(item) {
    var formulario = estadoCotizaciones.formulario;

    if (!formulario || formulario.ocupado || formulario.pendiente) return;

    if ($("#cotArticulos .cot-articulo").length >= 100) {
        return Swal.fire("Aviso", "Puedes agregar hasta 100 artículos.", "warning");
    }

    var catalogo = Number(item.product_id) > 0;
    var numero = ++formulario.secuencia;

        var $fila = $('<tr class="cot-articulo"></tr>')
        .attr("data-item-id", numero)
        .data("partida", $.extend({}, item, {id: numero}));

    $fila.html(`
        <td>
            <input name="codigo"
                   class="form-control form-control-sm"
                   maxlength="80"
                   aria-label="Código"
                   placeholder="Código"
                   ${catalogo ? "readonly" : ""}>
        </td>

        <td>
            <div class="venta-producto-celda">
                <span class="cot-foto">
                    <i class="bi bi-image cot-foto-placeholder"></i>
                    <img class="cot-foto-img d-none" alt="" loading="lazy">
                </span>

                <input name="nombre"
                       class="form-control form-control-sm"
                       aria-label="Producto o concepto"
                       placeholder="Descripción del concepto"
                       ${catalogo ? "readonly" : 'required maxlength="200"'}>
            </div>

            <div class="small text-secondary cot-precio-info mt-1" aria-live="polite"></div>

            ${catalogo
                ? campoCotizacion("presentacion_id", "Presentación", "select", "mt-2 d-none") +
                  campoCotizacion("vehiculo_id", "Vehículo de entrega", "select", "mt-2 d-none")
                : ""
            }

            <details class="cot-opciones-articulo mt-2">
                <summary>
                    <i class="bi bi-sliders2 me-1"></i>Más opciones
                </summary>

                <div class="row g-2 mt-1">
                    ${catalogo
                        ? campoCotizacion("precio_manual_venta", "Precio personalizado", "number", "col-12 d-none", 'min="0.01" step="0.01"')
                        : campoCotizacion("tipo_producto", "Tipo de concepto", "select", "col-12")
                    }

                    ${campoCotizacion("concepto_descuento", "Concepto del descuento", "text", "col-12", 'maxlength="255"')}
                    ${campoCotizacion("descripcion", "Descripción adicional", "text", "col-12", 'maxlength="3000"')}
                </div>

                ${catalogo
                    ? camposFiscalesCotizacion("flete_", "Información fiscal del flete")
                    : camposFiscalesCotizacion("fiscal_", "Información fiscal")
                }
            </details>
        </td>

        <td>
            <input type="number"
                   name="cantidad"
                   class="form-control form-control-sm"
                   min="0.01"
                   max="100000"
                   step="0.01"
                   inputmode="decimal"
                   aria-label="Cantidad"
                   required>
        </td>

        <td>
            ${catalogo
                ? '<input name="unidad" class="form-control form-control-sm" aria-label="Unidad" readonly>'
                : '<select name="unidad" class="form-select form-select-sm" aria-label="Unidad" required></select>'
            }
        </td>

        <td>
            <input type="number"
                   name="precio"
                   class="form-control form-control-sm"
                   min="0"
                   max="1000000"
                   step="0.01"
                   placeholder="0.00"
                   inputmode="decimal"
                   aria-label="Precio unitario">
        </td>

        <td>
            <input type="number"
                   name="descuento"
                   class="form-control form-control-sm"
                   min="0"
                   step="0.01"
                   inputmode="decimal"
                   aria-label="Descuento en importe">
        </td>

        <td class="text-end">
            <strong class="cot-importe nota-importe-fila">—</strong>
        </td>

        <td>
            <button type="button"
                    class="btn btn-sm btn-outline-danger cot-quitar"
                    title="Quitar artículo"
                    aria-label="Quitar artículo">
                <i class="bi bi-trash"></i>
            </button>
        </td>
    `);

    var ruta = catalogo ? rutaImagenProducto(item.image_path || "") : "";

    if (ruta) {
        $fila.find(".cot-foto-img").on("error", function() {
            $(this).addClass("d-none");
            $fila.find(".cot-foto-placeholder").removeClass("d-none");
        }).attr("src", ruta).removeClass("d-none");

        $fila.find(".cot-foto-placeholder").addClass("d-none");
    }

    if (!catalogo) {
        var $unidades = $fila.find("[name='unidad']");

        $.each(formulario.contexto.unidades || {}, function(grupo, unidades) {
            var $grupo = $("<optgroup>").attr("label", grupo);

            $.each(unidades, function(clave, nombre) {
                $grupo.append(new Option(nombre + " (" + clave + ")", clave));
            });

            $unidades.append($grupo);
        });

        $fila.find("[name='tipo_producto']").append(
            new Option("Servicio", "SERVICIO"),
            new Option("Producto", "PRODUCTO")
        );
    }

    $fila.find("[name='presentacion_id']").append(new Option("Automática", 0));
    $fila.find("[name='vehiculo_id']").append(new Option("Automático", 0));

    $fila.find("[name$='tipo_iva']").append(
        new Option("Sin especificar", ""),
        new Option("Tasa", "TASA"),
        new Option("Exento", "EXENTO")
    );

    $fila.find("[name$='precios_incluyen_impuestos']").append(
        new Option("Sin especificar", ""),
        new Option("Sí", "1"),
        new Option("No", "0")
    );

    $fila.find("[name]").each(function() {
        var nombre = this.name;
        var valor = item[nombre];

        if (nombre.indexOf("fiscal_") === 0) {
            valor = (item.fiscal || {})[nombre.substring(7)];
        }

        if (nombre.indexOf("flete_") === 0) {
            valor = (item.fiscal_flete || {})[nombre.substring(6)];
        }

        $(this).val(valor != null ? valor : "");
    });

    $fila.find("[name='precio']").prop("readonly", catalogo && !item.variable);
    $fila.find("[name='unidad']").val(item.unidad || (catalogo ? "" : "SERV"));
    $fila.find("[name='tipo_producto']").val(item.tipo_producto || "SERVICIO");
    $fila.find("[name='cantidad']").val(item.cantidad || "1");
    $fila.find("[name='descuento']").val(item.descuento || "0");
    $fila.find("[name='presentacion_id'], [name='vehiculo_id']").val("0");

    $("#cotArticulos").append($fila);
    $("#cotSinArticulos").addClass("d-none");
}

function obtenerDatosCotizacion(estado) {
    var formulario = estadoCotizaciones.formulario;

    var datos = {
        id: formulario.id,
        version: formulario.version,
        estado: estado || formulario.estado,
        moneda: "MXN",
        tipo_cambio: "1",
        cliente: "",
        items: []
    };

    $("#cotCabecera [name], #cotInformacion [name]").each(function() {
        datos[this.name] = $(this).val() || "";
    });

    $.each([
        "cliente_id", "vendedor_id", "almacen_id",
        "comision_id", "tipo_precio_manual", "dias_credito"
    ], function(i, campo) {
        datos[campo] = Number(datos[campo] || 0);
    });

    datos.entrega_libre = datos.destino_id === "LIBRE" ? 1 : 0;
    datos.destino_id = datos.entrega_libre ? 0 : Number(datos.destino_id || 0);

    if (datos.condicion_pago !== "CREDITO") {
        datos.dias_credito = 0;
    }

    $("#cotArticulos .cot-articulo").each(function() {
        var $fila = $(this);
        var original = $fila.data("partida");
        var resultado = $fila.data("resultado") || {};

        var item = {
            id: original.id,
            product_id: Number(original.product_id || 0),
            origen: Number(original.product_id) > 0 ? "CATALOGO" : "MANUAL",
            tipo_producto: resultado.tipo_producto || original.tipo_producto || "SERVICIO",
            presentacion_id: 0,
            vehiculo_id: 0,
            precio_manual_venta: null,
            fiscal: $.extend({}, original.fiscal || {}),
            fiscal_flete: $.extend({}, original.fiscal_flete || {})
        };

        $fila.find("[name]").each(function() {
            var nombre = this.name;
            var valor = $(this).val();

            if (nombre.indexOf("fiscal_") === 0) {
                item.fiscal[nombre.substring(7)] = valor || null;
            } else if (nombre.indexOf("flete_") === 0) {
                item.fiscal_flete[nombre.substring(6)] = valor || null;
            } else {
                item[nombre] = valor != null ? valor : "";
            }
        });

        // RECUPERAR LA PRESENTACIÓN Y EL VEHÍCULO GUARDADOS AL EDITAR

        if (!$fila.data("preciosCargados")) {
            item.presentacion_id = original.presentacion_id || 0;
            item.vehiculo_id = original.vehiculo_id || 0;
        }

        item.presentacion_id = Number(item.presentacion_id || 0);
        item.vehiculo_id = Number(item.vehiculo_id || 0);
        item.precio_manual_venta = item.precio_manual_venta === "" ||
            original.especial || resultado.especial || resultado.variable
            ? null : item.precio_manual_venta;

        item.descuento = item.descuento || "0";
        item.tipo_precio_aplicado = Number(resultado.tipo_precio_id || 0);
        item.total_cotizado = resultado.total || "";
        item.vehiculo_cotizado_id = Number(resultado.vehiculo_id || 0);
        item.viajes_cotizados = resultado.logistica
            ? Number(resultado.logistica.viajes || 0) : 0;

        datos.items.push(item);
    });

    return datos;
}

// ACTUALIZACIÓN DE PRECIOS

function programarPreciosCotizacion() {
    var vista = estadoCotizaciones;
    var formulario = vista && vista.formulario;

    if (!formulario || formulario.ocupado || formulario.pendiente) return;

    clearTimeout(formulario.timer);
    formulario.versionPrecios++;

    $("#cotCantidadArticulos").text($("#cotArticulos .cot-articulo").length);

    $("#cotEstadoPrecios")
        .removeClass("text-danger")
        .text("Actualizando importes...");

    $("#cotTotal, #cotSubtotal, #cotDescuentos, #cotIVA, #cotRecargos").text("—");
    $("#cotArticulos .cot-importe").text("—");

    $("#cotVistaPreviaContenido").html(
        '<div class="text-center text-secondary small py-3">Actualizando vista previa...</div>'
    );

    formulario.timer = setTimeout(function() {
        if (vistaCotizacionVigente(vista) && vista.formulario === formulario) {
            actualizarPreciosCotizacion();
        }
    }, 250);
}

function actualizarPreciosCotizacion(callback) {
    var vista = estadoCotizaciones;
    var formulario = vista && vista.formulario;

    if (!formulario || !vistaCotizacionVigente(vista)) return;

    var solicitud = ++formulario.versionPrecios;

    clearTimeout(formulario.timer);

    var datos = obtenerDatosCotizacion();

    var catalogo = $.grep(datos.items, function(item) {
        return item.product_id > 0;
    });

    function finalizar(correcto, mensaje) {
        var valido = correcto;

        $("#cotArticulos .cot-articulo").each(function() {
            var $fila = $(this);
            var original = $fila.data("partida");
            var resultado = $fila.data("resultado");

            var cantidad = Number($fila.find("[name='cantidad']").val());
            var precio = Number($fila.find("[name='precio']").val());

            var descuento = Math.round(
                Number($fila.find("[name='descuento']").val() || 0) * 100
            );

            var importe = 0;
            var limiteDescuento = 0;

            if (Number(original.product_id) > 0) {
                if (!correcto || !resultado || resultado.error) {
                    valido = false;
                    $fila.find(".cot-importe").text("—");
                    return;
                }

                importe = Math.round(Number(resultado.total) * 100);
                limiteDescuento = Math.round(Number(resultado.subtotal) * 100);

            } else {
                if (
                    !$.trim($fila.find("[name='nombre']").val()) ||
                    $fila.find("[name='precio']").val() === "" ||
                    !Number.isFinite(cantidad) ||
                    !Number.isFinite(precio) ||
                    cantidad <= 0 || precio < 0
                ) {
                    valido = false;
                    $fila.find(".cot-importe").text("—");
                    return;
                }

                importe = Math.round(
                    Math.round(cantidad * 100) *
                    Math.round(precio * 100) / 100
                );

                limiteDescuento = importe;
            }

            if (
                !Number.isFinite(importe) ||
                !Number.isFinite(descuento) ||
                !Number.isFinite(limiteDescuento) ||
                descuento < 0 ||
                descuento > limiteDescuento
            ) {
                valido = false;
                $fila.find(".cot-importe").text("—");
                return;
            }

            $fila.find(".cot-importe").text(
                monedaMXN((importe - descuento) / 100)
            );
        });

        $("#cotEstadoPrecios")
            .toggleClass("text-danger", !valido)
            .text(mensaje || (valido ? "" : "Revisa las cantidades, precios y descuentos."));

        if (!valido) {
            $("#cotTotal, #cotSubtotal, #cotDescuentos, #cotIVA, #cotRecargos").text("—");
            $("#cotVistaPreviaContenido").text("Completa correctamente los artículos para visualizar la cotización.");
        }

        // EL GUARDADO YA REALIZA SU PROPIO CÁLCULO DEFINITIVO

        if (typeof callback === "function") {
            callback(valido);
            return;
        }

        if (!valido) return;

        if (!$("#cotArticulos .cot-articulo").length) {
            pintarResumenCotizacion(null);
            return;
        }

        // CALCULAR EL RESUMEN REAL SIN GUARDAR LA COTIZACIÓN

        $("#cotEstadoPrecios").text("Calculando total de la cotización...");

        peticionCotizacion("calcularCotizacion", {
            cotizacion: JSON.stringify(obtenerDatosCotizacion(formulario.estado))
        }).done(function(r) {
            if (!vistaCotizacionVigente(vista) ||
                vista.formulario !== formulario ||
                formulario.versionPrecios !== solicitud) return;

            if (r.status !== "ok" || !r.results) {
                $("#cotEstadoPrecios").addClass("text-danger").text(mensajeErrorCotizacion(r));
                $("#cotVistaPreviaContenido").text(mensajeErrorCotizacion(r));
                return;
            }

            pintarResumenCotizacion(r.results);

            $("#cotEstadoPrecios").removeClass("text-danger").text("");

        }).fail(function(xhr) {
            if (!vistaCotizacionVigente(vista) ||
                vista.formulario !== formulario ||
                formulario.versionPrecios !== solicitud) return;

            $("#cotEstadoPrecios").addClass("text-danger").text(mensajeErrorCotizacion(xhr));
            $("#cotVistaPreviaContenido").text("No fue posible actualizar la vista previa.");
        });
    }

    if (!catalogo.length) {
        finalizar(true);
        return;
    }

    peticionCotizacion("calcularPreciosVenta", {
        venta: JSON.stringify({
            tipo: "cotizacion",
            cliente_id: datos.cliente_id,
            cliente: "",
            destino_id: datos.destino_id,
            entrega_libre: datos.entrega_libre,
            tipo_precio_manual: datos.tipo_precio_manual,

            items: $.map(catalogo, function(item) {
                return {
                    id: item.id,
                    product_id: item.product_id,
                    cantidad: item.cantidad,
                    precio: item.precio,
                    precio_manual_venta: item.precio_manual_venta,
                    presentacion_id: item.presentacion_id,
                    vehiculo_id: item.vehiculo_id
                };
            })
        })
    }).done(function(r) {
        if (!vistaCotizacionVigente(vista) ||
            vista.formulario !== formulario ||
            formulario.versionPrecios !== solicitud) return;

        if (r.status !== "ok" || !r.results ||
            !Array.isArray(r.results.items) ||
            r.results.items.length !== catalogo.length) {
            finalizar(false, mensajeErrorCotizacion(r));
            return;
        }

        $("#cotListaAplicada").text(r.results.lista_nombre || "Público general");

        var recibidos = {};

        $.each(r.results.items, function(i, resultado) {
            var $fila = $("#cotArticulos .cot-articulo[data-item-id='" + Number(resultado.id) + "']");

            if (!$fila.length) return;

            recibidos[resultado.id] = true;

            $fila.data("resultado", resultado);
            $fila.data("preciosCargados", true);

            var original = $fila.data("partida");

            if (!resultado.producto_id) {
                $fila.find(".cot-precio-info")
                    .addClass("text-danger")
                    .text(resultado.error || "Producto no disponible.");

                return;
            }

            original.especial = Boolean(resultado.especial);
            original.variable = Boolean(resultado.variable);

            $fila.find("[name='nombre']").val(resultado.nombre);
            $fila.find("[name='codigo']").val(resultado.codigo);
            $fila.find("[name='unidad']").val(resultado.unidad);

            $fila.find("[name='precio']").prop("readonly", !resultado.variable);

            if (!resultado.error) {
                $fila.find("[name='precio']").val(resultado.precio);
            } else if (!resultado.variable) {
                $fila.find("[name='precio']").val("");
            }

            var $presentacion = $fila.find("[name='presentacion_id']");
            var $vehiculo = $fila.find("[name='vehiculo_id']");
            var $manual = $fila.find("[name='precio_manual_venta']");

            $presentacion.closest(".cot-campo")
                .toggleClass("d-none", !resultado.especial);

            opcionesCotizacion(
                $presentacion,
                resultado.presentaciones || [],
                "Seleccionar presentación",
                resultado.presentacion_id || 0
            );

            var logistica = resultado.logistica || {};
            var vehiculoSeleccionado = 0;

            $.each(catalogo, function(j, item) {
                if (Number(item.id) === Number(resultado.id)) {
                    vehiculoSeleccionado = item.vehiculo_id || 0;
                    return false;
                }
            });

            $vehiculo.closest(".cot-campo")
                .toggleClass("d-none", !resultado.especial || datos.destino_id === 0);

            opcionesCotizacion(
                $vehiculo,
                $.map(logistica.opciones || [], function(v) {
                    return {
                        id: v.id,
                        nombre: v.nombre + " · " + v.viajes + " viaje(s)"
                    };
                }),
                "Selección automática",
                vehiculoSeleccionado || 0
            );

            $manual.closest(".cot-campo")
                .toggleClass("d-none", Boolean(resultado.especial || resultado.variable));

            if (resultado.especial || resultado.variable) {
                $manual.val("");
            }

            var informacion = resultado.error || "";

            if (!informacion && Number(resultado.flete) > 0) {
                informacion = "Incluye " + monedaMXN(resultado.flete) + " de flete.";
            }

            if (!informacion && resultado.precio_catalogo && resultado.precio_editado) {
                informacion = "Precio de catálogo: " + monedaMXN(resultado.precio_catalogo);
            }

            $fila.find(".cot-precio-info")
                .toggleClass("text-danger", Boolean(resultado.error))
                .text(informacion);
        });

        var completo = catalogo.every(function(item) {
            return recibidos[item.id] === true;
        });

        finalizar(
            completo,
            completo ? "" : "No se recibieron los precios de todos los artículos."
        );

    }).fail(function(xhr) {
        if (!vistaCotizacionVigente(vista) ||
            vista.formulario !== formulario ||
            formulario.versionPrecios !== solicitud) return;

        finalizar(false, mensajeErrorCotizacion(xhr));
    });
}

function pintarResumenCotizacion(calculo) {
    var datos = calculo || {};
    var $filas = $("#cotArticulos .cot-articulo");

    $("#cotCantidadArticulos").text($filas.length);
    $("#cotSubtotal").text(monedaMXN(datos.subtotal || 0));
    $("#cotDescuentos").text(monedaMXN(datos.total_descuento || 0));
    $("#cotIVA").text(monedaMXN(datos.iva || 0));
    $("#cotRecargos").text(monedaMXN(datos.total_comision || 0));
    $("#cotTotal").text(monedaMXN(datos.total || 0));

    if (!calculo) {
        $("#cotVistaPreviaContenido").html(
            '<div class="text-center text-secondary small py-3">Agrega artículos para visualizar la cotización.</div>'
        );

        return;
    }

    // AGRUPAR LOS IMPORTES DE PRODUCTOS Y SUS FLETES

    var importes = [];

    $.each(datos.items || [], function(i, item) {
        var detalle = item.detalle_comercial || {};

        var importe = Math.round(Number(
            detalle.total_partida != null
                ? detalle.total_partida : item.importe_producto
        ) * 100);

        if (!Number.isFinite(importe)) return;

        if (Number(item.es_flete) === 1 && importes.length) {
            importes[importes.length - 1] += importe;
        } else {
            importes.push(importe);
        }
    });

    if (importes.length === $filas.length) {
        $filas.each(function(i) {
            $(this).find(".cot-importe").text(monedaMXN(importes[i] / 100));
        });
    }

    var cliente = $("#cotCabecera [name='cliente_id']").val()
        ? $("#cotCabecera [name='cliente_id'] option:selected").text()
        : "Por definir";

    if ($("#cotCabecera [name='cliente_id']").val() === "0") {
        cliente = "Por definir";
    }

    var vigencia = $("#cotCabecera [name='fecha_vencimiento']").val() || "Por definir";
    var condiciones = $("#cotInformacion [name='terminos_condiciones']").val() || "";
    var observaciones = $("#cotInformacion [name='observaciones']").val() || "";

    $("#cotVistaPreviaContenido").html(`
        <div class="cot-documento-encabezado">
            <strong>COTIZACIÓN</strong>
            <small>Vista preliminar</small>
        </div>

        <div class="small mb-3">
            <div><strong>Cliente:</strong> ${vmEscapar(cliente)}</div>
            <div><strong>Vigencia:</strong> ${vmEscapar(vigencia)}</div>
        </div>

        ${resumenCotizacion(datos)}

        ${condiciones ? `
            <div class="cot-texto small mt-3">
                <strong>Términos y condiciones</strong>
                <div>${vmEscapar(condiciones)}</div>
            </div>
        ` : ""}

        ${observaciones ? `
            <div class="cot-texto small mt-3">
                <strong>Observaciones</strong>
                <div>${vmEscapar(observaciones)}</div>
            </div>
        ` : ""}
    `);
}

// RESUMEN COMERCIAL

function resumenCotizacion(datos) {
    var filas = "";

    $.each(datos.items || [], function(i, item) {
        var detalle = item.detalle_comercial || {};

        filas += `
            <tr>
                <td class="text-start">
                    <strong>${vmEscapar(item.producto)}</strong>
                    <small class="d-block text-secondary">
                        ${vmEscapar(item.cantidad)} ${vmEscapar(item.unidad)}
                    </small>
                </td>
                <td class="text-end">
                    ${monedaMXN(item.precio)}
                </td>
                <td class="text-end fw-semibold">
                    ${monedaMXN(detalle.total_partida != null
                        ? detalle.total_partida : item.importe_producto)}
                </td>
            </tr>
        `;
    });

    return `
        <div class="text-start">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Concepto</th>
                            <th class="text-end">Precio</th>
                            <th class="text-end">Importe</th>
                        </tr>
                    </thead>
                    <tbody>${filas}</tbody>
                </table>
            </div>

            <div class="border rounded-3 p-3 mt-3">
                <div class="d-flex justify-content-between mb-2">
                    <span>Subtotal</span>
                    <strong>${monedaMXN(datos.subtotal)}</strong>
                </div>

                <div class="d-flex justify-content-between mb-2">
                    <span>Descuentos</span>
                    <strong>${monedaMXN(datos.total_descuento)}</strong>
                </div>

                <div class="d-flex justify-content-between mb-2">
                    <span>IVA</span>
                    <strong>${monedaMXN(datos.iva)}</strong>
                </div>

                ${Number(datos.total_comision) > 0 ? `
                    <div class="d-flex justify-content-between mb-2">
                        <span>Recargos</span>
                        <strong>${monedaMXN(datos.total_comision)}</strong>
                    </div>
                ` : ""}

                <hr>

                <div class="d-flex justify-content-between align-items-center gap-2">
                    <strong>Total de la cotización</strong>
                    <strong class="fs-4 text-success">
                        ${monedaMXN(datos.total)}
                    </strong>
                </div>
            </div>
        </div>
    `;
}

function revisarCotizacion(estado) {
    var vista = estadoCotizaciones;
    var formulario = vista && vista.formulario;

    if (!formulario || formulario.ocupado || formulario.pendiente) return;

        var $invalido = $("#formCotizacion")
        .find("input:invalid, select:invalid, textarea:invalid")
        .first();

    if ($invalido.length) {
        $invalido.parents("details").prop("open", true);
    }

    if (!$("#formCotizacion")[0].reportValidity()) return;

    var datos = obtenerDatosCotizacion(estado);

    if (!datos.items.length) {
        return Swal.fire("Aviso", "Agrega al menos un artículo a la cotización.", "warning");
    }

    if (estado === "PENDIENTE" && !datos.cliente_id) {
        return Swal.fire("Aviso", "Selecciona un cliente o prospecto para emitir la cotización.", "warning");
    }

    formulario.ocupado = true;

    $("#cotCampos, #cotVolver").prop("disabled", true);
    $("#cotBuscarProducto").autocomplete("close");

    Swal.fire({
        title: "Revisando cotización",
        text: "Validando precios e importes...",
        allowOutsideClick: false,
        allowEscapeKey: false,
        showConfirmButton: false,
        didOpen: function() {
            Swal.showLoading();
        }
    });

    actualizarPreciosCotizacion(function(correcto) {
        if (!vistaCotizacionVigente(vista) || vista.formulario !== formulario) return;

        if (!correcto) {
            formulario.ocupado = false;
            $("#cotCampos, #cotVolver").prop("disabled", false);

            return Swal.fire("Aviso", "Revisa los precios y las cantidades de los artículos.", "warning");
        }

        datos = obtenerDatosCotizacion(estado);

        peticionCotizacion("calcularCotizacion", {
            cotizacion: JSON.stringify(datos)
        }).done(function(r) {
            if (!vistaCotizacionVigente(vista) || vista.formulario !== formulario) return;

            if (r.status !== "ok" || !r.results || !r.results.huella_calculo) {
                formulario.ocupado = false;
                $("#cotCampos, #cotVolver").prop("disabled", false);

                return Swal.fire("Aviso", mensajeErrorCotizacion(r), "warning");
            }

            var calculo = r.results;
            pintarResumenCotizacion(calculo);

            Swal.fire({
                title: estado === "BORRADOR" ? "Guardar borrador" : "Confirmar cotización",
                html: resumenCotizacion(calculo),
                width: 750,
                showCancelButton: true,
                confirmButtonText: formulario.id ? "Guardar cambios" : "Guardar cotización",
                cancelButtonText: "Seguir editando",
                confirmButtonColor: "#086b47",
                cancelButtonColor: "#6c757d",
                allowOutsideClick: false
            }).then(function(confirmacion) {
                if (!vistaCotizacionVigente(vista) || vista.formulario !== formulario) return;

                formulario.ocupado = false;

                if (!confirmacion.isConfirmed) {
                    $("#cotCampos, #cotVolver").prop("disabled", false);
                    return;
                }

                datos.total_confirmado = calculo.total;
                datos.huella_calculo = calculo.huella_calculo;

                try {
                    if (!formulario.id) {
                        datos.solicitud_id = generarIdSolicitudVenta();
                    }
                } catch (error) {
                    $("#cotCampos, #cotVolver").prop("disabled", false);

                    return Swal.fire("Aviso", error.message, "error");
                }

                // CONSERVAR LA MISMA PETICIÓN SI FALLA LA COMUNICACIÓN

                formulario.pendiente = JSON.stringify(datos);

                guardarCotizacionComercial();
            });

        }).fail(function(xhr) {
            if (!vistaCotizacionVigente(vista) || vista.formulario !== formulario) return;

            formulario.ocupado = false;
            $("#cotCampos, #cotVolver").prop("disabled", false);

            Swal.fire("Aviso", mensajeErrorCotizacion(xhr), "warning");
        });
    });
}

function guardarCotizacionComercial() {
    var vista = estadoCotizaciones;
    var formulario = vista && vista.formulario;

    if (!formulario || formulario.ocupado || !formulario.pendiente) return;

    formulario.ocupado = true;

    $("#cotCampos, #cotVolver, #cotReintentar").prop("disabled", true);

    Swal.fire({
        title: "Guardando cotización",
        allowOutsideClick: false,
        allowEscapeKey: false,
        showConfirmButton: false,
        didOpen: function() {
            Swal.showLoading();
        }
    });

    function errorGuardado(respuesta, confirmado) {
        formulario.ocupado = false;

        $("#cotVolver, #cotReintentar").prop("disabled", false);

        if (confirmado) {
            formulario.pendiente = null;

            $("#cotCampos").prop("disabled", false);
            $("#cotReintento").addClass("d-none");
        } else {
            $("#cotReintento").removeClass("d-none");
        }

        Swal.fire(
            confirmado ? "Aviso" : "Guardado sin confirmar",
            mensajeErrorCotizacion(respuesta),
            "warning"
        );
    }

    peticionCotizacion("guardarCotizacion", {
        cotizacion: formulario.pendiente
    }).done(function(r) {
        if (!vistaCotizacionVigente(vista) || vista.formulario !== formulario) return;

        if (r.status !== "ok" || !r.results || !r.results.id) {
            return errorGuardado(r, Number(r.code) >= 400 && Number(r.code) < 500);
        }

        var cotizacion = r.results;

        formulario.ocupado = false;
        formulario.modificado = false;
        formulario.pendiente = null;

        clearTimeout(formulario.timer);

        if (!formulario.id) vista.pagina = 1;

        renderListadoCotizaciones();

        Swal.fire({
            icon: "success",
            title: "Cotización guardada",
            text: cotizacion.folio,
            showCancelButton: true,
            confirmButtonText: "Imprimir / PDF",
            cancelButtonText: "Cerrar",
            confirmButtonColor: "#086b47"
        }).then(function(respuesta) {
            if (respuesta.isConfirmed && vistaCotizacionVigente(vista)) {
                accionCotizacion("pdf", cotizacion);
            }
        });

    }).fail(function(xhr) {
        if (!vistaCotizacionVigente(vista) || vista.formulario !== formulario) return;

        var confirmado = xhr.status >= 400 && xhr.status < 500 &&
            xhr.responseJSON && xhr.responseJSON.answer;

        errorGuardado(xhr, Boolean(confirmado));
    });
}

// ACCIONES DE COTIZACIONES

function accionCotizacion(accion, cotizacion) {
    var vista = estadoCotizaciones;

    if (!vista || !vistaCotizacionVigente(vista) || !cotizacion) return;

    if (accion === "editar") {
        abrirFormularioCotizacion(cotizacion.id);
        return;
    }

    if (accion === "ver") {
        peticionCotizacion("getCotizacion", {
            id: cotizacion.id
        }).done(function(r) {
            if (!vistaCotizacionVigente(vista) || vista.formulario) return;

            if (r.status !== "ok") {
                return Swal.fire("Aviso", mensajeErrorCotizacion(r), "warning");
            }

            var q = r.results;

            Swal.fire({
                title: q.folio,
                width: 850,
                html:
                    '<div class="text-start mb-3">' +
                        estadoVisualCotizacion(q.estado_visual) +
                        '<p class="mt-3 mb-1"><strong>Cliente:</strong> ' +
                            vmEscapar(q.cliente || "Por definir") + '</p>' +
                        '<p class="mb-1"><strong>Vendedor:</strong> ' +
                            vmEscapar(q.vendedor || "Sin asignar") + '</p>' +
                        '<p class="mb-1"><strong>Vigencia:</strong> ' +
                            vmEscapar(q.fecha_vencimiento) + '</p>' +
                        (q.titulo ? '<p class="mb-1"><strong>Proyecto:</strong> ' + vmEscapar(q.titulo) + '</p>' : "") +
                    '</div>' +
                    resumenCotizacion(q) +
                    (q.terminos_condiciones
                        ? '<div class="text-start mt-3"><strong>Términos y condiciones</strong>' +
                          '<p class="small mt-2" style="white-space:pre-wrap">' + vmEscapar(q.terminos_condiciones) + '</p></div>'
                        : "") +
                    (q.observaciones
                        ? '<div class="text-start mt-3"><strong>Observaciones</strong>' +
                          '<p class="small mt-2" style="white-space:pre-wrap">' + vmEscapar(q.observaciones) + '</p></div>'
                        : ""),
                showCancelButton: true,
                confirmButtonText: "Imprimir / PDF",
                cancelButtonText: "Cerrar",
                confirmButtonColor: "#086b47"
            }).then(function(respuesta) {
                if (respuesta.isConfirmed && vistaCotizacionVigente(vista) && !vista.formulario) {
                    accionCotizacion("pdf", q);
                }
            });

        }).fail(function(xhr) {
            if (vistaCotizacionVigente(vista) && !vista.formulario) {
                Swal.fire("Aviso", mensajeErrorCotizacion(xhr), "warning");
            }
        });

        return;
    }

    if (accion === "pdf") {
        Swal.fire({
            title: "Documento de cotización",
            text: "Selecciona el formato de impresión.",
            input: "select",
            inputOptions: {
                CARTA: "Documento tamaño carta",
                TICKET80: "Ticket de 80 mm",
                TICKET58: "Ticket de 58 mm"
            },
            inputValue: "CARTA",
            showCancelButton: true,
            confirmButtonText: "Generar documento",
            cancelButtonText: "Cancelar",
            confirmButtonColor: "#086b47",
            inputValidator: function(valor) {
                if (!valor) return "Selecciona un formato.";
            }
        }).then(function(seleccion) {
            if (!seleccion.isConfirmed ||
                !vistaCotizacionVigente(vista)) return;

            var formato = seleccion.value;

            Swal.fire({
                title: "Generando cotización",
                text: "Preparando el documento PDF...",
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                didOpen: function() {
                    Swal.showLoading();
                }
            });

            peticionCotizacion("generarPdfCotizacion", {
                id: cotizacion.id,
                formato: formato
            }).done(function(r) {
                if (!vistaCotizacionVigente(vista)) return;

                if (r.status !== "ok" ||
                    !r.results ||
                    !r.results.contenido ||
                    r.results.codificacion !== "base64") {

                    return Swal.fire(
                        "Aviso",
                        mensajeErrorCotizacion(r),
                        "warning"
                    );
                }

                try {
                    var contenido = atob(r.results.contenido);
                    var bytes = new Uint8Array(contenido.length);

                    for (var i = 0; i < contenido.length; i++) {
                        bytes[i] = contenido.charCodeAt(i);
                    }

                    var archivo = new Blob(
                        [bytes],
                        {type: "application/pdf"}
                    );

                    var url = URL.createObjectURL(archivo);
                    var nombre = r.results.nombre || cotizacion.folio + ".pdf";

                    Swal.fire({
                        title: cotizacion.folio,
                        width: formato === "CARTA" ? 950 : 480,
                        html: `
                            <div class="text-start">
                                <iframe id="cotPdfDocumento"
                                        title="Vista previa de la cotización"
                                        class="w-100 border rounded-3"
                                        style="height:65vh;">
                                </iframe>

                                <div class="text-center mt-3">
                                    <a id="cotAbrirDocumento"
                                       class="btn btn-outline-success"
                                       target="_blank"
                                       rel="noopener noreferrer">
                                        <i class="bi bi-printer me-2"></i>
                                        Abrir PDF para imprimir
                                    </a>
                                </div>
                            </div>
                        `,
                        showCancelButton: true,
                        confirmButtonText: "Descargar PDF",
                        cancelButtonText: "Cerrar",
                        confirmButtonColor: "#086b47",
                        didOpen: function() {
                            $("#cotPdfDocumento").attr("src", url);
                            $("#cotAbrirDocumento").attr("href", url);
                        }
                    }).then(function(respuesta) {
                        if (respuesta.isConfirmed) {
                            var enlace = document.createElement("a");

                            enlace.href = url;
                            enlace.download = nombre;

                            document.body.appendChild(enlace);
                            enlace.click();
                            enlace.remove();
                        }

                        setTimeout(function() {
                            URL.revokeObjectURL(url);
                        }, 60000);
                    });

                } catch (error) {
                    console.error("Error al preparar la cotización:", error);

                    Swal.fire(
                        "Aviso",
                        "No fue posible preparar el documento PDF.",
                        "warning"
                    );
                }

            }).fail(function(xhr) {
                if (vistaCotizacionVigente(vista)) {
                    Swal.fire(
                        "Aviso",
                        mensajeErrorCotizacion(xhr),
                        "warning"
                    );
                }
            });
        });

        return;
    }

    // CAMBIOS DE ESTADO

    var acciones = {
        ACEPTADA: "Aceptar cotización",
        RECHAZADA: "Rechazar cotización",
        CANCELADA: "Cancelar cotización"
    };

    if (!acciones[accion]) return;

    var cancelar = accion === "CANCELADA";

    Swal.fire({
        title: acciones[accion],
        text: cotizacion.folio,
        icon: cancelar ? "warning" : "question",
        input: cancelar ? "textarea" : undefined,
        inputPlaceholder: cancelar ? "Motivo de cancelación" : "",
        inputAttributes: {
            maxlength: 255
        },
        inputValidator: function(valor) {
            if (cancelar && !$.trim(valor)) {
                return "Indica el motivo de cancelación.";
            }
        },
        showCancelButton: true,
        confirmButtonText: "Confirmar",
        cancelButtonText: "Volver",
        confirmButtonColor: cancelar ? "#b72c35" : "#086b47"
    }).then(function(respuesta) {
        if (!respuesta.isConfirmed || !vistaCotizacionVigente(vista) || vista.formulario) return;

        peticionCotizacion("cambiarEstadoCotizacion", {
            id: cotizacion.id,
            version: cotizacion.version,
            estado: accion,
            motivo_cancelacion: cancelar ? $.trim(respuesta.value) : ""
        }).done(function(r) {
            if (!vistaCotizacionVigente(vista) || vista.formulario) return;

            if (r.status !== "ok") {
                return Swal.fire("Aviso", mensajeErrorCotizacion(r), "warning");
            }

            consultarCotizaciones(vista.pagina);

            Swal.fire("Correcto", r.answer || "Estado actualizado correctamente.", "success");

        }).fail(function(xhr) {
            if (vistaCotizacionVigente(vista) && !vista.formulario) {
                Swal.fire("Aviso", mensajeErrorCotizacion(xhr), "warning");
            }
        });
    });
}

// PROTECCIÓN DE LA NAVEGACIÓN

function salirVistaCotizaciones() {
    var vista = estadoCotizaciones;

    if (!vista) return true;

    var formulario = vista.formulario;

    if (formulario) {
        if (formulario.ocupado) return false;

        if (formulario.pendiente) {
            if (!window.confirm("El resultado del guardado no se confirmó. ¿Deseas salir para consultar el historial?")) {
                return false;
            }
        } else if (formulario.modificado) {
            if (!window.confirm("Hay cambios sin guardar en la cotización. ¿Deseas salir?")) {
                return false;
            }
        }

        clearTimeout(formulario.timer);
    }

    estadoCotizaciones = null;

    return true;
}

$(window).on("beforeunload.cotizaciones", function(e) {
    var formulario = estadoCotizaciones && estadoCotizaciones.formulario;

    if (formulario && (formulario.modificado || formulario.ocupado || formulario.pendiente)) {
        e.preventDefault();
        e.originalEvent.returnValue = "";
        return "";
    }
});