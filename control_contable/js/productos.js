const estadoProductos = {

    vista: "listado",

    filtros: {
        buscar: "",
        tipo: "TODOS",
        modo: "TODOS",
        clasificacion: ""
    },

    pagina: 1,

    paginas: 1,

    catalogos: null,

    producto: null,

    material: null,

    presentaciones: [],
    adquisiciones: [],

    inicial: null,

    peticion: 0,

    guardando: false,

    modificado: false,

    resultadoIncierto: false,

    permitirCerrar: false,

    abierto: false,
    escaneando: false,

consultaBarcode: null

};


function apiProductos(action, datos = {}, timeout = 0) {

    return $.ajax({

        type: "POST",

        url: "php/index.php",

        dataType: "json",

        cache: false,

        timeout: timeout,

        data: {
            ...datos,
            action: action
        }

    });

}


function errorApiProductos(xhr) {

    return xhr?.responseJSON?.answer ||

           xhr?.message ||

           "No fue posible completar la operación.";

}


function alertaProductos(opciones) {

    return Swal.fire({

        target: document.getElementById("modalProductos"),

        confirmButtonColor: "#086b47",

        ...opciones

    });

}


function mensajeProductos(mensaje) {

    return alertaProductos({

        toast: true,

        position: "top-end",

        icon: "success",

        title: mensaje,

        showConfirmButton: false,

        timer: 2500,

        timerProgressBar: true

    });

}


function vistaProductosValida(peticion, vista) {

    return estadoProductos.abierto &&

           estadoProductos.peticion === peticion &&

           estadoProductos.vista === vista;

}


function precioProductos(valor) {
    if (valor === null || valor === undefined || valor === "" || !Number.isFinite(Number(valor))) {

        return "Sin configurar";

    }

    return monedaMXN(valor);
}

function renderAdminProductos() {

    if (!window.CSM_ES_ADMIN) return;

    if (!$("#modalProductos").length) {

        $("body").append(`

            <div class="modal fade"
                 id="modalProductos"
                 tabindex="-1"
                 aria-labelledby="tituloModalProductos"
                 aria-hidden="true"
                 data-bs-backdrop="static">

                <div class="modal-dialog modal-xl
                            modal-dialog-centered
                            modal-dialog-scrollable
                            modal-fullscreen-sm-down">

                    <div class="modal-content prod-modal">

                        <div class="modal-header">

                            <div class="prod-encabezado">

                                <span class="prod-icono-principal">
                                    <i class="bi bi-box-seam"></i>
                                </span>

                                <div>

                                    <span class="prod-etiqueta">
                                        ADMINISTRACIÓN
                                    </span>

                                    <h2 class="modal-title"
                                        id="tituloModalProductos">

                                        Productos y servicios

                                    </h2>

                                    <p id="descripcionModalProductos">
                                        Administra tu catálogo y precios.
                                    </p>

                                </div>

                            </div>

                            <button type="button"
                                    class="btn-close"
                                    data-bs-dismiss="modal"
                                    aria-label="Cerrar">
                            </button>

                        </div>

                        <div class="modal-body"
                             id="contenidoModalProductos">
                        </div>

                    </div>

                </div>

            </div>

        `);

    }

    const p = estadoProductos;

    if (p.abierto || p.guardando) return;

    p.abierto = true;

    p.modificado = false;

    p.resultadoIncierto = false;

    p.permitirCerrar = false;

    const modal = bootstrap.Modal.getOrCreateInstance(

        document.getElementById("modalProductos")

    );

    modal.show();

    renderListadoProductos();

}

async function renderListadoProductos() {

    limpiarMenusProductos();

    const p = estadoProductos;
    cancelarConsultaBarcodeProducto();

    p.vista = "listado";

    p.producto = null;

    p.material = null;

    p.modificado = false;

    p.resultadoIncierto = false;

    const peticion = ++p.peticion;

    $("#tituloModalProductos").text(
        "Productos y servicios"
    );

    $("#descripcionModalProductos").text(
        "Administra tu catálogo y precios."
    );

    $("#contenidoModalProductos").html(`

        <section class="prod-panel mb-3">

            <div class="prod-cabecera">

                <div class="prod-titulo">

                    <span class="prod-icono">
                        <i class="bi bi-box-seam"></i>
                    </span>

                    <div>

                        <h3>Catálogo comercial</h3>

                        <p>
                            Productos, servicios y materiales especiales.
                        </p>

                    </div>

                </div>

                <button type="button"
                        class="btn btn-success prod-btn"
                        id="btnNuevoProducto">

                    <i class="bi bi-plus-lg"></i>
                    Nuevo producto

                </button>

            </div>

            <form id="formBuscarProductos" class="mt-4">

                <div class="row g-2">

                    <div class="col-lg-7">

                        <label for="productosBuscar"
                               class="form-label">

                            Buscar productos

                        </label>

                        <div class="prod-buscador">

                            <i class="bi bi-search"></i>

                            <input type="search"
                                   id="productosBuscar"
                                   class="form-control"
                                   maxlength="100"
                                   autocomplete="off"
                                   placeholder="Nombre, código o marca">

                        </div>

                    </div>

                    <div class="col-lg-3 col-md-8">

                        <label for="productosClasificacion"
                               class="form-label">

                            Clasificación

                        </label>

                        <select id="productosClasificacion"
                                class="form-select">

                            <option value="">
                                Todas las clasificaciones
                            </option>

                        </select>

                    </div>

                    <div class="col-lg-2 col-md-4 d-flex align-items-end">

                        <button type="submit"
                                class="btn btn-success prod-btn w-100">

                            Buscar

                        </button>

                    </div>

                </div>

                <div class="prod-cabecera mt-3">

                    <div class="nav nav-pills prod-pills">

                        <button type="button"
                                class="nav-link js-prod-filtro"
                                data-tipo="TODOS"
                                data-modo="TODOS">

                            Todos

                        </button>

                        <button type="button"
                                class="nav-link js-prod-filtro"
                                data-tipo="PRODUCTO"
                                data-modo="NORMAL">

                            Productos

                        </button>

                        <button type="button"
                                class="nav-link js-prod-filtro"
                                data-tipo="ESPECIAL"
                                data-modo="ESPECIAL">

                            Materiales especiales

                        </button>

                        <button type="button"
                                class="nav-link js-prod-filtro"
                                data-tipo="SERVICIO"
                                data-modo="TODOS">

                            Servicios

                        </button>

                    </div>

                    <button type="button"
                            id="btnLimpiarProductos"
                            class="btn prod-btn-texto">

                        <i class="bi bi-arrow-counterclockwise"></i>
                        Limpiar filtros

                    </button>

                </div>

            </form>

        </section>


        <section class="prod-panel">

            <div class="prod-cabecera mb-3">

                <div>

                    <h3 class="prod-subtitulo">
                        Productos registrados
                    </h3>

                    <small id="productosConteo"
                           class="text-secondary"
                           aria-live="polite">

                        Consultando catálogo...

                    </small>

                </div>

                <button type="button"
                        class="btn prod-btn-icono"
                        id="btnActualizarProductos"
                        title="Actualizar"
                        aria-label="Actualizar catálogo">

                    <i class="bi bi-arrow-clockwise"></i>

                </button>

            </div>

            <div class="table-responsive prod-tabla-wrap">

                <table class="table prod-tabla align-middle mb-0">

                    <thead>

                        <tr>
                            <th>Producto</th>
                            <th>Código</th>
                            <th>Unidad</th>
                            <th>Precio público</th>
                            <th>Existencias</th>
                            <th class="text-end">Acciones</th>
                        </tr>

                    </thead>

                    <tbody id="tablaProductos"></tbody>

                </table>

            </div>

            <div class="prod-cabecera mt-3">

                <small id="productosPaginaInfo"
                       class="text-secondary">
                </small>

                <nav id="productosPaginacion"
                     aria-label="Paginación de productos">
                </nav>

            </div>

        </section>

    `);

    $("#productosBuscar").val(p.filtros.buscar);

    actualizarFiltrosProductos();

    $("#btnNuevoProducto, #formBuscarProductos :input")
    .prop("disabled", true);

    try {

        const r = await apiProductos("getCatalogosProductos");

        if (!vistaProductosValida(peticion, "listado")) return;

        if (r.status !== "ok") {
            throw new Error(r.answer);
        }

        p.catalogos = r.results;

        const $select = $("#productosClasificacion");

        (p.catalogos.clasificaciones || []).forEach(function(c) {

            $select.append(

                new Option(c.nombre, c.nombre)

            );

        });

        $select.val(p.filtros.clasificacion);

        if ($select.val() === null) {

            $select.val("");

            p.filtros.clasificacion = "";

        }

    } catch (error) {

        if (!vistaProductosValida(peticion, "listado")) return;

        p.catalogos = null;

        alertaProductos({

            icon: "error",

            title: "No se pudieron cargar los catálogos",

            text: errorApiProductos(error)

        });

    }

    if (!vistaProductosValida(peticion, "listado")) return;

   $("#formBuscarProductos :input")
    .prop("disabled", false);

$("#btnNuevoProducto, #productosClasificacion")
    .prop("disabled", !p.catalogos);



    consultarListadoProductos(p.pagina);

}

async function consultarListadoProductos(pagina = 1) {
   
    const p = estadoProductos;

    if (

        !p.abierto ||

        p.vista !== "listado" ||

        p.guardando

    ) return;

    limpiarMenusProductos();

    const peticion = ++p.peticion;

    $("#tablaProductos").html(`

        <tr>

            <td colspan="6" class="prod-estado">

                <span class="spinner-border spinner-border-sm me-2">
                </span>

                Consultando productos...

            </td>

        </tr>

    `);

    $("#productosConteo").text("Consultando...");

    $("#productosPaginacion, #productosPaginaInfo").empty();

    try {

        const r = await apiProductos(

            "getProductos",

            {

                ...p.filtros,

                pagina: pagina

            }

        );

        if (!vistaProductosValida(peticion, "listado")) return;

        if (r.status !== "ok") {

            throw new Error(r.answer);

        }

        const resultado = r.results;

        if (!Array.isArray(resultado?.productos)) {

            console.error("Respuesta de getProductos:", r);

            throw new Error(
                "La estructura del listado de productos no es válida."
            );

        }

        p.pagina = Number(resultado.pagina) || pagina;

        p.paginas = Number(resultado.paginas) ||

                    Math.max(
                        1,
                        Math.ceil(
                            Number(resultado.total || 0) /
                            Number(resultado.limite || 25)
                        )
                    );

        pintarListadoProductos(resultado.productos);

        pintarPaginacionProductos(resultado);

    } catch (error) {

        if (!vistaProductosValida(peticion, "listado")) return;

        $("#tablaProductos").empty().append(

            $("<tr>").append(

                $("<td>", {

                    colspan: 6,

                    class: "prod-estado",

                    text: errorApiProductos(error)

                })

            )

        );

        $("#productosConteo").text(
            "No fue posible consultar el catálogo."
        );

    }

}

function pintarListadoProductos(productos) {

    const $tabla = $("#tablaProductos").empty();

    if (!productos.length) {

        $tabla.html(`

            <tr>

                <td colspan="6" class="prod-estado">

                    <i class="bi bi-box-seam fs-1 d-block mb-3"></i>

                    <strong>No se encontraron productos</strong>

                    <p class="small mt-2 mb-0">

                        Intenta con otra búsqueda o registra
                        un nuevo producto.

                    </p>

                </td>

            </tr>

        `);

        return;

    }

    productos.forEach(function(producto) {

        const especial =
            producto.modo_precio === "ESPECIAL";

        const servicio =
            producto.tipo_producto === "SERVICIO";

        const icono = especial

            ? "bi bi-layers"

            : servicio

                ? "bi bi-briefcase"

                : "bi bi-box-seam";

        const $identidad = $("<div>", {

            class: "prod-identidad"

        });

        // FOTOGRAFÍA O ICONO DEL PRODUCTO

const rutaImagen = rutaImagenProducto(
    producto.image_path
);

const $miniatura = $("<span>", {

    class: "prod-icono-tabla"

});

if (rutaImagen) {

    const $imagen = $("<img>", {

        src: rutaImagen,

        alt: producto.name,

        loading: "lazy",

        decoding: "async",

        class: "prod-miniatura"

    });

    $imagen.on("error", function() {

        $(this).remove();

        $miniatura.append(

            $("<i>", {
                class: icono
            })

        );

    });

    $miniatura.append($imagen);

} else {

    $miniatura.append(

        $("<i>", {
            class: icono
        })

    );

}

$identidad.append($miniatura);
        const $info = $("<div>", {

            class: "prod-info-articulo"

        });

        $info.append(

            $("<button>", {

                type: "button",

                class: "prod-nombre js-prod-ver",

                text: producto.name

            }).attr("data-id", producto.id)
              .data("producto", producto),

            $("<small>", {

                class: "prod-meta",

                text: [

                    producto.classification,

                    producto.brand

                ].filter(Boolean).join(" · ") ||

                "Sin clasificación"

            }),

            $("<small>", {

                class: especial

                    ? "prod-meta text-success"

                    : "prod-meta",

                text: especial

                    ? "Material especial"

                    : servicio

                        ? "Servicio"

                        : "Producto"

            })

        );

        $identidad.append($info);


        // PRECIO

        const precio = especial

            ? "Por presentación"

            : Number(producto.precio_variable) === 1

                ? "Variable"

                : precioProductos(producto.precio1);


        // ACCIONES

        const $acciones = menuAccionesProducto(producto);


        // RENGLÓN

        $tabla.append(

            $("<tr>").append(

                $("<td>").append($identidad),

                $("<td>", {

                    text: producto.code || "—"

                }),

                $("<td>").append(

                    $("<span>", {

                        class: "prod-unidad",

                        text: producto.unit || "—"

                    })

                ),

                $("<td>", {

                    class: "prod-precio",

                    text: precio

                }),

                $("<td>", {

                    text: servicio
    ? "—"
    : String(producto.stock ?? "—")
        .replace(/(\.\d*?)0+$/, "$1")
        .replace(/\.$/, "")

                }),

                $("<td>").append($acciones)

            )

        );

    });

}

function menuAccionesProducto(producto) {

    const $boton = $("<button>", {
        type: "button",
        class: "btn prod-acciones-toggle dropdown-toggle",
        "data-bs-toggle": "dropdown",
        "aria-expanded": "false",
        "aria-label": "Acciones de " + producto.name
    }).attr("data-bs-config", JSON.stringify({
        popperConfig: {
            strategy: "fixed"
        }
    })).append(
        $("<span>").text("Acciones")
    );

    const $menu = $("<ul>", {
        class: "dropdown-menu dropdown-menu-end prod-acciones-menu"
    });

    const opciones = [
        ["Ver ficha", "bi-eye", "js-prod-ver"],
        ["Editar producto", "bi-pencil-square", "js-prod-editar"],
        ["Compartir producto", "bi-share", "js-prod-compartir"],
        ["Generar código QR", "bi-qr-code", "js-prod-qr"],
        ["Eliminar producto", "bi-trash3", "js-prod-eliminar text-danger"]
    ];

    opciones.forEach(function(opcion, index) {

        if (index === opciones.length - 1) {

            $menu.append(
                $("<li>").append(
                    $("<hr>", {
                        class: "dropdown-divider"
                    })
                )
            );
        }

        const $accion = $("<button>", {
            type: "button",
            class: "dropdown-item " + opcion[2],
            "data-id": producto.id
        }).data("producto", producto).append(

            $("<i>", {
                class: "bi " + opcion[1],
                "aria-hidden": "true"
            }),

            $("<span>").text(opcion[0])

        );

        $menu.append(
            $("<li>").append($accion)
        );
    });

    return $("<div>", {
        class: "dropdown prod-acciones"
    }).append($boton, $menu);
}

function validarUrlCompartirProducto(valor) {

    const url = new URL(valor);

    if (
        url.origin !== "https://sanmncorp.com" ||
        url.pathname !== "/control_contable/status.html" ||
        url.username ||
        url.password ||
        url.hash ||
        url.searchParams.getAll("p").length !== 1 ||
        !/^[A-Za-z0-9_-]{22}$/.test(
            url.searchParams.get("p") || ""
        )
    ) {

        throw new Error(
            "El enlace del producto no es válido."
        );
    }

    return url.href;
}


function esImagenQRProducto(valor) {

    return typeof valor === "string" &&
        valor.length <= 2000000 &&
        /^data:image\/png;base64,[A-Za-z0-9+/]+={0,2}$/.test(valor);
}

function abrirPanelProducto(producto, vista = "ficha") {

    const p = estadoProductos;
    const id = Number(producto?.id);

    if (
        !p.abierto ||
        p.guardando ||
        p.vista !== "listado" ||
        !Number.isSafeInteger(id) ||
        id <= 0
    ) return;

    const peticion = p.peticion;

    let solicitud = null;
    let datos = null;
    let cerrado = false;
    let modoActual = vista;
    let preparando = false;

    return alertaProductos({

        title: "Producto",

        width: 560,

        showConfirmButton: false,
        showCloseButton: true,

        closeButtonAriaLabel: "Cerrar ficha",

        allowOutsideClick: false,

        keydownListenerCapture: true,

        returnFocus: false,

        customClass: {
            popup: "prod-panel-popup",
            htmlContainer: "prod-panel-contenido"
        },

        html: `

            <div class="prod-panel-identidad">

                <div class="prod-panel-foto">
                    <i class="bi bi-box-seam"></i>
                </div>

                <div class="prod-panel-info">

                    <strong class="js-panel-nombre"></strong>

                    <small class="js-panel-meta"></small>

                    <b class="js-panel-precio"></b>

                </div>

            </div>

            <div class="prod-panel-tabs"
                 role="group"
                 aria-label="Opciones del producto">

                <button type="button" data-modo="ficha">
                    <i class="bi bi-info-circle"></i>
                    Ficha
                </button>

                <button type="button" data-modo="enlace">
                    <i class="bi bi-share"></i>
                    Compartir
                </button>

                <button type="button" data-modo="qr">
                    <i class="bi bi-qr-code"></i>
                    QR
                </button>

            </div>

            <div class="prod-panel-cargando d-none" role="status">

                <span class="spinner-border spinner-border-sm"
                      aria-hidden="true">
                </span>

                Preparando consulta...

            </div>

            <div class="alert alert-warning d-none js-panel-error"
                 role="alert">

                <div class="js-panel-error-texto"></div>

                <button type="button"
                        class="btn btn-sm btn-outline-secondary mt-2 js-panel-reintentar">

                    Reintentar

                </button>

            </div>

            <!-- FICHA DEL PRODUCTO -->

            <div data-panel="ficha" class="d-none">

                <dl class="prod-panel-datos">

                    <dt>Código interno</dt>
                    <dd data-campo="code"></dd>

                    <dt>Unidad</dt>
                    <dd data-campo="unit"></dd>

                    <dt>Marca</dt>
                    <dd data-campo="brand"></dd>

                    <dt>Clasificación</dt>
                    <dd data-campo="classification"></dd>

                    <dt>Código de barras</dt>
                    <dd data-campo="barcode"></dd>

                    <dt>Existencias</dt>
                    <dd data-campo="stock"></dd>

                </dl>

            </div>

            <!-- COMPARTIR PRODUCTO -->

            <div data-panel="enlace" class="d-none">

                <label class="form-label"
                       for="prodEnlacePublico">

                    Enlace del producto

                </label>

                <input class="form-control prod-panel-url"
                       id="prodEnlacePublico"
                       readonly>

                <div class="prod-panel-botones">

                    <button type="button"
                            class="btn prod-panel-principal js-panel-copiar">

                        <i class="bi bi-copy"></i>
                        Copiar enlace

                    </button>

                    <a class="btn prod-panel-whatsapp js-panel-whatsapp"
                       target="_blank"
                       rel="noopener noreferrer">

                        <i class="bi bi-whatsapp"></i>
                        Compartir por WhatsApp

                    </a>

                    <button type="button"
                            class="btn btn-outline-secondary d-none js-panel-nativo">

                        <i class="bi bi-share"></i>
                        Más opciones para compartir

                    </button>

                </div>

            </div>

            <!-- ETIQUETA DEL PRODUCTO -->

            <div data-panel="qr" class="d-none">

                <div class="prod-panel-etiqueta">

                    <img class="js-panel-qr"
                         alt="Código QR del producto">

                    <div>

                        <strong class="js-panel-etiqueta-nombre"></strong>

                        <small class="js-panel-etiqueta-codigo"></small>

                        <span>Escanea para consultar</span>

                    </div>

                </div>

                <div class="prod-panel-impresion">

                    <div>

                        <strong>Etiqueta adhesiva</strong>

                        <small>60 × 40 mm</small>

                    </div>

                    <div>

                        <label for="prodCopiasEtiqueta">
                            Copias
                        </label>

                        <input type="number"
                               class="form-control"
                               id="prodCopiasEtiqueta"
                               min="1"
                               max="50"
                               step="1"
                               value="1">

                    </div>

                </div>

                <div class="prod-panel-botones">

                    <button type="button"
                            class="btn prod-panel-principal js-panel-imprimir">

                        <i class="bi bi-printer"></i>
                        Imprimir etiqueta

                    </button>

                    <a class="btn btn-outline-secondary js-panel-descargar">

                        <i class="bi bi-download"></i>
                        Descargar QR

                    </a>

                </div>

            </div>

            <p class="prod-panel-estado"
               aria-live="polite">
            </p>

        `,

        didOpen: function(popup) {

            const $popup = $(popup);

            const $tabs = $popup.find("[data-modo]");
            const $paneles = $popup.find("[data-panel]");
            const $estado = $popup.find(".prod-panel-estado");

            function vigente() {

                return !cerrado &&
                       Swal.getPopup() === popup &&
                       vistaProductosValida(peticion, "listado");
            }

            function mostrarEstado(texto, error = false) {

                if (!vigente()) return;

                $estado.toggleClass("text-danger", error)
                       .text(texto);
            }

            // INFORMACIÓN COMERCIAL

            const servicio =
                producto.tipo_producto === "SERVICIO";

            const precio = producto.modo_precio === "ESPECIAL"

                ? "Por presentación"

                : Number(producto.precio_variable) === 1

                    ? "Precio variable"

                    : precioProductos(producto.precio1);

            $popup.find(".js-panel-nombre")
                .text(producto.name);

            $popup.find(".js-panel-meta")
                .text(
                    [producto.code, producto.unit]
                        .filter(Boolean)
                        .join(" · ")
                );

            $popup.find(".js-panel-precio")
                .text(precio);

            $popup.find("[data-campo]").each(function() {

                const campo = this.dataset.campo;

                $(this).text(

                    campo === "stock" && servicio

                        ? "No aplica"

                        : (producto[campo] ?? "") === ""

                            ? "—"

                            : producto[campo]
                );
            });

            // FOTOGRAFÍA DEL PRODUCTO

            const ruta = rutaImagenProducto(
                producto.image_path
            );

            if (ruta) {

                const $foto = $popup.find(".prod-panel-foto");

                const $imagen = $("<img>", {
                    src: ruta,
                    alt: producto.name
                });

                $imagen.on("error", function() {
                    $(this).remove();
                });

                $foto.append($imagen);
            }

            // PRESENTAR INFORMACIÓN RECIBIDA

            function presentar(modo) {

                if (modo !== "ficha") {

                    $popup.find(".js-panel-nombre")
                        .text(datos.name);

                    $popup.find(".js-panel-meta")
                        .text(
                            [datos.code, datos.unit]
                                .filter(Boolean)
                                .join(" · ")
                        );

                    $popup.find("#prodEnlacePublico")
                        .val(datos.qr_url);

                    const mensaje =
                        "Hola, te comparto este producto de Corporativo San Martín:\n\n" +
                        datos.name + "\n" +
                        datos.qr_url;

                    $popup.find(".js-panel-whatsapp")
                        .attr(
                            "href",
                            "https://wa.me/?text=" +
                            encodeURIComponent(mensaje)
                        );

                    $popup.find(".js-panel-nativo")
                        .toggleClass(
                            "d-none",
                            typeof navigator.share !== "function"
                        );

                    if (datos.qr_data_uri) {

                        $popup.find(".js-panel-qr")
                            .attr("src", datos.qr_data_uri);

                        $popup.find(".js-panel-etiqueta-nombre")
                            .text(datos.name);

                        $popup.find(".js-panel-etiqueta-codigo")
                            .text(datos.code || "Sin código interno");

                        $popup.find(".js-panel-descargar").attr({

                            href: datos.qr_data_uri,

                            download: "QR-producto-" + id + ".png"

                        });
                    }
                }

                $paneles.addClass("d-none")
                    .filter("[data-panel='" + modo + "']")
                    .removeClass("d-none");
            }

            // CAMBIAR ENTRE FICHA, ENLACE Y QR

            async function cambiarVista(modo) {

                if (
                    !vigente() ||
                    solicitud ||
                    !["ficha", "enlace", "qr"].includes(modo)
                ) return;

                modoActual = modo;

                $tabs.removeClass("activo")
                    .attr("aria-pressed", "false")
                    .filter("[data-modo='" + modo + "']")
                    .addClass("activo")
                    .attr("aria-pressed", "true");

                $popup.find(".js-panel-error")
                    .addClass("d-none");

                mostrarEstado("");

                $paneles.addClass("d-none");

                // REUTILIZAR DATOS DISPONIBLES

                if (
                    modo === "ficha" ||
                    (
                        datos &&
                        (modo !== "qr" || datos.qr_data_uri)
                    )
                ) {

                    presentar(modo);
                    return;
                }

                $tabs.prop("disabled", true);

                $popup.find(".prod-panel-cargando")
                    .removeClass("d-none");

                try {

                    solicitud = apiProductos(

                        modo === "qr"

                            ? "generarQRProducto"

                            : "compartirProducto",

                        {
                            id: id
                        },

                        20000

                    );

                    const r = await solicitud;

                    if (!vigente()) return;

                    if (
                        r.status !== "ok" ||
                        Number(r.results?.id) !== id
                    ) {

                        throw new Error(
                            r.answer ||
                            "No se pudo consultar el producto."
                        );
                    }

                    const url = validarUrlCompartirProducto(
                        r.results.qr_url
                    );

                    if (datos && datos.qr_url !== url) {

                        throw new Error(
                            "El enlace del producto cambió. Abre nuevamente la ficha."
                        );
                    }

                    if (
                        modo === "qr" &&
                        !esImagenQRProducto(r.results.qr_data_uri)
                    ) {

                        throw new Error(
                            "No se recibió una imagen QR válida."
                        );
                    }

                    datos = {
                        ...datos,
                        ...r.results,
                        qr_url: url
                    };

                    presentar(modo);

                } catch (error) {

                    if (!vigente()) return;

                    $popup.find(".js-panel-error-texto")
                        .text(errorApiProductos(error));

                    $popup.find(".js-panel-error")
                        .removeClass("d-none");

                } finally {

                    solicitud = null;

                    if (vigente()) {

                        $tabs.prop("disabled", false);

                        $popup.find(".prod-panel-cargando")
                            .addClass("d-none");
                    }
                }
            }

            // EVENTOS DE NAVEGACIÓN

            $tabs.on("click", function() {

                cambiarVista(this.dataset.modo);

            });

            $popup.find(".js-panel-reintentar")
                .on("click", function() {

                    cambiarVista(modoActual);

                });

            // COPIAR ENLACE

            $popup.find(".js-panel-copiar")
                .on("click", async function() {

                    if (!datos) return;

                    try {

                        await navigator.clipboard.writeText(
                            datos.qr_url
                        );

                        mostrarEstado(
                            "Enlace copiado al portapapeles."
                        );

                    } catch (error) {

                        if (!vigente()) return;

                        const campo = $popup
                            .find("#prodEnlacePublico")[0];

                        campo.focus();
                        campo.select();

                        mostrarEstado(
                            "Copia el enlace seleccionado manualmente."
                        );
                    }
                });

            // COMPARTIR MEDIANTE APLICACIONES DEL DISPOSITIVO

            $popup.find(".js-panel-nativo")
                .on("click", async function() {

                    if (
                        !datos ||
                        typeof navigator.share !== "function"
                    ) return;

                    try {

                        await navigator.share({
                            title: datos.name,
                            url: datos.qr_url
                        });

                    } catch (error) {

                        if (error.name !== "AbortError") {

                            mostrarEstado(
                                "No se pudo abrir el menú para compartir. Puedes copiar el enlace.",
                                true
                            );
                        }
                    }
                });

            // IMPRIMIR ETIQUETAS

            $popup.find(".js-panel-imprimir")
                .on("click", async function() {

                    if (!datos || preparando) return;

                    const copias = Number(
                        $popup.find("#prodCopiasEtiqueta").val()
                    );

                    if (
                        !Number.isInteger(copias) ||
                        copias < 1 ||
                        copias > 50
                    ) {

                        mostrarEstado(
                            "Selecciona entre 1 y 50 etiquetas.",
                            true
                        );

                        return;
                    }

                    preparando = true;

                    const $boton = $(this)
                        .prop("disabled", true);

                    try {

                        mostrarEstado(
                            "Preparando etiquetas..."
                        );

                        await imprimirEtiquetasProducto(
                            datos,
                            copias,
                            vigente
                        );

                        mostrarEstado(
                            "Verifica el tamaño del papel y la escala de impresión."
                        );

                    } catch (error) {

                        mostrarEstado(
                            error.message ||
                            "No fue posible preparar la impresión.",
                            true
                        );

                    } finally {

                        preparando = false;

                        if (vigente()) {

                            $boton.prop("disabled", false);
                        }
                    }
                });

            cambiarVista(vista);
        },

        willClose: function() {

            cerrado = true;

            solicitud?.abort();
        },

        didClose: function() {

            if (vistaProductosValida(peticion, "listado")) {

                $("#tablaProductos .prod-nombre[data-id='" + id + "']")
                    .trigger("focus");
            }
        }

    });
}

async function imprimirEtiquetasProducto(
    datos,
    copias,
    vigente
) {

    if (
        !esImagenQRProducto(datos?.qr_data_uri) ||
        !Number.isInteger(copias) ||
        copias < 1 ||
        copias > 50
    ) {

        throw new Error(
            "Los datos de la etiqueta no son válidos."
        );
    }

    const esc = valor => $("<div>")
        .text(valor ?? "")
        .html();

    const etiqueta = `

        <section class="etiqueta">

            <img src="${datos.qr_data_uri}"
                 alt="Código QR">

            <div class="info">

                <strong>
                    ${esc(datos.name)}
                </strong>

                <small>
                    ${esc(datos.code || "Sin código interno")}
                </small>

                <span>
                    Escanea para consultar
                </span>

            </div>

        </section>

    `;

    $("#iframeImpresionEtiquetaProducto").remove();

    const iframe = document.createElement("iframe");

    iframe.id = "iframeImpresionEtiquetaProducto";

    iframe.title = "Impresión de etiquetas";

    iframe.setAttribute("aria-hidden", "true");

    Object.assign(iframe.style, {
        position: "fixed",
        left: "-10000px",
        top: "0",
        width: "60mm",
        height: "40mm",
        border: "0"
    });

    try {

        await new Promise(function(resolve, reject) {

            const tiempo = setTimeout(function() {

                reject(
                    new Error("No se pudo cargar la etiqueta.")
                );

            }, 10000);

            iframe.onload = function() {

                clearTimeout(tiempo);
                resolve();
            };

            iframe.onerror = function() {

                clearTimeout(tiempo);

                reject(
                    new Error(
                        "No se pudo preparar la impresión."
                    )
                );
            };

            iframe.srcdoc = `

                <!DOCTYPE html>

                <html lang="es">

                <head>

                    <meta charset="UTF-8">

                    <title>Etiquetas SM Corp</title>

                    <style>

                        @page {
                            size: 60mm 40mm;
                            margin: 0;
                        }

                        * {
                            box-sizing: border-box;
                        }

                        html, body {
                            margin: 0;
                            padding: 0;
                            font-family: Arial, sans-serif;
                            color: #000;
                            background: #fff;
                        }

                        .etiqueta {
                            width: 60mm;
                            height: 40mm;
                            padding: 2mm;
                            display: grid;
                            grid-template-columns: 32mm minmax(0, 1fr);
                            gap: 1mm;
                            align-items: center;
                            overflow: hidden;
                            break-after: page;
                            page-break-after: always;
                        }

                        .etiqueta:last-child {
                            break-after: auto;
                            page-break-after: auto;
                        }

                        img {
                            width: 32mm;
                            height: 32mm;
                            object-fit: contain;
                            image-rendering: pixelated;
                        }

                        .info {
                            overflow-wrap: anywhere;
                            min-width: 0;
                        }

                        .info strong,
                        .info small {
                            display: -webkit-box;
                            -webkit-box-orient: vertical;
                            overflow: hidden;
                        }

                        .info strong {
                            font-size: 8pt;
                            line-height: 1.2;
                            -webkit-line-clamp: 4;
                        }

                        .info small {
                            font-size: 7pt;
                            margin-top: 1mm;
                            -webkit-line-clamp: 2;
                        }

                        .info span {
                            display: block;
                            font-size: 6pt;
                            margin-top: 2mm;
                        }

                    </style>

                </head>

                <body>

                    ${etiqueta.repeat(copias)}

                </body>

                </html>

            `;

            document.body.appendChild(iframe);

        });

        // COMPROBAR QUE TODAS LAS IMÁGENES ESTÁN LISTAS

        const imagenes = Array.from(

            iframe.contentDocument.querySelectorAll(
                ".etiqueta img"
            )

        );

        if (
            imagenes.length !== copias ||
            imagenes.some(
                img => !img.complete || !img.naturalWidth
            )
        ) {

            throw new Error(
                "No se pudo cargar la imagen QR."
            );
        }

        // NO ABRIR LA IMPRESIÓN SI SE CERRÓ EL MODAL

        if (!vigente()) {

            iframe.remove();

            return;
        }

        const ventana = iframe.contentWindow;

        ventana.addEventListener(
            "afterprint",
            function() {
                iframe.remove();
            },
            {
                once: true
            }
        );

        ventana.focus();
        ventana.print();

    } catch (error) {

        iframe.remove();

        throw error;
    }
}

function limpiarMenusProductos() {

    $("#tablaProductos [data-bs-toggle='dropdown']").each(function() {

        const instancia = bootstrap.Dropdown.getInstance(this);

        if (instancia) {

            instancia.hide();
            instancia.dispose();
        }
    });
}


function pintarPaginacionProductos(datos) {

    const p = estadoProductos;

    const total = Number(datos.total) || 0;

    const limite = Number(datos.limite) || 25;

    const inicio = total

        ? ((p.pagina - 1) * limite) + 1

        : 0;

    const fin = Math.min(

        p.pagina * limite,

        total

    );

    $("#productosConteo").text(

        total.toLocaleString("es-MX") +

        (total === 1

            ? " producto encontrado"

            : " productos encontrados")

    );

    $("#productosPaginaInfo").text(

        "Mostrando " + inicio + "–" + fin +

        " de " + total

    );

    const $nav = $("#productosPaginacion").empty();

    const $ul = $("<ul>", {

        class: "pagination pagination-sm mb-0"

    });

    function agregar(numero, texto, deshabilitado, activo) {

        const $btn = $("<button>", {

            type: "button",

            class: "page-link js-prod-pagina",

            text: texto,

            disabled: deshabilitado || activo

        }).attr("data-pagina", numero);

        if (activo) {

            $btn.attr("aria-current", "page");

        }

        $ul.append(

            $("<li>", {

                class: "page-item" +

                    (activo ? " active" : "") +

                    (deshabilitado ? " disabled" : "")

            }).append($btn)

        );

    }

    agregar(

        p.pagina - 1,

        "‹",

        p.pagina <= 1,

        false

    );

    for (

        let i = Math.max(1, p.pagina - 2);

        i <= Math.min(p.paginas, p.pagina + 2);

        i++

    ) {

        agregar(i, String(i), false, i === p.pagina);

    }

    agregar(

        p.pagina + 1,

        "›",

        p.pagina >= p.paginas,

        false

    );

    $nav.append($ul);

}


function actualizarFiltrosProductos() {

    const f = estadoProductos.filtros;

    $("#modalProductos .js-prod-filtro").each(function() {

        const tipo = $(this).attr("data-tipo");

        const activo =

            (tipo === "ESPECIAL" ? "PRODUCTO" : tipo) === f.tipo &&

            $(this).attr("data-modo") === f.modo;

        $(this)

            .toggleClass("active", activo)

            .attr("aria-pressed", activo ? "true" : "false");

    });

}


function obtenerFiltrosProductos() {

    const f = estadoProductos.filtros;

    f.buscar = String(

        $("#productosBuscar").val() || ""

    ).trim();

    f.clasificacion = String(

        $("#productosClasificacion").val() || ""

    );

}

function campoProducto(
    nombre,
    etiqueta,
    tipo = "text",
    columna = "col-md-6",
    atributos = ""
) {

    return `

        <div class="${columna}">

            <label class="form-label"
                   for="prod_${nombre}">

                ${etiqueta}

            </label>

            <input type="${tipo}"
                   class="form-control"
                   id="prod_${nombre}"
                   name="${nombre}"
                   ${atributos}>

        </div>

    `;

}


function selectProducto(
    nombre,
    etiqueta,
    columna = "col-md-6",
    atributos = ""
) {

    return `

        <div class="${columna}">

            <label class="form-label"
                   for="prod_${nombre}">

                ${etiqueta}

            </label>

            <select class="form-select"
                    name="${nombre}"
                    id="prod_${nombre}"
                    ${atributos}>
            </select>

        </div>

    `;

}


function textareaProducto(nombre, etiqueta) {

    return `

        <div class="col-12">

            <label class="form-label"
                   for="prod_${nombre}">

                ${etiqueta}

            </label>

            <textarea class="form-control"
                      name="${nombre}"
                      id="prod_${nombre}"
                      maxlength="5000"
                      rows="3">
            </textarea>

        </div>

    `;

}

async function renderFormularioProducto(id = 0) {

    const p = estadoProductos;

    if (!p.abierto || p.guardando) return;

    cancelarConsultaBarcodeProducto();

    p.vista = "formulario";

    p.modificado = false;

    p.resultadoIncierto = false;

    p.producto = null;

    p.material = null;

    p.presentaciones = [];
    p.adquisiciones = [];

    p.inicial = null;

    limpiarMenusProductos();

    const peticion = ++p.peticion;

    $("#tituloModalProductos").text(

        id > 0 ? "Editar producto" : "Nuevo producto"

    );

    $("#descripcionModalProductos").text(

        "Configura la información comercial del artículo."

    );

    $("#contenidoModalProductos").html(`

        <div class="prod-estado">

            <span class="spinner-border text-success mb-3"></span>

            <p>Preparando formulario...</p>

        </div>

    `);

    try {

        const peticiones = [

            apiProductos("getCatalogosProductos")

        ];

        if (id > 0) {

            peticiones.push(

                apiProductos("getProducto", {id: id})

            );

        }

        const respuestas = await Promise.all(peticiones);

        if (!vistaProductosValida(peticion, "formulario")) return;

        respuestas.forEach(function(r) {

            if (r.status !== "ok") {

                throw new Error(r.answer);

            }

        });

        p.catalogos = respuestas[0].results;

        if (id > 0) {

            const datos = respuestas[1].results;

            if (!datos?.producto) {

                throw new Error(
                    "No se recibió la información del producto."
                );

            }

            p.producto = datos.producto;

            p.material = datos.material || null;
            p.adquisiciones = Array.isArray(datos.adquisiciones) ? datos.adquisiciones : [];

            p.presentaciones = Array.isArray(datos.presentaciones)

                ? datos.presentaciones

                : [];

        }

        pintarFormularioProducto();


        cargarCatalogosProductosFormulario();

        cargarProductoFormulario();
        aplicarCategoriaProducto(false);

        actualizarInterfazProductos();

        actualizarResumenProductos();
        actualizarImagenProducto();

        p.inicial = obtenerDatosFormularioProducto();

        p.modificado = false;

        pintarConfiguracionMaterial();
        pintarHistorialAdquisicionesProducto();

        $("#contenidoModalProductos").scrollTop(0);

    } catch (error) {

        if (!vistaProductosValida(peticion, "formulario")) return;

        const $contenido = $("#contenidoModalProductos").empty();

        $contenido.append(

            $("<div>", {

                class: "prod-estado"

            }).append(

                $("<p>", {

                    text: errorApiProductos(error)

                }),

                $("<button>", {

                    type: "button",

                    class: "btn btn-outline-success js-prod-volver",

                    text: "Volver al catálogo"

                })

            )

        );

    }

}

function pintarFormularioProducto() {

    $("#contenidoModalProductos").html(`

        <div class="prod-cabecera mb-3">

            <button type="button"
                    class="btn prod-btn-texto js-prod-volver">

                <i class="bi bi-arrow-left"></i>
                Volver al catálogo

            </button>

            <div class="nav nav-pills prod-pills prod-pills-tipo">
    <button type="button" class="nav-link js-prod-tipo" data-tipo="PRODUCTO">
        <i class="bi bi-box-seam"></i> Producto
    </button>

    <button type="button" class="nav-link js-prod-tipo" data-tipo="ESPECIAL">
        <i class="bi bi-layers"></i> Producto especial
    </button>

    <button type="button" class="nav-link js-prod-tipo" data-tipo="SERVICIO">
        <i class="bi bi-briefcase"></i> Servicio
    </button>
</div>

        </div>

        <form id="formProducto" novalidate>

            <input type="hidden"
                   name="tipo_producto"
                   value="PRODUCTO">

                    <section id="prodRegistroInteligente"
             class="prod-registro-inteligente mb-3">

        <div class="prod-registro-info">

            <span class="prod-registro-icono">

                <i class="bi bi-upc-scan"></i>

            </span>

            <div>

                <h3>Registro inteligente</h3>

                <p>
                    Escanea el código de barras y completa
                    automáticamente la información disponible
                    del producto.
                </p>

            </div>

        </div>

        <button type="button"
                id="btnEscanearProductoCompleto"
                class="btn btn-success prod-btn">

            <i class="bi bi-upc-scan"></i>

            Escanear producto

        </button>

    </section>


            <div class="row g-3">

                <div class="col-lg-8">


                    <!-- INFORMACIÓN GENERAL -->

                    <section class="prod-panel mb-3">

                        <div class="prod-titulo mb-4">

                            <span class="prod-icono">
                                <i class="bi bi-info-circle"></i>
                            </span>

                            <div>

                                <h3>Información general</h3>

                                <p>
                                    Identifica el artículo dentro del catálogo.
                                </p>

                            </div>

                        </div>

                        <div class="row g-3">

                        <!-- FOTOGRAFÍA DEL PRODUCTO -->

<div class="col-12">

    <label class="form-label">
        Imagen del producto
        <small class="text-secondary">(opcional)</small>
    </label>

    <input type="hidden"
           name="imagen_nueva"
           id="prodImagenNueva"
           value="">

    <input type="hidden"
           name="imagen_quitar"
           id="prodImagenQuitar"
           value="0">

    <input type="file"
           id="prodImagenArchivo"
           accept="image/*"
           class="d-none">

    <input type="file"
           id="prodImagenCamara"
           accept="image/*"
           capture="environment"
           class="d-none">

    <div class="prod-imagen-editor">

        <div class="prod-imagen-preview">

            <img id="prodImagenPreview"
                 alt="Fotografía del producto"
                 class="d-none">

            <div id="prodImagenVacia"
                 class="prod-imagen-vacia">

                <i class="bi bi-image"></i>

                <span>Sin imagen</span>

            </div>

        </div>

        <div class="prod-imagen-informacion">

            <strong id="prodImagenTitulo">
                Agrega una fotografía
            </strong>

            <p id="prodImagenDescripcion">
                Escanea el producto, selecciona una imagen
                o toma una fotografía.
            </p>

            <div class="prod-imagen-acciones">

                <button type="button"
                        id="btnSeleccionarImagenProducto"
                        class="btn btn-outline-success">

                    <i class="bi bi-upload"></i>

                    <span>Seleccionar imagen</span>

                </button>

                <button type="button"
                        id="btnFotografiarProducto"
                        class="btn btn-outline-success">

                    <i class="bi bi-camera"></i>

                    <span>Cámara</span>

                </button>

                <button type="button"
                        id="btnQuitarImagenProducto"
                        class="btn prod-imagen-quitar d-none">

                    <i class="bi bi-trash3"></i>

                    Quitar

                </button>

            </div>

            <small id="prodImagenEstado"
                   role="status"
                   aria-live="polite"
                   class="prod-imagen-estado">
            </small>

        </div>

    </div>

</div>

                            ${campoProducto(
                                "name",
                                "Nombre del artículo *",
                                "text",
                                "col-12",
                                'required maxlength="100" autocomplete="off" placeholder="Ej. Cemento gris Cruz Azul 50 kg"'
                            )}

                            ${campoProducto(
                                "code",
                                "Código interno",
                                "text",
                                "col-md-6",
                                'maxlength="100" autocomplete="off"'
                            )}

                            <div class="col-md-6">

    <label for="prod_barcode"
           class="form-label">

        Código de barras

    </label>

    <div class="input-group prod-barcode-group">

        <input type="text"
               class="form-control"
               id="prod_barcode"
               name="barcode"
               maxlength="50"
               autocomplete="off"
               autocapitalize="off"
               spellcheck="false"
               placeholder="Escanea o escribe">

        <button type="button"
                id="btnEscanearBarcodeProducto"
                class="btn prod-barcode-btn js-prod-lector"
                title="Escanear código de barras"
                aria-label="Escanear código de barras">

            <i class="bi bi-upc-scan"></i>

        </button>

        <button type="button"
                id="btnConsultarBarcodeProducto"
                class="btn prod-barcode-btn js-prod-lector"
                title="Buscar información del producto"
                aria-label="Buscar información del producto">

            <i class="bi bi-search"></i>

        </button>

    </div>

    <div id="prodEstadoBarcode"
         class="prod-barcode-estado d-none"
         role="status"
         aria-live="polite">
    </div>

</div>

                            ${selectProducto("categoria_id", "Categoría del producto *", "col-md-6")}

<input type="hidden" name="classification" id="prod_classification">

<div class="col-12 d-none" id="prodPresentacionesCategoria">
    <div class="border rounded-3 p-3 bg-light">
        <strong class="small text-success">
            <i class="bi bi-layers me-1"></i>Presentaciones disponibles
        </strong>
        <div id="prodPresentacionesPermitidas" class="d-flex flex-wrap gap-2 mt-2"></div>
    </div>
</div>

                            ${campoProducto(
                                "brand",
                                "Marca",
                                "text",
                                "col-md-6",
                                'maxlength="50"'
                            )}

                            ${selectProducto(
                                "unit",
                                "Unidad de medida *",
                                "col-md-6",
                                "required"
                            )}

                            ${campoProducto(
                                "presentation",
                                "Presentación comercial",
                                "text",
                                "col-md-6 js-prod-fisico",
                                'maxlength="100" placeholder="Ej. Bulto de 50 kg"'
                            )}

                        </div>


                        <!-- CONFIGURACIÓN COMERCIAL -->

                        <div id="prodModalidadBox" class="d-none">

                            <label class="form-label">
                                Configuración comercial
                            </label>

                            <div class="prod-opciones">

                                <label class="prod-opcion">

                                    <input type="radio"
                                           name="modo_precio"
                                           value="NORMAL"
                                           checked>

                                    <i class="bi bi-tag"></i>

                                    <span>

                                        <strong>Precio normal</strong>

                                        <small>
                                            Precio por unidad y listas
                                            comerciales.
                                        </small>

                                    </span>

                                </label>

                                <label class="prod-opcion">

                                    <input type="radio"
                                           name="modo_precio"
                                           value="ESPECIAL">

                                    <i class="bi bi-truck"></i>

                                    <span>

                                        <strong>Material especial</strong>

                                        <small>
                                            Presentaciones y precios
                                            según lugar de entrega.
                                        </small>

                                    </span>

                                </label>

                            </div>

                        </div>

                    </section>



                   ${htmlCosteoProducto()}

<!-- PRECIOS -->

<details class="prod-panel prod-detalle mb-3" id="prodPreciosBox" open>
    <summary>
        <span>
            <i class="bi bi-tags"></i>
            <span id="prodTituloPrecios">Precios de venta</span>
        </span>
    </summary>

    <div class="prod-detalle-body">

                        <div class="prod-titulo mb-4">

                            <span class="prod-icono">
                                <i class="bi bi-tags"></i>
                            </span>

                            <div>

                                <h3>Precios de venta</h3>

                                <p id="prodAyudaPrecios">

                                    Define los precios del producto.

                                </p>

                            </div>

                        </div>

                        <div class="row g-3">

                            ${campoProducto(
                                "purchase_price",
                                "Costo de compra ($)",
                                "number",
                                "col-md-6",
                                'min="0" max="99999999.99" step="0.01" placeholder="0.00"'
                            )}

                            ${campoProducto(
                                "competitor_price",
                                "Precio de competencia ($)",
                                "number",
                                "col-md-6",
                                'min="0" max="99999999.99" step="0.01" placeholder="Opcional"'
                            )}

                                                        <fieldset class="col-12">

                                <legend class="form-label fs-6 fw-semibold mb-2">
                                    Método de cálculo de ganancia
                                </legend>

                                <ul class="nav nav-pills nav-justified gap-2"
                                    id="prodTipoMargen"
                                    style="--bs-nav-pills-link-active-bg: #0b6d55;
                                           --bs-nav-link-color: #0b6d55;">

                                    <li class="nav-item">

                                        <input type="radio"
                                               class="btn-check"
                                               name="tipo_margen"
                                               id="prod_margen_costo"
                                               value="COSTO"
                                               autocomplete="off"
                                               checked>

                                        <label class="nav-link btn border w-100 active"
                                               for="prod_margen_costo">

                                            <i class="bi bi-box-seam me-1"></i>
                                            Sobre el costo

                                        </label>

                                    </li>

                                    <li class="nav-item">

                                        <input type="radio"
                                               class="btn-check"
                                               name="tipo_margen"
                                               id="prod_margen_venta"
                                               value="VENTA"
                                               autocomplete="off">

                                        <label class="nav-link btn border w-100"
                                               for="prod_margen_venta">

                                            <i class="bi bi-graph-up me-1"></i>
                                            Sobre la venta

                                        </label>

                                    </li>

                                </ul>

                                <small class="text-secondary d-block mt-2"
                                       id="prodAyudaMetodoMargen">
                                    El porcentaje se calcula sobre el costo de compra.
                                </small>

                            </fieldset>

                            <div class="col-12">
                                <div class="border rounded-3 p-3">

                                    <div class="row g-3 align-items-end">

                                        ${campoProducto(
                                            "precio1",
                                            "Precio público ($)",
                                            "number",
                                            "col-sm-6",
                                            'min="0" max="1000000" step="0.01" placeholder="0.00"'
                                        )}

                                        <div class="col-sm-6">
                                            <label class="form-label" for="prod_profit_margin">
                                                Margen de ganancia
                                            </label>
                                            <div class="input-group">
                                                <input type="number"
                                                       class="form-control js-prod-margen"
                                                       id="prod_profit_margin"
                                                       step="0.01"
                                                       inputmode="decimal"
                                                       placeholder="0.00">
                                                <span class="input-group-text">%</span>
                                            </div>
                                        </div>

                                    </div>

                                    <div class="d-flex justify-content-between align-items-center
                                                border-top mt-3 pt-3">
                                        <small class="text-secondary">
                                            Ganancia por unidad
                                        </small>
                                        <strong id="prodGananciaPublico">—</strong>
                                    </div>

                                </div>
                            </div>

                            <div class="col-12">
                                <div class="border rounded-3 p-3">

                                    <div class="row g-3 align-items-end">

                                        ${campoProducto(
                                            "min_price",
                                            "Precio mínimo ($)",
                                            "number",
                                            "col-sm-6",
                                            'min="0" max="99999999.99" step="0.01" placeholder="Opcional"'
                                        )}

                                        <div class="col-sm-6">
                                            <label class="form-label" for="prod_min_profit_margin">
                                                Margen mínimo
                                            </label>
                                            <div class="input-group">
                                                <input type="number"
                                                       class="form-control js-prod-margen"
                                                       id="prod_min_profit_margin"
                                                       step="0.01"
                                                       inputmode="decimal"
                                                       placeholder="Opcional">
                                                <span class="input-group-text">%</span>
                                            </div>
                                        </div>

                                    </div>

                                    <div class="d-flex justify-content-between align-items-center
                                                border-top mt-3 pt-3">
                                        <small class="text-secondary">
                                            Ganancia mínima por unidad
                                        </small>
                                        <strong id="prodGananciaMinimo">—</strong>
                                    </div>

                                    <small class="text-danger d-none mt-2"
                                           id="prodAvisoMinimo">
                                        El precio mínimo no puede superar el precio público.
                                    </small>

                                </div>
                            </div>

                            <div class="col-12">
                                <small class="text-secondary">
                                    <i class="bi bi-info-circle me-1"></i>
                                    Modifica el precio o el margen para calcular
                                    automáticamente el otro valor.
                                </small>
                            </div>

                        </div>

                        <div class="prod-switch mt-3"
                             id="prodVariableBox">

                            <div class="form-check form-switch">

                                <input type="checkbox"
                                       class="form-check-input"
                                       id="prod_precio_variable"
                                       name="precio_variable"
                                       value="1">

                                <label class="form-check-label fw-semibold"
                                       for="prod_precio_variable">

                                    Precio variable

                                </label>

                            </div>

                            <small>
                                Permite configurar un artículo sin
                                precio público fijo.
                            </small>

                        </div>

                        <details class="prod-detalle mt-3"
                                 id="prodDetallePrecios">

                            <summary>

                                <span>

                                    <i class="bi bi-list-ul"></i>
                                    Listas adicionales de precios

                                </span>

                                <small id="prodConteoPrecios"></small>

                            </summary>

                            <div class="prod-detalle-body">

                                <p class="small text-secondary">

                                    Configura los precios para mayoristas
                                    y otros tipos de clientes. La cantidad
                                    mínima es opcional.

                                </p>

                                <div class="table-responsive">

                                    <table class="table prod-tabla-precios mb-0">

                                        <thead>

                                            <tr>
                                                <th>Lista</th>
                                                <th>Precio ($)</th>
                                                <th>Desde</th>
                                            </tr>

                                        </thead>

                                        <tbody id="prodListasPrecios">
                                        </tbody>

                                    </table>

                                </div>

                            </div>

                          </details>
                    </div>
                    </details>


                    <!-- INVENTARIO -->

                    <details class="prod-panel prod-detalle mb-3"
                             id="prodInventarioBox">

                        <summary>

                            <span>

                                <i class="bi bi-boxes"></i>
                                Control de inventario

                            </span>

                        </summary>

                        <div class="prod-detalle-body">

                            <div class="row g-3">

                                <div class="col-12">

                                    <label for="prodStock"
                                           class="form-label">

                                        Existencias actuales

                                    </label>

                                    <input type="text"
                                           id="prodStock"
                                           class="form-control"
                                           readonly>

                                    <small class="text-secondary">

                                        Campo de consulta. No modifica
                                        las existencias.

                                    </small>

                                </div>

                                ${campoProducto(
                                    "min_stock",
                                    "Stock mínimo",
                                    "number",
                                    "col-md-6",
                                    'min="0" max="2147483647" step="1"'
                                )}

                                ${campoProducto(
                                    "max_stock",
                                    "Stock máximo",
                                    "number",
                                    "col-md-6",
                                    'min="0" max="2147483647" step="1"'
                                )}

                            </div>

                        </div>

                    </details>


                    <!-- INFORMACIÓN ADICIONAL -->

                    <details class="prod-panel prod-detalle mb-3">

                        <summary>

                            <span>

                                <i class="bi bi-card-text"></i>
                                Información adicional

                            </span>

                        </summary>

                        <div class="prod-detalle-body">

                            <div class="row g-3">

                                ${campoProducto(
                                    "content",
                                    "Contenido",
                                    "text",
                                    "col-12",
                                    'maxlength="100"'
                                )}

                                ${textareaProducto(
                                    "description",
                                    "Descripción"
                                )}

                                ${textareaProducto(
                                    "ficha_tecnica",
                                    "Ficha técnica"
                                )}

                            </div>

                        </div>

                    </details>


                    <!-- INFORMACIÓN FISCAL -->

                    <details class="prod-panel prod-detalle mb-3">

                        <summary>

                            <span>

                                <i class="bi bi-receipt"></i>
                                Información fiscal

                            </span>

                        </summary>

                        <div class="prod-detalle-body">

                            <div class="row g-3">

                                ${campoProducto(
                                    "clave_prod_serv_sat",
                                    "Clave producto/servicio SAT",
                                    "text",
                                    "col-md-6",
                                    'maxlength="8" pattern="[0-9]{8}" inputmode="numeric"'
                                )}

                                ${campoProducto(
                                    "clave_unidad_sat",
                                    "Clave de unidad SAT",
                                    "text",
                                    "col-md-6",
                                    'maxlength="3" placeholder="Ej. H87"'
                                )}

                                ${campoProducto(
                                    "objeto_impuesto_sat",
                                    "Objeto de impuesto SAT",
                                    "text",
                                    "col-md-6",
                                    'maxlength="2" pattern="[0-9]{2}"'
                                )}

                                ${selectProducto(
                                    "precios_incluyen_impuestos",
                                    "Precios incluyen impuestos"
                                )}

                                ${selectProducto(
                                    "tipo_iva",
                                    "Tipo de IVA"
                                )}

                                ${campoProducto(
                                    "tasa_iva",
                                    "Tasa de IVA (%)",
                                    "number",
                                    "col-md-6 prod-iva-tasa",
                                    'min="0" max="100" step="0.0001" placeholder="Ej. 16"'
                                )}

                                ${selectProducto(
                                    "tipo_ieps",
                                    "Tipo de IEPS"
                                )}

                                ${campoProducto(
                                    "valor_ieps",
                                    "Valor de IEPS",
                                    "number",
                                    "col-md-6 prod-ieps-valor",
                                    'min="0" max="999999.999999" step="0.000001"'
                                )}

                            </div>

                            <small class="text-secondary d-block mt-3">

                                Información fiscal del catálogo.
                                El cálculo fiscal en ventas se integrará
                                posteriormente.

                            </small>

                        </div>

                    </details>


                    <!-- GARANTÍA -->

                    <details class="prod-panel prod-detalle mb-3">

                        <summary>

                            <span>

                                <i class="bi bi-shield-check"></i>
                                Garantía

                            </span>

                        </summary>

                        <div class="prod-detalle-body">

                            <div class="row g-3">

                                ${campoProducto(
                                    "dias_garantia",
                                    "Días de garantía",
                                    "number",
                                    "col-md-6",
                                    'min="0" max="36500" step="1"'
                                )}

                                ${textareaProducto(
                                    "terminos_garantia",
                                    "Términos y condiciones"
                                )}

                            </div>

                        </div>

                    </details>

                </div>


                <!-- RESUMEN COMERCIAL -->

                <div class="col-lg-4">

                    <aside class="prod-panel prod-resumen">

                        <div class="prod-titulo mb-3">

                            <span class="prod-icono">
                                <i class="bi bi-clipboard-check"></i>
                            </span>

                            <div>

                                <h3>Resumen comercial</h3>

                                <p>Vista previa del artículo.</p>

                            </div>

                        </div>

                        <div class="prod-resumen-identidad">

                            <img id="prodResumenImagen"
                                 class="prod-resumen-foto d-none"
                                 alt="Fotografía del artículo">

                            <span id="prodResumenImagenVacia"
                                  class="prod-resumen-icono">

                                <i id="prodResumenIcono"
                                   class="bi bi-box-seam">
                                </i>

                            </span>

                            <strong id="prodResumenNombre">
                                Nuevo producto
                            </strong>

                            <small id="prodResumenClasificacion">
                                Sin clasificación
                            </small>

                        </div>

                        <div class="prod-resumen-precio">

                            <small id="prodResumenEtiqueta">
                                Precio público
                            </small>

                            <strong id="prodResumenPrecio">
                                Sin configurar
                            </strong>

                            <small id="prodResumenUnidad"></small>

                        </div>

                        <div class="prod-resumen-fila">

                            <span>Modalidad</span>

                            <strong id="prodResumenModo">Normal</strong>

                        </div>

                        <div class="prod-resumen-fila">

                            <span>Listas adicionales</span>

                            <strong id="prodResumenListas">0</strong>

                        </div>

                        <div class="prod-resumen-fila">

                            <span>Precio − costo</span>

                            <strong id="prodResumenUtilidad">—</strong>

                        </div>

                        <small class="text-secondary">

                            Diferencia orientativa antes de otros
                            gastos e impuestos.

                        </small>

                        <button type="submit"
                                id="btnGuardarProducto"
                                class="btn btn-success prod-btn w-100 mt-4">

                            <i class="bi bi-check-circle"></i>

                            <span>Guardar producto</span>

                        </button>

                        <button type="button"
                                class="btn prod-btn-texto w-100 mt-2 js-prod-volver">

                            Cancelar

                        </button>

                        <div id="prodEstadoGuardado"
                             class="small text-secondary text-center mt-3"
                             aria-live="polite">

                            Los cambios se guardarán al confirmar.

                        </div>

                    </aside>

                </div>

            </div>

        </form>


        <!-- CONFIGURACIÓN COMERCIAL INDEPENDIENTE -->

        <section class="prod-panel mt-3 d-none"
                 id="prodMaterialBox">

            <div class="prod-titulo mb-3">

                <span class="prod-icono">
                    <i class="bi bi-layers"></i>
                </span>

                <div>

                    <h3>Costos y precios del material</h3>

<p>
    Calcula el costo de adquisición y los precios de venta.
</p>

                </div>

            </div>

            <div id="prodConfiguracionMaterial"></div>

        </section>

    `);

}

function cargarCatalogosProductosFormulario() {

    const c = estadoProductos.catalogos;


    // UNIDADES DE MEDIDA

    const $unidad = $("#prod_unit").empty();

    $unidad.append(

        new Option("Selecciona una unidad", "")

    );

    Object.entries(c.unidades || {}).forEach(

        function([grupo, unidades]) {

            const $grupo = $("<optgroup>", {

                label: grupo

            });

            Object.entries(unidades).forEach(

                function([codigo, nombre]) {

                    $grupo.append(

                        new Option(

                            nombre + " (" + codigo + ")",

                            codigo

                        )

                    );

                }

            );

            $unidad.append($grupo);

        }

    );


    // CLASIFICACIONES

    const $categorias = $("#prod_categoria_id").empty();
$categorias.append(new Option("Selecciona una categoría", ""));

(c.categorias || []).forEach(registro => {
    $categorias.append(new Option(registro.nombre, registro.id));
});


    // IMPUESTOS

    function cargarSelect(selector, registros) {

        const $select = $(selector).empty();

        $select.append(

            new Option("Sin configurar", "")

        );

        (registros || []).forEach(function(r) {

            $select.append(

                new Option(r.nombre, r.id)

            );

        });

    }

    cargarSelect("#prod_tipo_iva", c.tipos_iva);

    cargarSelect("#prod_tipo_ieps", c.tipos_ieps);

    $("#prod_precios_incluyen_impuestos")

        .empty()

        .append(

            new Option("Sin configurar", ""),

            new Option("Sí", "1"),

            new Option("No", "0")

        );


    // LISTAS DE PRECIOS

    const $tabla = $("#prodListasPrecios").empty();

    (c.listas || []).forEach(function(lista) {

        const i = Number(lista.id);

        if (!Number.isInteger(i) || i < 2 || i > 10) return;

        $tabla.append(

            $("<tr>").append(

                $("<td>").append(

                    $("<strong>", {

                        text: lista.nombre

                    }),

                    $("<small>", {

                        class: "prod-meta",

                        text: "Precio " + i

                    })

                ),

                $("<td>").append(

                    $("<input>", {

                        class: "form-control",

                        name: "precio" + i,

                        type: "number",

                        min: "0",

                        max: "1000000",

                        step: "0.01",

                        placeholder: "0.00",

                        "aria-label": lista.nombre

                    })

                ),

                $("<td>").append(

                    $("<input>", {

                        class: "form-control",

                        name: "desde" + i,

                        type: "number",

                        min: "0",

                        max: "100000",

                        step: "0.01",

                        placeholder: "Opcional",

                        "aria-label":

                            "Cantidad mínima para " + lista.nombre

                    })

                )

            )

        );

    });

}

function cargarProductoFormulario() {

    const p = estadoProductos;

    const datos = p.producto || {
        tipo_producto: "PRODUCTO",
        modo_precio: "NORMAL",
        tipo_margen: "COSTO",
        unit: "PZA",
        precio_variable: 0,
        stock: 0,
        min_stock: 0,
        max_stock: 0,
        dias_garantia: 0
    };

    const $form = $("#formProducto");

    // UNIDADES ANTIGUAS

    if (datos.unit) {

        const existe = $("#prod_unit option")

            .filter(function() {

                return this.value === String(datos.unit);

            }).length > 0;

        if (!existe) {

            $("#prod_unit").append(

                new Option(

                    datos.unit + " (unidad existente)",

                    datos.unit

                )

            );

        }

    }


    // CARGAR CAMPOS

    $form.find("[name]").each(function() {

        const campo = this.name;

        if (!Object.prototype.hasOwnProperty.call(datos, campo)) {

            return;

        }

        const valor = datos[campo];

        if (this.type === "checkbox") {

            this.checked = Number(valor) === 1;

        } else if (this.type === "radio") {

            this.checked = String(valor) === this.value;

        } else {

            $(this).val(valor ?? "");

        }

    });

    ["min_stock", "max_stock", "dias_garantia"]

        .forEach(function(campo) {

            const $input = $("#prod_" + campo);

            if ($input.val() === "") {

                $input.val("0");

            }

        });

    $("#prodStock").val(
    String(datos.stock ?? "0")
        .replace(/(\.\d*?)0+$/, "$1")
        .replace(/\.$/, "")
);

    let adicionales = 0;

    for (let i = 2; i <= 10; i++) {

        if (Number(datos["precio" + i]) > 0) {

            adicionales++;

        }

    }

    $("#prodDetallePrecios").prop(

        "open",

        adicionales > 0

    );

    $("#btnGuardarProducto span").text(

        p.producto

            ? "Guardar cambios"

            : "Guardar producto"

    );

}

function actualizarInterfazProductos() {

    const $form = $("#formProducto");

    if (!$form.length) return;

    const tipo = $form.find(

        '[name="tipo_producto"]'

    ).val();

    const servicio = tipo === "SERVICIO";

    // REGISTRO INTELIGENTE

$("#prodRegistroInteligente").toggleClass(

    "d-none",

    servicio || Boolean(estadoProductos.producto)

);

$(".js-prod-lector").toggleClass(

    "d-none",

    servicio

);

    if (servicio) {

        $form.find(

            '[name="modo_precio"][value="NORMAL"]'

        ).prop("checked", true);

    }

    const especial = $form.find(

        '[name="modo_precio"]:checked'

    ).val() === "ESPECIAL";


    // SELECTOR PRODUCTO / SERVICIO

    $(".js-prod-tipo").each(function() {

        const seleccion = servicio ? "SERVICIO" : especial ? "ESPECIAL" : "PRODUCTO";
        const activo = $(this).attr("data-tipo") === seleccion;

        $(this)

            .toggleClass("active", activo)

            .attr("aria-pressed", activo ? "true" : "false");

    });

    $('label[for="prod_name"]').text(

        servicio

            ? "Nombre del servicio *"

            : "Nombre del producto *"

    );

    $("#prodModalidadBox").addClass("d-none");

    $(".js-prod-fisico, #prodInventarioBox")

        .toggleClass("d-none", servicio);

    $("#prodMaterialBox").toggleClass("d-none",
    !especial || !estadoProductos.producto || !estadoProductos.material
);

const $precios = $("#prodPreciosBox");

$precios.toggleClass("d-none", especial);

if ($precios.data("especial") !== especial) {
    $precios.prop("open", !especial);
    $precios.data("especial", especial);
}

$("#prodTituloPrecios").text("Precios de venta");

$("#btnGuardarProducto span").text(
    estadoProductos.guardando ? "Guardando..." :
    estadoProductos.producto ? "Guardar cambios" : "Guardar producto"
);


    // PRECIOS

    $("#prodVariableBox").toggleClass(

        "d-none",

        especial

    );

    if (especial) {

        $("#prod_precio_variable").prop("checked", false);

    }

    const variable = $("#prod_precio_variable").prop("checked");

    $("#prod_precio1").prop(

        "required",

        !especial && !variable

    );

    $('label[for="prod_precio1"]').text(

        especial

            ? "Precio público de referencia ($)"

            : variable

                ? "Precio público opcional ($)"

                : "Precio público general ($) *"

    );

    $("#prodAyudaPrecios").text(

        especial

            ? "Precio de referencia por unidad base. Las presentaciones tienen su propia configuración comercial."

            : "Define los precios comerciales del artículo."

    );


    // IVA

    const aplicaIva = $("#prod_tipo_iva").val() === "TASA";

    $(".prod-iva-tasa").toggleClass("d-none", !aplicaIva);

    $("#prod_tasa_iva")

        .prop("disabled", !aplicaIva)

        .prop("required", aplicaIva);


    // IEPS

    const ieps = $("#prod_tipo_ieps").val();

    $(".prod-ieps-valor").toggleClass("d-none", !ieps);

    $("#prod_valor_ieps")

        .prop("disabled", !ieps)

        .prop("required", Boolean(ieps));

    $('label[for="prod_valor_ieps"]').text(

        ieps === "CUOTA"

            ? "Importe de la cuota ($)"

            : "Tasa de IEPS (%)"

    );

    $("#btnGuardarProducto").prop(

        "disabled",

        estadoProductos.resultadoIncierto ||

        estadoProductos.guardando

    );

    sincronizarCosteoProducto();

}

function actualizarMargenesProducto(origen = "", evento = "") {

    const costoInput = document.getElementById("prod_purchase_price");

    if (!costoInput) return;

    const leerCentavos = input => {
        if (!input || input.value === "" || !input.validity.valid) return null;

        const valor = Number(input.value);

        return Number.isFinite(valor) && valor >= 0
            ? Math.round(valor * 100)
            : null;
    };

    const costoCapturado = leerCentavos(costoInput);
    const costo = costoCapturado > 0 ? costoCapturado : null;

    const especial = $("#formProducto [name='modo_precio']:checked")
        .val() === "ESPECIAL";

    const metodo = $("#formProducto [name='tipo_margen']:checked").val();
    const sobreCosto = metodo !== "VENTA";

    // ACTUALIZAR SELECTOR Y ETIQUETAS

    $('label[for="prod_margen_costo"]').toggleClass("active", sobreCosto);
    $('label[for="prod_margen_venta"]').toggleClass("active", !sobreCosto);

    $('label[for="prod_profit_margin"]').text(
        sobreCosto ? "Incremento sobre costo" : "Margen sobre venta"
    );

    $('label[for="prod_min_profit_margin"]').text(
        sobreCosto ? "Incremento mínimo" : "Margen mínimo"
    );

    $("#prodAyudaMetodoMargen").text(
        sobreCosto
            ? "El porcentaje se calcula sobre el costo de compra."
            : "El porcentaje se calcula sobre el precio de venta."
    );

    const campos = [
        ["prod_precio1", "prod_profit_margin", "prodGananciaPublico"],
        ["prod_min_price", "prod_min_profit_margin", "prodGananciaMinimo"]
    ];

    campos.forEach(function([precioId, margenId, gananciaId]) {

        if (origen && origen !== "prod_purchase_price" &&
            origen !== precioId && origen !== margenId) return;

        const precio = document.getElementById(precioId);
        const margen = document.getElementById(margenId);
        const $ganancia = $("#" + gananciaId);

        if (!precio || !margen) return;

        margen.readOnly = especial || costo === null;
        margen.placeholder = costo === null ? "Indica costo" : "—";

        const desdeMargen = origen === margenId && !margen.readOnly;

        // CALCULAR PRECIO A PARTIR DEL PORCENTAJE

        if (desdeMargen) {

            margen.setCustomValidity("");

            if (margen.value !== "" && margen.validity.valid) {

                const porcentaje100 = Math.round(Number(margen.value) * 100);

                const invalido =
                    !Number.isSafeInteger(porcentaje100) ||
                    Math.abs(porcentaje100) > 99999999 ||
                    (sobreCosto
                        ? porcentaje100 <= -10000
                        : porcentaje100 >= 10000);

                if (invalido) {

                    margen.setCustomValidity(
                        sobreCosto
                            ? "Indica un incremento mayor a -100% y dentro del rango permitido."
                            : "Indica un margen menor al 100% y dentro del rango permitido."
                    );

                } else {

                    const nuevoPrecio = Math.round(
                        sobreCosto
                            ? costo * (10000 + porcentaje100) / 10000
                            : costo * 10000 / (10000 - porcentaje100)
                    );

                    const maximo = Math.round(Number(precio.max) * 100);

                    if (nuevoPrecio <= 0 || nuevoPrecio > maximo) {

                        margen.setCustomValidity(
                            "El precio calculado está fuera del rango permitido."
                        );

                    } else {

                        precio.value = (nuevoPrecio / 100).toFixed(2);

                    }
                }
            }
        }

        const venta = leerCentavos(precio);

        // CALCULAR PORCENTAJE A PARTIR DEL PRECIO

        if (!desdeMargen ||
            (evento === "change" && margen.validity.valid)) {

            margen.setCustomValidity("");

            if (!especial && costo !== null && venta !== null && venta > 0) {

                const diferencia = venta - costo;
                const base = sobreCosto ? costo : venta;

                const margen100 = Math.sign(diferencia) *
                    Math.round(Math.abs(diferencia) * 10000 / base);

                margen.value = Math.abs(margen100) <= 99999999
                    ? (margen100 / 100).toFixed(2)
                    : "";

                if (Math.abs(margen100) > 99999999) {
                    margen.placeholder = "Fuera de rango";
                }

            } else {

                margen.value = "";

            }
        }

        // MOSTRAR GANANCIA EN PESOS

        const disponible = !especial && costo !== null &&
            venta !== null && venta > 0;

        const utilidad = disponible ? (venta - costo) / 100 : 0;

        $ganancia
            .text(disponible ? monedaMXN(utilidad) : "—")
            .toggleClass("text-success", disponible && utilidad >= 0)
            .toggleClass("text-danger", disponible && utilidad < 0);

    });

    const publico = leerCentavos(document.getElementById("prod_precio1"));
    const minimo = leerCentavos(document.getElementById("prod_min_price"));

    $("#prodAvisoMinimo").toggleClass(
        "d-none",
        !(publico > 0 && minimo !== null && minimo > publico)
    );

}

function actualizarResumenProductos(origen = "", evento = "") {

    const $form = $("#formProducto");

    if (!$form.length) return;

    actualizarMargenesProducto(origen, evento);

    const servicio = $form.find(

        '[name="tipo_producto"]'

    ).val() === "SERVICIO";

    const especial = $form.find(

        '[name="modo_precio"]:checked'

    ).val() === "ESPECIAL";

    const variable = $("#prod_precio_variable").prop("checked");

    $("#prodResumenNombre").text(

        $("#prod_name").val().trim() ||

        (servicio ? "Nuevo servicio" : "Nuevo producto")

    );

    $("#prodResumenClasificacion").text(

        $("#prod_classification").val().trim() ||

        "Sin clasificación"

    );

    $("#prodResumenIcono").attr(

        "class",

        servicio

            ? "bi bi-briefcase"

            : especial

                ? "bi bi-layers"

                : "bi bi-box-seam"

    );

    $("#prodResumenModo").text(

        especial ? "Material especial" : "Normal"

    );

    $("#prodResumenEtiqueta").text(

        especial ? "Precio de referencia" : "Precio público"

    );

    $("#prodResumenUnidad").text(

        $("#prod_unit").val()

            ? $("#prod_unit option:selected").text()

            : "Sin unidad asignada"

    );

    const precio = $("#prod_precio1").val();

    const costo = $("#prod_purchase_price").val();

    $("#prodResumenPrecio").text(

        precio === "" && variable

            ? "Variable"

            : precioProductos(precio)

    );

    let adicionales = 0;

    for (let i = 2; i <= 10; i++) {

        const valor = $form.find(

            '[name="precio' + i + '"]'

        ).val();

        if (Number(valor) > 0) adicionales++;

    }

    $("#prodResumenListas").text(adicionales);

    $("#prodConteoPrecios").text(

        adicionales + " configuradas"

    );

    const disponible =
        !especial &&
        Number.isFinite(Number(precio)) &&
        Number.isFinite(Number(costo)) &&
        Number(precio) > 0 &&
        Number(costo) > 0;

    if (disponible) {

        const diferencia =

            Math.round(Number(precio) * 100) -

            Math.round(Number(costo) * 100);

        $("#prodResumenUtilidad")

            .text(monedaMXN(diferencia / 100))

            .toggleClass("text-danger", diferencia < 0)

            .toggleClass("text-success", diferencia >= 0);

    } else {

        $("#prodResumenUtilidad")

            .text("—")

            .removeClass("text-danger text-success");

    }

    actualizarCosteoProducto();

}

function obtenerDatosFormularioProducto() {

    const p = estadoProductos;

    const form = document.getElementById("formProducto");

   const datos = {};
const adquisicion = {};

new FormData(form).forEach(function(valor, campo) {
    if (campo.startsWith("adq_")) {
        adquisicion[campo.substring(4)] = String(valor).trim();
    } else {
        datos[campo] = String(valor).trim();
    }
});

    datos.id = Number(p.producto?.id || 0);

    datos.version_catalogo = Number(

        p.producto?.version_catalogo || 0

    );

    datos.precio_variable =

        $("#prod_precio_variable").prop("checked") ? 1 : 0;

    if (datos.tipo_producto === "SERVICIO") {

        datos.modo_precio = "NORMAL";

        datos.min_stock = "0";

        datos.max_stock = "0";

    }

    if (datos.modo_precio === "ESPECIAL") {

        datos.precio_variable = 0;

    }

    if (datos.tipo_iva !== "TASA") {

        datos.tasa_iva = "";

    }

    if (!datos.tipo_ieps) {

        datos.valor_ieps = "";

    }

    datos.clave_unidad_sat = String(

        datos.clave_unidad_sat || ""

    ).toUpperCase();

    ["min_stock", "max_stock", "dias_garantia"]

        .forEach(function(campo) {

            datos[campo] = datos[campo] || "0";

        });

    if (!datos.categoria_id) {
    if (datos.id > 0 && !p.producto?.categoria_id) {
        delete datos.categoria_id;
    } else {
        datos.categoria_id = 0;
    }
}

const operacion = $("#adqOperacion").val();

if (datos.modo_precio === "ESPECIAL" && operacion) {
    const anterior = (p.adquisiciones || []).find(a =>
        String(a.id) === String(operacion)
    );

    datos.adquisicion = {
        ...adquisicion,
        revision_id: anterior ? Number(anterior.id) : 0,
        tipo_registro: operacion === "ACTUALIZACION" ? "ACTUALIZACION" : "VIAJE"
    };
}

    return datos;

}

function detectarCambiosProducto() {

    const p = estadoProductos;

    if (!p.inicial || !$("#formProducto").length) return;

    const actual = obtenerDatosFormularioProducto();

    const anterior = p.modificado;

    p.modificado = Object.keys(actual).some(function(campo) {

    return JSON.stringify(actual[campo] ?? "") !==
       JSON.stringify(p.inicial[campo] ?? "");

    });

    $("#prodEstadoGuardado").text(

        p.modificado

            ? "Tienes cambios sin guardar."

            : "No hay cambios pendientes."

    );

    if (anterior !== p.modificado) {

        pintarConfiguracionMaterial();

    }

}

function validarFormularioProductos() {

    const form = document.getElementById("formProducto");

    const invalido = form.querySelector(":invalid");

    if (invalido) {

        $(invalido).parents("details").prop("open", true);

        invalido.focus();

        invalido.reportValidity();

        return false;

    }

    const d = obtenerDatosFormularioProducto();

    function error(mensaje, campo) {

        alertaProductos({

            icon: "warning",

            title: "Revisa el producto",

            text: mensaje

        }).then(function() {

            const $campo = $("#formProducto").find(

                '[name="' + campo + '"]'

            );

            $campo.parents("details").prop("open", true);

            $campo.trigger("focus");

        });

        return false;

    }

    if (!d.name) {

        return error("Indica el nombre del artículo.", "name");

    }

    if (d.modo_precio === "ESPECIAL") {
    const nuevo = !estadoProductos.producto ||
    estadoProductos.producto.modo_precio !== "ESPECIAL" ||
    !estadoProductos.material;

    if (nuevo && !d.adquisicion) {
        return error("Completa el costeo inicial del material.", "adq_precio_compra");
    }

    if (d.adquisicion) {
        const a = d.adquisicion;

        if (!(Number(a.precio_compra) > 0) ||
            !(Number(a.cantidad_compra) > 0) ||
            !(Number(a.factor_compra) > 0)) {
            return error(
                "Indica un precio, cantidad comprada y equivalencia válidos.",
                "adq_precio_compra"
            );
        }
    }
}

    if (

        d.modo_precio === "NORMAL" &&

        !d.precio_variable &&

        Number(d.precio1) <= 0

    ) {

        return error(

            "Indica un precio público mayor que cero.",

            "precio1"

        );

    }

    if (

        d.modo_precio === "ESPECIAL" &&

        !["KG", "M3", "PZA"].includes(d.unit)

    ) {

        return error(

            "Utiliza KG, M3 o PZA como unidad base del material.",

            "unit"

        );

    }

    if (

        Number(d.max_stock) > 0 &&

        Number(d.min_stock) > Number(d.max_stock)

    ) {

        return error(

            "El stock mínimo no puede superar el máximo.",

            "min_stock"

        );

    }

    if (

        d.modo_precio === "NORMAL" &&

        Number(d.precio1) > 0 &&

        Number(d.min_price) > Number(d.precio1)

    ) {

        return error(

            "El precio mínimo no puede superar el precio público.",

            "min_price"

        );

    }

    let cantidadAnterior = 0;

    for (let i = 2; i <= 10; i++) {

        const precio = Number(d["precio" + i] || 0);

        const desde = Number(d["desde" + i] || 0);

        if (desde > 0 && precio <= 0) {

            return error(

                "Configura el precio " + i +

                " antes de establecer su cantidad mínima.",

                "precio" + i

            );

        }

        if (desde > 0) {

            if (desde <= cantidadAnterior) {

                return error(

                    "Las cantidades mínimas deben ser progresivas.",

                    "desde" + i

                );

            }

            cantidadAnterior = desde;

        }

    }

    return true;

}
function bloquearProductos(bloquear) {

    const p = estadoProductos;

    p.guardando = bloquear;

    const $modal = $("#modalProductos");

    $modal.attr("aria-busy", bloquear ? "true" : "false");

    $modal.find(":input").each(function() {

        if (bloquear) {

            $(this).data(

                "prodDisabledAnterior",

                this.disabled

            );

            this.disabled = true;

        } else {

            const anterior = $(this).data(

                "prodDisabledAnterior"

            );

            if (anterior !== undefined) {

                this.disabled = Boolean(anterior);

                $(this).removeData("prodDisabledAnterior");

            }

        }

    });

    $("#btnGuardarProducto span").text(

        bloquear

            ? "Guardando..."

            : p.producto

                ? "Guardar cambios"

                : "Guardar producto"

    );

    if (!bloquear && p.vista === "formulario") {

        actualizarInterfazProductos();

    }

}

async function guardarProductoFormulario() {

    const p = estadoProductos;

    if (p.guardando || p.resultadoIncierto) return;

    if (p.escaneando) return;

    if ($("#prodImagenNueva").data("lectura")) {

    $("#prodImagenEstado").text(
        "La fotografía todavía se está preparando."
    );

    return;

}

if (p.consultaBarcode) {

    cancelarConsultaBarcodeProducto();

    estadoBarcodeProducto("");

}

    if (!validarFormularioProductos()) return;

    const actual = obtenerDatosFormularioProducto();

    const peticion = p.peticion;

    let datos = actual;


    // EDICIÓN PARCIAL:
    // Enviar únicamente los campos que realmente cambiaron.

    if (actual.id > 0 && p.inicial) {

        datos = {

            id: actual.id,

            version_catalogo: actual.version_catalogo

        };

        Object.keys(actual).forEach(function(campo) {

            if (JSON.stringify(actual[campo] ?? "") !== JSON.stringify(p.inicial[campo] ?? "")) {

                datos[campo] = actual[campo];

            }

        });

        if (Object.keys(datos).length === 2) {

            return mensajeProductos("No hay cambios pendientes.");

        }

    }

    bloquearProductos(true);

    let resultado = null;

    let errorGuardado = null;

    try {

        const r = await apiProductos(

            "guardarProducto",

            {

                datos: JSON.stringify(datos)

            }

        );

        if (r.status !== "ok") {

            throw new Error(r.answer);

        }

        if (

            !Number.isInteger(Number(r.results?.id)) ||

            Number(r.results.id) <= 0

        ) {

            throw new Error(
                "El servidor no confirmó el ID del producto."
            );

        }

        resultado = r;

        p.modificado = false;

        p.resultadoIncierto = false;

    } catch (error) {

        errorGuardado = error;

        const status = Number(error.status || 0);

        p.resultadoIncierto =

            status === 0 || status >= 500;

    } finally {

        bloquearProductos(false);

    }

    if (!vistaProductosValida(peticion, "formulario")) return;

    if (errorGuardado) {

        $("#prodEstadoGuardado").text(

            p.resultadoIncierto

                ? "Guardado sin confirmar. Consulta el catálogo."

                : "Revisa los datos capturados."

        );

        return alertaProductos({

            icon: "warning",

            title: p.resultadoIncierto

                ? "Resultado sin confirmar"

                : "No se pudo guardar",

            text: errorApiProductos(errorGuardado) +

                (p.resultadoIncierto

                    ? " Regresa al listado y verifica el producto antes de intentar registrarlo nuevamente."

                    : "")

        });

    }

        const idGuardado = Number(resultado.results.id);
    const adquisicion = resultado.results.adquisicion;

    if (datos.adquisicion && !adquisicion) {
        p.resultadoIncierto = true;
        $("#btnGuardarProducto").prop("disabled", true);

        return alertaProductos({
            icon: "warning",
            title: "Costeo sin confirmar",
            text: "El servidor confirmó el producto, pero no confirmó el costeo. Revisa la integración PHP antes de repetir el registro."
        });
    }

    if (adquisicion) {
        await alertaProductos({
            icon: "success",
            title: "Registro guardado correctamente",
            text: adquisicion.folio + " · Revisión " + adquisicion.revision +
                (adquisicion.estado_registro === "BORRADOR"
                    ? " · Viaje pendiente"
                    : " · Precios publicados")
        });
    } else {
        mensajeProductos(resultado.answer);
    }

    if (actual.modo_precio === "ESPECIAL") {
        await renderFormularioProducto(idGuardado);
    } else {
        renderListadoProductos();
    }
}

function pintarConfiguracionMaterial() {

    const p = estadoProductos;

    const $contenedor = $("#prodConfiguracionMaterial").empty();

    if (!$contenedor.length) return;

    const especial = $("#formProducto").find(

        '[name="modo_precio"]:checked'

    ).val() === "ESPECIAL";

    if (!especial) return;

    function aviso(mensaje) {

        $contenedor.append(

            $("<div>", {

                class: "prod-aviso mb-3",

                text: mensaje

            })

        );

    }

    function boton(id, texto, icono, clase) {

        return $("<button>", {

            id: id,

            type: "button",

            class: "btn prod-btn " + clase

        }).append(

            $("<i>", {

                class: icono

            }),

            document.createTextNode(" " + texto)

        );

    }
if (!p.producto) {
    
    
    return;
}

    if (p.modificado || p.resultadoIncierto) {

        aviso(

            "Guarda los cambios del producto antes de modificar su configuración comercial."

        );

        return;

    }

    if (p.producto.modo_precio !== "ESPECIAL") {

        aviso(

            "Guarda el producto con la modalidad especial para continuar."

        );

        return;

    }

    const $acciones = $("<div>", {

        class: "d-flex flex-wrap gap-2 mt-3"

    });

    
    if (!p.material) {

        aviso(

            "Calcula el costo de adquisición para configurar automáticamente el material, sus presentaciones y precios de venta."

        );

        if (!p.producto.material_id) {

            $acciones.append(

                boton(

                    "btnCrearMaterialProducto",

                    "Configurar material",

                    "bi bi-link-45deg",

                    "btn-success"

                )

            );

        }

    } else {

        const material = p.material;

        const presentaciones = p.presentaciones;

        const disponible = Number(material.activo) === 1;

        aviso(

            disponible

                ? "Material relacionado. Revisa sus presentaciones, precios y tarifas."

                : "El material relacionado está inactivo."

        );

        const $datos = $("<div>", {

            class: "prod-material-datos"

        });

        [

            ["Material", material.nombre],

            ["Unidad base", material.unidad],

            ["Grupo de flete", material.grupo_flete],

            ["Costo base", material.costo_unitario]

        ].forEach(function([nombre, valor]) {

            $datos.append(

                $("<div>", {

                    class: "prod-resumen-fila"

                }).append(

                    $("<span>", {text: nombre}),

                    $("<strong>", {

                        text: valor ?? "—"

                    })

                )

            );

        });

        $contenedor.append($datos);

        if (presentaciones.length) {

            const $table = $("<table>", {

                class: "table prod-tabla-precios mt-3 mb-0"

            });

            $table.append(`

                <thead>

                    <tr>

                        <th>Presentación</th>

                        <th>Equivalencia</th>

                        <th>Factor comercial</th>

                    </tr>

                </thead>

            `);

            const $tbody = $("<tbody>");

            presentaciones.forEach(function(r) {

                $tbody.append(

                    $("<tr>").append(

                        $("<td>", {

                            text: r.nombre

                        }),

                        $("<td>", {

                            text:

                                r.factor_numerador + "/" +

                                r.factor_denominador + " " +

                                material.unidad

                        }),

                        $("<td>", {

                            text: r.factor_comercial ?? "1"

                        })

                    )

                );

            });

            $table.append($tbody);

            $contenedor.append(

                $("<div>", {

                    class: "table-responsive"

                }).append($table)

            );

        }

        const categoria = (p.catalogos?.categorias || []).find(c =>
    Number(c.id) === Number(p.producto.categoria_id)
);

const perfil = categoria?.perfil_presentacion;

const perfilesAutomaticos = [
    "PETREO","MAMPOSTERIA","CEMENTO","VARILLA","ALAMBRE"
];

if (disponible && perfilesAutomaticos.includes(perfil)) {

            $acciones.append(

                boton(

                    "btnGenerarPresentacionesProducto",

                    "Generar presentaciones",

                    "bi bi-layers",

                    "btn-success"

                )

            );

        }

    }

    $acciones.append(

        boton(

            "btnCosteoDesdeProductos",

            "Administrar precios y tarifas",

            "bi bi-sliders",

            "btn-outline-secondary"

        )

    );

    $contenedor.append($acciones);

}

async function crearMaterialDesdeProducto() {

    const p = estadoProductos;

    if (

        !p.producto ||

        p.material ||

        p.producto.material_id ||

        p.modificado ||

        p.guardando ||

        p.resultadoIncierto

    ) return;

    const producto = p.producto;

    const peticion = p.peticion;

    if (producto.modo_precio !== "ESPECIAL") return;

    const r = await alertaProductos({

        title: "Configurar material",

        html: `

            <div class="text-start">

                <p class="small text-secondary"
                   id="swProdMaterialNombre">
                </p>

                <label class="form-label"
                       for="swProdMaterialCodigo">

                    Código del material

                </label>

                <input id="swProdMaterialCodigo"
                       class="form-control mb-3"
                       maxlength="50">

                <label class="form-label"
                       for="swProdMaterialGrupo">

                    Grupo de flete

                </label>

                <select id="swProdMaterialGrupo"
                        class="form-select mb-3">
                </select>

                <label class="form-label"
                       for="swProdMaterialCosto">

                    Costo por unidad base ($)

                </label>

                <input type="number"
                       id="swProdMaterialCosto"
                       class="form-control mb-3"
                       min="0"
                       step="0.00000001">

                <label class="form-label"
                       for="swProdMaterialPeso">

                    Peso en kg por unidad base (opcional)

                </label>

                <input type="number"
                       id="swProdMaterialPeso"
                       class="form-control"
                       min="0.0001"
                       step="0.0001">

                <small class="text-secondary d-block mt-3">

                    El costo debe corresponder a una unidad base,
                    no al precio de una carga completa.

                </small>

            </div>

        `,

        showCancelButton: true,

        confirmButtonText: "Guardar material",

        cancelButtonText: "Cancelar",

        focusConfirm: false,

        reverseButtons: true,

        didOpen: function() {

            $("#swProdMaterialNombre").text(

                producto.name + " · Unidad: " + producto.unit

            );

            $("#swProdMaterialCodigo").val(

                "PROD-" + producto.id

            );

            const $grupo = $("#swProdMaterialGrupo").empty();

            $grupo.append(

                new Option("Selecciona un grupo", "")

            );

            (p.catalogos.grupos_flete || []).forEach(function(g) {

                if (

                    g.id === "PETREO" &&

                    producto.unit !== "M3"

                ) return;

                if (

                    g.id === "CEMENTO" &&

                    producto.unit !== "KG"

                ) return;

                if (

                    [
                        "BLOCK",
                        "BLOCK_PESADO",
                        "TABIQUE_LIGERO",
                        "LADRILLO"
                    ].includes(g.id) &&

                    producto.unit !== "PZA"

                ) return;

                $grupo.append(

                    new Option(g.nombre, g.id)

                );

            });

        },

        preConfirm: function() {

            const codigo = String(

                $("#swProdMaterialCodigo").val() || ""

            ).trim().toUpperCase();

            const grupo = $("#swProdMaterialGrupo").val();

            const costo = $("#swProdMaterialCosto").val();

            const peso = $("#swProdMaterialPeso").val();

            if (!/^[A-Z0-9_-]{2,50}$/.test(codigo)) {

                Swal.showValidationMessage(

                    "Indica un código válido."

                );

                return false;

            }

            if (!grupo) {

                Swal.showValidationMessage(

                    "Selecciona un grupo de flete."

                );

                return false;

            }

            if (!/^\d+(?:\.\d{1,8})?$/.test(costo)) {

                Swal.showValidationMessage(

                    "Indica un costo válido."

                );

                return false;

            }

            if (

                peso &&

                (
                    !/^\d+(?:\.\d{1,4})?$/.test(peso) ||

                    Number(peso) <= 0
                )

            ) {

                Swal.showValidationMessage(

                    "Revisa el peso indicado."

                );

                return false;

            }

            return {

                codigo: codigo,

                grupo_flete: grupo,

                costo_unitario: costo,

                peso_unitario_kg: peso

            };

        }

    });

    if (

        !r.isConfirmed ||

        !vistaProductosValida(peticion, "formulario") ||

        p.modificado ||

        p.guardando

    ) return;

    guardarOperacionMaterialProducto(

        "guardarCatalogoCosteo",

        {

            tipo: "material",

            id: 0,

            producto_id: producto.id,

            nombre: producto.name,

            unidad: producto.unit,

            ...r.value

        }

    );

}

async function generarPresentacionesProducto() {

    const p = estadoProductos;

    if (

        !p.material ||

        p.modificado ||

        p.guardando ||

        p.resultadoIncierto

    ) return;

    const peticion = p.peticion;

    const datos = {

        material_id: p.material.id

    };

   const categoria = (p.catalogos?.categorias || []).find(c =>
    Number(c.id) === Number(p.producto.categoria_id)
);

const perfil = categoria?.perfil_presentacion ||
    (p.material.grupo_flete === "CEMENTO" ? "CEMENTO" : "NORMAL");

if (perfil === "CEMENTO") {

        const r = await alertaProductos({

            title: "Peso del bulto",

            text: "Indica cuántos kilogramos contiene.",

            input: "number",

            inputValue: 50,

            inputAttributes: {

                min: "1",

                max: "1000",

                step: "1"

            },

            showCancelButton: true,

            confirmButtonText: "Generar",

            cancelButtonText: "Cancelar",

            inputValidator: function(v) {

                const kg = Number(v);

                if (

                    !Number.isInteger(kg) ||

                    kg < 1 ||

                    kg > 1000

                ) {

                    return "Indica un peso válido.";

                }

            }

        });

        if (!r.isConfirmed) return;

       datos.kg_bulto = Number(r.value);

} else if (perfil === "ALAMBRE") {
    const r = await alertaProductos({
        title: "Peso de la bobina",
        text: "Indica cuántos kilogramos contiene una bobina.",
        input: "number",
        inputAttributes: {min:"0.0001",max:"10000",step:"0.0001"},
        showCancelButton: true,
        confirmButtonText: "Generar presentaciones",
        cancelButtonText: "Cancelar",
        inputValidator: v => !Number.isFinite(Number(v)) || Number(v) <= 0
            || Number(v) > 10000 ? "Indica un peso válido." : undefined
    });

    if (!r.isConfirmed) return;
    datos.kg_bobina = String(r.value);

} else if (perfil === "VARILLA" && !(Number(p.material.peso_unitario_kg) > 0)) {
    return alertaProductos({
        icon: "warning",
        title: "Falta el peso de la varilla",
        text: "Configura el peso en kilogramos de una pieza para calcular su equivalencia por tonelada."
    });

} else {

        const r = await alertaProductos({

            icon: "question",

            title: "¿Generar presentaciones?",

            text: "Se agregarán las presentaciones estándar sin sobrescribir las existentes.",

            showCancelButton: true,

            confirmButtonText: "Generar",

            cancelButtonText: "Cancelar"

        });

        if (!r.isConfirmed) return;

    }

    if (

        !vistaProductosValida(peticion, "formulario") ||

        p.modificado ||

        p.guardando

    ) return;

    guardarOperacionMaterialProducto(

        "operarCosteoComercial",

        {

            operacion: "generar_presentaciones",

            datos: JSON.stringify(datos)

        }

    );

}

async function guardarOperacionMaterialProducto(action, datos) {

    const p = estadoProductos;

    if (

        p.guardando ||

        p.modificado ||

        p.resultadoIncierto ||

        !p.producto

    ) return;

    const id = p.producto.id;

    const peticion = p.peticion;

    bloquearProductos(true);

    let resultado = null;

    let errorOperacion = null;

    try {

        const r = await apiProductos(action, datos);

        if (r.status !== "ok") {

            throw new Error(r.answer);

        }

        resultado = r;

    } catch (error) {

        errorOperacion = error;

        const status = Number(error.status || 0);

        p.resultadoIncierto = status === 0 || status >= 500;

    } finally {

        bloquearProductos(false);

    }

    if (!vistaProductosValida(peticion, "formulario")) return;

    if (errorOperacion) {

        pintarConfiguracionMaterial();

        return alertaProductos({

            icon: "warning",

            title: "No se confirmó la operación",

            text: errorApiProductos(errorOperacion)

        });

    }

    mensajeProductos(resultado.answer);

    renderFormularioProducto(id);

}

async function eliminarProductoListado(producto) {

    const p = estadoProductos;

    if (!producto || p.guardando) return;

    if (Number(producto.stock) !== 0) {

        return alertaProductos({

            icon: "warning",

            title: "Producto con existencias",

            text: "Resuelve las existencias antes de eliminar el producto."

        });

    }

    const peticion = p.peticion;

    const r = await alertaProductos({

        icon: "warning",

        title: "¿Eliminar producto?",

        text: producto.name +

              " dejará de aparecer en el catálogo activo.",

        showCancelButton: true,

        confirmButtonText: "Eliminar",

        cancelButtonText: "Cancelar",

        confirmButtonColor: "#b42318",

        reverseButtons: true

    });

    if (

        !r.isConfirmed ||

        !vistaProductosValida(peticion, "listado") ||

        p.guardando

    ) return;

    bloquearProductos(true);

    let resultado = null;

    let errorEliminar = null;

    try {

        const respuesta = await apiProductos(

            "eliminarProducto",

            {

                id: producto.id,

                version_catalogo: producto.version_catalogo

            }

        );

        if (respuesta.status !== "ok") {

            throw new Error(respuesta.answer);

        }

        resultado = respuesta;

    } catch (error) {

        errorEliminar = error;

    } finally {

        bloquearProductos(false);

    }

    if (!vistaProductosValida(peticion, "listado")) return;

    consultarListadoProductos(

        $("#tablaProductos tr").length === 1

            ? Math.max(1, p.pagina - 1)

            : p.pagina

    );

    if (errorEliminar) {

        alertaProductos({

            icon: "warning",

            title: "No se pudo confirmar la eliminación",

            text: errorApiProductos(errorEliminar)

        });

    } else {

        mensajeProductos(resultado.answer);

    }

}

async function confirmarSalidaProductos() {

    const p = estadoProductos;

    if (p.guardando || p.confirmandoSalida) return false;

    if (!p.modificado && !p.resultadoIncierto) return true;

    p.confirmandoSalida = true;

    try {

        const r = await alertaProductos({

            icon: "warning",

            title: p.resultadoIncierto

                ? "Verifica el producto"

                : "¿Salir sin guardar?",

            text: p.resultadoIncierto

                ? "La última operación no fue confirmada. Consulta el catálogo antes de intentar registrarla nuevamente."

                : "Los cambios que realizaste todavía no se han guardado.",

            showCancelButton: true,

            confirmButtonText: "Salir",

            cancelButtonText: "Continuar editando",

            reverseButtons: true

        });

        return r.isConfirmed;

    } finally {

        p.confirmandoSalida = false;

    }

}

function estadoBarcodeProducto(mensaje, tipo = "info") {

    const $estado = $("#prodEstadoBarcode");

    if (!$estado.length) return;

    $estado

        .empty()

        .removeClass(
            "text-success text-danger " +
            "text-secondary text-warning"
        )

        .toggleClass("d-none", !mensaje);

    if (!mensaje) return;

    const estilos = {

        info: {

            clase: "text-secondary",

            icono: "bi bi-info-circle"

        },

        success: {

            clase: "text-success",

            icono: "bi bi-check-circle-fill"

        },

        warning: {

            clase: "text-warning",

            icono: "bi bi-exclamation-circle"

        },

        error: {

            clase: "text-danger",

            icono: "bi bi-exclamation-circle"

        },

        loading: {

            clase: "text-secondary",

            icono: "spinner-border spinner-border-sm"

        }

    };

    const estilo = estilos[tipo] || estilos.info;

    $estado.addClass(estilo.clase);

    $estado.append(

        $("<span>", {

            class: estilo.icono,

            "aria-hidden": "true"

        }),

        $("<span>", {

            text: mensaje

        })

    );

}

function cancelarConsultaBarcodeProducto() {

    const p = estadoProductos;

    const consulta = p.consultaBarcode;

    p.consultaBarcode = null;

    if (consulta?.xhr) {

        consulta.xhr.abort();

    }

}

function completarProductoDesdeBarcode(producto) {

    const campos = [

        "name",

        "brand",

        "classification",

        "presentation",

        "description"

    ];

    let completados = 0;

    campos.forEach(function(campo) {

        const valor = producto[campo];

        if (
            typeof valor !== "string" ||
            !valor.trim()
        ) return;

        const $input = $("#prod_" + campo);

        if (!$input.length) return;


        // NO SOBRESCRIBIR INFORMACIÓN DEL USUARIO

        if (String($input.val() ?? "").trim()) {

            return;

        }

        $input.val(valor);

        completados++;

    });

    // COMPLETAR FOTOGRAFÍA DEL PRODUCTO

const $imagenNueva = $("#prodImagenNueva");

if (

    producto.imagen_nueva &&

    !$imagenNueva.val() &&

    !$imagenNueva.data("lectura") &&

    !estadoProductos.producto?.image_path &&

    $("#prodImagenQuitar").val() !== "1"

) {

    if (asignarImagenProducto(
        producto.imagen_nueva,
        "UPCitemdb"
    )) {

        completados++;

    }

}


    // REUTILIZAR LA LÓGICA EXISTENTE DEL FORMULARIO

    actualizarInterfazProductos();

    actualizarResumenProductos();

    detectarCambiosProducto();

    return completados;

}

async function consultarBarcodeProducto() {

    const p = estadoProductos;

    if (
        !p.abierto ||
        p.vista !== "formulario" ||
        p.guardando ||
        p.resultadoIncierto
    ) return;

    const $form = $("#formProducto");

    if (!$form.length) return;

    if (
        $form.find('[name="tipo_producto"]').val()
        !== "PRODUCTO"
    ) return;

    const barcode = String(

        $("#prod_barcode").val() ?? ""

    ).trim();

    if (!barcode) {

        estadoBarcodeProducto(

            "Escribe o escanea un código de barras.",

            "warning"

        );

        $("#prod_barcode").trigger("focus");

        return;

    }

    if (barcode.length > 50) {

        estadoBarcodeProducto(

            "El código admite hasta 50 caracteres.",

            "warning"

        );

        return;

    }


    // EVITAR CONSULTAS SIMULTÁNEAS DEL MISMO CÓDIGO

    if (
        p.consultaBarcode &&
        p.consultaBarcode.barcode === barcode &&
        p.consultaBarcode.peticion === p.peticion
    ) return;

    cancelarConsultaBarcodeProducto();

    const peticion = p.peticion;

    const consulta = {

        barcode: barcode,

        peticion: peticion,

        xhr: null

    };

    p.consultaBarcode = consulta;

    estadoBarcodeProducto(

        "Buscando información del producto...",

        "loading"

    );

    prepararAudioEscanerCSM();

    try {

        consulta.xhr = apiProductos(

            "buscarProductoPorBarcode",

            {

                barcode: barcode,

                id: Number(p.producto?.id || 0)

            }

        );

        const respuesta = await consulta.xhr;


        // COMPROBAR QUE EL FORMULARIO SIGUE VIGENTE

        if (
            p.consultaBarcode !== consulta ||
            !vistaProductosValida(
                peticion,
                "formulario"
            ) ||
            p.guardando ||
            p.resultadoIncierto ||
            String($("#prod_barcode").val() ?? "").trim()
                !== barcode ||
            $("#formProducto [name='tipo_producto']").val()
                !== "PRODUCTO"
        ) return;

        if (respuesta.status !== "ok") {

            throw new Error(respuesta.answer);

        }

        const resultado = respuesta.results;

        if (!resultado || !resultado.estado) {

            throw new Error(
                "Respuesta de búsqueda incompatible."
            );

        }


        // PRODUCTO EXISTENTE

        if (resultado.estado === "EXISTENTE") {
            sonidoEscanerCSM("error");


            estadoBarcodeProducto(

                "Este código ya pertenece a: " +
                resultado.producto.name,

                "warning"

            );

            return;

        }


        // PRODUCTO ENCONTRADO

        if (resultado.estado === "ENCONTRADO") {

            const cantidad =
                completarProductoDesdeBarcode(

                    resultado.producto || {}

                );

            if (cantidad > 0) {

                estadoBarcodeProducto(

                    "Información encontrada. Se completaron " +
                    cantidad +
                    (cantidad === 1 ? " campo." : " campos.") +
                    " Revisa los datos antes de guardar.",

                    "success"

                );

                mensajeProductos(

                    "Información del producto recuperada."

                );

            } else {

                estadoBarcodeProducto(

                    "Producto encontrado. Se conservaron " +
                    "los datos que ya habías capturado.",

                    "success"

                );

            }

            return;

        }


        // NO ENCONTRADO, LÍMITE O CÓDIGO INTERNO
        if (resultado.estado === "NO_ENCONTRADO") {

    estadoBarcodeProducto(

        "Código capturado correctamente. " +
        "Completa manualmente la información del producto.",

        "info"

    );

    return;

}

        if ([
    "NO_ENCONTRADO",
    "NO_DISPONIBLE",
    "LIMITE"
].includes(resultado.estado)) {

    sonidoEscanerCSM("error");

}

        estadoBarcodeProducto(

            resultado.mensaje ||

            "Código capturado correctamente.",

            resultado.estado === "CODIGO_INTERNO"

                ? "info"

                : "warning"

        );

    } catch (error) {

        if (
            p.consultaBarcode !== consulta ||
            !vistaProductosValida(
                peticion,
                "formulario"
            ) ||
            p.guardando
        ) return;

        sonidoEscanerCSM("error");

        estadoBarcodeProducto(

            errorApiProductos(error),

            "error"

        );

    } finally {

        if (p.consultaBarcode === consulta) {

            p.consultaBarcode = null;

        }

    }

}

async function escanearBarcodeProducto(
    consultarInformacion = false
) {

    const p = estadoProductos;

    if (
        !p.abierto ||
        p.vista !== "formulario" ||
        p.guardando ||
        p.escaneando ||
        p.resultadoIncierto
    ) return;

    if (
        $("#formProducto [name='tipo_producto']").val()
        !== "PRODUCTO"
    ) return;

    p.escaneando = true;

    const peticion = p.peticion;

    cancelarConsultaBarcodeProducto();

    estadoBarcodeProducto("");

    try {

        const codigo = await escanearCodigoCSM({

            target: document.getElementById(
                "modalProductos"
            ),

            titulo: consultarInformacion

                ? "Escanear producto"

                : "Escanear código de barras",

            descripcion:

                "Enfoca el código de barras del producto. " +
                "La lectura se realizará automáticamente."

        });

        if (
            !codigo ||
            !vistaProductosValida(
                peticion,
                "formulario"
            ) ||
            p.guardando ||
            p.resultadoIncierto ||
            $("#formProducto [name='tipo_producto']").val()
                !== "PRODUCTO"
        ) return;

        $("#prod_barcode")

            .val(codigo)

            .trigger("input");

        if (consultarInformacion) {

            consultarBarcodeProducto();

        } else {

            estadoBarcodeProducto(

                "Código escaneado correctamente.",

                "success"

            );

        }

    } finally {

        p.escaneando = false;

    }

}


function rutaImagenProducto(valor) {

    const ruta = String(valor ?? "").trim();

    if (!ruta) return "";

    // IMÁGENES DEL CATÁLOGO COMPARTIDO

    if (/^uploads\/products\/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$/i.test(ruta)) {

        return "../backend/" + ruta;

    }

    // COMPATIBILIDAD CON IMÁGENES DEL SISTEMA CONTABLE

    if (/^uploads\/productos\/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$/i.test(ruta)) {

        return ruta;

    }

    return "";

}

function actualizarImagenProducto() {

    const p = estadoProductos;

    const $nueva = $("#prodImagenNueva");

    if (!$nueva.length) return;

    const nueva = String($nueva.val() || "");

    const quitar = $("#prodImagenQuitar").val() === "1";

    const anterior = quitar

        ? ""

        : rutaImagenProducto(p.producto?.image_path);

    const src = nueva || anterior;

    const tieneImagen = Boolean(src);

    const origen = $nueva.data("origen") || "";

    const $img = $("#prodImagenPreview, #prodResumenImagen");

    const $vacia = $("#prodImagenVacia, #prodResumenImagenVacia");

    $img.off("error.prodImagen");

    $img.toggleClass("d-none", !tieneImagen);

    $vacia.toggleClass("d-none", tieneImagen);

    if (tieneImagen) {

        $img.on("error.prodImagen", function() {

            $img.addClass("d-none");

            $vacia.removeClass("d-none");

            $("#prodImagenEstado").text(
                "No fue posible visualizar la fotografía."
            );

        });

        $img.attr("src", src);

    } else {

        $img.removeAttr("src");

    }

    $("#btnQuitarImagenProducto").toggleClass(
        "d-none",
        !tieneImagen && !p.producto?.image_path
    );

    $("#btnSeleccionarImagenProducto span").text(

        tieneImagen

            ? "Cambiar imagen"

            : "Seleccionar imagen"

    );

    $("#prodImagenTitulo").text(

        nueva && origen === "UPCitemdb"

            ? "Imagen encontrada automáticamente"

            : nueva

                ? "Nueva fotografía seleccionada"

                : anterior

                    ? "Fotografía actual"

                    : "Agrega una fotografía"

    );

    $("#prodImagenDescripcion").text(

        nueva && origen === "UPCitemdb"

            ? "Verifica que corresponda al producto."

            : nueva

                ? "La fotografía se guardará junto con el producto."

                : anterior

                    ? "Puedes reemplazarla o conservarla."

                    : "Selecciona una imagen o toma una fotografía."

    );

}

async function prepararArchivoImagenProducto(archivo) {

    if (!archivo) return null;

    if (archivo.size > 15 * 1024 * 1024) {

        throw new Error(
            "Selecciona una imagen menor a 15 MB."
        );

    }

    if (
        archivo.type &&
        !/^image\/(?:jpeg|png|webp|heic|heif)$/i.test(archivo.type)
    ) {

        throw new Error(
            "Selecciona una fotografía JPG, PNG o WEBP."
        );

    }

    const url = URL.createObjectURL(archivo);

    try {

        const imagen = await new Promise(function(resolve, reject) {

            const img = new Image();

            img.onload = function() {
                resolve(img);
            };

            img.onerror = function() {

                reject(new Error(
                    "No fue posible abrir la imagen. Prueba con formato JPG."
                ));

            };

            img.src = url;

        });

        const ancho = imagen.naturalWidth;

        const alto = imagen.naturalHeight;

        if (!ancho || !alto) {

            throw new Error("La fotografía no es válida.");

        }

        const escala = Math.min(
            1,
            1200 / Math.max(ancho, alto)
        );

        const canvas = document.createElement("canvas");

        canvas.width = Math.max(
            1,
            Math.round(ancho * escala)
        );

        canvas.height = Math.max(
            1,
            Math.round(alto * escala)
        );

        const contexto = canvas.getContext("2d");

        if (!contexto) {

            throw new Error(
                "No fue posible procesar la fotografía."
            );

        }

        contexto.fillStyle = "#ffffff";

        contexto.fillRect(
            0, 0,
            canvas.width,
            canvas.height
        );

        contexto.drawImage(
            imagen,
            0, 0,
            canvas.width,
            canvas.height
        );

        const resultado = canvas.toDataURL(
            "image/jpeg",
            0.85
        );

        if (
            !resultado.startsWith("data:image/jpeg;base64,") ||
            resultado.length > 2800000
        ) {

            throw new Error(
                "No fue posible optimizar la fotografía."
            );

        }

        return resultado;

    } finally {

        URL.revokeObjectURL(url);

    }

}

function asignarImagenProducto(imagen, origen = "MANUAL") {

    if (
        typeof imagen !== "string" ||
        imagen.length > 2800000 ||
        !imagen.startsWith("data:image/jpeg;base64,")
    ) return false;

    const $nueva = $("#prodImagenNueva");

    if (!$nueva.length) return false;

    $nueva

        .val(imagen)

        .data("origen", origen);

    $("#prodImagenQuitar").val("0");

    $("#prodImagenEstado").text("");

    actualizarImagenProducto();

    detectarCambiosProducto();

    return true;

}

async function seleccionarArchivoImagenProducto(archivo) {

    const p = estadoProductos;

    if (
        !archivo ||
        p.guardando ||
        p.resultadoIncierto ||
        !p.abierto ||
        p.vista !== "formulario"
    ) return;

    const peticion = p.peticion;

    const $nueva = $("#prodImagenNueva");

    // IDENTIFICADOR DE LA SELECCIÓN ACTUAL

    const lectura = {};

    $nueva.data("lectura", lectura);

    $("#prodImagenEstado").text(
        "Preparando fotografía..."
    );

    try {

        const imagen = await prepararArchivoImagenProducto(
            archivo
        );

        if (
            !vistaProductosValida(peticion, "formulario") ||
            $nueva.data("lectura") !== lectura ||
            p.guardando ||
            p.resultadoIncierto
        ) return;

        if (!asignarImagenProducto(imagen, "MANUAL")) {

            throw new Error(
                "No fue posible seleccionar la fotografía."
            );

        }

        $("#prodImagenEstado").text(
            "Fotografía lista para guardar."
        );

    } catch (error) {

        if (
            vistaProductosValida(peticion, "formulario") &&
            $nueva.data("lectura") === lectura
        ) {

            $("#prodImagenEstado").text(
                error.message || "No se pudo procesar la imagen."
            );

        }

    } finally {

        if ($nueva.data("lectura") === lectura) {

            $nueva.removeData("lectura");

        }

    }

}

function bindProductos() {

    const $doc = $(document);

    const p = estadoProductos;


    // SELECCIONAR FOTOGRAFÍA DESDE LA GALERÍA

    $doc.on("click", "#btnCalcularAdquisicion", function() {
    if (p.guardando || p.resultadoIncierto) return;

    if (!$("#adqOperacion").val()) {
        $("#adqOperacion").val("VIAJE").trigger("change");
    }

    document.getElementById("prodCosteoBox")?.scrollIntoView({
        behavior: "smooth", block: "start"
    });
});

$doc.on("change", "#adqOperacion", function() {
    if (p.guardando || p.resultadoIncierto) return;

    const anterior = (p.adquisiciones || []).find(a =>
        String(a.id) === String(this.value)
    );

    $("#adqCaptura [name^='adq_']").each(function() {
        if (this.tagName === "SELECT") {
            this.selectedIndex = 0;
        } else {
            this.value = this.defaultValue;
        }

        const campo = this.name.substring(4);

        if (anterior?.datos &&
            Object.prototype.hasOwnProperty.call(anterior.datos, campo)) {
            $(this).val(anterior.datos[campo] ?? "");
        }
    });

    $("#adq_estado_registro").val(
        anterior?.estado_registro ||
        (this.value === "ACTUALIZACION" ? "PUBLICADO" : "BORRADOR")
    );

    sincronizarCosteoProducto();
    actualizarResumenProductos();
    detectarCambiosProducto();
});

$doc.on(
    "click",
    "#btnSeleccionarImagenProducto",
    function() {

        if (p.guardando || p.resultadoIncierto) return;

        $("#prodImagenArchivo").trigger("click");

    }
);


// TOMAR FOTOGRAFÍA DESDE EL CELULAR

$doc.on(
    "click",
    "#btnFotografiarProducto",
    function() {

        if (p.guardando || p.resultadoIncierto) return;

        $("#prodImagenCamara").trigger("click");

    }
);


// PROCESAR FOTOGRAFÍA SELECCIONADA

$doc.on(
    "change",
    "#prodImagenArchivo, #prodImagenCamara",
    function() {

        const archivo = this.files?.[0];

        this.value = "";

        if (!archivo) return;

        seleccionarArchivoImagenProducto(archivo);

    }
);


// QUITAR FOTOGRAFÍA

$doc.on(
    "click",
    "#btnQuitarImagenProducto",
    function() {

        if (p.guardando || p.resultadoIncierto) return;

        $("#prodImagenNueva")

            .val("")

            .removeData("origen")

            .removeData("lectura");

        $("#prodImagenQuitar").val("1");

        $("#prodImagenEstado").text(
            "El cambio se aplicará al guardar."
        );

        actualizarImagenProducto();

        detectarCambiosProducto();

    }
);

    // ESCANEAR Y AUTOCOMPLETAR PRODUCTO

$doc.on(

    "click",

    "#btnEscanearProductoCompleto",

    function() {

        escanearBarcodeProducto(true);

    }

);


// ESCANEAR ÚNICAMENTE EL CÓDIGO

$doc.on(

    "click",

    "#btnEscanearBarcodeProducto",

    function() {

        escanearBarcodeProducto(false);

    }

);


// CONSULTAR INFORMACIÓN COMERCIAL

$doc.on(

    "click",

    "#btnConsultarBarcodeProducto",

    function() {

        consultarBarcodeProducto();

    }

);


// COMPATIBILIDAD CON LECTORES FÍSICOS
// QUE ENVÍAN ENTER AL TERMINAR LA LECTURA

$doc.on(

    "keydown",

    "#prod_barcode",

    function(e) {

        if (e.key !== "Enter") return;

        e.preventDefault();

        if (e.repeat || e.isComposing) return;

        consultarBarcodeProducto();

    }

);


// CANCELAR BÚSQUEDA SI EL CÓDIGO CAMBIA

$doc.on(

    "input",

    "#prod_barcode",

    function() {

        cancelarConsultaBarcodeProducto();

        estadoBarcodeProducto("");

    }

);


    // ABRIR MODAL DESDE CONFIGURACIÓN

    $doc.on("click", "#btnProductos", function() {

        if (!window.CSM_ES_ADMIN) return;

        bootstrap.Dropdown.getInstance(

            document.getElementById("btnConfiguracion")

        )?.hide();

        renderAdminProductos();

    });


    // NUEVO PRODUCTO

    $doc.on(

        "click",

        "#modalProductos #btnNuevoProducto",

        function() {

            if (p.guardando) return;

            renderFormularioProducto(0);

        }

    );


        // FICHA, COMPARTIR Y CÓDIGO QR

    $doc.on(

        "click",

        "#modalProductos .js-prod-ver, " +
        "#modalProductos .js-prod-compartir, " +
        "#modalProductos .js-prod-qr",

        function() {

            const $boton = $(this);

            const vista = $boton.hasClass("js-prod-qr")

                ? "qr"

                : $boton.hasClass("js-prod-compartir")

                    ? "enlace"

                    : "ficha";

            abrirPanelProducto(
                $boton.data("producto"),
                vista
            );
        }

    );

    // EDITAR PRODUCTO

    $doc.on(

        "click",

        "#modalProductos .js-prod-editar",

        function() {

            if (p.guardando) return;

            const id = Number($(this).attr("data-id"));

            if (Number.isInteger(id) && id > 0) {

                renderFormularioProducto(id);

            }

        }

    );


    // REGRESAR AL CATÁLOGO

    $doc.on(

        "click",

        "#modalProductos .js-prod-volver",

        async function() {

            if (!(await confirmarSalidaProductos())) return;

            if (!p.abierto || p.guardando) return;

            renderListadoProductos();

        }

    );


    // BUSCAR PRODUCTOS

    $doc.on(

        "submit",

        "#formBuscarProductos",

        function(e) {

            e.preventDefault();

            if (p.guardando) return;

            obtenerFiltrosProductos();

            consultarListadoProductos(1);

        }

    );


    // FILTROS

    $doc.on(

        "click",

        "#modalProductos .js-prod-filtro",

        function() {

            if (p.guardando) return;

            const tipo = $(this).attr("data-tipo");

            p.filtros.tipo = tipo === "ESPECIAL"

                ? "PRODUCTO"

                : tipo;

            p.filtros.modo = $(this).attr("data-modo");

            obtenerFiltrosProductos();

            actualizarFiltrosProductos();

            consultarListadoProductos(1);

        }

    );


    // CLASIFICACIÓN

    $doc.on(

        "change",

        "#productosClasificacion",

        function() {

            if (p.guardando) return;

            obtenerFiltrosProductos();

            consultarListadoProductos(1);

        }

    );


    // LIMPIAR FILTROS

    $doc.on(

        "click",

        "#btnLimpiarProductos",

        function() {

            if (p.guardando) return;

            p.filtros = {

                buscar: "",

                tipo: "TODOS",

                modo: "TODOS",

                clasificacion: ""

            };

            $("#productosBuscar, #productosClasificacion")

                .val("");

            actualizarFiltrosProductos();

            consultarListadoProductos(1);

        }

    );


    // PAGINACIÓN

    $doc.on(

        "click",

        "#modalProductos .js-prod-pagina",

        function() {

            if (p.guardando) return;

            const pagina = Number(

                $(this).attr("data-pagina")

            );

            if (

                Number.isInteger(pagina) &&

                pagina >= 1 &&

                pagina <= p.paginas

            ) {

                consultarListadoProductos(pagina);

            }

        }

    );


    // ACTUALIZAR LISTADO

    $doc.on(

        "click",

        "#btnActualizarProductos",

        function() {

            if (!p.guardando) {

                renderListadoProductos();

            }

        }

    );


    // TIPO DE PRODUCTO

    $doc.on("click", "#modalProductos .js-prod-tipo", function() {
    if (p.guardando || p.resultadoIncierto) return;

    const seleccion = $(this).attr("data-tipo");
    const $form = $("#formProducto");
    const tipo = seleccion === "SERVICIO" ? "SERVICIO" : "PRODUCTO";
    const modo = seleccion === "ESPECIAL" ? "ESPECIAL" : "NORMAL";

    if ($form.find('[name="tipo_producto"]').val() === tipo &&
        $form.find('[name="modo_precio"]:checked').val() === modo) return;

    if (p.material && seleccion !== "ESPECIAL") {
        return alertaProductos({
            icon: "warning",
            title: "Material relacionado",
            text: "No puedes cambiar el tipo de un material que ya tiene presentaciones y precios relacionados."
        });
    }

    $form.find('[name="tipo_producto"]').val(tipo);
    $form.find('[name="modo_precio"][value="' + modo + '"]').prop("checked", true);

    if (!p.producto) {
        $("#prod_unit").val(tipo === "SERVICIO" ? "SERV" : "PZA");
    }

    aplicarCategoriaProducto(true);
    cancelarConsultaBarcodeProducto();
    estadoBarcodeProducto("");

    actualizarInterfazProductos();
    actualizarResumenProductos();
    detectarCambiosProducto();
    pintarConfiguracionMaterial();
});

    // CAMBIOS DEL FORMULARIO
    $doc.on(
        "input change",
        "#formProducto [name], #formProducto .js-prod-margen",
        function(e) {

            if (p.guardando || p.resultadoIncierto) return;

            if (this.name === "categoria_id" ||
                this.name === "tipo_producto") {

                aplicarCategoriaProducto(true);
            }

            actualizarInterfazProductos();
            actualizarResumenProductos(this.name === "tipo_margen" ? "" : this.id, e.type);
            detectarCambiosProducto();

        }
    );

    // GUARDAR PRODUCTO

    $doc.on(
        "submit",
        "#formProducto",
        function(e) {
            e.preventDefault();
            guardarProductoFormulario();
        }
    );

    // ELIMINAR

    $doc.on(

        "click",

        "#modalProductos .js-prod-eliminar",

        function() {

            eliminarProductoListado(

                $(this).data("producto")

            );

        }

    );


    // MATERIAL RELACIONADO

    $doc.on(

        "click",

        "#btnCrearMaterialProducto",

        crearMaterialDesdeProducto

    );


    // PRESENTACIONES

    $doc.on(

        "click",

        "#btnGenerarPresentacionesProducto",

        generarPresentacionesProducto

    );


    // ADMINISTRACIÓN DE PRECIOS Y FLETES

    $doc.on(

        "click",

        "#btnCosteoDesdeProductos",

        function() {

            if (

                p.guardando ||

                p.modificado ||

                p.resultadoIncierto

            ) return;

            // CERRAR PRODUCTOS ANTES DE ABRIR COSTEO.
            // EVITAR DOS MODALES BOOTSTRAP SIMULTÁNEOS.
          

            $("#modalProductos").one(

                "hidden.bs.modal",

                function() {

                    renderAdminCosteo();

                }

            );

            bootstrap.Modal.getInstance(

                document.getElementById("modalProductos")

            ).hide();

        }

    );


    // PROTEGER CIERRE DEL MODAL

    $doc.on(

        "hide.bs.modal",

        "#modalProductos",

        function(e) {

            if (e.target !== this) return;

            if (p.guardando) {

                e.preventDefault();

                return;

            }

            if (

                !p.permitirCerrar &&

                (p.modificado || p.resultadoIncierto)

            ) {

                e.preventDefault();

                confirmarSalidaProductos().then(function(confirmado) {

                    if (!confirmado || p.guardando) return;

                    p.permitirCerrar = true;

                    bootstrap.Modal.getInstance(

                        document.getElementById("modalProductos")

                    )?.hide();

                });

                return;

            }

            if (this.contains(document.activeElement)) {

                document.activeElement.blur();

            }

        }

    );


    // LIMPIAR ESTADO CUANDO TERMINE DE CERRARSE

    $doc.on(

        "hidden.bs.modal",

        "#modalProductos",

        function(e) {

            if (e.target !== this) return;

            p.abierto = false;

            cancelarConsultaBarcodeProducto();

            p.peticion++;

            p.modificado = false;

            p.resultadoIncierto = false;

            p.permitirCerrar = false;

            p.inicial = null;

            limpiarMenusProductos();

            $("#contenidoModalProductos").empty();

        }

    );


    // EVITAR PÉRDIDA DE CAMBIOS AL RECARGAR

    $(window).on("beforeunload.productos", function(e) {

        if (

            p.abierto &&

            (
                p.modificado ||

                p.guardando ||

                p.resultadoIncierto
            )

        ) {

            e.preventDefault();

            e.originalEvent.returnValue = "";

        }

    });

}

function renderAdminCategorias() {
    if (!window.CSM_ES_ADMIN || $("#modalCategorias").length) return;

    $("body").append(`
        <div class="modal fade" id="modalCategorias" tabindex="-1" aria-labelledby="catTitulo">
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title h5 fw-bold" id="catTitulo">
                            <i class="bi bi-tags me-2 text-success"></i>Categorías de productos
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <section class="nota-bloque">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <input id="catBuscar" class="form-control" style="max-width:320px"
                                       placeholder="Buscar categoría..." aria-label="Buscar categoría">
                                <button type="button" id="catNueva" class="btn btn-success">
                                    <i class="bi bi-plus-lg me-1"></i>Nueva categoría
                                </button>
                            </div>
                            <form id="catFormulario" class="border rounded-3 p-3 mb-3 d-none">
                                <input type="hidden" name="id" value="0">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Nombre *</label>
                                        <input name="nombre" class="form-control" maxlength="120" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Tipo de presentaciones *</label>
                                        <select name="perfil_presentacion" class="form-select" required></select>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Descripción</label>
                                        <textarea name="descripcion" class="form-control" rows="2" maxlength="5000"></textarea>
                                    </div>
                                    <div class="col-12">
                                        <div id="catPresentaciones" class="small text-success"></div>
                                        <div class="form-check form-switch mt-3">
                                            <input type="checkbox" class="form-check-input" id="catActivo" checked>
                                            <label for="catActivo" class="form-check-label">Categoría activa</label>
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-end gap-2 mt-3">
                                    <button type="button" id="catCancelar" class="btn btn-outline-secondary">Cancelar</button>
                                    <button type="submit" class="btn btn-success">Guardar categoría</button>
                                </div>
                            </form>
                            <div id="catEstado" class="small text-secondary mb-3" role="status"></div>
                            <div id="catListado" class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3"></div>
                        </section>
                    </div>
                </div>
            </div>
        </div>
    `);

    const $modal = $("#modalCategorias");
    const $form = $("#catFormulario");
    const modal = bootstrap.Modal.getOrCreateInstance($modal[0]);
    let registros = [], perfiles = {}, guardando = false;

    function dibujar() {
        const buscar = $("#catBuscar").val().trim().toLocaleLowerCase("es-MX");
        const $lista = $("#catListado").empty();

        registros.filter(c =>
            (c.nombre+" "+(c.descripcion || "")).toLocaleLowerCase("es-MX").includes(buscar)
        ).forEach(c => {
            const $card = $("<div>", {class:"border rounded-4 p-3 h-100 bg-white"});
            const $cabecera = $("<div>", {class:"d-flex justify-content-between align-items-start gap-2"});

            $cabecera.append(
                $("<strong>").text(c.nombre),
                $("<button>", {
                    type:"button", class:"btn btn-sm btn-outline-success",
                    "data-cat-id":c.id, "aria-label":"Editar "+c.nombre
                }).append($("<i>", {class:"bi bi-pencil"}))
            );

            $card.append(
                $cabecera,
                $("<div>", {class:"small text-secondary mt-2"}).text(c.descripcion || "Sin descripción"),
                $("<div>", {class:"small text-success mt-2"}).text(perfiles[c.perfil_presentacion]?.nombre || "Unidad libre"),
                $("<div>", {class:"small mt-2"}).text(Number(c.activo) === 1 ? "Activa" : "Inactiva")
            );

            $lista.append($("<div>", {class:"col"}).append($card));
        });

        $("#catEstado").text($lista.children().length+" categorías");
    }

    function cargar() {
        $("#catEstado").text("Consultando categorías...");

        return apiProductos("getCategoriasProductos").done(r => {
            if (r.status !== "ok") return $("#catEstado").text(r.answer);

            registros = r.results.categorias || [];
            perfiles = r.results.perfiles || {};

            const $select = $form.find('[name="perfil_presentacion"]').empty();
            Object.entries(perfiles).forEach(([id,p]) => $select.append(new Option(p.nombre,id)));

            dibujar();
        }).fail(xhr => $("#catEstado").text(errorApiProductos(xhr)));
    }

    function editar(c = {}) {
        $form[0].reset();
        $form.find('[name="id"]').val(c.id || 0);
        $form.find('[name="nombre"]').val(c.nombre || "");
        $form.find('[name="descripcion"]').val(c.descripcion || "");
        $form.find('[name="perfil_presentacion"]').val(c.perfil_presentacion || "NORMAL").trigger("change");
        $("#catActivo").prop("checked", c.id ? Number(c.activo) === 1 : true);
        $form.removeClass("d-none");
        $form.find('[name="nombre"]').trigger("focus");
    }

    $modal.on("input", "#catBuscar", dibujar);
    $modal.on("click", "#catNueva", () => editar());
    $modal.on("click", "#catCancelar", () => $form.addClass("d-none"));
    $modal.on("click", "[data-cat-id]", function() {
        const c = registros.find(r => Number(r.id) === Number(this.dataset.catId));
        if (c) editar(c);
    });

    $modal.on("change", '[name="perfil_presentacion"]', function() {
        const p = perfiles[this.value];
        $("#catPresentaciones").text(
            p?.presentaciones?.length
                ? "Presentaciones disponibles: "+p.presentaciones.join(", ")
                : "Unidad de medida configurable."
        );
    });

    $form.on("submit", function(e) {
        e.preventDefault();
        if (guardando || !this.reportValidity()) return;

        const datos = Object.fromEntries(new FormData(this));
        datos.activo = $("#catActivo").is(":checked") ? 1 : 0;

        guardando = true;
        $modal.find("button, input, select, textarea").prop("disabled",true);

        apiProductos("guardarCategoriaProducto", datos).done(r => {
            if (r.status !== "ok") return $("#catEstado").text(r.answer);
            $form.addClass("d-none");
            cargar();
        }).fail(xhr => {
            $("#catEstado").text(errorApiProductos(xhr));
        }).always(() => {
            guardando = false;
            $modal.find("button, input, select, textarea").prop("disabled",false);
        });
    });

    $modal.on("hide.bs.modal", e => {
        if (guardando) e.preventDefault();
    });

    $modal.one("hidden.bs.modal", function() {
        modal.dispose();
        $modal.remove();
    });

    modal.show();
    cargar();
}

function aplicarCategoriaProducto(cambio = false) {
    const p = estadoProductos;
    const $form = $("#formProducto");
    const $unidad = $("#prod_unit");
    const $categoria = $("#prod_categoria_id");

    if (!$form.length) return;

    const servicio = $form.find('[name="tipo_producto"]').val() === "SERVICIO";
    const especial = !servicio &&
        $form.find('[name="modo_precio"]:checked').val() === "ESPECIAL";

    const categoriaAnterior = $categoria.val();
    const unidadAnterior = $unidad.val();
    const categorias = p.catalogos?.categorias || [];
    const perfiles = p.catalogos?.perfiles_presentacion || {};

    const disponibles = categorias.filter(c => {
        const esEspecial = Boolean(perfiles[c.perfil_presentacion]?.unidad);
        return especial ? esEspecial : !esEspecial;
    });

    $categoria.empty().append(new Option("Selecciona una categoría", ""));

    disponibles.forEach(c => {
        $categoria.append(new Option(c.nombre, c.id));
    });

    const categoria = disponibles.find(c =>
        String(c.id) === String(categoriaAnterior)
    );

    $categoria.val(categoria ? String(categoria.id) : "");

    const perfil = categoria ? perfiles[categoria.perfil_presentacion] : null;

    $unidad.empty().append(new Option("Selecciona una unidad", ""));

    Object.entries(p.catalogos?.unidades || {}).forEach(([grupo, unidades]) => {
        const $grupo = $("<optgroup>", {label: grupo});

        Object.entries(unidades).forEach(([codigo, nombre]) => {
            if (!especial || (perfil && codigo === perfil.unidad)) {
                $grupo.append(new Option(nombre + " (" + codigo + ")", codigo));
            }
        });

        if ($grupo.children().length) $unidad.append($grupo);
    });

    if (especial) {
        $unidad.val(perfil?.unidad || "");
    } else if (servicio && cambio && !p.producto) {
        $unidad.val("SERV");
    } else {
        if (unidadAnterior && !$unidad.find("option").toArray().some(o => o.value === unidadAnterior)) {
            $unidad.append(new Option(unidadAnterior + " (unidad existente)", unidadAnterior));
        }

        $unidad.val(unidadAnterior || "PZA");
    }

    $categoria.prop("required", !servicio);
    $("#prod_classification").val(categoria?.nombre || "");

    $("#prodPresentacionesCategoria").toggleClass("d-none", !especial || !perfil);

    const $presentaciones = $("#prodPresentacionesPermitidas").empty();

    if (especial && perfil) {
        (perfil.presentaciones || []).forEach(nombre => {
            $presentaciones.append(
                $("<span>", {
                    class: "border rounded-pill px-3 py-1 small text-success",
                    text: nombre
                })
            );
        });
    }

    sincronizarCosteoProducto();
}

function htmlCosteoProducto() {
    const campo = (id, nombre, tipo = "text", valor = "", extra = "") => `
        <div class="col-12 col-sm-6">
            <label for="adq_${id}" class="form-label">${nombre}</label>
            <input type="${tipo}" id="adq_${id}" name="adq_${id}"
                class="form-control" value="${valor}" ${extra}>
        </div>`;

    const numero = (id, nombre, valor = "0", paso = "0.01", min = "0", max = "1000000") =>
        campo(id, nombre, "number", valor,
            `min="${min}" max="${max}" step="${paso}" required`);

    return `
    <section class="prod-panel mb-3 d-none" id="prodCosteoBox">

        <div class="prod-titulo mb-3">
            <span class="prod-icono"><i class="bi bi-calculator"></i></span>
            <div>
                <h3>Viajes, costos y precios</h3>
                <p>Calcula los precios de venta del material.</p>
            </div>
        </div>

        <label class="form-label" for="adqOperacion">¿Qué deseas registrar?</label>
        <select id="adqOperacion" class="form-select mb-3">
            <option value="">Solo editar producto</option>
            <option value="VIAJE">Registrar nuevo viaje</option>
            <option value="ACTUALIZACION">Actualizar precios sin viaje</option>
        </select>

        <div id="adqCaptura">
            <div class="prod-aviso mb-3">
                Identificador: <strong id="adqFolio">Automático al guardar</strong>
            </div>

            <div id="adqDatosViaje">
                <h6 class="fw-bold mb-3">
                    <i class="bi bi-truck text-success me-2"></i>Información del viaje
                </h6>

                <div class="row g-3 mb-4">
                    ${campo("operador", "Operador", "text", "", 'maxlength="150"')}
                    ${campo("autorizado_por", "Autorizado por", "text", "", 'maxlength="150"')}
                    ${campo("vehiculo", "Vehículo encargado", "text", "", 'maxlength="150"')}
                    ${campo("finalidad", "Finalidad", "text", "Almacén", 'maxlength="150"')}
                    ${campo("origen", "Lugar de origen", "text", "", 'maxlength="150"')}
                    ${numero("kilometros", "Kilómetros a recorrer")}
                    ${campo("fecha_viaje", "Fecha del viaje", "date")}
                </div>
            </div>

            <div id="adqEquivalencias" class="row g-3 mb-3">

                <div class="col-12" data-adq-extra="grupo_flete">
                    <label class="form-label">Tipo de mampostería</label>
                    <select name="adq_grupo_flete" id="adq_grupo_flete" class="form-select">
                        <option value="">Selecciona una opción</option>
                        <option value="BLOCK">Block ligero</option>
                        <option value="BLOCK_PESADO">Block pesado</option>
                        <option value="TABIQUE_LIGERO">Tabique ligero</option>
                        <option value="LADRILLO">Ladrillo</option>
                    </select>
                </div>

                <div class="col-12" data-adq-extra="kg_bulto">
                    <label class="form-label">Kilogramos por bulto</label>
                    <input type="number" class="form-control" id="adq_kg_bulto"
                        name="adq_kg_bulto" min="1" max="1000" step="1">
                </div>

                <div class="col-12" data-adq-extra="kg_bobina">
                    <label class="form-label">Kilogramos por bobina</label>
                    <input type="number" class="form-control" id="adq_kg_bobina"
                        name="adq_kg_bobina" min="0.0001" max="10000" step="0.0001">
                </div>

                <div class="col-12" data-adq-extra="peso_unitario_kg">
                    <label class="form-label">Peso por varilla (kg)</label>
                    <input type="number" class="form-control" id="adq_peso_unitario_kg"
                        name="adq_peso_unitario_kg" min="0.0001" max="10000" step="0.0001">
                </div>

            </div>

            <h6 class="fw-bold mb-3">Compra del material</h6>

            <div class="row g-3 mb-4">
                ${numero("precio_compra", "Precio de compra por unidad ($)", "", "0.01", "0.01")}
                ${numero("cantidad_compra", "Cantidad comprada", "", "0.01", "0.01")}

                <div class="col-12">
                    <details class="border rounded-3 p-3">
                        <summary>Equivalencia de compra (opcional)</summary>
                        <div class="row g-3 mt-1">
                            ${numero("factor_compra", "Unidades base por unidad comprada", "1", "0.0001", "0.0001", "10000")}
                        </div>
                        <small class="text-secondary">
                            Deja 1 si compras en la misma unidad base del material.
                        </small>
                    </details>
                </div>
            </div>

            <h6 class="fw-bold mb-3">Combustible y transporte</h6>

            <div class="row g-3 mb-4">
                ${numero("precio_combustible", "Precio por litro ($)")}
                ${numero("litros", "Litros cargados")}
                ${numero("casetas", "Total de casetas ($)")}
                ${numero("gastos_operador", "Gastos del operador ($)")}
                ${numero("sueldo", "Sueldo del operador ($)")}
                ${numero("flete_base", "Flete antes de gastos ($)")}
            </div>

            <h6 class="fw-bold mb-3">Utilidad comercial</h6>

            <div class="row g-3">
                ${numero("utilidad_publico", "Incremento público (%)", "5", "0.01", "0", "200")}
                ${numero("utilidad_mayorista", "Incremento mayorista (%)", "2.5", "0.01", "0", "200")}
            </div>

            <div class="prod-costeo-resumen mt-4">
                ${[
                    ["adqMaterial","Total del material"],
                    ["adqCombustible","Combustible"],
                    ["adqFlete","Transporte y gastos"],
                    ["adqTotal","Inversión total"]
                ].map(([id,nombre]) => `
                    <div class="prod-resumen-fila">
                        <span>${nombre}</span><strong id="${id}">—</strong>
                    </div>
                `).join("")}

                <hr>

                <div class="row g-3 text-center">
                    ${[
                        ["adqCosto","Costo unitario"],
                        ["adqPublico","Público general"],
                        ["adqMayorista","Mayorista"]
                    ].map(([id,nombre]) => `
                        <div class="col-12 col-sm-4">
                            <small>${nombre}</small>
                            <h5 class="fw-bold text-success mt-2" id="${id}">—</h5>
                        </div>
                    `).join("")}
                </div>
            </div>

            <label class="form-label mt-3">Estado del registro</label>

            <select name="adq_estado_registro" id="adq_estado_registro" class="form-select">
               <option value="BORRADOR" selected>Viaje pendiente (sin publicar precios)</option>
<option value="PUBLICADO">Publicar costos y precios</option>
<option value="REALIZADO">Viaje realizado y finalizado</option>
            </select>

            <small class="text-secondary d-block mt-2" id="adqAyudaEstado"></small>
        </div>

        <details class="prod-detalle mt-3" id="adqHistorialBox">
            <summary>Historial de viajes y actualizaciones</summary>
            <div id="adqHistorial" class="p-3"></div>
        </details>
    </section>`;
}

function sincronizarCosteoProducto() {
    const p = estadoProductos;
    const $form = $("#formProducto");
    const $box = $("#prodCosteoBox");
    const $operacion = $("#adqOperacion");

    if (!$box.length || p.guardando) return;

    const especial = $form.find('[name="tipo_producto"]').val() === "PRODUCTO" &&
        $form.find('[name="modo_precio"]:checked').val() === "ESPECIAL";

    const nuevo = especial && (
    !p.producto ||
    p.producto.modo_precio !== "ESPECIAL" ||
    !p.material
);

    if (!$operacion.data("cargado")) {

    const ultimosViajes = new Map();

    (p.adquisiciones || []).forEach(a => {

        if (a.tipo_registro !== "VIAJE") return;

        const clave = String(
            a.folio_raiz_id || a.folio || a.id
        );

        const anterior = ultimosViajes.get(clave);

        if (!anterior ||
            Number(a.revision) > Number(anterior.revision)) {

            ultimosViajes.set(clave, a);
        }

    });

    Array.from(ultimosViajes.values())
        .filter(a =>
            ["BORRADOR", "PUBLICADO"].includes(a.estado_registro)
        )
        .forEach(a => {

            $operacion.append(new Option(
                "Editar " + a.folio + " · Rev. " + a.revision,
                String(a.id)
            ));

        });

    $operacion.data("cargado", true);
}

    $operacion.find('option[value=""]').prop("disabled", nuevo);
    if (nuevo && !$operacion.val()) $operacion.val("VIAJE");

    const operacion = $operacion.val();
    const activo = especial && Boolean(operacion);
    const actualizacion = operacion === "ACTUALIZACION";

    $box.toggleClass("d-none", !especial);
    $operacion.prop("disabled", !especial);
    $("#prodPreciosBox :input").prop("disabled", especial);

    $("#adqCaptura").toggleClass("d-none", !activo)
        .find(":input").prop("disabled", !activo);

    $("#adqDatosViaje").toggleClass("d-none", actualizacion)
        .find(":input").prop("disabled", !activo || actualizacion);

    const categoria = (p.catalogos?.categorias || []).find(c =>
        String(c.id) === String($("#prod_categoria_id").val())
    );

    const perfil = categoria?.perfil_presentacion;

    const generar = !(p.presentaciones || []).some(r =>
        Number(r.activo) === 1 &&
        Number(r.permite_venta) === 1 &&
        r.codigo === $("#prod_unit").val() &&
        Number(r.factor_numerador) === 1 &&
        Number(r.factor_denominador) === 1 &&
        Number(r.factor_comercial) === 1
    );

    const extras = {
        grupo_flete: perfil === "MAMPOSTERIA" && !p.material,
        kg_bulto: perfil === "CEMENTO" && generar,
        kg_bobina: perfil === "ALAMBRE" && generar,
        peso_unitario_kg: perfil === "VARILLA" &&
            (!p.material || (generar && !(Number(p.material.peso_unitario_kg) > 0)))
    };

    Object.entries(extras).forEach(([campo, mostrar]) => {
        const visible = activo && mostrar;

        $('[data-adq-extra="' + campo + '"]').toggleClass("d-none", !visible)
            .find(":input").prop("disabled", !visible).prop("required", visible);
    });

    $("#adqEquivalencias").toggleClass("d-none",
        !activo || !Object.values(extras).some(Boolean));

    const anterior = (p.adquisiciones || []).find(a => String(a.id) === String(operacion));
    $("#adqFolio").text(anterior?.folio || "Automático al guardar");

    const $estado = $("#adq_estado_registro");

    $estado.find('option[value="BORRADOR"]').prop("disabled",
        actualizacion || anterior?.estado_registro === "PUBLICADO");

    $estado.find('option[value="REALIZADO"]').prop("disabled", actualizacion);

    if (actualizacion || (anterior?.estado_registro === "PUBLICADO" &&
        $estado.val() === "BORRADOR")) {
        $estado.val("PUBLICADO");
    }

    const realizado = activo && !actualizacion && $estado.val() === "REALIZADO";

    ["operador","autorizado_por","vehiculo","finalidad","origen","fecha_viaje"]
        .forEach(c => $("#adq_" + c).prop("required", realizado));

    $("#adqAyudaEstado").text(
        $estado.val() === "BORRADOR"
            ? "Se guardará el viaje sin modificar los precios vigentes."
            : "Se actualizarán los precios de venta en patio."
    );

    $("#btnGuardarProducto span").text(
        activo ? "Guardar material y costeo" :
        p.producto ? "Guardar cambios" : "Guardar producto"
    );
}

function actualizarCosteoProducto() {
    const $box = $("#prodCosteoBox");

    if (!$box.length || $box.hasClass("d-none") || !$("#adqOperacion").val()) return;

    const v = campo => Number($("#adq_" + campo).val()) || 0;
    const redondear = n => Math.round((n + Number.EPSILON) * 100) / 100;

    const material = redondear(v("precio_compra") * v("cantidad_compra"));
    const combustible = redondear(v("precio_combustible") * v("litros"));

    const flete = combustible + v("casetas") + v("gastos_operador") +
        v("sueldo") + v("flete_base");

    const total = material + flete;
    const cantidad = v("cantidad_compra") * v("factor_compra");
    const valido = cantidad > 0 && v("precio_compra") > 0;

    const costo = valido ? total / cantidad : 0;
    const publico = redondear(costo * (1 + v("utilidad_publico") / 100));
    const mayorista = redondear(costo * (1 + v("utilidad_mayorista") / 100));

    $("#adqMaterial").text(precioProductos(material));
    $("#adqCombustible").text(precioProductos(combustible));
    $("#adqFlete").text(precioProductos(flete));
    $("#adqTotal").text(precioProductos(total));

    $("#adqCosto").text(valido ? precioProductos(costo) : "—");
    $("#adqPublico").text(valido ? precioProductos(publico) : "—");
    $("#adqMayorista").text(valido ? precioProductos(mayorista) : "—");

    const borrador = $("#adq_estado_registro").val() === "BORRADOR";
    
    $("#prodResumenEtiqueta").text(borrador ? "Precio estimado (sin publicar)" : "Nuevo precio público");
    $("#prodResumenPrecio").text(valido ? precioProductos(publico) : "Sin calcular");
    $("#prodResumenUtilidad").text(valido ? precioProductos(publico - costo) : "—");
    $("#prodResumenListas").text(valido ? "2 calculadas" : "Sin calcular");
}

function pintarHistorialAdquisicionesProducto() {
    const $historial = $("#adqHistorial").empty();
    const registros = estadoProductos.adquisiciones || [];

    if (!registros.length) {
        $historial.append($("<small>", {
            class: "text-secondary",
            text: "Todavía no hay viajes ni actualizaciones registrados."
        }));
        return;
    }

    registros.forEach(a => {
        $historial.append(
            $("<div>", {class: "border-bottom py-3"}).append(
                $("<strong>", {text: a.folio}),
                $("<div>", {
                    class: "small text-secondary",
                    text: "Revisión " + a.revision + " · " + a.estado_registro
                }),
                $("<div>", {
                    class: "small mt-1",
                    text: "Público: " + precioProductos(a.resultados?.precio_publico) +
                        " · Mayorista: " + precioProductos(a.resultados?.precio_mayorista)
                })
            )
        );
    });
}