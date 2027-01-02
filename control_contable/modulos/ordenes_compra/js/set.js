// ESTADO DE LA CAPTURA DE ÓRDENES DE COMPRA

const ocCaptura = {
    id: 0,
    version: 0,
    estado: "REGISTRADA",
calculo: null,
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
    guardadoPendiente: null,
    guardando: false,
    guardadoIncierto: false,
    paso: 1,
paginaCatalogo: 1,
paginasCatalogo: 1,
totalCatalogo: 0,
};


// INICIALIZACIÓN

$(document).ready(function() {
    if (OC_ES_INVENTARIO) {

        document.title =
            "Nueva compra de inventario | SM Corp";

        $("#ocTituloPagina")
            .text("Nueva compra de inventario");

        $("#ocGuardarOrden").html(

        '<i class="bi bi-check-circle me-1"></i> ' +

        (
            ocCaptura.id
                ? "Guardar cambios"
                : OC_ES_INVENTARIO
                    ? "Registrar compra"
                    : "Crear orden de compra"
        )

    );

        $("#ocDestinoGrupo")
            .prop("hidden", false)
            .removeClass("d-none");

        $("#ocDestino").val("TRANSITO");

    }
    ocEventosCaptura();

    ocCaptura.solicitud = ocSolicitudId();

    ocBloquearCaptura(true);

    ocValidarSesion(function() {

        ocCargarContextoCaptura();

    });

    $("#ocVolver").attr("href", ocRuta("get.html"));
});


// EVENTOS DE CAPTURA

function ocEventosCaptura() {

    $("#ocFormulario").on("submit", function(e) {

        e.preventDefault();

    });

    $("#ocResultadosProducto").on(
    "focusin",
    "[data-cantidad-catalogo]",
    function() {

        this.select();

    }
);

    $("#ocCondicionContado, #ocCondicionCredito")
    .on("change", function() {

        $("#ocCondicion").val(this.value);

        ocActualizarCondicion();

    });

    $("#ocFormulario").on(
        "input change",
        "input, select, textarea",
        function() {

            if (
                $(this).closest(
    "#ocListaPartidas, #ocResultadosProducto"
).length ||
                $(this).is(
    "#ocBuscarProducto, #ocModoBarcode, " +
    "#ocCategoria, #ocFiltroVendidos, #ocFiltroStockBajo"
)
            ) {
                return;
            }

            ocMarcarCambio();

        }
    );

    $("#ocVolver").on("click", function(e) {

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

    window.location.href = ocRuta("get.html");

});

// FILTROS DEL CATÁLOGO

$("#ocCategoria, #ocFiltroVendidos, #ocFiltroStockBajo, #ocAlmacen")
    .on("change", function() {

        if (ocCaptura.paso !== 1) return;

        ocLimpiarBusqueda(false);

        ocCaptura.paginaCatalogo = 1;

        if (!ocCaptura.barcode) {

            ocBuscarProductos();

        }

    });

// PAGINACIÓN DEL CATÁLOGO

$("#ocCatalogoAnterior").on("click", function() {

    ocBuscarProductos(
        "BUSCAR",
        ocCaptura.paginaCatalogo - 1
    );

});

$("#ocCatalogoSiguiente").on("click", function() {

    ocBuscarProductos(
        "BUSCAR",
        ocCaptura.paginaCatalogo + 1
    );

});

// NAVEGACIÓN ENTRE PASOS

$("#ocSiguiente").on("click", function() {

    ocCambiarPaso(2);

});

$("#ocAnterior").on("click", function() {

    ocCambiarPaso(1);

});

    $("#ocBuscarProducto").on("input", function() {

    if (ocCaptura.bloqueado) return;

    ocLimpiarBusqueda(false);

    ocCaptura.paginaCatalogo = 1;

    if (ocCaptura.barcode) return;

    ocCaptura.temporizadorBusqueda = setTimeout(function() {

        ocBuscarProductos();

    }, 300);

});

    $("#ocBuscarProducto").on("keydown", function(e) {
if (e.key === "Escape") {

    e.preventDefault();

    ocLimpiarBusqueda(true);

    if (!ocCaptura.barcode) {

        ocBuscarProductos();

    }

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

                ocCambiarCantidadCatalogo(
    ocCaptura.resultados[ocCaptura.seleccion],
    "sumar"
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

            if (!ocCaptura.barcode) {

    ocBuscarProductos();

} else {

    $("#ocBusquedaEstado").text(
        "Escanea el código de barras del producto."
    );

}

    });

        $("#ocResultadosProducto").on(
        "click",
        "[data-accion-catalogo]",
        function() {

            const producto = ocProductoDesdeCatalogo(this);

            if (!producto) return;

            const accion = $(this).attr(
                "data-accion-catalogo"
            );

            ocCambiarCantidadCatalogo(
                producto,
                accion
            );

        }
    );

    $("#ocResultadosProducto").on(
        "change",
        "[data-cantidad-catalogo]",
        function() {

            const producto = ocProductoDesdeCatalogo(this);

            if (!producto) return;

            ocCambiarCantidadCatalogo(
                producto,
                "cantidad",
                this.value
            );

        }
    );

    $("#ocResultadosProducto").on(
        "keydown",
        "[data-cantidad-catalogo]",
        function(e) {

            if (e.key !== "Enter") return;

            e.preventDefault();

            this.blur();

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

    // REGISTRAR ORDEN DE COMPRA

$("#ocGuardarOrden").on(
    "click",
    ocPrepararGuardado
);

// REINTENTAR UNA SOLICITUD NO CONFIRMADA

$("#ocReintentar").on(
    "click",
    ocEnviarOrden
);

    $(window).on("beforeunload", function(e) {

        if (!ocCaptura.sucio && !ocCaptura.guardando &&
            !ocCaptura.guardadoIncierto) return;

        e.preventDefault();

        e.originalEvent.returnValue = "";

        return "";

    });

}

// OBTENER PRODUCTO DEL CATÁLOGO

function ocProductoDesdeCatalogo(elemento) {

    const id = Number(
        $(elemento)
            .closest("[data-producto]")
            .attr("data-producto")
    );

    return ocCaptura.resultados.find(function(producto) {

        return Number(producto.id) === id;

    }) || null;

}


// OBTENER PARTIDAS DE UN PRODUCTO

function ocPartidasProductoCatalogo(id) {

    return ocCaptura.items.filter(function(item) {

        return !Number(item.es_flete) &&
            Number(item.product_id) === Number(id);

    });

}


// VALIDAR CANTIDAD DEL CONTADOR

function ocCantidadCatalogoValida(valor) {

    return /^\d{1,12}(?:\.\d{1,8})?$/.test(
        String(valor).trim()
    );

}


// INCREMENTAR O DISMINUIR SIN PERDER DECIMALES

function ocAjustarCantidadCatalogo(valor, paso) {

    const [entero, fraccion = ""] =
        String(valor).split(".");

    const escala = 100000000n;

    const actual =
        BigInt(entero) * escala +
        BigInt(fraccion.padEnd(8, "0"));

    const siguiente =
        actual + BigInt(paso) * escala;

    if (siguiente <= 0n) return "0";

    if (siguiente >= 1000000000000n * escala) {

        return null;

    }

    const resto = String(siguiente % escala)
        .padStart(8, "0")
        .replace(/0+$/, "");

    return String(siguiente / escala) +
        (resto ? "." + resto : "");

}


// MOSTRAR UNA PARTIDA SELECCIONADA

function ocVerPartidasCatalogo(productoId) {

    const partidas = ocPartidasProductoCatalogo(
        productoId
    );

    if (!partidas.length) return;

    const $partida = $(
        '#ocListaPartidas [data-key="' +
        partidas[0].key + '"]'
    );

    if (!$partida.length) return;

    $partida[0].scrollIntoView({
        behavior: "smooth",
        block: "center"
    });

}


// MODIFICAR CANTIDAD DIRECTAMENTE DESDE EL CATÁLOGO

function ocCambiarCantidadCatalogo(
    producto,
    accion,
    valor = ""
) {

    if (
        !producto ||
        ocCaptura.bloqueado ||
        ocCaptura.agregando ||
        ocCaptura.guardando ||
        ocCaptura.guardadoPendiente ||
        ocCaptura.paso !== 1
    ) {
        return;
    }

    if (accion === "ver") {

        ocVerPartidasCatalogo(producto.id);

        return;

    }

    if (accion === "otra") {

    ocAgregarProducto(producto, "1", true);

    return;

}

    const partidas = ocPartidasProductoCatalogo(
        producto.id
    );

    const partida = partidas[0] || null;

    // EVITAR MEZCLAR DISTINTAS PRESENTACIONES

    if (
        partidas.length > 1 ||
        (partida && Number(partida.presentacion_id) > 0)
    ) {

        ocVerPartidasCatalogo(producto.id);

        return;

    }

    let cantidad = String(valor).trim();

    if (accion === "sumar" || accion === "restar") {

        const actual = partida
            ? String(partida.cantidad)
            : "0";

        if (!ocCantidadCatalogoValida(actual)) {

            ocAviso(
                "Revisa la cantidad actual del producto.",
                "warning"
            );

            return;

        }

        cantidad = ocAjustarCantidadCatalogo(
            actual,
            accion === "sumar" ? 1 : -1
        );

    }

    if (
        cantidad === null ||
        !ocCantidadCatalogoValida(cantidad)
    ) {

        ocAviso(
            "Indica una cantidad válida.",
            "warning"
        );

        ocActualizarSeleccionCatalogo();

        return;

    }

    // ELIMINAR SI LA CANTIDAD ES CERO

    if (Number(cantidad) === 0) {

        if (partida) {

            ocEliminarPartida(partida.key);

        } else {

            ocActualizarSeleccionCatalogo();

        }

        return;

    }

    // AGREGAR PRODUCTO POR PRIMERA VEZ

    if (!partida) {

        ocAgregarProducto(producto, cantidad);

        if (!ocCaptura.agregando) {

            ocActualizarSeleccionCatalogo();

        }

        return;

    }

    // ACTUALIZAR PARTIDA EXISTENTE

    partida.cantidad = cantidad;

    $(
        '#ocListaPartidas [data-key="' +
        partida.key +
        '"] [data-campo="cantidad"]'
    ).val(cantidad);

    ocActualizarSeleccionCatalogo();

    ocMarcarCambio();

    if (ocCaptura.barcode) {

        ocLimpiarBusqueda();

        $("#ocBusquedaEstado").text(
            "Escanea el siguiente producto."
        );

        $("#ocBuscarProducto").trigger("focus");

    }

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
    "#ocCategoria",
    r.categorias,
    "Todas las categorías",
    function(categoria) {

        return categoria.nombre;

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

            $("#ocMoneda").val(r.moneda || "MXN");

            $("#ocVigencia").val(r.fecha_vencimiento || "");
            $("#ocCondicion").val("CONTADO");

            // CARGAR FORMAS DE PAGO

$("#ocFormaPago").empty();

$.each(r.formas_pago || [], function(i, forma) {

    $("#ocFormaPago").append(
        $("<option>", {
            value: forma.id,
            text: forma.nombre
        })
    );

});

$("#ocFormaPago").val("99");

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

            $("#ocEstadoActual")
    .empty()
    .prop("hidden", true);

            ocRenderizarPartidas();
            ocLimpiarImportes();
            ocBloquearCaptura(false);
            ocBuscarProductos();

        }
    );

}


// BLOQUEAR O DESBLOQUEAR FORMULARIO

// BLOQUEAR O DESBLOQUEAR FORMULARIO

function ocBloquearCaptura(bloqueado) {

    ocCaptura.bloqueado = bloqueado;

    $("#ocCampos").prop("disabled", bloqueado);

    ocActualizarBotonGuardar();

}


// ACTUALIZAR DISPONIBILIDAD DEL REGISTRO

function ocActualizarBotonGuardar() {

    const calculoValido =
        ocCaptura.calculo &&
        ocCaptura.calculo.revision === ocCaptura.revision;

    const ocupado =
        ocCaptura.bloqueado ||
        ocCaptura.guardando ||
        ocCaptura.agregando ||
        !!ocCaptura.guardadoPendiente;

    $("#ocGuardarOrden").prop(
        "disabled",
        ocupado ||
        ocCaptura.paso !== 2 ||
        !calculoValido ||
        !!ocCaptura.calculo?.previa
    );

    $("#ocSiguiente").prop(
        "disabled",
        ocupado ||
        ocCaptura.paso !== 1 ||
        !calculoValido
    );

    $("#ocAnterior").prop("disabled", ocupado);

    $("#ocCategoria, #ocFiltroVendidos, #ocFiltroStockBajo, #ocAlmacen, #ocModoBarcode")
        .prop("disabled", ocupado);

    $("#ocCatalogoAnterior").prop(
        "disabled",
        ocupado ||
        !!ocCaptura.peticionBusqueda ||
        ocCaptura.paginaCatalogo <= 1
    );

    $("#ocCatalogoSiguiente").prop(
        "disabled",
        ocupado ||
        !!ocCaptura.peticionBusqueda ||
        ocCaptura.paginaCatalogo >= ocCaptura.paginasCatalogo
    );

    ocActualizarControlesCatalogo();
}


// CONDICIÓN DE PAGO

// ACTUALIZAR CONDICIONES DE PAGO

function ocActualizarCondicion() {

    const credito =
        $("#ocCondicion").val() === "CREDITO";

    $("#ocCondicionContado").prop(
        "checked",
        !credito
    );

    $("#ocCondicionCredito").prop(
        "checked",
        credito
    );

    // MÉTODO DE PAGO

    $("#ocTipoPago").val(
        credito ? "PPD" : "PUE"
    );

    $("#ocTipoPagoTexto").text(
        credito
            ? "Pago en parcialidades o diferido"
            : "Pago en una sola exhibición"
    );

    // PLAZO DE CRÉDITO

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

function ocBuscarProductos(modo = "BUSCAR", pagina = 1) {

    if (
        ocCaptura.bloqueado ||
        ocCaptura.agregando ||
        ocCaptura.paso !== 1
    ) {
        return;
    }

    const almacenId = Number($("#ocAlmacen").val());

    const buscar = String(
        $("#ocBuscarProducto").val() || ""
    ).trim();

    if (!almacenId) {

        ocLimpiarBusqueda(false);

        $("#ocBusquedaEstado").text(
            "Selecciona el almacén de recepción."
        );

        return;

    }

    if (modo === "BARCODE" && !buscar) return;

    if (ocCaptura.barcode && modo !== "BARCODE") return;

    clearTimeout(ocCaptura.temporizadorBusqueda);

    if (ocCaptura.peticionBusqueda) {

        ocCaptura.peticionBusqueda.abort();

    }

    ocCaptura.resultados = [];
    ocCaptura.seleccion = -1;

    $("#ocResultadosProducto")
        .empty()
        .prop("hidden", true);

    $("#ocCatalogoPaginas").prop("hidden", true);

    $("#ocBusquedaEstado").text("Consultando productos...");

    const peticion = ocAjax(
        "buscarProductosOrdenCompra",
        {
            buscar: buscar,
            modo: modo,

            almacen_id: almacenId,

            categoria_id:
                Number($("#ocCategoria").val()) || 0,

            mas_vendidos:
                $("#ocFiltroVendidos").is(":checked") ? 1 : 0,

            stock_bajo:
                $("#ocFiltroStockBajo").is(":checked") ? 1 : 0,

            pagina: Math.max(1, pagina)
        },
        function(r) {

            ocCaptura.resultados = r.productos || [];

            ocCaptura.paginaCatalogo = Number(r.pagina) || 1;
            ocCaptura.paginasCatalogo = Number(r.paginas) || 1;
            ocCaptura.totalCatalogo = Number(r.total) || 0;

            if (
                modo === "BARCODE" &&
                ocCaptura.resultados.length === 1 &&
                ocCaptura.totalCatalogo === 1
            ) {

                ocCambiarCantidadCatalogo(
    ocCaptura.resultados[0],
    "sumar"
);

                return;

            }

            ocRenderizarResultados();

            $("#ocCatalogoPagina").text(
                ocCaptura.paginaCatalogo + " / " +
                ocCaptura.paginasCatalogo
            );

            $("#ocCatalogoPaginas").prop(
                "hidden",
                modo === "BARCODE" ||
                ocCaptura.paginasCatalogo <= 1
            );

        },
        function(mensaje) {

            $("#ocBusquedaEstado").text(mensaje);

            $("#ocResultadosProducto")
                .empty()
                .prop("hidden", true);

        }
    );

    ocCaptura.peticionBusqueda = peticion;

    ocActualizarBotonGuardar();

    if (peticion) {

        peticion.always(function() {

            if (ocCaptura.peticionBusqueda === peticion) {

                ocCaptura.peticionBusqueda = null;

                ocActualizarBotonGuardar();

            }

        });

    }

}

// OBTENER RUTA DE LA IMAGEN DEL PRODUCTO

function ocImagenCatalogo(valor) {

    const ruta = String(valor || "").trim();

    if (
        !/^uploads\/(?:products|productos)\/[a-z0-9_.-]+\.(?:jpg|jpeg|png|webp|gif)$/i
            .test(ruta)
    ) {
        return "";
    }

    return new URL(
        "../../../backend/" + ruta,
        window.location.href
    ).href;

}

// MOSTRAR PRODUCTOS ENCONTRADOS

function ocRenderizarResultados() {

    const productos = ocCaptura.resultados;

    if (!productos.length) {

        $("#ocBusquedaEstado").text(
            "No se encontraron productos con estos filtros."
        );

        $("#ocResultadosProducto")
            .empty()
            .prop("hidden", true);

        return;

    }

    let html = "";

    $.each(productos, function(i, producto) {

        const id = Number(producto.id);

        const imagen = ocImagenCatalogo(
            producto.image_path
        );

        const precio = producto.precio_venta_referencia ??
            producto.public_price;

        const stockBajo = [
            "BAJO",
            "AGOTADO"
        ].includes(producto.estado_stock);

        html += `

            <article class="oc-catalogo-card"
         data-producto="${id}"
         data-indice="${i}"
         aria-label="${ocEscapar(producto.name)}">

                <div class="oc-catalogo-card-superior">

                    <span class="oc-catalogo-foto">

                        <i class="bi bi-box-seam"></i>

                        ${
                            imagen
                                ? `
                                    <img data-imagen="${ocEscapar(imagen)}"
     alt=""
     loading="eager"
     decoding="async"
     hidden>
                                `
                                : ""
                        }

                    </span>

                    <div class="oc-catalogo-identidad">

                        <strong class="oc-catalogo-nombre">
                            ${ocEscapar(producto.name)}
                        </strong>

                        <span class="oc-catalogo-codigo">

                            ${ocEscapar(producto.code || "Sin código")}

                            · ${ocEscapar(producto.unit || "")}

                        </span>

                    </div>

                </div>

                <div class="oc-catalogo-datos">

                    <span class="${stockBajo
                        ? "oc-stock-alerta"
                        : "oc-stock-disponible"}">

                        <i class="bi bi-box-seam"></i>

                        ${ocCantidad(producto.stock)} disponibles

                    </span>

                    <span class="oc-catalogo-minimo">

                        Mín. ${ocCantidad(producto.stock_minimo)}

                    </span>

                </div>

                <div class="oc-catalogo-ventas">

                    <i class="bi bi-graph-up-arrow"></i>

                    ${ocCantidad(producto.vendidos)}
                    vendidos en 30 días

                </div>

                <div class="oc-catalogo-card-inferior">

    <div class="oc-catalogo-valor">

        <span class="oc-catalogo-codigo">
            Venta ref.
        </span>

        <strong class="oc-catalogo-precio">
            ${ocMoneda(precio, $("#ocMoneda").val())}
        </strong>

    </div>

    <div class="oc-cantidad-catalogo">

        <button type="button"
                class="oc-cantidad-btn"
                data-accion-catalogo="restar"
                aria-label="Disminuir cantidad"
                disabled>

            <i class="bi bi-dash-lg"></i>

        </button>

        <input type="text"
               class="oc-cantidad-input"
               data-cantidad-catalogo
               inputmode="decimal"
               maxlength="21"
               autocomplete="off"
               aria-label="Cantidad de ${ocEscapar(producto.name)}"
               value="0">

        <button type="button"
                class="oc-cantidad-btn oc-cantidad-mas"
                data-accion-catalogo="sumar"
                aria-label="Aumentar cantidad">

            <i class="bi bi-plus-lg"></i>

        </button>

    </div>

    <button type="button"
            class="oc-catalogo-ver"
            data-accion-catalogo="ver"
            hidden>

        Ver detalle

    </button>

</div>

<div class="oc-catalogo-extra" hidden>

    <span class="oc-catalogo-seleccionado"
          data-en-orden="${id}"
          hidden>
    </span>

    <button type="button"
            class="oc-otra-partida"
            data-accion-catalogo="otra"
            title="Agregar el producto con otro costo o presentación"
            hidden>

        <i class="bi bi-plus-circle"></i>

        ${
            producto.modo_precio === "ESPECIAL"
                ? "Otra presentación"
                : "Otro costo"
        }

    </button>

</div>

            </article>

        `;

    });

    const $catalogo = $("#ocResultadosProducto");

    $catalogo
        .html(html)
        .prop("hidden", false);

    $catalogo.find("img[data-imagen]").each(function() {

        const $imagen = $(this);

        $imagen.on("load", function() {

            $imagen.prop("hidden", false);

            $imagen.siblings("i").addClass("d-none");

        }).on("error", function() {

            $imagen.prop("hidden", true);

            $imagen.siblings("i").removeClass("d-none");

        });

        $imagen.attr(
            "src",
            $imagen.attr("data-imagen")
        );

    });

    $("#ocBusquedaEstado").text(
        ocCaptura.totalCatalogo + " productos encontrados"
    );

    ocCaptura.seleccion = -1;

    ocActualizarSeleccionCatalogo();

}

function ocActualizarSeleccionCatalogo() {

    $("#ocResultadosProducto [data-producto]").each(function() {

        const $tarjeta = $(this);

        const id = Number(
            $tarjeta.attr("data-producto")
        );

        const partidas = ocPartidasProductoCatalogo(id);

        const partida = partidas[0] || null;

        const cantidadEditable =
            partidas.length <= 1 &&
            (
                !partida ||
                !Number(partida.presentacion_id)
            );

        $tarjeta.toggleClass(
            "seleccionado",
            partidas.length > 0
        );

        $tarjeta.find(".oc-cantidad-catalogo")
            .prop("hidden", !cantidadEditable);

        $tarjeta.find('[data-accion-catalogo="ver"]')
            .prop("hidden", cantidadEditable);

        $tarjeta.find('[data-accion-catalogo="otra"]')
            .prop("hidden", partidas.length === 0);

        $tarjeta.find("[data-cantidad-catalogo]")
            .val(
                partida
                    ? String(partida.cantidad)
                    : "0"
            );

        $tarjeta.find(".oc-catalogo-extra")
    .prop("hidden", partidas.length === 0);

$tarjeta.find("[data-en-orden]")
    .prop("hidden", cantidadEditable)
    .text(
        partidas.length === 1
            ? "1 línea"
            : partidas.length + " líneas"
    );

    });

    ocActualizarControlesCatalogo();

}

function ocActualizarControlesCatalogo() {

    const ocupado =
        ocCaptura.bloqueado ||
        ocCaptura.agregando ||
        ocCaptura.guardando ||
        !!ocCaptura.guardadoPendiente;

    $("#ocResultadosProducto [data-producto]").each(function() {

        const $tarjeta = $(this);

        const partidas = ocPartidasProductoCatalogo(
            Number($tarjeta.attr("data-producto"))
        );

        $tarjeta.find("button, input")
            .prop("disabled", ocupado);

        $tarjeta.find('[data-accion-catalogo="restar"]')
            .prop(
                "disabled",
                ocupado || partidas.length === 0
            );

    });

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

    $("#ocResultadosProducto")
    .empty()
    .prop("hidden", true);

$("#ocCatalogoPaginas").prop("hidden", true);

$("#ocBusquedaEstado").empty();

    if (limpiarTexto) {
        $("#ocBuscarProducto").val("");
    }

}

function ocCambiarPaso(paso) {

    if (
        ![1, 2].includes(paso) ||
        paso === ocCaptura.paso ||
        ocCaptura.bloqueado ||
        ocCaptura.agregando ||
        ocCaptura.guardando ||
        ocCaptura.guardadoPendiente
    ) {
        return;
    }

    if (
        paso === 2 &&
        (
            !ocCaptura.calculo ||
            ocCaptura.calculo.revision !== ocCaptura.revision
        )
    ) {

        ocAviso(
            "Revisa las cantidades e importes antes de continuar.",
            "warning"
        );

        return;

    }

    ocLimpiarBusqueda(false);
    ocLimpiarAviso();

    ocCaptura.paso = paso;

    const segundo = paso === 2;

    $("#ocPaso1")
        .toggleClass("active", !segundo)
        .toggleClass("complete", segundo);

    $("#ocPaso2").toggleClass("active", segundo);

    $("#ocPanelCompra, #ocPanelEntrega, #ocPanelCondiciones")
        .toggleClass("d-none", !segundo)
        .prop("hidden", !segundo);

    $("#ocCatalogoProductos, #ocSiguiente")
        .toggleClass("d-none", segundo)
        .prop("hidden", segundo);

    $("#ocGuardarOrden, #ocAnterior")
        .toggleClass("d-none", !segundo)
        .prop("hidden", !segundo);

    const sucio = ocCaptura.sucio;

    ocMarcarCambio();

    ocCaptura.sucio = sucio;

    if (!segundo && !ocCaptura.barcode) {

        ocBuscarProductos(
            "BUSCAR",
            ocCaptura.paginaCatalogo
        );

    }

    window.scrollTo({
        top: 0,
        behavior: "smooth"
    });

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

function ocAgregarProducto(
    producto,
    cantidad = "1",
    editar = false
) {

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

        cantidad = String(cantidad).trim();

    if (
        !ocCantidadCatalogoValida(cantidad) ||
        Number(cantidad) <= 0
    ) {

        ocAviso(
            "Indica una cantidad válida.",
            "warning"
        );

        return;

    }

    ocCaptura.agregando = true;
    ocActualizarBotonGuardar();

    $("#ocBuscarProducto").prop("disabled", true);

    if (producto.modo_precio === "ESPECIAL") {

        ocCargarPresentaciones(
            producto.id,
            function(presentaciones) {

               ocCrearPartida(producto, presentaciones, cantidad, editar);

            },
            function(mensaje) {

                ocCaptura.agregando = false;
                ocActualizarSeleccionCatalogo();
                ocActualizarBotonGuardar();

if (ocCaptura.items.length) {

    ocCalcularOrden();

}

                $("#ocBuscarProducto").prop("disabled", false);

                ocAviso(mensaje, "danger");

            }
        );

    } else {

        ocCrearPartida(producto, [], cantidad, editar);

    }

}


// CREAR PARTIDA A PARTIR DEL CATÁLOGO

function ocCrearPartida(
    producto,
    presentaciones,
    cantidad = "1",
    editar = false
) {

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
        cantidad: String(cantidad),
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

    if (ocCaptura.barcode) {

    ocLimpiarBusqueda();

    $("#ocBusquedaEstado").text(
        "Escanea el siguiente producto."
    );

}

ocRenderizarPartidas();
ocMarcarCambio();

if (editar) {

    const $partida = $(
        '#ocListaPartidas [data-key="' +
        item.key + '"]'
    );

    if ($partida.length) {

        $partida[0].scrollIntoView({
            behavior: "smooth",
            block: "center"
        });

        $partida.find(
            especial
                ? '[data-campo="presentacion_id"]'
                : '[data-campo="costo_unitario"]'
        ).trigger("focus");

    }

} else if (ocCaptura.barcode) {

    $("#ocBuscarProducto").trigger("focus");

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
    ocActualizarSeleccionCatalogo();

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

    if (
    campo === "cantidad" ||
    campo === "presentacion_id"
) {

    ocActualizarSeleccionCatalogo();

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

// DETECTAR CAMBIOS Y RECALCULAR AUTOMÁTICAMENTE

function ocMarcarCambio() {

    if (ocCaptura.bloqueado) return;

    ocCaptura.sucio = true;
    ocCaptura.revision++;
    ocCaptura.calculo = null;

    clearTimeout(ocCaptura.temporizadorCalculo);

    if (ocCaptura.peticionCalculo) {

        const peticion = ocCaptura.peticionCalculo;

        ocCaptura.peticionCalculo = null;

        peticion.abort();

    }

    ocLimpiarImportes();
    ocActualizarBotonGuardar();

    if (!ocCaptura.items.length) return;

    ocCaptura.temporizadorCalculo = setTimeout(
        ocCalcularOrden,
        350
    );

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

        ocMostrarPresupuesto();
}


// CONSTRUIR LA INFORMACIÓN DE LA ORDEN

function ocConstruirOrden(estado, previa = false) {

    const proveedorId = previa
    ? 0
    : Number($("#ocProveedor").val());

const almacenId = Number($("#ocAlmacen").val());

if (!previa && !proveedorId) {

    throw new Error("Selecciona un proveedor.");

}

if (!almacenId) {

    throw new Error("Selecciona el almacén de destino.");

}

if (
    $("#ocAlmacen option:selected").is(
        '[data-no-disponible="1"]'
    ) ||
    (
        !previa &&
        $("#ocProveedor option:selected").is(
            '[data-no-disponible="1"]'
        )
    )
) {

    throw new Error(
        "Hay registros que ya no están disponibles."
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

    const condicionPago = previa
    ? "CONTADO"
    : ($("#ocCondicion").val() || "CONTADO");

    const tipoPago = condicionPago === "CREDITO"
    ? "PPD"
    : "PUE";

const formaPago = previa
    ? "99"
    : $("#ocFormaPago").val();

if (
    !formaPago ||
    (
        !previa &&
        $("#ocFormaPago option:selected").is(
            '[data-no-disponible="1"]'
        )
    )
) {

    throw new Error(
        "Selecciona una forma de pago válida."
    );

}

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

    const presupuesto = String(
    $("#ocPresupuesto").val() || ""
).trim();

if (
    presupuesto !== "" &&
    (
        !/^\d{1,8}(?:\.\d{1,2})?$/.test(presupuesto) ||
        Number(presupuesto) <= 0
    )
) {

    throw new Error("Indica un presupuesto válido.");

}

    const orden = {
        id: ocCaptura.id,
        version: ocCaptura.version,

        proveedor_id: proveedorId,
        almacen_id: almacenId,
        presupuesto: presupuesto,

        titulo: $("#ocTitulo").val() || "",
        referencia: $("#ocReferencia").val() || "",
        referencia_proveedor: $("#ocReferenciaProveedor").val() || "",

        moneda: $("#ocMoneda").val() || "MXN",
        tipo_cambio: String(ocCaptura.contexto.tipo_cambio || "1.000000"),

        condicion_pago: condicionPago,
tipo_pago: tipoPago,
forma_pago: formaPago,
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

    if (OC_ES_INVENTARIO) {

        orden.destino = $("#ocDestino").val();

    }

    return orden;

}


// SOLICITAR CÁLCULO AL SERVIDOR

// CALCULAR AUTOMÁTICAMENTE LOS IMPORTES

function ocCalcularOrden() {

    if (
        ocCaptura.bloqueado ||
        ocCaptura.guardando
    ) {
        return;
    }

    clearTimeout(ocCaptura.temporizadorCalculo);

    if (ocCaptura.peticionCalculo) {

        const anterior = ocCaptura.peticionCalculo;

        ocCaptura.peticionCalculo = null;

        anterior.abort();

    }

    ocCaptura.calculo = null;
    ocActualizarBotonGuardar();

    let orden;

let previa = ocCaptura.paso === 1;

let pendiente = "";

try {

    if (!previa) {

        try {

            orden = ocConstruirOrden("REGISTRADA");

        } catch (e) {

            pendiente = e.message;

            previa = true;

        }

    }

    if (previa) {

        orden = ocConstruirOrden(
            "REGISTRADA",
            true
        );

    }

} catch (e) {

    ocLimpiarImportes();

    $("#ocCalculoEstado").text(e.message);

    return;

}

    const revision = ocCaptura.revision;
    const entrada = JSON.stringify(orden);

    $("#ocCalculoEstado")
        .removeClass("text-success text-danger")
        .addClass("text-body-secondary")
        .text("Actualizando importes...");

    const peticion = ocAjax(
        "calcularOrdenCompra",
        {
            orden: entrada
        },
        function(r) {

            if (revision !== ocCaptura.revision) return;

            if (
                !r ||
                r.total == null ||
                !/^[a-f0-9]{64}$/i.test(r.huella_calculo || "")
            ) {

                $("#ocCalculoEstado")
                    .addClass("text-danger")
                    .text("El servidor devolvió un cálculo inválido.");

                return;

            }

            ocMostrarImportes(r);

            // CONSERVAR LOS DATOS EXACTOS VERIFICADOS

            orden.total_confirmado = String(r.total);
            orden.huella_calculo = r.huella_calculo;

            ocCaptura.calculo = {
    revision: revision,
    entrada: entrada,
    orden: JSON.stringify(orden),
    previa: previa
};

            $("#ocCalculoEstado")
    .removeClass("text-danger text-success text-body-secondary")
    .addClass(
        pendiente
            ? "text-body-secondary"
            : "text-success"
    )
    .text(
        pendiente ||
        (
            previa
                ? "Importes calculados. Continúa para confirmar."
                : "Importes actualizados"
        )
    );

    ocActualizarBotonGuardar();

        },
        function(mensaje) {

            if (revision !== ocCaptura.revision) return;

            ocLimpiarImportes();

            $("#ocCalculoEstado")
                .removeClass("text-body-secondary")
                .addClass("text-danger")
                .text(mensaje);

            ocActualizarBotonGuardar();

        }
    );

    ocCaptura.peticionCalculo = peticion;

    if (peticion) {

        peticion.always(function() {

            if (ocCaptura.peticionCalculo === peticion) {

                ocCaptura.peticionCalculo = null;

            }

        });

    }

}

function ocMostrarPresupuesto(resultado = null) {

    const $detalle = $("#ocPresupuestoDetalle");

    const $barra = $("#ocPresupuestoProgreso");

    const $aviso = $("#ocPresupuestoAviso");

    const valor = String(
        $("#ocPresupuesto").val() || ""
    ).trim();

    const moneda = $("#ocMoneda").val() || "MXN";

    $barra
        .removeClass("excedido")
        .css("width", "0%");

    $detalle.removeClass("presupuesto-excedido");

    $aviso.empty();

    if (!valor) {

        $detalle.prop("hidden", true);

        return;

    }

    $detalle.prop("hidden", false);

    if (
    !/^\d{1,8}(?:\.\d{1,2})?$/.test(valor) ||
    Number(valor) <= 0
) {

    $("#ocPresupuestoEtiqueta").text("Disponible");

    $("#ocPresupuestoRestante").text("—");

    $aviso.text("Indica un presupuesto válido.");

    return;

}

if (!resultado && !ocCaptura.items.length) {

    resultado = {
        presupuesto: valor,
        total: "0.00"
    };

}

    if (!resultado || resultado.total == null) {

        $("#ocPresupuestoEtiqueta").text("Disponible");

        $("#ocPresupuestoRestante").text("—");

        $aviso.text("Calculando presupuesto...");

        return;

    }

    const presupuesto = Math.round(
        Number(resultado.presupuesto ?? valor) * 100
    );

    const total = Math.round(
        Number(resultado.total) * 100
    );

    if (
        !Number.isSafeInteger(presupuesto) ||
        presupuesto <= 0 ||
        !Number.isSafeInteger(total)
    ) {

        $aviso.text("Revisa el presupuesto indicado.");

        return;

    }

    const restante = presupuesto - total;

    const excedido = restante < 0;

    const porcentaje = Math.min(
        100,
        Math.max(0, total / presupuesto * 100)
    );

    $barra
        .css("width", porcentaje + "%")
        .toggleClass("excedido", excedido);

    $detalle.toggleClass(
        "presupuesto-excedido",
        excedido
    );

    $("#ocPresupuestoEtiqueta").text(
        excedido
            ? "Presupuesto excedido"
            : "Disponible"
    );

    $("#ocPresupuestoRestante").text(
        ocMoneda(
            Math.abs(restante) / 100,
            moneda
        )
    );

    if (excedido) {

        $aviso.text(
            "La orden supera el presupuesto establecido."
        );

    } else {

        $aviso.text(
            (total / presupuesto * 100).toFixed(1) +
            "% del presupuesto utilizado."
        );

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

    ocMostrarPresupuesto(r);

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

function ocPrepararGuardado() {

    if (
        ocCaptura.paso !== 2 ||
        ocCaptura.bloqueado ||
        ocCaptura.guardando ||
        ocCaptura.agregando ||
        ocCaptura.guardadoPendiente
    ) {
        return;
    }

    const calculo = ocCaptura.calculo;

    if (
        !calculo ||
        calculo.previa ||
        calculo.revision !== ocCaptura.revision
    ) {

        ocCalcularOrden();

        return;

    }

    try {

        const entrada = JSON.stringify(
            ocConstruirOrden("REGISTRADA")
        );

        if (entrada !== calculo.entrada) {

            ocMarcarCambio();

            return;

        }

    } catch (e) {

        ocAviso(e.message, "warning");

        return;

    }

    // ENVIAR EXACTAMENTE LA ORDEN VERIFICADA

   const ordenConfirmada = JSON.parse(calculo.orden);

const presupuesto = Math.round(
    Number(ordenConfirmada.presupuesto || 0) * 100
);

const total = Math.round(
    Number(ordenConfirmada.total_confirmado) * 100
);

if (presupuesto > 0 && total > presupuesto) {

    const exceso = total - presupuesto;

    const moneda = ordenConfirmada.moneda || "MXN";

    const confirmar = window.confirm(
        "La orden supera el presupuesto establecido.\n\n" +

        "Presupuesto: " +
        ocMoneda(presupuesto / 100, moneda) + "\n" +

        "Total de la orden: " +
        ocMoneda(total / 100, moneda) + "\n" +

        "Exceso: " +
        ocMoneda(exceso / 100, moneda) + "\n\n" +

        "¿Deseas registrar la orden de todas formas?"
    );

    if (!confirmar) {

        return;

    }

    ordenConfirmada.confirmar_exceso = 1;

}

ocCaptura.guardadoPendiente = JSON.stringify(
    ordenConfirmada
);

ocCaptura.guardadoIncierto = false;

ocEnviarOrden();

}


// REGISTRAR ORDEN DE COMPRA

function ocEnviarOrden() {

    if (
        ocCaptura.guardando ||
        !ocCaptura.guardadoPendiente
    ) {
        return;
    }

    ocCaptura.guardando = true;

    ocBloquearCaptura(true);
    ocLimpiarAviso();
    ocLimpiarBusqueda();

    $("#ocReintentar")
        .prop("hidden", true)
        .addClass("d-none");

    $("#ocGuardarOrden").html(`
        <span class="spinner-border spinner-border-sm me-1"></span>
        Guardando orden...
    `);

    ocAjax(
        "guardarOrdenCompra",
        {
            orden: ocCaptura.guardadoPendiente
        },
        function(r) {

            const id = Number(
    r?.id || r?.orden?.id || 0
);

            if (!Number.isInteger(id) || id <= 0) {

                ocErrorGuardado(
                    "No fue posible verificar la orden registrada.",
                    0
                );

                return;

            }

            ocCaptura.guardando = false;
            ocCaptura.guardadoIncierto = false;
            ocCaptura.sucio = false;
            ocCaptura.guardadoPendiente = null;
            ocCaptura.calculo = null;

            // REGRESAR AL LISTADO Y ABRIR LA ORDEN CREADA

            window.location.replace(
                ocRuta("get.html", id)
            );

        },
        ocErrorGuardado,
        60000
    );

}


// CONTROLAR ERRORES DURANTE EL REGISTRO

function ocErrorGuardado(mensaje, codigo) {

    ocCaptura.guardando = false;

        $("#ocGuardarOrden").html(

        '<i class="bi bi-check-circle me-1"></i> ' +

        (
            ocCaptura.id
                ? "Guardar cambios"
                : OC_ES_INVENTARIO
                    ? "Registrar compra"
                    : "Crear orden de compra"
        )

    );

    const errorConfirmado = [
        400,
        403,
        404,
        409,
        422
    ].includes(Number(codigo));

    if (
        errorConfirmado &&
        !ocCaptura.guardadoIncierto
    ) {

        ocCaptura.guardadoPendiente = null;
        ocCaptura.calculo = null;

        ocBloquearCaptura(false);

        ocAviso(mensaje, "danger");

        ocCalcularOrden();

        return;

    }

    // EVITAR DUPLICAR ÓRDENES SI SE PIERDE LA CONEXIÓN

    ocCaptura.guardadoIncierto = true;

    if (errorConfirmado) {

        $("#ocReintentar")
            .prop("hidden", true)
            .addClass("d-none");

        ocAviso(
            mensaje + " Verifica la orden en el listado.",
            "warning"
        );

        return;

    }

    $("#ocReintentar")
        .prop("hidden", false)
        .removeClass("d-none");

    ocAviso(
        mensaje +
        " No se pudo confirmar el registro. Reintenta la misma solicitud.",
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
                !["REGISTRADA", "BORRADOR", "PENDIENTE"].includes(orden.estado)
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

            $("#ocEstadoActual")
    .prop("hidden", false)
    .html(ocEstado(orden.estado));

$("#ocGuardarOrden").html(`
    <i class="bi bi-check-circle me-1"></i>
    Guardar cambios
`);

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

            
            const campos = {

                ocTitulo: orden.titulo,
                ocReferencia: orden.referencia,
                ocReferenciaProveedor: orden.referencia_proveedor,
                ocMoneda: orden.moneda,
                ocPresupuesto: orden.presupuesto,
                ocCondicion: orden.condicion_pago,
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

ocSeleccionar(
    "#ocFormaPago",
    orden.forma_pago || "99",
    orden.forma_pago_nombre || "Forma de pago no disponible"
);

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

            ocCalcularOrden();

            ocBuscarProductos();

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