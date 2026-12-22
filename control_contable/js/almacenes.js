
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
    conteo: null,
    claveAjustes: "",
    cargandoConteo: false,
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

function almacenAjax(action, datos = {}, tiempo = 20000) {

    return $.ajax({
        url:"php/index.php",
        type:"POST",
        dataType:"json",
        timeout:tiempo,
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

    const url = "../backend/uploads/products/" +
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
        xhr?.message ||
        "No fue posible completar la operación.";

}

function bindAlmacenes(sesion) {

    if (sesion?.corp_id && sesion?.id && window.CSM_ES_ADMIN) {

        almacenState.claveAjustes =
            "csm:almacen:ajustes:"+sesion.corp_id+":"+sesion.id;

        try {

            const datos = JSON.parse(
                sessionStorage.getItem(almacenState.claveAjustes) || "null"
            );

            almacenState.pendiente = datos?.pendiente ?? null;
            almacenState.conteo = datos?.conteo ?? null;

        } catch (error) {
            console.warn("No se pudo recuperar el avance.",error);
        }

    }

    window.addEventListener("beforeunload",function(e) {

        if (!almacenState.pendiente &&
            !Object.keys(almacenState.conteo?.valores || {}).length) return;

        e.preventDefault();
        e.returnValue = true;

    });

    $(document).on("click","#almAjusteContinuo",function() {
        abrirConteoAlmacen();
    });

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

    $(document).on("click","#almReintentar",async function() {

        if (await guardarAjusteAlmacen()) {
            await abrirConteoAlmacen();
        }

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

    actualizarBotonConteoAlmacen();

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
    actualizarBotonConteoAlmacen();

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
            actualizarBotonConteoAlmacen();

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

    const respuesta = await Swal.fire({

        title:merma ? "Registrar merma" : "Ajustar inventario",
        width:480,

        html:`
            <div class="text-start">

                <div class="d-flex align-items-center gap-3 mb-4">

                    ${almacenFoto(producto.image_path)}

                    <div>
                        <div class="fw-bold">${nombre}</div>
                        <small class="text-secondary">
                            ${almacenEscapar($("#almAlmacen option:selected").text())}
                        </small>
                    </div>

                </div>

                <div class="bg-light border rounded-3 p-3 text-center mb-4">

                    <small class="text-secondary">
                        Inventario actual
                    </small>

                    <div class="h3 fw-bold text-success mb-0">
                        ${almacenFormato(stock)} ${unidad}
                    </div>

                </div>

                <label for="almAjusteCantidad"
                       class="form-label fw-semibold">
                    ${merma ? "Cantidad de merma" : "Nuevo inventario"}
                </label>

                <div class="input-group mb-3">

                    <input id="almAjusteCantidad"
                           class="form-control form-control-lg"
                           type="text"
                           inputmode="decimal"
                           maxlength="21"
                           autocomplete="off"
                           value="${merma ? "" : almacenFormato(stock)}"
                           placeholder="0">

                    <span class="input-group-text">
                        ${unidad}
                    </span>

                </div>

                               <label for="almAjusteMotivo"
                       class="form-label fw-semibold">
                    ${merma ? "Motivo de la merma" : "Motivo del ajuste"}
                </label>

                <textarea id="almAjusteMotivo"
                          class="form-control"
                          rows="2"
                          maxlength="255"
                          placeholder="Describe el motivo del movimiento"></textarea>

                ${merma ? `
                    <div id="almAjusteAviso"
                         class="alert alert-warning small mt-3 mb-0 d-none">
                        Este movimiento dejará existencias negativas.
                    </div>
                ` : ""}

            </div>
        `,

        showCancelButton:true,
        confirmButtonText:merma
            ? "Registrar merma"
            : "Actualizar inventario",
        cancelButtonText:"Cancelar",
        confirmButtonColor:"#086b47",
        reverseButtons:true,
        focusConfirm:false,

        didOpen:function() {

            $("#almAjusteCantidad").trigger("focus").select();

            if (merma) {

                $("#almAjusteCantidad").on("input",function() {

                    try {

                        const cantidad = almacenDecimal(this.value);

                        $("#almAjusteAviso").toggleClass(
                            "d-none",
                            stock-cantidad >= 0n
                        );

                    } catch (error) {

                        $("#almAjusteAviso").addClass("d-none");

                    }

                });

            }

        },

                preConfirm:function() {

            try {

                const cantidad = almacenDecimal(
                    $("#almAjusteCantidad").val()
                );

                if (cantidad < 0n) {
                    throw new Error("Ingresa una cantidad válida.");
                }

                if (!almacenVigente(version) ||
                    almacenId !== almacenState.almacenId) {

                    throw new Error("El almacén seleccionado cambió.");
                }

                const datos = {
                    almacen_id:almacenId,
                    producto_id:producto.id,
                    unidad:String(producto.unit).trim(),
                    stock_esperado:almacenFormato(stock),
                    solicitud_id:generarIdSolicitudVenta(),
                    observaciones:motivoAjusteAlmacen("#almAjusteMotivo")
                };

                if (merma) {

                    if (cantidad === 0n) {
                        throw new Error("Ingresa la cantidad de merma.");
                    }

                    almacenDecimal(almacenFormato(stock-cantidad));

                    datos.modo = "MERMA";
                    datos.cantidad = almacenFormato(-cantidad);

                } else {

                    if (cantidad === stock) {
                        throw new Error(
                            "No existen cambios en el inventario."
                        );
                    }

                    almacenDecimal(almacenFormato(cantidad-stock));

                    datos.modo = "AJUSTE";
                    datos.stock_nuevo = almacenFormato(cantidad);

                }

                return datos;

            } catch (error) {

                Swal.showValidationMessage(error.message);
                return false;

            }

        }

    });

    if (!respuesta.isConfirmed || !almacenVigente(version)) return;

    almacenState.pendiente = respuesta.value;
    conservarEstadoAlmacen();

    await guardarAjusteAlmacen();

}

async function guardarAjusteAlmacen() {

    if (almacenState.guardando || !almacenState.pendiente) return false;

    const datos = almacenState.pendiente;
    const lote = datos.lote === true;

    let continuar = false;

    almacenState.guardando = true;

    $("#almReintentar").prop("disabled",true);

    actualizarBotonConteoAlmacen();

    Swal.fire({
        title:lote ? "Registrando ajustes" : "Registrando movimiento",
        text:"Actualizando las existencias del almacén.",
        allowOutsideClick:false,
        allowEscapeKey:false,
        showConfirmButton:false,
        didOpen:() => Swal.showLoading()
    });

    try {

        if (lote) {

            const resultados = await enviarConteoAlmacen(datos);

            const registrados = resultados.filter(r => r.ok).length;
            const revisar = resultados.length-registrados;

            continuar = cerrarGuardadoConteoAlmacen(datos);

            await Swal.fire({

                icon:revisar ? "warning" : "success",

                title:revisar
                    ? "Ajustes procesados con observaciones"
                    : "Ajustes registrados",

                width:900,

                html:`
                    <div class="text-start">

                        <div class="d-flex flex-wrap gap-3 mb-3">

                            <strong class="text-success">
                                ${registrados} registrados
                            </strong>

                            <strong class="text-danger">
                                ${revisar} por revisar
                            </strong>

                        </div>

                        ${resumenConteoAlmacen(datos.items,resultados)}

                        ${revisar ? `
                            <p class="small text-secondary mt-3 mb-0">
                                Vuelve a consultar los productos marcados
                                para revisión antes de ajustarlos nuevamente.
                            </p>
                        ` : ""}

                    </div>
                `,

                confirmButtonText:continuar ? "Continuar conteo" : "Aceptar",
                confirmButtonColor:"#086b47",
                allowOutsideClick:false,
                allowEscapeKey:false

            });

        } else {

            const r = await almacenAjax(
                "guardarMovimientoAlmacen",datos
            );

            if (r.status !== "ok" || !r.results) {
                throw {responseJSON:r};
            }

            almacenState.pendiente = null;

            conservarEstadoAlmacen();

            await Swal.fire({
                icon:"success",
                title:"Movimiento registrado",
                text:"Existencia actual: "+
                    almacenFormato(r.results.stock)+" "+datos.unidad,
                confirmButtonColor:"#086b47"
            });

        }

    } catch (xhr) {

        const mensaje = almacenError(xhr);

        const rechazado = !lote && (
            [400,403,404].includes(xhr.status) ||
            (
                xhr.status === 409 &&
                mensaje.startsWith("Las existencias cambiaron")
            )
        );

        if (rechazado) {

            almacenState.pendiente = null;

            conservarEstadoAlmacen();

            await Swal.fire({
                icon:"warning",
                title:"Movimiento no aplicado",
                text:mensaje,
                confirmButtonColor:"#086b47"
            });

        } else {

            const detalle = lote
                ? datos.resultados.length+" de "+datos.items.length+
                  " ajustes con resultado confirmado."
                : "Solicitud: "+datos.solicitud_id+".";

            await Swal.fire({
                icon:"warning",
                title:"Guardado pendiente de confirmar",
                text:mensaje+" "+detalle+
                    " Utiliza Reintentar movimiento sin volver a capturar los ajustes.",
                confirmButtonColor:"#086b47"
            });

        }

    } finally {

        almacenState.guardando = false;

        $("#almReintentar")
            .prop("disabled",false)
            .toggleClass("d-none",!almacenState.pendiente);

        actualizarBotonConteoAlmacen();

        if (state.moduloActual === "almacenes" &&
            $("#almContenido").length) {

            consultarAlmacen(almacenState.pagina);
        }

    }

    return continuar;

}

function actualizarBotonConteoAlmacen() {

    $("#almAjusteContinuo")
        .toggleClass("d-none",
            almacenState.vista !== "stock" ||
            almacenState.seccion === "mermas"
        )
        .prop("disabled",
            almacenState.cargandoConteo ||
            almacenState.guardando ||
            !!almacenState.pendiente ||
            (!almacenState.conteo && !almacenState.productos.size)
        )
        .find("span").text(
            almacenState.cargandoConteo
                ? "Cargando productos..."
                : almacenState.conteo
                    ? "Continuar ajuste"
                    : "Ajuste continuo"
        );

}

function conservarEstadoAlmacen() {

    actualizarBotonConteoAlmacen();

    if (!almacenState.claveAjustes) return;

    try {

        const {conteo,pendiente} = almacenState;

        if (conteo || pendiente) {

            sessionStorage.setItem(
                almacenState.claveAjustes,
                JSON.stringify({conteo,pendiente})
            );

        } else {

            sessionStorage.removeItem(almacenState.claveAjustes);
        }

    } catch (error) {
        console.warn("No se pudo conservar el avance en la sesión.",error);
    }

}

function motivoAjusteAlmacen(selector) {

    const motivo = String($(selector).val() ?? "").trim();

    if (!motivo) {
        throw new Error("Escribe el motivo del movimiento.");
    }

    if (motivo.includes("\0") ||
        new TextEncoder().encode(motivo).length > 255) {

        throw new Error("Revisa el contenido o longitud del motivo.");
    }

    return motivo;

}

function cambioConteoAlmacen(p,valor) {

    if (!String(valor ?? "").trim()) return null;

    const anterior = almacenDecimal(p.stock ?? "0");
    const nuevo = almacenDecimal(valor);

    if (nuevo < 0n) {
        throw new Error("El inventario no puede ser negativo.");
    }

    if (nuevo === anterior) return null;

    almacenDecimal(almacenFormato(nuevo-anterior));

    return {
        producto_id:Number(p.id),
        nombre:p.name,
        codigo:p.code,
        unidad:String(p.unit ?? "").trim(),
        stock_esperado:almacenFormato(anterior),
        stock_nuevo:almacenFormato(nuevo)
    };

}

function diferenciaConteoAlmacen(cambio) {

    if (!cambio) {
        return '<span class="text-secondary">—</span>';
    }

    const diferencia =
        almacenDecimal(cambio.stock_nuevo) -
        almacenDecimal(cambio.stock_esperado);

    return `
        <strong class="${diferencia > 0n ? "text-success" : "text-danger"}">
            ${diferencia > 0n ? "+" : ""}${almacenFormato(diferencia)}
        </strong>`;

}

function resumenConteoAlmacen(items,resultados = null) {

    const mapa = new Map(
        (resultados || []).map(r => [Number(r.producto_id),r])
    );

    return `
        <div class="table-responsive border rounded-3"
             style="max-height:43vh;overflow:auto">

            <table class="table table-sm align-middle mb-0 text-start">

                <thead class="sticky-top bg-body">
                    <tr>
                        <th>Producto</th>
                        <th>Unidad</th>
                        <th class="text-end">Anterior</th>
                        <th class="text-end">Nuevo</th>
                        <th class="text-end">Diferencia</th>
                        ${resultados ? "<th>Resultado</th>" : ""}
                    </tr>
                </thead>

                <tbody>
                    ${items.map(c => {

                        const r = mapa.get(c.producto_id);

                        return `
                            <tr>

                                <td class="text-break">
                                    <div class="fw-semibold">
                                        ${almacenEscapar(c.nombre)}
                                    </div>
                                    <small class="text-secondary">
                                        ${almacenEscapar(c.codigo || "—")}
                                    </small>
                                </td>

                                <td>${almacenEscapar(c.unidad)}</td>

                                <td class="text-end">
                                    ${almacenEscapar(c.stock_esperado)}
                                </td>

                                <td class="text-end">
                                    ${almacenEscapar(c.stock_nuevo)}
                                </td>

                                <td class="text-end">
                                    ${diferenciaConteoAlmacen(c)}
                                </td>

                                ${resultados ? `
                                    <td>
                                        ${r?.ok
                                            ? `<span class="text-success fw-semibold">
                                                Registrado
                                               </span>`
                                            : `<span class="text-danger fw-semibold">
                                                Revisar
                                               </span>
                                               <small class="d-block text-break">
                                                   ${almacenEscapar(r?.mensaje || "Sin confirmar")}
                                               </small>`}
                                    </td>
                                ` : ""}

                            </tr>`;

                    }).join("")}
                </tbody>

            </table>

        </div>`;

}

async function consultarProductosConteoAlmacen(filtros,vigente,progreso) {

    const productos = new Map();

    let total = null;
    let paginas = 1;

    for (let pagina = 1; pagina <= paginas; pagina++) {

        if (!vigente()) {
            throw new Error(
                "Los filtros cambiaron. Inicia nuevamente el ajuste."
            );
        }

        const r = await almacenAjax("getInventarioAlmacen",{
            ...filtros,
            pagina:pagina,
            limite:100
        },60000);

        if (!vigente()) {
            throw new Error(
                "Los filtros cambiaron. Inicia nuevamente el ajuste."
            );
        }

        const datos = r?.results;

        if (r?.status !== "ok" || !Array.isArray(datos?.productos)) {
            throw new Error(
                r?.answer || "No fue posible consultar los productos."
            );
        }

        const cantidad = Number(datos.total);
        const paginasRecibidas = Number(datos.paginas);

        if (!Number.isSafeInteger(cantidad) || cantidad < 0 ||
            paginasRecibidas !== Math.max(1,Math.ceil(cantidad/100)) ||
            Number(datos.pagina) !== pagina ||
            Number(datos.limite) !== 100) {

            throw new Error("La respuesta de inventario no es válida.");
        }

        if (total === null) {

            total = cantidad;
            paginas = paginasRecibidas;

        } else if (cantidad !== total || paginasRecibidas !== paginas) {

            throw new Error(
                "El catálogo cambió durante la consulta. Inicia nuevamente."
            );

        }

        const esperados = Math.min(
            100,Math.max(0,total-(pagina-1)*100)
        );

        if (datos.productos.length !== esperados) {
            throw new Error(
                "La consulta de inventario quedó incompleta. Intenta nuevamente."
            );
        }

        for (const p of datos.productos) {

            const id = Number(p.id);

            if (!Number.isSafeInteger(id) || id <= 0 || productos.has(id)) {
                throw new Error(
                    "El catálogo cambió durante la consulta. Inicia nuevamente."
                );
            }

            productos.set(id,p);

        }

        progreso(productos.size,total);

    }

    if (productos.size !== total) {
        throw new Error("No se pudo recuperar el inventario completo.");
    }

    return Array.from(productos.values());

}

async function abrirConteoAlmacen() {

    if (almacenState.guardando || almacenState.pendiente ||
        almacenState.cargandoConteo || !almacenState.almacenId ||
        almacenState.vista !== "stock" ||
        almacenState.seccion === "mermas") return;

    const version = state.versionVista;

    const filtros = {
        almacen_id:almacenState.almacenId,
        categoria_id:almacenState.categoriaId,
        buscar:almacenState.buscar
    };

    const vistaVigente = () =>
        almacenVigente(version) &&
        almacenState.vista === "stock" &&
        almacenState.seccion !== "mermas";

    const consultaVigente = () =>
        vistaVigente() &&
        filtros.almacen_id === almacenState.almacenId &&
        filtros.categoria_id === almacenState.categoriaId &&
        filtros.buscar === almacenState.buscar;

    // RECUPERAR CONTEO PREVIO O INICIAR UNO NUEVO

    if (almacenState.conteo) {

        const anterior = almacenState.conteo;
        const f = anterior.filtros;

        if (!f ||
            f.almacen_id !== filtros.almacen_id ||
            f.categoria_id !== filtros.categoria_id ||
            f.buscar !== filtros.buscar) {

            const respuesta = await Swal.fire({

                icon:"info",
                title:"Tienes un ajuste pausado",
                text:"Conteo anterior: "+anterior.alcance+
                    ". Puedes continuarlo o finalizarlo antes de iniciar otro.",
                showCancelButton:true,
                confirmButtonText:"Continuar ajuste anterior",
                cancelButtonText:"Volver",
                confirmButtonColor:"#086b47"

            });

            if (!respuesta.isConfirmed || !vistaVigente()) return;

        }

    } else {

        const alcance = [
            $("#almAlmacen option:selected").text(),
            $("#almCategoria option:selected").text(),
            filtros.buscar ? "Búsqueda: "+filtros.buscar : ""
        ].filter(Boolean).join(" · ");

        almacenState.cargandoConteo = true;

        actualizarBotonConteoAlmacen();

        Swal.fire({
            title:"Preparando ajuste continuo",
            text:"Consultando todos los productos seleccionados.",
            allowOutsideClick:false,
            allowEscapeKey:false,
            showConfirmButton:false,
            didOpen:() => Swal.showLoading()
        });

        const popup = Swal.getPopup();

        try {

            const productos = await consultarProductosConteoAlmacen(
                filtros,
                consultaVigente,
                (cargados,total) => {

                    if (Swal.getPopup() === popup) {

                        Swal.update({
                            text:cargados.toLocaleString("es-MX")+" de "+
                                total.toLocaleString("es-MX")+" productos cargados."
                        });

                    }

                }
            );

            if (!consultaVigente()) return;

            if (!productos.length) {
                throw new Error(
                    "No hay productos con los filtros seleccionados."
                );
            }

            almacenState.conteo = {
                id:generarIdSolicitudVenta(),
                almacen_id:filtros.almacen_id,
                filtros:filtros,
                alcance:alcance+" · "+
                    productos.length.toLocaleString("es-MX")+" productos",
                productos:productos.map(p => ({
                    id:Number(p.id),
                    name:p.name,
                    code:p.code,
                    unit:p.unit,
                    stock:String(p.stock ?? "0"),
                    image_path:p.image_path
                })),
                indice:0,
                valores:{},
                resultados:{},
                motivo:""
            };

            conservarEstadoAlmacen();

        } catch (error) {

            if (vistaVigente()) {

                await Swal.fire({
                    icon:"warning",
                    title:"No se pudo iniciar el ajuste",
                    text:almacenError(error),
                    confirmButtonColor:"#086b47"
                });

            }

            return;

        } finally {

            almacenState.cargandoConteo = false;

            actualizarBotonConteoAlmacen();

            if (Swal.getPopup() === popup) Swal.close();

        }

    }

    const c = almacenState.conteo;

    function vigente() {

        return almacenVigente(version) &&
            almacenState.conteo === c &&
            almacenState.vista === "stock" &&
            almacenState.seccion !== "mermas";

    }

    // ACTUALIZAR LOS CONTADORES

    function actualizar() {

        const p = c.productos[c.indice];

        let cambios = 0;
        let errores = 0;

        c.productos.forEach(function(item) {

            if (c.resultados[item.id]) return;

            try {

                if (cambioConteoAlmacen(item,c.valores[item.id])) {
                    cambios++;
                }

            } catch (error) {
                errores++;
            }

        });

        const registrados = Object.values(c.resultados)
            .filter(r => r.ok).length;

        const revisar = Object.keys(c.resultados).length-registrados;

        $("#almConteoEstado").text(
            registrados+" registrados · "+cambios+" pendientes"+
            (errores ? " · "+errores+" cantidades inválidas" : "")+
            (revisar ? " · "+revisar+" por revisar" : "")
        );

        try {

            $("#almConteoDiferencia").removeClass("text-danger").html(
                diferenciaConteoAlmacen(
                    cambioConteoAlmacen(p,c.valores[p.id])
                )
            );

        } catch (error) {

            $("#almConteoDiferencia")
                .text(error.message)
                .addClass("text-danger");

        }

    }

    // MOSTRAR EL PRODUCTO ACTUAL

    function pintar() {

        const p = c.productos[c.indice];
        const resultado = c.resultados[p.id];

        $("#almConteoProducto").html(`

            <div class="d-flex align-items-center gap-3 mb-3">

                ${almacenFoto(p.image_path)}

                <div>
                    <div class="fw-bold text-break">
                        ${almacenEscapar(p.name)}
                    </div>

                    <small class="text-secondary">
                        Código: ${almacenEscapar(p.code || "—")}
                    </small>
                </div>

            </div>

            <div class="border rounded-3 bg-body-tertiary
                        text-center p-3 mb-3">

                <small class="text-secondary">
                    ${resultado?.ok
                        ? "Última existencia confirmada"
                        : "Existencia al consultar"}
                </small>

                <div class="h3 fw-bold text-success mb-0">
                    ${almacenFormato(p.stock)}
                    ${almacenEscapar(p.unit)}
                </div>

            </div>

            ${resultado ? `

                <div class="alert alert-${resultado.ok ? "success" : "warning"}
                            small mb-0">

                    ${resultado.ok
                        ? "Este ajuste ya fue registrado."
                        : mensajeRevisarConteo(resultado)}

                </div>

            ` : `

                <label for="almConteoCantidad"
                       class="form-label fw-semibold">
                    Nuevo inventario
                </label>

                <div class="input-group">

                    <input id="almConteoCantidad"
                           type="text"
                           inputmode="decimal"
                           maxlength="21"
                           autocomplete="off"
                           class="form-control form-control-lg"
                           placeholder="Sin cambio"
                           value="${almacenEscapar(c.valores[p.id] ?? "")}">

                    <span class="input-group-text">
                        ${almacenEscapar(p.unit)}
                    </span>

                </div>

                <div class="d-flex justify-content-between mt-2">

                    <small class="text-secondary">
                        Diferencia
                    </small>

                    <span id="almConteoDiferencia"></span>

                </div>

            `}

        `);

        $("#almConteoPosicion").text(
            (c.indice+1)+" de "+c.productos.length
        );

        $("#almConteoProgreso").css(
            "width",((c.indice+1)*100/c.productos.length)+"%"
        );

        $("#almConteoAnterior").prop(
            "disabled",c.indice === 0
        );

        $("#almConteoSiguiente").prop(
            "disabled",c.indice === c.productos.length-1
        );

        actualizar();

        $("#almConteoCantidad").trigger("focus").select();

    }

    function mensajeRevisarConteo(r) {

        return "Revisa este producto al actualizar el inventario. "+
            almacenEscapar(r.mensaje || "No se confirmó el ajuste.");

    }

    // VENTANA DE CAPTURA CONTINUA

    while (vigente()) {

        const captura = await Swal.fire({

            title:"Ajuste continuo",
            width:540,

            html:`
                <div class="text-start">

                    <small class="text-secondary d-block mb-3">
                        ${almacenEscapar(c.alcance)}
                    </small>

                    <div id="almConteoProducto"></div>

                    <div class="d-flex justify-content-between
                                align-items-center gap-2 mt-3">

                        <button type="button"
                                id="almConteoAnterior"
                                class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-chevron-left"></i> Anterior
                        </button>

                        <strong id="almConteoPosicion"
                                class="small"></strong>

                        <button type="button"
                                id="almConteoSiguiente"
                                class="btn btn-sm btn-outline-success">
                            Siguiente <i class="bi bi-chevron-right"></i>
                        </button>

                    </div>

                    <div class="progress mt-3"
                         style="height:5px"
                         aria-hidden="true">

                        <div class="progress-bar bg-success"
                             id="almConteoProgreso"></div>

                    </div>

                    <small class="text-secondary d-block mt-3">
                        Enter avanza. Deja vacío para omitir;
                        escribe 0 para dejar sin stock.
                    </small>

                    <div id="almConteoEstado"
                         class="small fw-semibold mt-2"
                         aria-live="polite"></div>

                </div>
            `,

            showCancelButton:true,
            showDenyButton:true,
            confirmButtonText:"Revisar y guardar",
            cancelButtonText:"Pausar",
            denyButtonText:"Finalizar",
            denyButtonColor:"#6c757d",
            confirmButtonColor:"#086b47",
            focusConfirm:false,
            allowOutsideClick:false,
            allowEscapeKey:false,

            didOpen:function() {

                const $html = $(Swal.getHtmlContainer());

                $html.on("input","#almConteoCantidad",function() {

                    const id = c.productos[c.indice].id;

                    if (this.value.trim()) {
                        c.valores[id] = this.value;
                    } else {
                        delete c.valores[id];
                    }

                    actualizar();
                    conservarEstadoAlmacen();

                });

                $html.on("click",
                    "#almConteoAnterior,#almConteoSiguiente",
                    function() {

                        c.indice += this.id === "almConteoAnterior" ? -1 : 1;

                        conservarEstadoAlmacen();
                        pintar();

                    }
                );

                $html.on("keydown","#almConteoCantidad",function(e) {

                    if (e.key !== "Enter") return;

                    e.preventDefault();
                    e.stopPropagation();

                    if (c.indice < c.productos.length-1) {

                        c.indice++;

                        conservarEstadoAlmacen();
                        pintar();

                    } else {

                        Swal.clickConfirm();
                    }

                });

                pintar();

            },

            preConfirm:function() {

                const cambios = [];

                for (let i = 0; i < c.productos.length; i++) {

                    const p = c.productos[i];

                    if (c.resultados[p.id]) continue;

                    try {

                        const cambio = cambioConteoAlmacen(
                            p,c.valores[p.id]
                        );

                        if (cambio) cambios.push(cambio);

                    } catch (error) {

                        c.indice = i;

                        conservarEstadoAlmacen();
                        pintar();

                        Swal.showValidationMessage(error.message);

                        return false;

                    }

                }

                if (!cambios.length) {

                    Swal.showValidationMessage(
                        "No hay ajustes pendientes para guardar."
                    );

                    return false;
                }

                return cambios;

            }

        });

        if (!vigente()) return;

        // FINALIZAR EL CONTEO

        if (captura.isDenied) {

            const salir = await Swal.fire({

                icon:"warning",
                title:"¿Finalizar el conteo?",
                text:"Se cerrará la captura. Los ajustes registrados se conservan. Las cantidades pendientes se descartarán.",
                showCancelButton:true,
                confirmButtonText:"Finalizar conteo",
                cancelButtonText:"Volver",
                confirmButtonColor:"#086b47"

            });

            if (!salir.isConfirmed) continue;

            almacenState.conteo = null;
            conservarEstadoAlmacen();

            return;

        }

        // PAUSAR SIN APLICAR LOS CAMBIOS PENDIENTES

        if (!captura.isConfirmed) {

            conservarEstadoAlmacen();

            return;

        }

        // RESUMEN DEL GUARDADO ACTUAL

        const cambios = captura.value;

        const aumentos = cambios.filter(p =>
            almacenDecimal(p.stock_nuevo) >
            almacenDecimal(p.stock_esperado)
        ).length;

        const resumen = await Swal.fire({

            title:"Guardar ajustes capturados",
            width:900,

            html:`
                <div class="text-start">

                    <small class="text-secondary d-block mb-3">
                        ${almacenEscapar(c.alcance)}
                    </small>

                    <div class="d-flex flex-wrap gap-3 small mb-3">

                        <strong>
                            ${cambios.length} ajustes
                        </strong>

                        <span class="text-success">
                            ${aumentos} aumentan
                        </span>

                        <span class="text-danger">
                            ${cambios.length-aumentos} disminuyen
                        </span>

                    </div>

                    ${resumenConteoAlmacen(cambios)}

                    <label for="almConteoMotivo"
                           class="form-label fw-semibold mt-3">
                        Motivo del ajuste
                    </label>

                    <textarea id="almConteoMotivo"
                              class="form-control"
                              rows="2"
                              maxlength="255"
                              placeholder="Ej. Conteo físico">${almacenEscapar(c.motivo)}</textarea>

                    <label for="almConteoDestino"
                           class="form-label fw-semibold mt-3">
                        Después de guardar
                    </label>

                    <select id="almConteoDestino"
                            class="form-select">

                        <option value="continuar">
                            Guardar y continuar
                        </option>

                        <option value="pausar">
                            Guardar y retomar después
                        </option>

                        <option value="finalizar">
                            Guardar y finalizar el conteo
                        </option>

                    </select>

                </div>
            `,

            showCancelButton:true,
            confirmButtonText:"Aplicar "+cambios.length+" ajustes",
            cancelButtonText:"Volver a la captura",
            confirmButtonColor:"#086b47",
            reverseButtons:true,
            focusConfirm:false,
            allowOutsideClick:false,
            allowEscapeKey:false,

            didOpen:function() {

                if (c.indice === c.productos.length-1) {
                    $("#almConteoDestino").val("finalizar");
                }

                $("#almConteoMotivo").on("input",function() {

                    c.motivo = this.value;

                    conservarEstadoAlmacen();

                }).trigger("focus");

            },

            preConfirm:function() {

                try {

                    const destino = $("#almConteoDestino").val();
                    const p = c.productos[c.indice];

                    const avanzar =
                        !!String(c.valores[p.id] ?? "").trim() ||
                        !!c.resultados[p.id];

                    return {
                        lote:true,
                        conteo_id:c.id,
                        almacen_id:c.almacen_id,
                        observaciones:motivoAjusteAlmacen("#almConteoMotivo"),
                        destino:destino,
                        siguiente:Math.min(
                            c.indice+(avanzar ? 1 : 0),
                            c.productos.length-1
                        ),
                        items:cambios.map(p => ({
                            ...p,
                            solicitud_id:generarIdSolicitudVenta()
                        })),
                        resultados:[]
                    };

                } catch (error) {

                    Swal.showValidationMessage(error.message);
                    return false;

                }

            }

        });

        if (!vigente()) return;

        if (!resumen.isConfirmed) continue;

        almacenState.pendiente = resumen.value;

        conservarEstadoAlmacen();

        if (!await guardarAjusteAlmacen()) return;

    }

}

async function enviarConteoAlmacen(lote) {

    while (lote.resultados.length < lote.items.length) {

        const inicio = lote.resultados.length;
        const bloque = lote.items.slice(inicio,inicio+25);

        Swal.update({
            text:inicio+" de "+lote.items.length+" ajustes procesados."
        });

        const r = await almacenAjax("guardarAjustesAlmacen",{
            almacen_id:lote.almacen_id,
            observaciones:lote.observaciones,
            items:JSON.stringify(
                bloque.map(({nombre,codigo,...datos}) => datos)
            )
        },60000);

        const resultados = r?.results?.movimientos;

        if (r?.status !== "ok" ||
            !Array.isArray(resultados) ||
            resultados.length !== bloque.length ||
            !resultados.every((m,i) =>
                Number(m.producto_id) === bloque[i].producto_id &&
                m.solicitud_id === bloque[i].solicitud_id &&
                typeof m.ok === "boolean"
            )) {

            throw new Error(
                "No se pudo confirmar el resultado del bloque."
            );
        }

        resultados.forEach(r => {
            if (r.ok) almacenDecimal(r.stock);
        });

        lote.resultados.push(...resultados);

        conservarEstadoAlmacen();

    }

    return lote.resultados;

}

function cerrarGuardadoConteoAlmacen(lote) {

    const c = almacenState.conteo;

    if (c && c.id === lote.conteo_id) {

        lote.resultados.forEach(function(r) {

            const id = Number(r.producto_id);
            const p = c.productos.find(p => p.id === id);

            if (!p) return;

            if (r.ok) {
                p.stock = almacenFormato(r.stock);
            }

            c.resultados[id] = r;

            delete c.valores[id];

        });

        c.indice = lote.siguiente;
        c.motivo = lote.observaciones;

        if (lote.destino === "finalizar") {
            almacenState.conteo = null;
        }

    }

    almacenState.pendiente = null;

    conservarEstadoAlmacen();

    return lote.destino === "continuar" &&
        almacenState.conteo === c && !!c;

}