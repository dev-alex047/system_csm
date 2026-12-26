// ESTADO DE LA CAPTURA DE ÓRDENES DE COMPRA

const ocCaptura = {
    id: 0,
    version: 0,
    estado: "BORRADOR",
    contexto: null,
    items: [],
    secuencia: 0,
    resultados: [],
    seleccion: -1,
    barcode: false,
    agregando: false,
    bloqueado: true,
    sucio: false,
    revision: 0,
    solicitud: "",
    presentaciones: {},
    peticionBusqueda: null,
    peticionCalculo: null,
    temporizadorBusqueda: null,
    temporizadorCalculo: null,
    confirmacion: null,
    guardadoPendiente: null,
    guardando: false,
    guardadoIncierto: false
};


// INICIALIZACIÓN

$(document).ready(function() {
    ocEventosCaptura();

    ocCaptura.solicitud = ocSolicitudId();

    ocBloquearCaptura(true);

    ocValidarSesion(function() {

        ocCargarContextoCaptura();

    });

});


// EVENTOS DE CAPTURA

function ocEventosCaptura() {

    $("#ocFormulario").on("submit", function(e) {

        e.preventDefault();

    });

    $("#ocCondicion").on("change", function() {

        ocActualizarCondicion();

    });

    $("#ocFormulario").on(
        "input change",
        "input, select, textarea",
        function() {

            if (
                $(this).closest("#ocListaPartidas").length ||
                $(this).is("#ocBuscarProducto, #ocModoBarcode")
            ) {
                return;
            }

            ocMarcarCambio();

        }
    );

    $('a[href="get.html"]').on("click", function(e) {

    e.preventDefault();

    const estado = ocEstadoSalida();

    if (estado === "OPERANDO") {

        ocAviso(
            "Espera a que termine la operación antes de salir.",
            "warning"
        );

        return;

    }

    if (estado === "CAMBIOS") {

        if (!window.confirm(
            "Tienes cambios sin guardar. ¿Deseas descartarlos?"
        )) {

            return;

        }

    }

    if (estado === "INCIERTO") {

        if (!window.confirm(
            "No se pudo confirmar el guardado. " +
            "¿Deseas regresar al listado para verificarlo?"
        )) {

            return;

        }

    }

    ocConfirmarSalida();

    window.location.href = "get.html";

});

    $("#ocBuscarProducto").on("input", function() {

        if (ocCaptura.bloqueado) return;

        clearTimeout(ocCaptura.temporizadorBusqueda);

        if (ocCaptura.peticionBusqueda) {
            ocCaptura.peticionBusqueda.abort();
        }

        ocCaptura.resultados = [];
        ocCaptura.seleccion = -1;

        $("#ocResultadosProducto").empty();

        if (ocCaptura.barcode) return;

        ocCaptura.temporizadorBusqueda = setTimeout(function() {

            ocBuscarProductos();

        }, 300);

    });

    $("#ocBuscarProducto").on("keydown", function(e) {

        if (e.key === "Escape") {

            ocLimpiarBusqueda(false);

        } else if (e.key === "ArrowDown") {

            e.preventDefault();

            ocSeleccionarResultado(1);

        } else if (e.key === "ArrowUp") {

            e.preventDefault();

            ocSeleccionarResultado(-1);

        } else if (e.key === "Enter") {

            e.preventDefault();

            clearTimeout(ocCaptura.temporizadorBusqueda);

            if (ocCaptura.barcode) {

                ocBuscarProductos("BARCODE");

            } else if (
                ocCaptura.seleccion >= 0 &&
                !ocCaptura.peticionBusqueda &&
                !ocCaptura.agregando
            ) {

                ocAgregarProducto(
                    ocCaptura.resultados[ocCaptura.seleccion]
                );

            } else {

                ocBuscarProductos();

            }

        }

    });

    $("#ocModoBarcode").on("click", function() {

        ocCaptura.barcode = !ocCaptura.barcode;

        $(this)
            .toggleClass("active", ocCaptura.barcode)
            .attr("aria-pressed", ocCaptura.barcode);

        ocLimpiarBusqueda(true);

        $("#ocBuscarProducto")
            .attr(
                "placeholder",
                ocCaptura.barcode
                    ? "Escanea el código de barras..."
                    : "Buscar por nombre, código o código de barras..."
            )
            .trigger("focus");

    });

    $("#ocResultadosProducto").on(
        "click",
        "[data-producto]",
        function() {

            const id = Number($(this).attr("data-producto"));

            const producto = ocCaptura.resultados.find(function(p) {

                return Number(p.id) === id;

            });

            if (producto) {
                ocAgregarProducto(producto);
            }

        }
    );

    $("#ocAgregarFlete").on("click", ocAgregarFlete);

    $("#ocListaPartidas").on(
        "click",
        "[data-eliminar]",
        function() {

            ocEliminarPartida(
                Number($(this).attr("data-eliminar"))
            );

        }
    );

    $("#ocListaPartidas").on(
        "input change",
        "[data-campo]",
        function(e) {

            if ($(this).is("select") && e.type !== "change") return;

            if ($(this).is("input, textarea") && e.type !== "input") return;

            ocActualizarPartida(this);

        }
    );

    $("#ocCalcular").on("click", function() {

        ocCalcularOrden(true);

    });

    $("#ocGuardarBorrador").on("click", function() {

        ocPrepararGuardado("BORRADOR");

    });

    $("#ocGuardarPendiente").on("click", function() {

        ocPrepararGuardado("PENDIENTE");

    });

    $("#ocConfirmarGuardado").on("click", ocConfirmarGuardado);

    $("#ocReintentar").on("click", ocEnviarOrden);

    $("#ocGuardarModal").on("hide.bs.modal", function(e) {

        if (ocCaptura.guardando) e.preventDefault();

    });

    $("#ocGuardarModal").on("hidden.bs.modal", function() {

        ocCaptura.confirmacion = null;

        if (!ocCaptura.guardadoPendiente && !ocCaptura.guardando) {

            ocBloquearCaptura(false);

        }

    });

    $(window).on("beforeunload", function(e) {

        if (!ocCaptura.sucio && !ocCaptura.guardando &&
            !ocCaptura.guardadoIncierto) return;

        e.preventDefault();

        e.originalEvent.returnValue = "";

        return "";

    });

}


// CARGAR CONTEXTO PARA LA CAPTURA

function ocCargarContextoCaptura() {

    ocAjax(
        "getContextoOrdenCompra",
        {},
        function(r) {

            ocCaptura.contexto = r;

            ocOpciones(
                "#ocProveedor",
                r.proveedores,
                "Selecciona un proveedor",
                function(proveedor) {

                    return proveedor.name ||
                        proveedor.legal_name ||
                        proveedor.company;

                }
            );

            ocOpciones(
                "#ocAlmacen",
                r.almacenes,
                "Selecciona un almacén",
                function(almacen) {

                    return almacen.nombre +
                        (Number(almacen.principal) === 1
                            ? " (Principal)"
                            : "");

                }
            );

            ocOpciones(
                "#ocComprador",
                r.compradores,
                "Sin comprador asignado",
                function(comprador) {

                    return [
                        comprador.nombre,
                        comprador.apellidos
                    ].filter(Boolean).join(" ");

                }
            );

            const almacenPrincipal = (r.almacenes || [])
                .find(function(almacen) {

                    return Number(almacen.principal) === 1;

                });

            if (almacenPrincipal) {

                $("#ocAlmacen").val(almacenPrincipal.id);

            } else if ((r.almacenes || []).length === 1) {

                $("#ocAlmacen").val(r.almacenes[0].id);

            }

            $("#ocMoneda").empty().append(
                $("<option>", {
                    value: r.moneda || "MXN",
                    text: r.moneda || "MXN"
                })
            );

            $("#ocVigencia").val(r.fecha_vencimiento || "");
            $("#ocCondicion").val("CONTADO");

            $("#ocDivisa").text(r.moneda || "MXN");

            ocActualizarCondicion();

            const parametros = new URLSearchParams(
                window.location.search
            );

            const id = Number(parametros.get("id"));

            if (Number.isInteger(id) && id > 0) {

                ocCargarEdicion(id);

                return;

            }

            $("#ocEstadoActual").html(
                ocEstado("BORRADOR")
            );

            ocRenderizarPartidas();
            ocLimpiarImportes();
            ocBloquearCaptura(false);

        }
    );

}


// BLOQUEAR O DESBLOQUEAR FORMULARIO

function ocBloquearCaptura(bloqueado) {

    ocCaptura.bloqueado = bloqueado;

    $("#ocCampos").prop("disabled", bloqueado);

    $("#ocCalcular, #ocGuardarPendiente")
        .prop("disabled", bloqueado);

    $("#ocGuardarBorrador").prop(
        "disabled",
        bloqueado || ocCaptura.estado === "PENDIENTE"
    );

}


// CONDICIÓN DE PAGO

function ocActualizarCondicion() {

    const credito = $("#ocCondicion").val() === "CREDITO";

    $("#ocDiasCreditoGrupo")
        .prop("hidden", !credito)
        .toggleClass("d-none", !credito);

    if (!credito) {

        $("#ocDiasCredito").val("0");

    } else if (
        !Number($("#ocDiasCredito").val())
    ) {

        $("#ocDiasCredito").val("30");

    }

}


// CONSULTAR PRODUCTOS DEL CATÁLOGO

function ocBuscarProductos(modo = "BUSCAR") {

    if (ocCaptura.bloqueado || ocCaptura.agregando) return;

    const buscar = String(
        $("#ocBuscarProducto").val() || ""
    ).trim();

    if (!buscar || (modo === "BUSCAR" && buscar.length < 2)) {

        ocLimpiarBusqueda(false);

        $("#ocBusquedaEstado").text(
            "Escribe el nombre o código del producto."
        );

        return;

    }

    if (ocCaptura.peticionBusqueda) {
        ocCaptura.peticionBusqueda.abort();
    }

    ocCaptura.resultados = [];
    ocCaptura.seleccion = -1;

    $("#ocResultadosProducto").empty();

    $("#ocBusquedaEstado").text("Buscando productos...");

    ocCaptura.peticionBusqueda = ocAjax(
        "buscarProductosOrdenCompra",
        {
            buscar: buscar,
            modo: modo
        },
        function(r) {

            ocCaptura.resultados = r.productos || [];

            if (
                modo === "BARCODE" &&
                ocCaptura.resultados.length === 1
            ) {

                ocAgregarProducto(ocCaptura.resultados[0]);

                return;

            }

            ocRenderizarResultados();

        },
        function(mensaje) {

            $("#ocBusquedaEstado").text(mensaje);
            $("#ocResultadosProducto").empty();

        }
    );

    if (ocCaptura.peticionBusqueda) {

        ocCaptura.peticionBusqueda.always(function() {

            ocCaptura.peticionBusqueda = null;

        });

    }

}


// MOSTRAR PRODUCTOS ENCONTRADOS

function ocRenderizarResultados() {

    const productos = ocCaptura.resultados;

    if (!productos.length) {

        $("#ocBusquedaEstado").text(
            "No se encontraron productos."
        );

        $("#ocResultadosProducto").empty();

        return;

    }

    let html = "";

    $.each(productos, function(i, producto) {

        const precio = producto.precio_venta_referencia ??
            producto.public_price;

        html += `
            <button type="button"
                    class="list-group-item list-group-item-action p-3"
                    data-producto="${Number(producto.id)}"
                    data-indice="${i}">

                <div class="d-flex align-items-center gap-3">

                    <div class="rounded-3 bg-body-tertiary text-success
                                d-flex align-items-center justify-content-center"
                         style="width:44px; height:44px; flex-shrink:0">

                        <i class="bi bi-box-seam fs-5"></i>

                    </div>

                    <div class="flex-grow-1">

                        <div class="fw-semibold">
                            ${ocEscapar(producto.name)}
                        </div>

                        <div class="small text-body-secondary">
                            ${ocEscapar(producto.code || "Sin código")}
                            ·
                            ${ocEscapar(producto.unit || "")}
                        </div>

                        ${
                            producto.modo_precio === "ESPECIAL"
                                ? `
                                    <div class="small text-success">
                                        Presentaciones disponibles
                                    </div>
                                `
                                : ""
                        }

                    </div>

                    <div class="text-end">

                        <div class="small text-body-secondary">
                            Precio de referencia
                        </div>

                        <div class="fw-semibold text-nowrap">
                            ${ocMoneda(precio, $("#ocMoneda").val())}
                        </div>

                    </div>

                    <i class="bi bi-plus-circle text-success fs-5"></i>

                </div>

            </button>
        `;

    });

    $("#ocResultadosProducto").html(`
        <div class="list-group shadow-sm">
            ${html}
        </div>
    `);

    $("#ocBusquedaEstado").text(
        productos.length + " productos encontrados"
    );

    ocCaptura.seleccion = -1;

}


// NAVEGAR RESULTADOS CON EL TECLADO

function ocSeleccionarResultado(direccion) {

    const total = ocCaptura.resultados.length;

    if (!total) return;

    ocCaptura.seleccion = Math.max(
        0,
        Math.min(
            total - 1,
            ocCaptura.seleccion + direccion
        )
    );

    $("#ocResultadosProducto [data-indice]")
        .removeClass("active");

    const $seleccionado = $(
        '#ocResultadosProducto [data-indice="' +
        ocCaptura.seleccion + '"]'
    );

    $seleccionado.addClass("active");

    if ($seleccionado.length) {

        $seleccionado[0].scrollIntoView({
            block: "nearest"
        });

    }

}


// LIMPIAR BUSCADOR

function ocLimpiarBusqueda(limpiarTexto = true) {

    clearTimeout(ocCaptura.temporizadorBusqueda);

    if (ocCaptura.peticionBusqueda) {

        ocCaptura.peticionBusqueda.abort();
        ocCaptura.peticionBusqueda = null;

    }

    ocCaptura.resultados = [];
    ocCaptura.seleccion = -1;

    $("#ocResultadosProducto, #ocBusquedaEstado").empty();

    if (limpiarTexto) {
        $("#ocBuscarProducto").val("");
    }

}


// CONSULTAR PRESENTACIONES DE UN PRODUCTO

function ocCargarPresentaciones(productoId, correcto, error) {

    productoId = Number(productoId);

    if (ocCaptura.presentaciones[productoId]) {

        correcto(ocCaptura.presentaciones[productoId]);

        return;

    }

    ocAjax(
        "getPresentacionesCompra",
        {
            product_id: productoId
        },
        function(r) {

            const presentaciones = Array.isArray(r.presentaciones)
                ? r.presentaciones
                : [];

            ocCaptura.presentaciones[productoId] = presentaciones;

            correcto(presentaciones);

        },
        error
    );

}


// AGREGAR PRODUCTO A LA ORDEN

function ocAgregarProducto(producto) {

    if (
        !producto ||
        ocCaptura.agregando ||
        ocCaptura.bloqueado
    ) {
        return;
    }

    if (ocCaptura.items.length >= 100) {

        ocAviso("Se permiten hasta 100 partidas por orden.", "warning");

        return;

    }

    if (producto.tipo_ieps && Number(producto.valor_ieps) > 0) {

        ocAviso(
            "Este producto requiere manejo de IEPS, todavía no disponible.",
            "warning"
        );

        return;

    }

    ocCaptura.agregando = true;

    $("#ocBuscarProducto").prop("disabled", true);

    if (producto.modo_precio === "ESPECIAL") {

        ocCargarPresentaciones(
            producto.id,
            function(presentaciones) {

                ocCrearPartida(producto, presentaciones);

            },
            function(mensaje) {

                ocCaptura.agregando = false;

                $("#ocBuscarProducto").prop("disabled", false);

                ocAviso(mensaje, "danger");

            }
        );

    } else {

        ocCrearPartida(producto, []);

    }

}


// CREAR PARTIDA A PARTIR DEL CATÁLOGO

function ocCrearPartida(producto, presentaciones) {

    const especial = producto.modo_precio === "ESPECIAL";

    const costo = !especial &&
        producto.costo_sugerido !== null &&
        producto.costo_sugerido !== undefined
        ? String(producto.costo_sugerido)
        : "";

    const tipoIva = [
        "TASA",
        "EXENTO",
        "NO_OBJETO"
    ].includes(producto.tipo_iva)
        ? producto.tipo_iva
        : "";

    const item = {
        key: ++ocCaptura.secuencia,
        product_id: Number(producto.id),
        presentacion_id: 0,
        nombre: producto.name || "",
        codigo: producto.code || "",
        unidad: producto.unit || "",
        modo_precio: producto.modo_precio || "NORMAL",
        cantidad: "1",
        costo_unitario: costo,
        precio_referencia: producto.precio_venta_referencia ??
            producto.public_price ??
            null,
        descuento: "0.00",
        concepto_descuento: "",
        descripcion: producto.description || "",
        codigo_proveedor: "",
        tipo_iva: tipoIva,
        porcentaje_iva: tipoIva === "TASA"
            ? String(producto.tasa_iva ?? "")
            : "0",
        es_flete: 0,
        presentaciones: presentaciones || []
    };

    ocCaptura.items.push(item);

    ocCaptura.agregando = false;

    $("#ocBuscarProducto").prop("disabled", false);

    ocLimpiarBusqueda();
    ocRenderizarPartidas();
    ocMarcarCambio();

    if (ocCaptura.barcode && costo !== "") {

        $("#ocBuscarProducto").trigger("focus");

    } else {

        $("#ocCosto" + item.key)
            .trigger("focus")
            .trigger("select");

    }

}


// AGREGAR PARTIDA DE FLETE

function ocAgregarFlete() {

    if (ocCaptura.bloqueado || ocCaptura.agregando) return;

    if (ocCaptura.items.length >= 100) {

        ocAviso("Se permiten hasta 100 partidas por orden.", "warning");

        return;

    }

    const item = {
        key: ++ocCaptura.secuencia,
        product_id: 0,
        presentacion_id: 0,
        nombre: "Flete y entrega",
        codigo: "",
        unidad: "SERV",
        modo_precio: "NORMAL",
        cantidad: "1",
        costo_unitario: "",
        descuento: "0.00",
        concepto_descuento: "",
        descripcion: "",
        codigo_proveedor: "",
        tipo_iva: "",
        porcentaje_iva: "",
        es_flete: 1,
        presentaciones: []
    };

    ocCaptura.items.push(item);

    ocRenderizarPartidas();
    ocMarcarCambio();

    $("#ocCosto" + item.key).trigger("focus");

}


// BUSCAR UNA PARTIDA EN LA CAPTURA

function ocBuscarPartida(key) {

    return ocCaptura.items.find(function(item) {

        return Number(item.key) === Number(key);

    });

}


// OPCIONES DE PRESENTACIÓN

function ocOpcionesPresentacion(item) {

    let html = `
        <option value="0">
            Unidad base (${ocEscapar(item.unidad || "unidad")})
        </option>
    `;

    let existe = !Number(item.presentacion_id);

    $.each(item.presentaciones || [], function(i, presentacion) {

        const id = Number(
            presentacion.id ?? presentacion.presentacion_id
        );

        if (!id) return;

        const seleccionada =
            id === Number(item.presentacion_id);

        if (seleccionada) existe = true;

        html += `
            <option value="${id}"
                    ${seleccionada ? "selected" : ""}>
                ${ocEscapar(
                    presentacion.nombre ||
                    presentacion.codigo ||
                    "Presentación " + id
                )}
            </option>
        `;

    });

    if (!existe) {

        html += `
            <option value="${Number(item.presentacion_id)}"
                    data-no-disponible="1"
                    selected>
                Presentación no disponible
            </option>
        `;

    }

    return html;

}


// MOSTRAR PARTIDAS DE LA ORDEN

function ocRenderizarPartidas() {

    const items = ocCaptura.items;
    const moneda = $("#ocMoneda").val() || "MXN";

    $("#ocNumeroPartidas").text(
        items.length + (items.length === 1 ? " partida" : " partidas")
    );

    $("#ocPartidasVacias")
        .prop("hidden", items.length > 0)
        .toggleClass("d-none", items.length > 0);

    let html = "";

    $.each(items, function(i, item) {

        const key = item.key;

        html += `

            <div class="card oc-partida mb-3"
                 data-key="${key}">

                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-start
                                gap-3 mb-3">

                        <div class="flex-grow-1">

                            ${
                                item.es_flete
                                    ? `
                                        <span class="badge text-bg-secondary mb-2">
                                            Flete
                                        </span>

                                        <input type="text"
                                               class="form-control fw-semibold"
                                               data-campo="nombre"
                                               maxlength="100"
                                               value="${ocEscapar(item.nombre)}">
                                    `
                                    : `
                                        <div class="fw-semibold">
                                            ${ocEscapar(item.nombre)}
                                        </div>

                                        <div class="small text-body-secondary">
                                            ${ocEscapar(item.codigo || "")}
                                            ·
                                            ${ocEscapar(item.unidad || "")}
                                        </div>
                                    `
                            }

                        </div>

                        <button type="button"
                                class="btn btn-sm btn-outline-danger"
                                data-eliminar="${key}"
                                title="Eliminar partida">

                            <i class="bi bi-trash"></i>

                        </button>

                    </div>

                    <div class="row g-3">

                        ${
                            item.modo_precio === "ESPECIAL"
                                ? `
                                    <div class="col-12">

                                        <label class="form-label small">
                                            Presentación
                                        </label>

                                        <select class="form-select"
                                                id="ocPresentacion${key}"
                                                data-campo="presentacion_id">

                                            ${ocOpcionesPresentacion(item)}

                                        </select>

                                    </div>
                                `
                                : ""
                        }

                        <div class="col-6 col-md-4">

                            <label class="form-label small">
                                Cantidad
                            </label>

                            <input type="number"
                                   class="form-control"
                                   step="any"
                                   min="0"
                                   inputmode="decimal"
                                   data-campo="cantidad"
                                   value="${ocEscapar(item.cantidad)}">

                        </div>

                        <div class="col-6 col-md-4">

                            <label class="form-label small">
                                Costo unitario sin IVA
                            </label>

                            <div class="input-group">

                                <span class="input-group-text">$</span>

                                <input type="number"
                                       class="form-control"
                                       id="ocCosto${key}"
                                       step="any"
                                       min="0"
                                       inputmode="decimal"
                                       data-campo="costo_unitario"
                                       placeholder="0.00"
                                       value="${ocEscapar(item.costo_unitario)}">

                            </div>

                            ${
                                item.precio_referencia != null
                                    ? `
                                        <div class="form-text">
                                            Venta de referencia:
                                            ${ocMoneda(item.precio_referencia, moneda)}
                                        </div>
                                    `
                                    : ""
                            }

                        </div>

                        <div class="col-6 col-md-4">

                            <label class="form-label small">
                                Descuento de la partida
                            </label>

                            <div class="input-group">

                                <span class="input-group-text">$</span>

                                <input type="number"
                                       class="form-control"
                                       step="0.01"
                                       min="0"
                                       data-campo="descuento"
                                       value="${ocEscapar(item.descuento)}">

                            </div>

                        </div>

                        <div class="col-6 col-md-4">

                            <label class="form-label small">
                                Tratamiento de IVA
                            </label>

                            <select class="form-select"
                                    data-campo="tipo_iva">

                                <option value="">Seleccionar</option>

                                <option value="TASA"
                                    ${item.tipo_iva === "TASA" ? "selected" : ""}>
                                    Tasa de IVA
                                </option>

                                <option value="EXENTO"
                                    ${item.tipo_iva === "EXENTO" ? "selected" : ""}>
                                    Exento
                                </option>

                                <option value="NO_OBJETO"
                                    ${item.tipo_iva === "NO_OBJETO" ? "selected" : ""}>
                                    No objeto
                                </option>

                            </select>

                        </div>

                        <div class="col-6 col-md-4">

                            <label class="form-label small">
                                Tasa de IVA (%)
                            </label>

                            <input type="number"
                                   class="form-control"
                                   step="0.0001"
                                   min="0"
                                   max="100"
                                   data-campo="porcentaje_iva"
                                   value="${ocEscapar(item.porcentaje_iva)}"
                                   ${item.tipo_iva !== "TASA" ? "disabled" : ""}>

                        </div>

                        <div class="col-12 col-md-4">

                            <label class="form-label small">
                                Código del proveedor
                            </label>

                            <input type="text"
                                   class="form-control"
                                   maxlength="100"
                                   data-campo="codigo_proveedor"
                                   value="${ocEscapar(item.codigo_proveedor)}">

                        </div>

                        <div class="col-12">

                            <details ${Number(item.descuento) > 0 ? "open" : ""}>

                                <summary class="small text-body-secondary">
                                    Descripción y detalles adicionales
                                </summary>

                                <div class="row g-3 mt-1">

                                    <div class="col-md-6">

                                        <label class="form-label small">
                                            Descripción
                                        </label>

                                        <textarea class="form-control"
                                                  rows="2"
                                                  data-campo="descripcion">${ocEscapar(item.descripcion)}</textarea>

                                    </div>

                                    <div class="col-md-6">

                                        <label class="form-label small">
                                            Motivo del descuento
                                        </label>

                                        <input type="text"
                                               class="form-control"
                                               maxlength="255"
                                               data-campo="concepto_descuento"
                                               value="${ocEscapar(item.concepto_descuento)}">

                                    </div>

                                </div>

                            </details>

                        </div>

                    </div>

                    <div class="border-top mt-3 pt-3 d-flex
                                align-items-center justify-content-between">

                        <span class="small text-body-secondary">
                            Importe de la partida
                        </span>

                        <span class="fw-semibold text-success"
                              data-total-partida="${key}">
                            —
                        </span>

                    </div>

                </div>

            </div>

        `;

    });

    $("#ocListaPartidas").html(html);

}


// ACTUALIZAR PARTIDA

function ocActualizarPartida(elemento) {

    if (ocCaptura.bloqueado) return;

    const $elemento = $(elemento);

    const key = Number(
        $elemento.closest("[data-key]").attr("data-key")
    );

    const item = ocBuscarPartida(key);

    if (!item) return;

    const campo = $elemento.attr("data-campo");

    if (![
        "nombre",
        "cantidad",
        "costo_unitario",
        "descuento",
        "tipo_iva",
        "porcentaje_iva",
        "presentacion_id",
        "codigo_proveedor",
        "concepto_descuento",
        "descripcion"
    ].includes(campo)) {
        return;
    }

    item[campo] = String($elemento.val() || "");

    const $partida = $elemento.closest("[data-key]");

    if (campo === "presentacion_id") {

        item.presentacion_id = Number(item.presentacion_id);

        // EL COSTO DEPENDE DE LA PRESENTACIÓN SELECCIONADA

        item.costo_unitario = "";

        $partida.find('[data-campo="costo_unitario"]')
            .val("")
            .trigger("focus");

    }

    if (campo === "tipo_iva") {

        const aplicaIva = item.tipo_iva === "TASA";

        item.porcentaje_iva = aplicaIva ? "" : "0";

        $partida.find('[data-campo="porcentaje_iva"]')
            .val(item.porcentaje_iva)
            .prop("disabled", !aplicaIva);

    }

    ocMarcarCambio();

}


// ELIMINAR PARTIDA

function ocEliminarPartida(key) {

    if (ocCaptura.bloqueado) return;

    ocCaptura.items = ocCaptura.items.filter(function(item) {

        return item.key !== key;

    });

    ocRenderizarPartidas();
    ocMarcarCambio();

}

// DETECTAR CAMBIOS EN LA ORDEN

function ocMarcarCambio() {

    if (ocCaptura.bloqueado) return;

    ocCaptura.sucio = true;
    ocCaptura.revision++;

    clearTimeout(ocCaptura.temporizadorCalculo);

    if (ocCaptura.peticionCalculo) {

        ocCaptura.peticionCalculo.abort();
        ocCaptura.peticionCalculo = null;

    }

    ocLimpiarImportes();

    ocCaptura.temporizadorCalculo = setTimeout(function() {

        ocCalcularOrden(false);

    }, 650);

}


// LIMPIAR IMPORTES DE LA CAPTURA

function ocLimpiarImportes() {

    $("#ocSubtotal, #ocDescuento, #ocIVA, #ocTotal")
        .text("—");

    $("#ocListaPartidas [data-total-partida]").text("—");

    $("#ocCalculoEstado")
        .removeClass("text-success text-danger")
        .addClass("text-body-secondary")
        .text(
            ocCaptura.items.length
                ? "Importes pendientes de calcular"
                : "Agrega productos a la orden"
        );

}


// CONSTRUIR LA INFORMACIÓN DE LA ORDEN

function ocConstruirOrden(estado) {

    const proveedorId = Number($("#ocProveedor").val());
    const almacenId = Number($("#ocAlmacen").val());
    const compradorId = Number($("#ocComprador").val());

    if (!proveedorId) {

        throw new Error("Selecciona un proveedor.");

    }

    if (!almacenId) {

        throw new Error("Selecciona el almacén de destino.");

    }

    if ($(
        "#ocProveedor option:selected, " +
        "#ocAlmacen option:selected, " +
        "#ocComprador option:selected"
    ).filter('[data-no-disponible="1"]').length) {

        throw new Error(
            "Hay registros que ya no están disponibles. Selecciona otros."
        );

    }

    if (!ocCaptura.items.length) {

        throw new Error("Agrega al menos una partida a la orden.");

    }

    if (ocCaptura.agregando) {

        throw new Error(
            "Espera a que termine de agregarse el producto."
        );

    }

    const condicionPago = $("#ocCondicion").val() || "CONTADO";

    const diasCredito = condicionPago === "CREDITO"
        ? Number($("#ocDiasCredito").val())
        : 0;

    if (
        condicionPago === "CREDITO" &&
        (
            !Number.isInteger(diasCredito) ||
            diasCredito <= 0 ||
            diasCredito > 365
        )
    ) {

        throw new Error("Indica un plazo de crédito válido.");

    }

    const items = [];

    $.each(ocCaptura.items, function(i, item) {

        const partida = "Partida " + (i + 1) + ": ";

        if (!String(item.nombre || "").trim()) {

            throw new Error(partida + "indica el nombre.");

        }

        if (
            !ocDecimal(item.cantidad, 8) ||
            Number(item.cantidad) <= 0
        ) {

            throw new Error(partida + "indica una cantidad válida.");

        }

        if (
            !ocDecimal(item.costo_unitario, 8) ||
            Number(item.costo_unitario) < 0
        ) {

            throw new Error(partida + "indica el costo unitario.");

        }

        if (
            !ocDecimal(item.descuento, 2) ||
            Number(item.descuento) < 0
        ) {

            throw new Error(partida + "el descuento no es válido.");

        }

        if (![
            "TASA",
            "EXENTO",
            "NO_OBJETO"
        ].includes(item.tipo_iva)) {

            throw new Error(partida + "selecciona el tratamiento de IVA.");

        }

        if (
            item.tipo_iva === "TASA" &&
            (
                !ocDecimal(item.porcentaje_iva, 4) ||
                Number(item.porcentaje_iva) > 100
            )
        ) {

            throw new Error(partida + "indica una tasa de IVA válida.");

        }

        if (
            Number(item.presentacion_id) > 0 &&
            !(item.presentaciones || []).some(function(p) {

                return Number(p.id ?? p.presentacion_id) ===
                    Number(item.presentacion_id);

            })
        ) {

            throw new Error(
                partida + "selecciona una presentación disponible."
            );

        }

        items.push(
            $.extend({}, item.entradaOriginal || {}, {

                product_id: item.product_id,
                presentacion_id: Number(item.presentacion_id) || 0,
                nombre: item.nombre,
                cantidad: String(item.cantidad),
                costo_unitario: String(item.costo_unitario),
                descuento: String(item.descuento),
                concepto_descuento: item.concepto_descuento || "",
                descripcion: item.descripcion || "",
                codigo_proveedor: item.codigo_proveedor || "",
                tipo_iva: item.tipo_iva,
                porcentaje_iva: item.tipo_iva === "TASA"
                    ? String(item.porcentaje_iva)
                    : "0",
                es_flete: Number(item.es_flete) || 0

            })
        );

    });

    const orden = {
        id: ocCaptura.id,
        version: ocCaptura.version,

        proveedor_id: proveedorId,
        almacen_id: almacenId,
        comprador_id: compradorId || 0,

        titulo: $("#ocTitulo").val() || "",
        referencia: $("#ocReferencia").val() || "",
        referencia_proveedor: $("#ocReferenciaProveedor").val() || "",

        moneda: $("#ocMoneda").val() || "MXN",
        tipo_cambio: String(ocCaptura.contexto.tipo_cambio || "1.000000"),

        condicion_pago: condicionPago,
        forma_pago: $("#ocFormaPago").val() || "",
        dias_credito: diasCredito,

        domicilio_entrega: $("#ocDomicilio").val() || "",
        fecha_entrega_estimada: $("#ocFechaEntrega").val() || "",
        fecha_vencimiento: $("#ocVigencia").val() || "",

        terminos_condiciones: $("#ocTerminos").val() || "",
        observaciones: $("#ocObservaciones").val() || "",
        notas_internas: $("#ocNotasInternas").val() || "",

        estado: estado || ocCaptura.estado,

        items: items
    };

    if (!ocCaptura.id) {

        orden.solicitud_id = ocCaptura.solicitud;

    }

    return orden;

}


// SOLICITAR CÁLCULO AL SERVIDOR

function ocCalcularOrden(manual = false) {

    if (ocCaptura.bloqueado || ocCaptura.guardando) return;

    clearTimeout(ocCaptura.temporizadorCalculo);

    if (ocCaptura.peticionCalculo) {

        ocCaptura.peticionCalculo.abort();
        ocCaptura.peticionCalculo = null;

    }

    let orden;

    try {

        orden = ocConstruirOrden(ocCaptura.estado);

    } catch (e) {

        ocLimpiarImportes();

        $("#ocCalculoEstado").text(e.message);

        if (manual) {

            ocAviso(e.message, "warning");

        }

        return;

    }

    const revision = ocCaptura.revision;

    $("#ocCalcular").prop("disabled", true);

    $("#ocCalculoEstado")
        .removeClass("text-success text-danger")
        .text("Calculando importes...");

    ocCaptura.peticionCalculo = ocAjax(
        "calcularOrdenCompra",
        {
            orden: JSON.stringify(orden)
        },
        function(r) {

            if (revision !== ocCaptura.revision) return;

            ocMostrarImportes(r);

            if (manual) {
                ocLimpiarAviso();
            }

        },
        function(mensaje) {

            if (revision !== ocCaptura.revision) return;

            ocLimpiarImportes();

            $("#ocCalculoEstado")
                .addClass("text-danger")
                .text(mensaje);

            if (manual) {
                ocAviso(mensaje, "danger");
            }

        }
    );

    if (ocCaptura.peticionCalculo) {

        ocCaptura.peticionCalculo.always(function() {

            ocCaptura.peticionCalculo = null;

            $("#ocCalcular").prop(
                "disabled",
                ocCaptura.bloqueado
            );

        });

    }

}


// MOSTRAR IMPORTES CALCULADOS POR PHP

function ocMostrarImportes(r) {

    const moneda = $("#ocMoneda").val() || "MXN";

    $("#ocSubtotal").text(
        ocMoneda(r.subtotal, moneda)
    );

    $("#ocDescuento").text(
        ocMoneda(r.total_descuento || 0, moneda)
    );

    $("#ocIVA").text(
        ocMoneda(r.iva || 0, moneda)
    );

    $("#ocTotal").text(
        ocMoneda(r.total, moneda)
    );

    $("#ocDivisa").text(moneda);

    $.each(r.items || [], function(i, calculado) {

        const item = ocCaptura.items[i];

        if (!item) return;

        const importe = calculado.detalle_comercial?.total_partida ??
    calculado.importe_producto;

        $(
            '[data-total-partida="' + item.key + '"]'
        ).text(
            ocMoneda(importe, moneda)
        );

    });

    $("#ocCalculoEstado")
        .removeClass("text-danger text-body-secondary")
        .addClass("text-success")
        .text("Importes verificados");

}


// PREPARAR GUARDADO DE LA ORDEN

function ocPrepararGuardado(estado) {

    if (
        ocCaptura.bloqueado ||
        ocCaptura.guardando ||
        ocCaptura.guardadoPendiente
    ) {
        return;
    }

    if (!["BORRADOR", "PENDIENTE"].includes(estado)) return;

    if (
        ocCaptura.estado === "PENDIENTE" &&
        estado === "BORRADOR"
    ) {
        return;
    }

    let orden;

    try {

        orden = ocConstruirOrden(estado);

    } catch (e) {

        ocAviso(e.message, "warning");

        return;

    }

    clearTimeout(ocCaptura.temporizadorCalculo);

    if (ocCaptura.peticionCalculo) {

        ocCaptura.peticionCalculo.abort();
        ocCaptura.peticionCalculo = null;

    }

    ocLimpiarBusqueda();
    ocLimpiarAviso();

    ocBloquearCaptura(true);

    $("#ocCalculoEstado").text("Verificando importes...");

    ocAjax(
        "calcularOrdenCompra",
        {
            orden: JSON.stringify(orden)
        },
        function(r) {

            if (
                r.total == null ||
                !/^[a-f0-9]{64}$/i.test(r.huella_calculo || "")
            ) {

                ocBloquearCaptura(false);

                ocAviso(
                    "El servidor no devolvió un cálculo válido.",
                    "danger"
                );

                return;

            }

            ocMostrarImportes(r);

            orden.total_confirmado = String(r.total);
            orden.huella_calculo = r.huella_calculo;

            // CONSERVAR EXACTAMENTE LOS DATOS CONFIRMADOS

            ocCaptura.confirmacion = JSON.stringify(orden);

            $("#ocGuardarModalTitulo").text(
                estado === "BORRADOR"
                    ? "Guardar borrador"
                    : "Confirmar orden de compra"
            );

            $("#ocConfirmacionTexto").text(
                estado === "BORRADOR"
                    ? "La orden se guardará como borrador y podrás continuar editándola."
                    : "La orden quedará pendiente de autorización."
            );

            $("#ocConfirmacionTotal").text(
                ocMoneda(r.total, orden.moneda)
            );

            $("#ocConfirmarGuardado")
                .prop("disabled", false)
                .html(`
                    <i class="bi bi-check-lg me-1"></i>
                    Confirmar y guardar
                `);

            bootstrap.Modal.getOrCreateInstance(
                document.getElementById("ocGuardarModal")
            ).show();

        },
        function(mensaje) {

            ocBloquearCaptura(false);

            ocAviso(mensaje, "danger");

            $("#ocCalculoEstado")
                .addClass("text-danger")
                .text("No fue posible verificar los importes.");

        }
    );

}


// CONFIRMAR EL GUARDADO

function ocConfirmarGuardado() {

    if (!ocCaptura.confirmacion || ocCaptura.guardando) return;

    ocCaptura.guardadoPendiente = ocCaptura.confirmacion;
    ocCaptura.guardadoIncierto = false;

    ocEnviarOrden();

}


// ENVIAR LA ORDEN AL SERVIDOR

function ocEnviarOrden() {

    if (
        ocCaptura.guardando ||
        !ocCaptura.guardadoPendiente
    ) {
        return;
    }

    ocCaptura.guardando = true;

    ocBloquearCaptura(true);

    $("#ocReintentar")
        .prop("hidden", true)
        .addClass("d-none");

    $("#ocConfirmarGuardado")
        .prop("disabled", true)
        .html(`
            <span class="spinner-border spinner-border-sm me-1"></span>
            Guardando...
        `);

    ocLimpiarAviso();

    ocAjax(
        "guardarOrdenCompra",
        {
            orden: ocCaptura.guardadoPendiente
        },
        function(r, respuesta) {

            const id = Number(
                r.id || (r.orden && r.orden.id)
            );

            if (!id) {

                ocErrorGuardado(
                    "No fue posible verificar el identificador de la orden.",
                    0
                );

                return;

            }

            ocCaptura.guardando = false;
            ocCaptura.guardadoIncierto = false;
            ocCaptura.sucio = false;
            ocCaptura.guardadoPendiente = null;
            ocCaptura.confirmacion = null;

            bootstrap.Modal.getOrCreateInstance(
                document.getElementById("ocGuardarModal")
            ).hide();

            ocAviso(
                respuesta.answer || "Orden guardada correctamente.",
                "success"
            );

            window.location.replace(
                "get.html?id=" + id
            );

        },
        ocErrorGuardado,
        60000
    );

}


// CONTROLAR ERRORES DE GUARDADO

function ocErrorGuardado(mensaje, codigo) {

    ocCaptura.guardando = false;

    const errorConfirmado = [
        400,
        403,
        404,
        409,
        422
    ].includes(Number(codigo));

    $("#ocConfirmarGuardado")
        .prop("disabled", false)
        .html(`
            <i class="bi bi-check-lg me-1"></i>
            Confirmar y guardar
        `);

    // SI EL SERVIDOR RECHAZÓ CLARAMENTE LA OPERACIÓN,
    // PERMITIR CORREGIR LOS DATOS

    if (errorConfirmado && !ocCaptura.guardadoIncierto) {

        ocCaptura.guardadoPendiente = null;
        ocCaptura.confirmacion = null;

        bootstrap.Modal.getOrCreateInstance(
            document.getElementById("ocGuardarModal")
        ).hide();

        ocBloquearCaptura(false);

        ocAviso(mensaje, "danger");

        return;

    }

    // SI NO SABEMOS SI MYSQL GUARDÓ LA ORDEN,
    // CONSERVAR EXACTAMENTE LA MISMA SOLICITUD

    ocCaptura.guardadoIncierto = true;

    bootstrap.Modal.getOrCreateInstance(
        document.getElementById("ocGuardarModal")
    ).hide();

    if (errorConfirmado) {

        $("#ocReintentar")
            .prop("hidden", true)
            .addClass("d-none");

        ocAviso(
            mensaje +
            " Verifica primero el listado de órdenes antes de volver a registrar la operación.",
            "warning"
        );

        return;

    }

    $("#ocReintentar")
        .prop("hidden", false)
        .removeClass("d-none");

    ocAviso(
        mensaje +
        " No se pudo confirmar si la orden se guardó. " +
        "Reintenta la misma solicitud o verifica el listado antes de crear otra.",
        "warning"
    );

}


// CARGAR ORDEN PARA EDICIÓN

function ocCargarEdicion(id) {

    ocBloquearCaptura(true);

    $("#ocTituloPagina").text("Cargando orden de compra...");

    ocAjax(
        "getOrdenCompra",
        {
            id: id
        },
        function(r) {

            const orden = r.orden || r;

            if (
                !orden.puede_editar ||
                !["BORRADOR", "PENDIENTE"].includes(orden.estado)
            ) {

                ocAviso(
                    "Esta orden ya no está disponible para edición.",
                    "warning"
                );

                $("#ocTituloPagina").text("Orden no editable");

                return;

            }

            ocCaptura.id = Number(orden.id);
            ocCaptura.version = Number(orden.version);
            ocCaptura.estado = orden.estado;

            $("#ocTituloPagina").text(
                "Editar orden " + (orden.folio || orden.id)
            );

            $("#ocEstadoActual").html(
                ocEstado(orden.estado)
            );

            ocSeleccionar(
                "#ocProveedor",
                orden.proveedor_id,
                "Proveedor no disponible"
            );

            ocSeleccionar(
                "#ocAlmacen",
                orden.almacen_id,
                "Almacén no disponible"
            );

            ocSeleccionar(
                "#ocComprador",
                orden.comprador_id || "",
                "Comprador no disponible"
            );

            const campos = {

                ocTitulo: orden.titulo,
                ocReferencia: orden.referencia,
                ocReferenciaProveedor: orden.referencia_proveedor,
                ocMoneda: orden.moneda,
                ocCondicion: orden.condicion_pago,
                ocFormaPago: orden.forma_pago,
                ocDiasCredito: orden.dias_credito,
                ocDomicilio: orden.domicilio_entrega,
                ocFechaEntrega: orden.fecha_entrega_estimada,
                ocVigencia: orden.fecha_vencimiento,
                ocTerminos: orden.terminos_condiciones,
                ocObservaciones: orden.observaciones,
                ocNotasInternas: orden.notas_internas

            };

            $.each(campos, function(campo, valor) {

                $("#" + campo).val(valor ?? "");

            });

            ocActualizarCondicion();

            ocRestaurarPartidas(orden);

        }
    );

}


// RESTAURAR PARTIDAS DE UNA ORDEN GUARDADA

function ocRestaurarPartidas(orden) {

    ocCaptura.items = [];

    const entradas = orden.items_edicion || [];
    const partidas = orden.items || [];

    const registros = entradas.length
        ? entradas
        : partidas;

    $.each(registros, function(i, registro) {

        const partida = partidas[i] || registro;

        let detalle = partida.detalle_comercial || {};

        if (typeof detalle === "string") {

            try {

                detalle = JSON.parse(detalle);

            } catch (e) {

                detalle = {};

            }

        }

        const entrada = registro.entrada ||
            detalle.entrada ||
            registro;

        const productId = Number(
            entrada.product_id ||
            partida.id_producto ||
            0
        );

        const presentacionId = Number(
            entrada.presentacion_id ||
            partida.id_presentacion ||
            0
        );

        ocCaptura.items.push({

            key: ++ocCaptura.secuencia,

            product_id: productId,
            presentacion_id: presentacionId,

            nombre: entrada.nombre ||
                partida.producto ||
                "",

            codigo: partida.codigo_producto || "",

            unidad: partida.unidad_base ||
                partida.unidad ||
                "",

            modo_precio: partida.modo_precio === "ESPECIAL" ||
                presentacionId > 0
                ? "ESPECIAL"
                : "NORMAL",

            cantidad: String(
                entrada.cantidad ?? partida.cantidad ?? "1"
            ),

            costo_unitario: String(
                entrada.costo_unitario ??
                partida.costo_unitario ??
                ""
            ),

            descuento: String(
                entrada.descuento ??
                partida.monto_descuento_producto ??
                "0.00"
            ),

            concepto_descuento: entrada.concepto_descuento ||
                partida.concepto_descuento ||
                "",

            descripcion: entrada.descripcion ||
                partida.descripcion_producto ||
                "",

            codigo_proveedor: entrada.codigo_proveedor ||
                partida.codigo_proveedor ||
                "",

            tipo_iva: entrada.tipo_iva ||
                partida.tipo_iva ||
                "",

            porcentaje_iva: String(
                entrada.porcentaje_iva ??
                partida.porcentaje_iva ??
                ""
            ),

            es_flete: Number(
                entrada.es_flete ??
                partida.es_flete ??
                0
            ),

            entradaOriginal: $.extend({}, entrada),

            presentaciones: []

        });

    });

    // CONSULTAR ÚNICAMENTE PRESENTACIONES QUE SE NECESITAN

    const ids = [];

    $.each(ocCaptura.items, function(i, item) {

        if (
            item.modo_precio === "ESPECIAL" &&
            item.product_id &&
            !ids.includes(item.product_id)
        ) {

            ids.push(item.product_id);

        }

    });

    ocRestaurarPresentaciones(
        ids,
        0,
        function() {

            ocRenderizarPartidas();

            ocMostrarImportes(orden);

            $("#ocCalculoEstado").text(
                "Importes registrados en la orden"
            );

            ocCaptura.sucio = false;

            ocBloquearCaptura(false);

        }
    );

}


// CARGAR PRESENTACIONES DE LA ORDEN EXISTENTE

function ocRestaurarPresentaciones(ids, indice, callback) {

    if (indice >= ids.length) {

        callback();

        return;

    }

    const productoId = ids[indice];

    ocCargarPresentaciones(
        productoId,
        function(presentaciones) {

            $.each(ocCaptura.items, function(i, item) {

                if (item.product_id === productoId) {

                    item.presentaciones = presentaciones;

                }

            });

            ocRestaurarPresentaciones(
                ids,
                indice + 1,
                callback
            );

        },
        function(mensaje) {

            ocAviso(mensaje, "warning");

            ocRestaurarPresentaciones(
                ids,
                indice + 1,
                callback
            );

        }
    );

}

// CONSULTAR ESTADO ANTES DE SALIR DEL MÓDULO

function ocEstadoSalida() {

    if (ocCaptura.guardando || ocCaptura.agregando) {

        return "OPERANDO";

    }

    if (ocCaptura.guardadoIncierto) {

        return "INCIERTO";

    }

    return ocCaptura.sucio
        ? "CAMBIOS"
        : "LIBRE";

}

function ocConfirmarSalida() {

    ocCaptura.sucio = false;
    ocCaptura.guardadoIncierto = false;

}