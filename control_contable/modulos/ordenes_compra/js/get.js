// ESTADO DEL LISTADO DE ÓRDENES DE COMPRA

const ocListado = {
    pagina: 1,
    paginas: 1,
    orden: null,
    cambioEstado: null,
    puedeAutorizar: false,
    peticion: null,
    peticionDetalle: null,
    peticionPdf: null,
    filtros: {
    buscar: "",
    estado: "TODAS",
    proveedor_id: "",
    inicio: "",
    fin: ""
},
    versionDetalle: 0,
    pdf: null,
    operando: false
};


// INICIALIZACIÓN

$(document).ready(function() {
    if (OC_ES_INVENTARIO) {

        document.title = "Compras de inventario | SM Corp";

        $(".oc-page-header .oc-heading")
            .text("Compras de inventario");

        $("#ocNuevoRegistro").html(`
            <i class="bi bi-plus-lg me-1"></i>
            Nueva compra
        `);

        $("#ocEstado").html(`
            <option value="TODAS">Todas</option>
            <option value="EN_TRANSITO">En tránsito</option>
            <option value="PARCIAL">Recepción parcial</option>
            <option value="APLICADA">Recibidas</option>
            <option value="CANCELADA">Canceladas</option>
        `);

        $("#ocVerPdf")
            .prop("hidden", true)
            .addClass("d-none");

        $(".oc-table-listado thead th")
            .first()
            .text("Compra");

    }
    ocEventosListado();

    $("#ocFiltros").prop("disabled", true);

    ocValidarSesion(function() {

        ocCargarContextoListado();

    });

    $("#ocNuevoRegistro").attr("href", ocRuta("set.html"));

});


// EVENTOS DEL LISTADO

function ocEventosListado() {

   $("#ocFormularioFiltros").on("submit", function(e) {

    e.preventDefault();

    ocAplicarFiltros();

});

$("#ocLimite").on("change", function() {

    ocListado.pagina = 1;

    ocConsultarOrdenes();

});

$("#ocPanelFiltros").on("shown.bs.collapse", function() {

    $("#ocBuscar").trigger("focus");

});

    $("#ocEditar").on("click", function(e) {

    if (ocListado.operando) {

        e.preventDefault();

    }

});

    $("#ocActualizar").on("click", function() {

        if (!$("#ocFiltros").prop("disabled")) {

            ocConsultarOrdenes();

        } else {

            ocCargarContextoListado();

        }

    });

    $("#ocLimpiar").on("click", function() {

    $("#ocBuscar, #ocProveedor, #ocInicio, #ocFin")
        .val("");

    $("#ocEstado").val("TODAS");

    ocAplicarFiltros();

});

    $("#ocAnterior").on("click", function() {

        if (ocListado.pagina <= 1) return;

        ocListado.pagina--;

        ocConsultarOrdenes();

    });

    $("#ocSiguiente").on("click", function() {

        if (ocListado.pagina >= ocListado.paginas) return;

        ocListado.pagina++;

        ocConsultarOrdenes();

    });

    $("#ocFilas").on("click", "[data-orden]", function() {

        ocConsultarDetalle(
            Number($(this).attr("data-orden"))
        );

    });

   $("#ocDetalleModal").on(
    "click",
    "[data-estado]",
    function() {

        ocPrepararCambioEstado(
            $(this).attr("data-estado")
        );

    }
);

/*
$("#ocAccionesEstado").on(
    "click",
    "[data-compartir-orden]",
    ocMostrarEnvioProveedor
);

// PREPARAR ENVÍO AL PROVEEDOR

function ocMostrarEnvioProveedor() {

    const orden = ocListado.orden;

    if (!orden || ocListado.operando) return;

    if (![
        "REGISTRADA",
        "AUTORIZADA",
        "ENVIADA"
    ].includes(orden.estado)) {
        return;
    }

    const asunto = "Orden de compra " + orden.folio;

    const mensaje =
        "Buen día.\n\n" +
        "Compartimos nuestra orden de compra " +
        orden.folio +
        ".\n\nAgradecemos confirmar su recepción.";

    // WHATSAPP DEL PROVEEDOR

    let telefono = String(
        orden.proveedor_movil ||
        orden.proveedor_telefono ||
        ""
    ).replace(/[\s().-]/g, "");

    if (/^\d{10}$/.test(telefono)) {

        telefono = "52" + telefono;

    }

    telefono = telefono.replace(/^\+/, "");

    const telefonoValido =
        /^(?:52\d{10}|[1-9]\d{10,14})$/.test(telefono);

    $("#ocEnvioWhatsApp")
        .attr(
            "href",
            telefonoValido
                ? "https://wa.me/" + telefono +
                  "?text=" + encodeURIComponent(mensaje)
                : null
        )
        .toggleClass("d-none", !telefonoValido);

    // CORREO DEL PROVEEDOR

    const correo = String(
        orden.proveedor_correo || ""
    ).trim();

    const correoValido =
        /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correo);

    $("#ocEnvioCorreo")
        .attr(
            "href",
            correoValido
                ? "mailto:" + encodeURIComponent(correo) +
                  "?subject=" + encodeURIComponent(asunto) +
                  "&body=" + encodeURIComponent(mensaje)
                : null
        )
        .toggleClass("d-none", !correoValido);

    $("#ocMarcarEnviada").toggleClass(
        "d-none",
        orden.estado === "ENVIADA"
    );

    $("#ocEnvioPanel")
        .prop("hidden", false)
        .removeClass("d-none");

    ocConsultarPdf();

}
*/
    $("#ocConfirmarEstado").on("click", ocCambiarEstado);

    $("#ocNoCambiarEstado").on("click", ocCerrarConfirmacion);

    $("#ocVerPdf").on("click", ocConsultarPdf);

    $("#ocPdfDescargar").on("click", function() {

        ocDescargarPdf(ocListado.pdf);

    });

    $("#ocPdfCerrar").on("click", ocCerrarPdf);

    $("#ocDetalleModal").on("hide.bs.modal", function(e) {

        if (ocListado.operando) e.preventDefault();

    });

    $("#ocDetalleModal").on("hidden.bs.modal", function() {

        ocListado.versionDetalle++;

        if (ocListado.peticionDetalle) {
            ocListado.peticionDetalle.abort();
        }

        ocCerrarPdf();
        ocCerrarConfirmacion();

        ocListado.orden = null;

    });

}


// CONSULTAR CONTEXTO DEL MÓDULO

function ocCargarContextoListado() {

    ocLimpiarAviso();

    $("#ocActualizar").prop("disabled", true);

    const peticion = ocAjax(
        "getContextoOrdenCompra",
        {},
        function(r) {

            ocOpciones(
                "#ocProveedor",
                r.proveedores,
                "Todos los proveedores",
                function(proveedor) {

                    return proveedor.name ||
                        proveedor.legal_name ||
                        proveedor.company;

                }
            );

            ocListado.puedeAutorizar =
                !!r.puede_autorizar;

            $("#ocFiltros").prop("disabled", false);

            ocConsultarOrdenes();

            const parametros = new URLSearchParams(
                window.location.search
            );

            const id = Number(parametros.get("id"));

            if (Number.isInteger(id) && id > 0) {

                ocConsultarDetalle(id);

                history.replaceState(
                    null,
                    "",
                    ocRuta("get.html")
                );

            }

        }
    );

    if (peticion) {

        peticion.always(function() {

            $("#ocActualizar").prop("disabled", false);

        });

    }

}

// APLICAR FILTROS DE ÓRDENES DE COMPRA

function ocAplicarFiltros() {

    if ($("#ocFiltros").prop("disabled")) return;

    const filtros = {

        buscar: String(
            $("#ocBuscar").val() || ""
        ).trim(),

        estado: $("#ocEstado").val() || "TODAS",

        proveedor_id: $("#ocProveedor").val() || "",

        inicio: $("#ocInicio").val() || "",

        fin: $("#ocFin").val() || ""

    };

    if (
        filtros.inicio &&
        filtros.fin &&
        filtros.inicio > filtros.fin
    ) {

        ocAviso(
            "La fecha inicial no puede ser mayor que la fecha final.",
            "warning"
        );

        return;

    }

    ocListado.filtros = filtros;
    ocListado.pagina = 1;

    const cantidad =
        Number(!!filtros.buscar) +
        Number(filtros.estado !== "TODAS") +
        Number(!!filtros.proveedor_id) +
        Number(!!filtros.inicio || !!filtros.fin);

    $("#ocCantidadFiltros")
        .text(cantidad)
        .toggleClass("d-none", cantidad === 0);

    bootstrap.Collapse.getOrCreateInstance(
        document.getElementById("ocPanelFiltros"),
        {
            toggle: false
        }
    ).hide();

    ocConsultarOrdenes();

}

// CONSULTAR ÓRDENES DE COMPRA

function ocConsultarOrdenes() {

    if ($("#ocFiltros").prop("disabled")) return;

    if (ocListado.peticion) {
        ocListado.peticion.abort();
    }

    ocLimpiarAviso();

    const columnas =
        $("#ocFilas").closest("table").find("thead th").length || 7;

    $("#ocFilas").html(`
        <tr>
            <td colspan="${columnas}" class="text-center py-5">
                <div class="spinner-border text-success mb-2"></div>
                <div class="text-body-secondary">
                                        Consultando ${
                        OC_ES_INVENTARIO
                            ? "compras de inventario"
                            : "órdenes de compra"
                    }...
                </div>
            </td>
        </tr>
    `);

    $("#ocAnterior, #ocSiguiente, #ocActualizar")
        .prop("disabled", true);

    const datos = $.extend(
    {},
    ocListado.filtros,
    {
        pagina: ocListado.pagina,
        limite: Number($("#ocLimite").val()) || 25
    }
);

    ocListado.peticion = ocAjax(
        "getOrdenesCompra",
        datos,
        function(r) {

            ocListado.pagina = Number(r.pagina) || 1;
            ocListado.paginas = Number(r.paginas) || 1;

            ocRenderizarOrdenes(r.ordenes || []);

            $("#ocContador").text(
                Number(r.total || 0).toLocaleString("es-MX") +
                (OC_ES_INVENTARIO ? " compras" : " órdenes")
            );

            $("#ocPaginaTexto").text(
                "Página " + ocListado.pagina +
                " de " + ocListado.paginas
            );

            $("#ocAnterior").prop(
                "disabled",
                ocListado.pagina <= 1
            );

            $("#ocSiguiente").prop(
                "disabled",
                ocListado.pagina >= ocListado.paginas
            );

        },
        function(mensaje) {

            $("#ocFilas").html(`
                <tr>
                    <td colspan="${columnas}"
                        class="text-center text-danger py-5">
                        ${ocEscapar(mensaje)}
                    </td>
                </tr>
            `);

            $("#ocContador").text("Sin resultados disponibles");
            $("#ocPaginaTexto").text("—");

        }
    );

    if (ocListado.peticion) {

        ocListado.peticion.always(function() {

            $("#ocActualizar").prop("disabled", false);

        });

    }

}

// RENDERIZAR RESULTADOS DEL LISTADO

function ocRenderizarOrdenes(ordenes) {

    const columnas =
        $("#ocFilas").closest("table").find("thead th").length || 7;

    if (!ordenes.length) {

        $("#ocFilas").html(`
            <tr>
                <td colspan="${columnas}" class="text-center py-5">
                    <i class="bi bi-clipboard display-5 text-body-tertiary"></i>

                    <h6 class="mt-3 mb-1">
                        ${
                            OC_ES_INVENTARIO
                                ? "No encontramos compras de inventario"
                                : "No encontramos órdenes de compra"
                        }
                    </h6>

                    <p class="text-body-secondary small mb-3">
                        Cambia los filtros o registra ${
                            OC_ES_INVENTARIO
                                ? "una nueva compra."
                                : "una nueva orden."
                        }
                    </p>

                    <a href="${ocRuta("set.html")}"
                       class="btn btn-success btn-sm">

                        <i class="bi bi-plus-lg me-1"></i>

                        ${
                            OC_ES_INVENTARIO
                                ? "Nueva compra"
                                : "Nueva orden"
                        }

                    </a>
                </td>
            </tr>
        `);

        return;

    }

    let html = "";

    $.each(ordenes, function(i, orden) {

        const id = Number(orden.id);

        const proveedor = orden.proveedor_nombre ||
            orden.proveedor ||
            orden.supplier_name ||
            "—";

        html += `
            <tr>
                <td data-label="Folio">
                    <button type="button"
                            class="btn btn-link p-0 fw-semibold text-decoration-none"
                            data-orden="${id}">
                        ${ocEscapar(orden.folio || id)}
                    </button>

                    <div class="small text-body-secondary">
                        ${ocEscapar(orden.titulo || "")}
                    </div>
                </td>

                <td data-label="Proveedor">
                    ${ocEscapar(proveedor)}
                </td>

               <td data-label="Fecha">
    ${ocEscapar(
        ocFecha(orden.fecha_emision || orden.fecha_alta)
    )}
</td>

<td data-label="Entrega estimada">
    ${ocEscapar(
        ocFecha(orden.fecha_entrega_estimada)
    )}
</td>

                <td data-label="Estado">
                    ${ocEstado(orden.estado)}
                </td>

                <td data-label="Total"
                    class="text-end fw-semibold text-nowrap">
                    ${ocMoneda(orden.total, orden.moneda)}
                </td>

                <td data-label="Acciones"
                    class="text-end">
                    <div class="d-inline-flex gap-1">

                        <button type="button"
                                class="btn btn-sm btn-outline-secondary"
                                data-orden="${id}"
                                title="Consultar orden">
                            <i class="bi bi-eye"></i>
                        </button>

                        ${
                            Number(orden.puede_editar) === 1
                                ? `
                                    <a href="${ocRuta("set.html", id)}"
                                       class="btn btn-sm btn-outline-success"
                                       title="Editar orden">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                `
                                : ""
                        }

                    </div>
                </td>
            </tr>
        `;

    });

    $("#ocFilas").html(html);

}


// CONSULTAR DETALLE DE UNA ORDEN

function ocConsultarDetalle(id) {

    if (!Number.isInteger(id) || id <= 0) return;

    if (ocListado.peticionDetalle) {
        ocListado.peticionDetalle.abort();
    }

    ocCerrarPdf();
    ocCerrarConfirmacion();

    ocListado.orden = null;

    const version = ++ocListado.versionDetalle;

    ocLimpiarAviso("#ocDetalleAviso");

        $("#ocDetalleTitulo").text(

        OC_ES_INVENTARIO
            ? "Compra de inventario"
            : "Orden de compra"

    );
    $("#ocDetalleEstado").empty();
    $("#ocAccionesEstado").empty();

    $("#ocEditar")
        .prop("hidden", true)
        .addClass("d-none");

    $("#ocVerPdf").prop("disabled", true);

    $("#ocDetalleContenido").html(`
        <div class="text-center py-5">
            <div class="spinner-border text-success mb-3"></div>
            <div>Consultando información...</div>
        </div>
    `);

    bootstrap.Modal.getOrCreateInstance(
        document.getElementById("ocDetalleModal")
    ).show();

    ocListado.peticionDetalle = ocAjax(
        "getOrdenCompra",
        {
            id: id
        },
        function(r) {

            if (version !== ocListado.versionDetalle) return;

            ocListado.orden = r.orden || r;

            ocRenderizarDetalle(ocListado.orden);

        },
        function(mensaje) {

            if (version !== ocListado.versionDetalle) return;

            $("#ocDetalleContenido").empty();

            ocAviso(
                mensaje,
                "danger",
                "#ocDetalleAviso"
            );

        }
    );

}


// RENDERIZAR DETALLE

function ocRenderizarDetalle(orden) {

    const moneda = orden.moneda || "MXN";

    const proveedor = orden.proveedor_nombre ||
        orden.proveedor ||
        orden.supplier_name ||
        "—";

    const almacen = orden.almacen_nombre ||
        orden.almacen ||
        "—";

    $("#ocDetalleTitulo").text(
        "Orden " + (orden.folio || orden.id)
    );

    $("#ocDetalleEstado").html(
        ocEstado(orden.estado)
    );

    let partidas = "";

    $.each(orden.items || [], function(i, item) {

        partidas += `
            <tr>
                <td class="text-body-secondary">
                    ${i + 1}
                </td>

                <td>
                    <div class="fw-semibold">
                        ${ocEscapar(item.producto || item.nombre)}
                    </div>

                    <small class="text-body-secondary">
                        ${ocEscapar(item.codigo_producto || "")}
                    </small>
                </td>

                <td class="text-end">
                    ${ocCantidad(item.cantidad)}
                </td>

                <td>
                    ${ocEscapar(item.unidad || "")}
                </td>

                <td class="text-end text-nowrap">
                    ${ocMoneda(item.costo_unitario, moneda)}
                </td>

                <td class="text-end text-nowrap">
                    ${ocMoneda(item.monto_descuento_producto || 0, moneda)}
                </td>

                <td class="text-end text-nowrap">
                    ${ocMoneda(item.monto_iva_producto || 0, moneda)}
                </td>

                <td class="text-end fw-semibold text-nowrap">
                    ${ocMoneda(item.importe_producto, moneda)}
                </td>
            </tr>
        `;

    });

    $("#ocDetalleContenido").html(`

        <div class="row g-3 mb-4">

            <div class="col-md-6">
                <div class="border rounded-3 p-3 h-100">

                    <div class="small text-body-secondary mb-1">
                        Proveedor
                    </div>

                    <div class="fw-semibold">
                        ${ocEscapar(proveedor)}
                    </div>

                    <div class="small text-body-secondary">
                        ${ocEscapar(orden.proveedor_rfc || "")}
                    </div>

                </div>
            </div>

            <div class="col-md-6">
                <div class="border rounded-3 p-3 h-100">

                    <div class="small text-body-secondary mb-1">
                        Almacén de destino
                    </div>

                    <div class="fw-semibold">
                        ${ocEscapar(almacen)}
                    </div>

                    <div class="small text-body-secondary">
                        ${ocEscapar(orden.domicilio_entrega || "")}
                    </div>

                </div>
            </div>

            <div class="col-6 col-md-3">
                <small class="text-body-secondary">
                    Fecha de emisión
                </small>
                <div class="fw-semibold">
                    ${ocFecha(orden.fecha_emision || orden.fecha_alta)}
                </div>
            </div>

            <div class="col-6 col-md-3">
                <small class="text-body-secondary">
                    Entrega prevista
                </small>
                <div class="fw-semibold">
                    ${ocFecha(orden.fecha_entrega_estimada)}
                </div>
            </div>

            <div class="col-6 col-md-3">

    <small class="text-body-secondary">
        Condición de pago
    </small>

    <div class="fw-semibold">
        ${orden.condicion_pago === "CREDITO"
            ? "A crédito"
            : "De contado"}
    </div>

</div>

<div class="col-6 col-md-3">

    <small class="text-body-secondary">
        Método de pago
    </small>

    <div class="fw-semibold">
        ${ocEscapar(orden.tipo_pago || "—")}
    </div>

</div>

<div class="col-6 col-md-3">

    <small class="text-body-secondary">
        Forma de pago
    </small>

    <div class="fw-semibold">
        ${ocEscapar(orden.forma_pago_nombre || "—")}
    </div>

</div>

${orden.condicion_pago === "CREDITO" ? `

    <div class="col-6 col-md-3">

        <small class="text-body-secondary">
            Plazo de crédito
        </small>

        <div class="fw-semibold">
            ${ocCantidad(orden.dias_credito)} días
        </div>

    </div>

` : ""}

            <div class="col-6 col-md-3">
                <small class="text-body-secondary">
                    Vigencia
                </small>
                <div class="fw-semibold">
                    ${ocFecha(orden.fecha_vencimiento)}
                </div>
            </div>

        </div>

        <h6 class="fw-semibold mb-3">
            Productos y servicios
        </h6>

        <div class="table-responsive border rounded-3 mb-3">

            <table class="table table-sm align-middle mb-0">

                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Producto</th>
                        <th class="text-end">Cantidad</th>
                        <th>Unidad</th>
                        <th class="text-end">Costo</th>
                        <th class="text-end">Descuento</th>
                        <th class="text-end">IVA</th>
                        <th class="text-end">Importe antes de IVA</th>
                    </tr>
                </thead>

                <tbody>
                    ${partidas || `
                        <tr>
                            <td colspan="8" class="text-center py-3">
                                Sin partidas disponibles.
                            </td>
                        </tr>
                    `}
                </tbody>

            </table>

        </div>

        <div class="row justify-content-end mb-4">

            <div class="col-md-6 col-lg-5">

                <div class="border rounded-3 p-3">

                    <div class="d-flex justify-content-between mb-2">
                        <span>Subtotal</span>
                        <span>${ocMoneda(orden.subtotal, moneda)}</span>
                    </div>

                    <div class="d-flex justify-content-between mb-2">
                        <span>Descuento</span>
                        <span>${ocMoneda(orden.total_descuento, moneda)}</span>
                    </div>

                    <div class="d-flex justify-content-between mb-2">
                        <span>IVA</span>
                        <span>${ocMoneda(orden.iva, moneda)}</span>
                    </div>

                    <hr>

                    <div class="d-flex justify-content-between fw-bold fs-5">
                        <span>Total</span>

                        <span class="text-success">
                            ${ocMoneda(orden.total, moneda)}
                            <small class="fs-6">
                                ${ocEscapar(moneda)}
                            </small>
                        </span>
                    </div>

                </div>

            </div>

        </div>

        ${
            orden.observaciones
                ? `
                    <div class="mb-3">
                        <h6>Observaciones</h6>
                        <div class="text-body-secondary"
                             style="white-space: pre-wrap">${ocEscapar(orden.observaciones)}</div>
                    </div>
                `
                : ""
        }

        ${
            orden.terminos_condiciones
                ? `
                    <div class="mb-3">
                        <h6>Términos y condiciones</h6>
                        <div class="text-body-secondary"
                             style="white-space: pre-wrap">${ocEscapar(orden.terminos_condiciones)}</div>
                    </div>
                `
                : ""
        }

        ${
            orden.notas_internas
                ? `
                    <div class="alert alert-secondary">
                        <h6>
                            <i class="bi bi-lock me-1"></i>
                            Notas internas
                        </h6>
                        <div style="white-space: pre-wrap">${ocEscapar(orden.notas_internas)}</div>
                    </div>
                `
                : ""
        }

        ${
            orden.motivo_cancelacion || orden.motivo_rechazo
                ? `
                    <div class="alert alert-danger">
                        <strong>Motivo:</strong>
                        ${ocEscapar(
                            orden.motivo_cancelacion ||
                            orden.motivo_rechazo
                        )}
                    </div>
                `
                : ""
        }

    `);

    $("#ocEditar")
        .attr("href", ocRuta("set.html", Number(orden.id)))
        .prop("hidden", !orden.puede_editar)
        .toggleClass("d-none", !orden.puede_editar);

    $("#ocVerPdf").prop("disabled", false);

    ocRenderizarAccionesEstado(orden);

}

// ACCIONES DISPONIBLES DE LA ORDEN

function ocRenderizarAccionesEstado(orden) {

    let html = "";

    // ACCIONES DE COMPRAS DE INVENTARIO

    if (OC_ES_INVENTARIO) {

        if (orden.puede_recibir) {

            html += `
                <div class="alert alert-info mb-0">

                    <i class="bi bi-truck me-2"></i>

                    Esta compra está pendiente de recepción.

                </div>
            `;

        }

        $("#ocAccionesEstado").html(html);

        return;

    }

    // CERRAR ORDEN Y GENERAR COMPRA

    if (orden.puede_cerrar) {

        html += `
            <button type="button"
                    class="btn btn-oc"
                    data-estado="CERRADA">

                <i class="bi bi-check-circle me-1"></i>

                ${
                    orden.compra_estado === "VINCULANDO"
                        ? "Continuar cierre"
                        : "Cerrar y generar compra"
                }

            </button>
        `;

    } else if (orden.compra_id) {

        html += `
            <div class="alert alert-light border mb-2">

                <i class="bi bi-link-45deg me-1"></i>

                Compra vinculada:

                <strong>
                    ${ocEscapar(
                        orden.compra_folio || orden.compra_id
                    )}
                </strong>

                ${ocEstado(orden.compra_estado)}

            </div>
        `;

    }

    // CANCELAR ORDEN

    if (orden.puede_cancelar) {

        html += `
            <button type="button"
                    class="btn btn-outline-danger"
                    data-estado="CANCELADA">

                <i class="bi bi-x-circle me-1"></i>

                Cancelar orden

            </button>
        `;

    }

    $("#ocAccionesEstado").html(html);

}


// CONFIRMAR CAMBIO DE ESTADO

function ocPrepararCambioEstado(estado) {

    if (!ocListado.orden || ocListado.operando) return;

    const acciones = {

    /*ENVIADA: {

        titulo: "Confirmar envío",
        mensaje: "Confirma que ya enviaste la orden al proveedor.",
        motivo: false,
        clase: "primary"

    },*/

    CANCELADA: {

        titulo: "Cancelar orden de compra",
        mensaje: "La orden dejará de estar disponible para nuevas compras.",
        motivo: true,
        clase: "danger"

    },
    CERRADA: {

        titulo: "Cerrar orden de compra",

        mensaje: "Se generará una compra de inventario en tránsito. Las existencias no se modificarán hasta registrar la recepción.",

        motivo: false,

        clase: "success"

    },

};

    const accion = acciones[estado];

    if (!accion) return;

    ocListado.cambioEstado = estado;

    $("#ocConfirmarTitulo").text(accion.titulo);
    $("#ocConfirmarMensaje").text(accion.mensaje);
    $("#ocMotivo").val("").attr("maxlength", 255);

    $("#ocMotivoGrupo")
        .prop("hidden", !accion.motivo)
        .toggleClass("d-none", !accion.motivo);

    $("#ocConfirmarEstado")
    .removeClass("btn-success btn-primary btn-danger")
    .addClass("btn-" + accion.clase)
    .prop("disabled", false)
    .text(
        estado === "CANCELADA"
            ? "Confirmar cancelación"
            : "Confirmar"
    );

    $("#ocConfirmarPanel")
        .prop("hidden", false)
        .removeClass("d-none");

    ocLimpiarAviso("#ocDetalleAviso");

}

function ocCerrarConfirmacion() {

    ocListado.cambioEstado = null;

    $("#ocMotivo").val("");

    $("#ocConfirmarPanel")
        .prop("hidden", true)
        .addClass("d-none");

}


// REALIZAR CAMBIO DE ESTADO

function ocCambiarEstado() {

    const orden = ocListado.orden;
    const estado = ocListado.cambioEstado;

    if (!orden || !estado || ocListado.operando) return;

    const motivo = String(
        $("#ocMotivo").val() || ""
    ).trim();

    if (
        ["CANCELADA", "RECHAZADA"].includes(estado) &&
        !motivo
    ) {

        ocAviso(
            "Es necesario indicar el motivo.",
            "warning",
            "#ocDetalleAviso"
        );

        $("#ocMotivo").trigger("focus");

        return;

    }

    ocListado.operando = true;

    $("#ocConfirmarEstado, #ocNoCambiarEstado")
        .prop("disabled", true);

    const peticion = ocAjax(

        estado === "CERRADA"
            ? "cerrarOrdenCompra"
            : "cambiarEstadoOrdenCompra",
    {
        id: orden.id,
        version: orden.version,
        estado: estado,
        motivo_cancelacion: estado === "CANCELADA" ? motivo : ""
    },
    function(r, respuesta) {

        ocCerrarPdf();
        ocCerrarConfirmacion();

        if (estado === "CERRADA") {

            ocConsultarOrdenes();

            ocConsultarDetalle(
                Number(orden.id)
            );

            return;

        }

        ocListado.orden = r;

        ocRenderizarDetalle(ocListado.orden);

        ocConsultarOrdenes();

        ocAviso(
            estado === "CANCELADA"
                ? "Orden de compra cancelada correctamente."
                : respuesta.answer || "Orden actualizada correctamente.",
            "success",
            "#ocDetalleAviso"
        );

    },
    function(mensaje, codigo) {

        if (
            codigo === 409 ||
            codigo === 0 ||
            codigo >= 500
        ) {

            // VERIFICAR EL ESTADO REAL DE LA ORDEN

            ocConsultarOrdenes();
            ocConsultarDetalle(Number(orden.id));

        }

        ocAviso(
            mensaje,
            "danger",
            "#ocDetalleAviso"
        );

    }
);

if (peticion) {

    peticion.always(function() {

        ocListado.operando = false;

        $("#ocConfirmarEstado, #ocNoCambiarEstado")
            .prop("disabled", false);

    });

}

}


// CONSULTAR PDF MANUALMENTE

function ocConsultarPdf() {

    if (
    !ocListado.orden ||
    ocListado.peticionPdf ||
    ocListado.operando
) return;

    if (ocListado.pdf) {

        $("#ocPdfPanel")
            .prop("hidden", false)
            .removeClass("d-none");

        return;

    }

    const version = ocListado.versionDetalle;

    ocLimpiarAviso("#ocDetalleAviso");

    $("#ocVerPdf")
        .prop("disabled", true)
        .html(`
            <span class="spinner-border spinner-border-sm me-1"></span>
            Preparando PDF...
        `);

    ocListado.peticionPdf = ocAjax(
        "generarPdfOrdenCompra",
        {
            id: ocListado.orden.id
        },
        function(r) {

            if (version !== ocListado.versionDetalle) return;

            try {

                ocListado.pdf = ocCrearPdf(r);

                $("#ocPdfFrame").attr(
                    "src",
                    ocListado.pdf.url
                );

                $("#ocPdfPanel")
                    .prop("hidden", false)
                    .removeClass("d-none");

            } catch (e) {

                ocAviso(
                    "No fue posible abrir el documento PDF.",
                    "danger",
                    "#ocDetalleAviso"
                );

            }

        },
        function(mensaje) {

            if (version !== ocListado.versionDetalle) return;

            ocAviso(
                mensaje,
                "danger",
                "#ocDetalleAviso"
            );

        },
        60000
    );

    if (ocListado.peticionPdf) {

        ocListado.peticionPdf.always(function() {

            ocListado.peticionPdf = null;

            $("#ocVerPdf")
                .prop("disabled", !ocListado.orden)
                .html(`
                    <i class="bi bi-file-earmark-pdf me-1"></i>
                    Ver PDF
                `);

        });

    }

}

function ocCerrarPdf() {

    $("#ocEnvioPanel")
    .prop("hidden", true)
    .addClass("d-none");

    if (ocListado.peticionPdf) {
        ocListado.peticionPdf.abort();
        ocListado.peticionPdf = null;
    }

    $("#ocPdfFrame").attr("src", "about:blank");

    $("#ocPdfPanel")
        .prop("hidden", true)
        .addClass("d-none");

    if (ocListado.pdf) {

        URL.revokeObjectURL(ocListado.pdf.url);

        ocListado.pdf = null;

    }

}

// CONSULTAR ESTADO ANTES DE SALIR DEL LISTADO

function ocEstadoSalida() {

    return ocListado.operando
        ? "OPERANDO"
        : "LIBRE";

}