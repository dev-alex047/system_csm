/* ==========================================
   ADMINISTRACIÓN DE ALMACENES
========================================== */

const almacenState = {
    almacenId: "",
    categoriaId: "0",
    buscar: "",
    tipoMovimiento: "0",
    vista: "stock",
    diseno: "tabla",
    seccion: "inventario",
    pagina: 1,
    limite: 25,
    peticion: 0,
    productoHistorial: 0,
    nombreHistorial: "",
    productos: new Map(),
    pendiente: null,
    guardando: false
};

const almacenTipos = {
    1: "Inventario inicial",
    2: "Entrada",
    3: "Salida",
    4: "Ajuste",
    5: "Traspaso de salida",
    6: "Traspaso de entrada",
    7: "Devolución de cliente",
    8: "Devolución a proveedor",
    9: "Merma"
};

function almacenAjax(action, datos = {}) {
    return $.ajax({
        url:"php/index.php",
        type:"POST",
        dataType:"json",
        timeout:20000,
        data:{...datos,action}
    });
}

function almacenEscapar(valor) {
    return $("<div>").text(String(valor ?? "")).html()
        .replace(/"/g,"&quot;")
        .replace(/'/g,"&#39;");
}

function almacenVigente(version) {
    return state.moduloActual === "almacenes" &&
        state.versionVista === version &&
        $("#almContenido").length > 0;
}

// DECIMALES EXACTOS, SIN ERRORES DE PUNTO FLOTANTE

function almacenDecimal(valor) {

    const texto = String(valor ?? "").trim();

    if (!/^-?\d{1,12}(?:\.\d{1,8})?$/.test(texto)) {
        throw new Error("Ingresa una cantidad válida de hasta 8 decimales.");
    }

    const negativo = texto.startsWith("-");
    const [entero,decimal = ""] = texto.replace(/^-/,"").split(".");

    const unidades = BigInt(entero) * 100000000n +
        BigInt(decimal.padEnd(8,"0"));

    return negativo ? -unidades : unidades;
}

function almacenFormato(valor) {

    const n = typeof valor === "bigint"
        ? valor : almacenDecimal(valor);

    const negativo = n < 0n;
    const absoluto = negativo ? -n : n;

    const entero = absoluto / 100000000n;
    const decimal = String(absoluto % 100000000n)
        .padStart(8,"0").replace(/0+$/,"");

    return (negativo ? "-" : "") + entero +
        (decimal ? "."+decimal : "");
}

function almacenFoto(ruta) {

    const vacio = `
        <span class="alm-foto d-inline-flex
                     align-items-center justify-content-center">
            <i class="bi bi-image text-secondary"></i>
        </span>`;

    if (!ruta || !String(ruta).trim()) return vacio;

    const archivo = String(ruta).trim()
        .replace(/\\/g,"/")
        .split(/[?#]/)[0]
        .split("/")
        .pop();

    if (!archivo || archivo === "." || archivo === "..") {
        return vacio;
    }

    const url = "../backend/uploads/productos/" +
        encodeURIComponent(archivo);

    return `
        <img src="${almacenEscapar(url)}"
             class="alm-foto"
             loading="lazy"
             alt=""
             data-alm-foto>`;

}

function almacenMensaje(texto,icono = "bi-box-seam") {

    $("#almContenido").html(`
        <div class="text-center text-secondary py-5">
            <i class="bi ${almacenEscapar(icono)} fs-1"></i>
            <p class="mt-3 mb-0">${almacenEscapar(texto)}</p>
        </div>
    `);
}

function almacenError(xhr) {
    return xhr?.responseJSON?.answer ||
        xhr?.answer ||
        "No fue posible completar la operación.";
}

function bindAlmacenes() {

    $(document).on("submit","#formBuscarAlmacen",function(e) {
        e.preventDefault();

        almacenState.buscar = $("#almBuscar").val().trim();
        consultarAlmacen(1);
    });

    $(document).on("click",".js-alm-vista",function() {

        almacenState.vista = $(this).attr("data-vista");
        almacenState.productoHistorial = 0;
        almacenState.nombreHistorial = "";

        actualizarVistaAlmacen();
        consultarAlmacen(1);
    });

    $(document).on("change","#almAlmacen",function() {
        almacenState.almacenId = this.value;
        almacenState.productoHistorial = 0;
        almacenState.nombreHistorial = "";
        consultarAlmacen(1);
    });

    $(document).on("change","#almCategoria",function() {
        almacenState.categoriaId = this.value;
        consultarAlmacen(1);
    });

    $(document).on("change","#almTipoMovimiento",function() {
        almacenState.tipoMovimiento = this.value;
        consultarAlmacen(1);
    });

    $(document).on("change","#almLimite",function() {
        almacenState.limite = Number(this.value);
        consultarAlmacen(1);
    });

    $(document).on("click","#almActualizar",function() {
        consultarAlmacen(almacenState.pagina);
    });

    $(document).on("click","#almLimpiarFiltros",function() {

        almacenState.buscar = "";
        almacenState.categoriaId = "0";
        almacenState.tipoMovimiento = "0";
        almacenState.productoHistorial = 0;
        almacenState.nombreHistorial = "";

        $("#almBuscar").val("");
        $("#almCategoria,#almTipoMovimiento").val("0");

        consultarAlmacen(1);
    });

    $(document).on("click",".js-alm-pagina",function() {
        consultarAlmacen(Number($(this).attr("data-pagina")));
    });

    $(document).on("click",".js-alm-diseno",function() {

        almacenState.diseno = $(this).attr("data-diseno");

        $(".js-alm-diseno").removeClass("active");
        $(this).addClass("active");

        if (almacenState.vista === "stock") {
            renderProductosAlmacen(
                Array.from(almacenState.productos.values())
            );
        }
    });

    $(document).on("click",".js-alm-ajustar",function() {

        const producto = almacenState.productos.get(
            Number($(this).attr("data-id"))
        );

        if (producto) abrirAjusteAlmacen(producto);
    });

    $(document).on("click",".js-alm-historial-producto",function() {

        const id = Number($(this).attr("data-id"));
        const producto = almacenState.productos.get(id);

        if (!producto) return;

        almacenState.productoHistorial = id;
        almacenState.nombreHistorial = producto.name;
        almacenState.vista = "historial";

        actualizarVistaAlmacen();
        consultarAlmacen(1);
    });

    $(document).on("click","#almReintentar",function() {
        guardarAjusteAlmacen();
    });

    // Sustituir imágenes que no estén disponibles.

    document.addEventListener("error",function(e) {

        const img = e.target;

        if (img instanceof HTMLImageElement &&
            img.hasAttribute("data-alm-foto")) {

            $(img).replaceWith(almacenFoto(""));
        }

    },true);

}

function renderAlmacenes(seccion) {

    if (!window.CSM_ES_ADMIN) return;

    almacenState.seccion = seccion;
    almacenState.peticion++;
    almacenState.productos.clear();

    // SECCIONES PREPARADAS PARA FUTURAS OPERACIONES

    const pendientes = {
        transito:{
            icono:"truck",
            titulo:"Inventario en tránsito",
            descripcion:"Aquí podrás consultar los envíos entre almacenes y confirmar la recepción de mercancía."
        },
        solicitudes:{
            icono:"clipboard-check",
            titulo:"Solicitudes de inventario",
            descripcion:"Aquí podrás solicitar mercancía y autorizar entregas entre almacenes."
        },
        consignacion:{
            icono:"box-arrow-right",
            titulo:"Inventario en consignación",
            descripcion:"Aquí podrás administrar mercancía entregada o recibida en consignación."
        }
    };

    if (pendientes[seccion]) {

        const p = pendientes[seccion];

        $("#contenidoModulo").html(`
            <section class="nota-bloque text-center py-5">

                <span class="modulo-icono mx-auto mb-3">
                    <i class="bi bi-${p.icono}"></i>
                </span>

                <h2 class="h5 fw-bold">${p.titulo}</h2>

                <p class="text-secondary mx-auto mb-3"
                   style="max-width:450px">
                    ${p.descripcion}
                </p>

                <span class="badge bg-light text-secondary border">
                    Próximamente
                </span>

            </section>
        `);

        return;
    }

    const template = document.getElementById("tplAlmacenes");

    if (!template) {
        console.error("No existe tplAlmacenes");
        return;
    }

    $("#contenidoModulo").empty()
        .append(template.content.cloneNode(true));

    almacenState.vista = seccion === "mermas"
        ? "historial" : "stock";

    almacenState.productoHistorial = 0;
    almacenState.nombreHistorial = "";
    almacenState.tipoMovimiento = "0";

    $("#almBuscar").val(almacenState.buscar);
    $("#almLimite").val(String(almacenState.limite));

    $(".js-alm-diseno").removeClass("active")
        .filter(`[data-diseno="${almacenState.diseno}"]`)
        .addClass("active");

    if (seccion === "mermas") {

        $("#almTitulo").text("Control de mermas");

        $("#almDescripcion").text(
            "Registra mercancía dañada, perdida o inutilizable."
        );

        $("#almTextoStock").text("Registrar merma");
        $("#almTextoHistorial").text("Historial de mermas");
    }

    actualizarVistaAlmacen();
    cargarCatalogosAlmacen();

}

function actualizarVistaAlmacen() {

    const stock = almacenState.vista === "stock";
    const merma = almacenState.seccion === "mermas";

    $(".js-alm-vista").each(function() {

        const activa = $(this).attr("data-vista") ===
            almacenState.vista;

        $(this).toggleClass("active",activa)
            .attr("aria-pressed",activa ? "true" : "false");
    });

    $(".js-alm-stock").toggleClass("d-none",!stock);
    $(".js-alm-historial").toggleClass("d-none",stock || merma);

    $("#almTituloListado").text(
        stock
            ? (merma ? "Selecciona el producto afectado" : "Existencias disponibles")
            : (merma ? "Mermas registradas" : "Historial de movimientos")
    );

    $("#almReintentar").toggleClass(
        "d-none",
        !almacenState.pendiente
    );

}

function cargarCatalogosAlmacen() {

    const version = state.versionVista;

    almacenMensaje("Consultando almacenes...","bi-hourglass-split");

    almacenAjax("getAlmacenes").done(function(r) {

        if (!almacenVigente(version)) return;

        if (r.status !== "ok" || !Array.isArray(r.results)) {

            almacenMensaje(
                r.answer || "No se pudieron consultar los almacenes."
            );

            return;
        }

        const almacenes = r.results;
        const $select = $("#almAlmacen").empty();

        if (!almacenes.length) {

            $select.append(
                $("<option>",{value:"",text:"Sin almacenes disponibles"})
            ).prop("disabled",true);

            almacenState.almacenId = "";
            almacenMensaje("No tienes almacenes activos.");
            return;
        }

        almacenes.forEach(function(a) {

            $select.append(
                $("<option>",{
                    value:a.id,
                    text:a.nombre
                })
            );

        });

        const seleccionado = almacenes.find(
            a => String(a.id) === String(almacenState.almacenId)
        ) || almacenes.find(
            a => Number(a.principal) === 1
        ) || almacenes[0];

        almacenState.almacenId = String(seleccionado.id);

        $select.val(almacenState.almacenId)
            .prop("disabled",false);

        consultarAlmacen(1);

    }).fail(function(xhr) {

        if (!almacenVigente(version)) return;

        almacenMensaje(almacenError(xhr),"bi-exclamation-circle");

        $("#almContenido").append(
            $("<button>",{
                type:"button",
                class:"btn btn-outline-success d-block mx-auto mb-3",
                text:"Reintentar"
            }).on("click",cargarCatalogosAlmacen)
        );

    });

    // REUTILIZAR EL CATÁLOGO EXISTENTE DE CATEGORÍAS

    almacenAjax("getCategoriasProductos").done(function(r) {

        if (!almacenVigente(version) || r.status !== "ok") return;

        const categorias = r.results?.categorias || [];

        const $select = $("#almCategoria").empty().append(
            $("<option>",{
                value:"0",
                text:"Todas las categorías"
            })
        );

        categorias.forEach(function(c) {

            $select.append(
                $("<option>",{
                    value:c.id,
                    text:c.nombre + (Number(c.activo) === 0 ? " (Inactiva)" : "")
                })
            );

        });

        $select.val(almacenState.categoriaId);

        if ($select.val() === null) {
            almacenState.categoriaId = "0";
            $select.val("0");
            consultarAlmacen(1);
        }

    }).fail(function() {

        if (!almacenVigente(version)) return;

        $("#almCategoria").attr(
            "title","No fue posible cargar las categorías. Vuelve a abrir el módulo."
        );

    });

}

function consultarAlmacen(pagina = 1) {

    if (state.moduloActual !== "almacenes" ||
        !$("#almContenido").length) return;

    if (!almacenState.almacenId) {

        almacenMensaje("Selecciona un almacén disponible.");
        return;
    }

    const version = state.versionVista;
    const solicitud = ++almacenState.peticion;
    const stock = almacenState.vista === "stock";

    almacenState.productos.clear();

    $("#almPaginacion").empty();
    $("#almResultado").text("Consultando...");

    $("#almFiltroInfo").text(
        almacenState.productoHistorial
            ? "Historial de: "+almacenState.nombreHistorial
            : stock
                ? "Consulta de existencias por unidad base."
                : "Movimientos registrados en el almacén."
    );

    $("#almContenido").html(`
        <div class="text-center py-5 text-secondary">
            <div class="spinner-border text-success"></div>
            <p class="mt-3 mb-0">Consultando información...</p>
        </div>
    `);

    const parametros = {
        almacen_id:almacenState.almacenId,
        pagina:pagina,
        limite:almacenState.limite
    };

    if (stock) {

        parametros.buscar = almacenState.buscar;
        parametros.categoria_id = almacenState.categoriaId;

    } else {

        parametros.producto_id = almacenState.productoHistorial;

        parametros.tipo = almacenState.seccion === "mermas"
            ? 9 : almacenState.tipoMovimiento;
    }

    almacenAjax(
        stock ? "getInventarioAlmacen" : "getMovimientosAlmacen",
        parametros
    ).done(function(r) {

        if (!almacenVigente(version) ||
            solicitud !== almacenState.peticion) return;

        if (r.status !== "ok" || !r.results) {

            almacenMensaje(
                r.answer || "No se pudo consultar la información.",
                "bi-exclamation-circle"
            );

            $("#almResultado").text("Consulta no disponible");
            return;
        }

        const datos = r.results;
        const filas = stock ? datos.productos : datos.movimientos;

        if (!Array.isArray(filas)) {

            almacenMensaje("El servidor devolvió una respuesta inválida.");
            $("#almResultado").text("Consulta no disponible");
            return;
        }

        almacenState.pagina = Number(datos.pagina);

        $("#almResultado").text(
            Number(datos.total).toLocaleString("es-MX") +
            (stock ? " productos encontrados" : " movimientos encontrados")
        );

        if (stock) {

            almacenState.productos = new Map(
                filas.map(p => [Number(p.id),p])
            );

            renderProductosAlmacen(filas);

        } else {

            renderMovimientosAlmacen(filas);
        }

        renderPaginacionAlmacen(
            Number(datos.pagina),
            Number(datos.paginas)
        );

    }).fail(function(xhr) {

        if (!almacenVigente(version) ||
            solicitud !== almacenState.peticion) return;

        almacenMensaje(almacenError(xhr),"bi-exclamation-circle");
        $("#almResultado").text("No se pudo consultar");

    });

}

function renderProductosAlmacen(productos) {

    if (!productos.length) {

        almacenMensaje(
            "No se encontraron productos con estos filtros.",
            "bi-search"
        );

        return;
    }

    const merma = almacenState.seccion === "mermas";
    const tarjetas = almacenState.diseno === "cards";

    const html = productos.map(function(p) {

        const id = Number(p.id);
        const nombre = almacenEscapar(p.name);
        const codigo = almacenEscapar(p.code || "Sin código");
        const categoria = almacenEscapar(
            p.categoria_nombre || "Sin categoría"
        );
        const unidad = almacenEscapar(p.unit || "");
        const barcode = almacenEscapar(p.barcode || "—");
        const saldo = almacenDecimal(p.stock ?? "0");
        const stock = almacenFormato(saldo);
        const minimo = almacenDecimal(p.stock_minimo ?? "0");

        const color = saldo <= 0n
            ? "text-danger"
            : minimo > 0n && saldo <= minimo
                ? "text-warning"
                : "text-success";

        const estadoStock = saldo < 0n
            ? "Stock negativo"
            : saldo === 0n
                ? "Sin existencias"
                : minimo > 0n && saldo <= minimo
                    ? "Stock bajo" : "";

        const acciones = `
            <div class="d-flex align-items-center gap-2">

                <button type="button"
                        class="btn btn-sm btn-outline-${merma ? "danger" : "success"} js-alm-ajustar"
                        data-id="${id}">
                    <i class="bi bi-${merma ? "box-seam" : "sliders2"} me-1"></i>
                    ${merma ? "Merma" : "Ajustar"}
                </button>

                <button type="button"
                        class="btn btn-sm btn-outline-secondary js-alm-historial-producto"
                        data-id="${id}"
                        title="Historial del producto"
                        aria-label="Historial del producto">
                    <i class="bi bi-clock-history"></i>
                </button>

            </div>`;

        const info = `
            <div class="d-flex align-items-center gap-3">

                ${almacenFoto(p.image_path)}

                <div class="min-w-0">
                    <div class="fw-semibold text-break">${nombre}</div>
                    <small class="text-secondary">${categoria}</small>
                </div>

            </div>`;

        if (tarjetas) {

            return `
                <div class="col-6 col-lg-4 col-xl-3">

                    <article class="card alm-card h-100">

                        <div class="card-body p-3">

                            ${info}

                            <small class="text-secondary d-block mt-3">
                                Código: ${codigo}
                            </small>

                            <small class="text-secondary d-block mt-3">
                                Existencias
                            </small>

                            <div class="h4 fw-bold mb-0 alm-stock ${color}">
                                ${stock}
                                <small class="fs-6 fw-normal">${unidad}</small>
                            </div>

                            <small class="${color}">
                                ${estadoStock}
                            </small>

                        </div>

                        <div class="card-footer bg-transparent border-top p-2">
                            ${acciones}
                        </div>

                    </article>

                </div>`;
        }

        return `
            <tr>

                <td style="min-width:220px">
                    ${info}
                </td>

                <td class="text-nowrap">${codigo}</td>

                <td class="text-nowrap">
                    <small>${barcode}</small>
                </td>

                <td>
                    <span class="badge bg-light text-secondary border">
                        ${unidad}
                    </span>
                </td>

                <td class="text-end">
                    <strong class="alm-stock ${color}">
                        ${stock}
                    </strong>

                    <small class="d-block ${color}">
                        ${estadoStock}
                    </small>
                </td>

                <td>${acciones}</td>

            </tr>`;

    }).join("");

    if (tarjetas) {

        $("#almContenido").html(`
            <div class="row g-3">${html}</div>
        `);

        return;
    }

    $("#almContenido").html(`
        <div class="table-responsive">

            <table class="table table-hover alm-tabla align-middle mb-0">

                <thead>
                    <tr>
                        <th>PRODUCTO</th>
                        <th>CÓDIGO</th>
                        <th>CÓDIGO DE BARRAS</th>
                        <th>UNIDAD</th>
                        <th class="text-end">EXISTENCIAS</th>
                        <th>ACCIONES</th>
                    </tr>
                </thead>

                <tbody>${html}</tbody>

            </table>

        </div>
    `);

}

function renderMovimientosAlmacen(movimientos) {

    if (!movimientos.length) {

        almacenMensaje(
            "Todavía no existen movimientos con estos filtros.",
            "bi-clock-history"
        );

        return;
    }

    const filas = movimientos.map(function(m) {

        const cantidad = almacenDecimal(m.cantidad);
        const color = cantidad < 0n ? "text-danger" : "text-success";

        return `
            <tr>

                <td>
                    <small class="text-nowrap">
                        ${almacenEscapar(m.fecha_alta)}
                    </small>

                    <small class="d-block text-secondary">
                        Movimiento #${almacenEscapar(m.id)}
                    </small>
                </td>

                <td style="min-width:220px">

                    <div class="d-flex align-items-center gap-2">

                        ${almacenFoto(m.image_path)}

                        <div>
                            <div class="fw-semibold">
                                ${almacenEscapar(m.producto)}
                            </div>

                            <small class="text-secondary">
                                ${almacenEscapar(m.code || "")}
                            </small>
                        </div>

                    </div>

                </td>

                <td>
                    <span class="badge bg-light text-dark border">
                        ${almacenEscapar(almacenTipos[m.tipo] || "Movimiento")}
                    </span>

                    <small class="d-block text-secondary">
                        ${almacenEscapar(m.almacen)}
                    </small>
                </td>

                <td class="text-end alm-stock">
                    ${almacenFormato(m.stock_anterior)}
                </td>

                <td class="text-end alm-stock fw-semibold ${color}">
                    ${cantidad > 0n ? "+" : ""}${almacenFormato(cantidad)}
                </td>

                <td class="text-end alm-stock fw-bold">
                    ${almacenFormato(m.stock_resultante)}
                    <small class="text-secondary">
                        ${almacenEscapar(m.unidad)}
                    </small>
                </td>

                <td style="min-width:180px">
                    <small class="text-secondary text-break">
                        ${almacenEscapar(m.observaciones || "—")}
                    </small>
                </td>

            </tr>`;

    }).join("");

    $("#almContenido").html(`
        <div class="table-responsive">

            <table class="table table-hover alm-tabla align-middle mb-0">

                <thead>
                    <tr>
                        <th>FECHA</th>
                        <th>PRODUCTO</th>
                        <th>MOVIMIENTO</th>
                        <th class="text-end">ANTERIOR</th>
                        <th class="text-end">CANTIDAD</th>
                        <th class="text-end">RESULTANTE</th>
                        <th>OBSERVACIONES</th>
                    </tr>
                </thead>

                <tbody>${filas}</tbody>

            </table>

        </div>
    `);

}

function renderPaginacionAlmacen(pagina,paginas) {

    const $contenedor = $("#almPaginacion").empty();

    if (paginas <= 1) return;

    function boton(numero,texto,deshabilitado = false,activo = false) {

        return $("<button>",{
            type:"button",
            class:"btn btn-sm js-alm-pagina "+
                (activo ? "btn-success" : "btn-outline-secondary"),
            text:texto,
            disabled:deshabilitado
        }).attr("data-pagina",numero);

    }

    $contenedor.append(
        boton(pagina-1,"‹",pagina <= 1)
    );

    const inicio = Math.max(1,pagina-2);
    const fin = Math.min(paginas,pagina+2);

    if (inicio > 1) {
        $contenedor.append(boton(1,"1"));
    }

    if (inicio > 2) {
        $contenedor.append($("<span>").text("…"));
    }

    for (let i = inicio; i <= fin; i++) {
        $contenedor.append(
            boton(i,i,i === pagina,i === pagina)
        );
    }

    if (fin < paginas-1) {
        $contenedor.append($("<span>").text("…"));
    }

    if (fin < paginas) {
        $contenedor.append(boton(paginas,paginas));
    }

    $contenedor.append(
        boton(pagina+1,"›",pagina >= paginas)
    );

}

async function abrirAjusteAlmacen(producto) {

    if (almacenState.guardando) return;

    if (almacenState.pendiente) {

        await Swal.fire(
            "Movimiento pendiente",
            "Primero debes reintentar el movimiento anterior.",
            "warning"
        );

        return;
    }

    const merma = almacenState.seccion === "mermas";
    const stock = almacenDecimal(producto.stock ?? "0");
    const almacenId = almacenState.almacenId;
    const version = state.versionVista;
    const unidad = almacenEscapar(producto.unit);
    const nombre = almacenEscapar(producto.name);

    function calcular() {

        const modo = $("#almAjusteModo").val();
        const cantidad = almacenDecimal($("#almAjusteCantidad").val());

        if (cantidad < 0n ||
            (modo !== "FIJAR" && cantidad === 0n)) {

            throw new Error("Revisa la cantidad capturada.");
        }

        const movimiento = modo === "FIJAR"
            ? cantidad-stock
            : ["SALIDA","MERMA"].includes(modo)
                ? -cantidad : cantidad;

        return {
            modo,
            movimiento,
            resultante:stock+movimiento
        };

    }

    const respuesta = await Swal.fire({

        title:merma ? "Registrar merma" : "Ajustar inventario",
        width:520,

        html:`
            <div class="text-start">

                <div class="d-flex align-items-center gap-3 mb-3">

                    ${almacenFoto(producto.image_path)}

                    <div>
                        <div class="fw-bold">${nombre}</div>
                        <small class="text-secondary">
                            ${almacenEscapar($("#almAlmacen option:selected").text())}
                        </small>
                    </div>

                </div>

                <div class="bg-light border rounded-3 p-3 text-center mb-3">

                    <small class="text-secondary">
                        Existencias actuales
                    </small>

                    <div class="h3 fw-bold text-success mb-0">
                        ${almacenFormato(stock)} ${unidad}
                    </div>

                </div>

                <label for="almAjusteModo" class="form-label fw-semibold">
                    Tipo de operación
                </label>

                <select id="almAjusteModo" class="form-select mb-3">

                    ${merma
                        ? `<option value="MERMA">Registrar pérdida o daño</option>`
                        : `
                            <option value="FIJAR">Establecer existencia física</option>
                            <option value="ENTRADA">Agregar mercancía</option>
                            <option value="SALIDA">Retirar mercancía</option>
                        `
                    }

                </select>

                <label for="almAjusteCantidad"
                       id="almAjusteEtiqueta"
                       class="form-label fw-semibold">

                    ${merma ? "Cantidad de merma" : "Existencias físicas contadas"}

                </label>

                <div class="input-group mb-3">

                    <input id="almAjusteCantidad"
                           class="form-control"
                           type="text"
                           maxlength="21"
                           inputmode="decimal"
                           autocomplete="off"
                           placeholder="0">

                    <span class="input-group-text">
                        ${unidad}
                    </span>

                </div>

                <label for="almAjusteMotivo" class="form-label fw-semibold">
                    Motivo del movimiento *
                </label>

                <textarea id="almAjusteMotivo"
                          class="form-control"
                          rows="2"
                          maxlength="255"
                          placeholder="${merma
                              ? "Ej. Mercancía dañada durante la descarga"
                              : "Ej. Corrección por conteo físico"
                          }"></textarea>

                <div class="row g-2 mt-3">

                    <div class="col-6">
                        <div class="border rounded-3 p-3 h-100">

                            <small class="text-secondary">
                                Movimiento
                            </small>

                            <div class="h5 fw-bold mb-0" id="almAjusteDelta">
                                —
                            </div>

                        </div>
                    </div>

                    <div class="col-6">
                        <div class="border rounded-3 p-3 h-100">

                            <small class="text-secondary">
                                Existencia final
                            </small>

                            <div class="h5 fw-bold mb-0" id="almAjusteFinal">
                                —
                            </div>

                        </div>
                    </div>

                </div>

                <div id="almAjusteAviso"
                     class="alert alert-warning small mt-3 mb-0 d-none">
                    Este movimiento dejará existencias negativas.
                </div>

            </div>
        `,

        showCancelButton:true,
        confirmButtonText:merma ? "Registrar merma" : "Guardar movimiento",
        cancelButtonText:"Cancelar",
        confirmButtonColor:"#086b47",
        reverseButtons:true,
        focusConfirm:false,

        didOpen:function() {

            $("#almAjusteModo,#almAjusteCantidad")
                .on("input change",function() {

                    const modo = $("#almAjusteModo").val();

                    $("#almAjusteEtiqueta").text(
                        modo === "FIJAR"
                            ? "Existencias físicas contadas"
                            : modo === "MERMA"
                                ? "Cantidad de merma"
                                : "Cantidad de mercancía"
                    );

                    try {

                        const r = calcular();

                        $("#almAjusteDelta")
                            .removeClass("text-success text-danger")
                            .addClass(r.movimiento < 0n
                                ? "text-danger" : "text-success")
                            .text(
                                (r.movimiento > 0n ? "+" : "")+
                                almacenFormato(r.movimiento)
                            );

                        $("#almAjusteFinal")
                            .toggleClass("text-danger",r.resultante < 0n)
                            .toggleClass("text-success",r.resultante >= 0n)
                            .text(almacenFormato(r.resultante));

                        $("#almAjusteAviso").toggleClass(
                            "d-none",r.resultante >= 0n
                        );

                    } catch (error) {

                        $("#almAjusteDelta,#almAjusteFinal").text("—");
                        $("#almAjusteAviso").addClass("d-none");
                    }

                });

            $("#almAjusteCantidad").trigger("focus");

        },

        preConfirm:function() {

            try {

                const r = calcular();
                const motivo = $("#almAjusteMotivo").val().trim();

                if (r.movimiento === 0n) {
                    throw new Error("No existe ninguna diferencia de inventario.");
                }

                if (!motivo) {
                    throw new Error("Escribe el motivo del movimiento.");
                }

                if (new TextEncoder().encode(motivo).length > 255) {
                    throw new Error("El motivo excede la longitud permitida.");
                }

                if (!almacenVigente(version) ||
                    almacenId !== almacenState.almacenId) {
                    throw new Error("El almacén seleccionado cambió.");
                }

                // Validar también el saldo final y el movimiento.

                almacenDecimal(almacenFormato(r.resultante));
                almacenDecimal(almacenFormato(r.movimiento));

                return {

                    almacen_id:almacenId,
                    producto_id:producto.id,

                    modo:r.modo === "MERMA"
                        ? "MERMA"
                        : r.modo === "ENTRADA"
                            ? "ENTRADA" : "AJUSTE",

                    cantidad:almacenFormato(r.movimiento),
                    unidad:String(producto.unit).trim(),
                    stock_esperado:almacenFormato(stock),
                    observaciones:motivo,
                    solicitud_id:generarIdSolicitudVenta()

                };

            } catch (error) {

                Swal.showValidationMessage(error.message);
                return false;
            }

        }

    });

    if (!respuesta.isConfirmed || !almacenVigente(version)) return;

    almacenState.pendiente = respuesta.value;

    await guardarAjusteAlmacen();

}

async function guardarAjusteAlmacen() {

    if (almacenState.guardando || !almacenState.pendiente) return;

    const datos = almacenState.pendiente;
    almacenState.guardando = true;

    $("#almReintentar").prop("disabled",true);

    Swal.fire({
        title:"Registrando movimiento",
        text:"Actualizando las existencias del almacén.",
        allowOutsideClick:false,
        allowEscapeKey:false,
        showConfirmButton:false,
        didOpen:() => Swal.showLoading()
    });

    try {

        const r = await almacenAjax(
            "guardarMovimientoAlmacen",datos
        );

        if (r.status !== "ok" || !r.results) {
            throw {responseJSON:r};
        }

        almacenState.pendiente = null;

        await Swal.fire({
            icon:"success",
            title:"Movimiento registrado",
            text:"Existencia actual: "+
                almacenFormato(r.results.stock)+" "+datos.unidad,
            confirmButtonColor:"#086b47"
        });

    } catch (xhr) {

        const mensaje = almacenError(xhr);

        const rechazado = [400,403,404].includes(xhr.status) ||
            (
                xhr.status === 409 &&
                mensaje.startsWith("Las existencias cambiaron")
            );

        if (rechazado) {

            almacenState.pendiente = null;

            await Swal.fire({
                icon:"warning",
                title:"Movimiento no aplicado",
                text:mensaje,
                confirmButtonColor:"#086b47"
            });

        } else {

            // CONSERVAR EXACTAMENTE LA MISMA SOLICITUD

            await Swal.fire({
                icon:"warning",
                title:"Movimiento pendiente de confirmar",
                text:mensaje+
                    " Utiliza Reintentar movimiento sin volver a capturar la operación. "+
                    "No recargues la página hasta resolverlo. Solicitud: "+
                    datos.solicitud_id,
                confirmButtonColor:"#086b47"
            });

        }

    } finally {

        almacenState.guardando = false;

        $("#almReintentar")
            .prop("disabled",false)
            .toggleClass("d-none",!almacenState.pendiente);

        if (state.moduloActual === "almacenes" &&
            $("#almContenido").length) {

            consultarAlmacen(almacenState.pagina);
        }

    }

}