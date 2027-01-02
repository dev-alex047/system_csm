
// COLORES DE IMPRESIÓN DE NOTAS

const COLORES_NOTA = {
    COLOR: {
        nombre: "Verde corporativo",
        hex: "#19845B",
        grupo: "Corporativos"
    },
    AZUL: {
        nombre: "Azul marino",
        hex: "#1E40AF",
        grupo: "Corporativos"
    },
    VINO: {
        nombre: "Vino tinto",
        hex: "#782F40",
        grupo: "Corporativos"
    },
    BRONCE: {
        nombre: "Bronce oscuro",
        hex: "#805C32",
        grupo: "Corporativos"
    },
    PIZARRA: {
        nombre: "Azul pizarra",
        hex: "#334155",
        grupo: "Neutros"
    },
    GRAFITO: {
        nombre: "Negro grafito",
        hex: "#303030",
        grupo: "Neutros"
    },
    GRIS: {
        nombre: "Escala de grises",
        hex: "#606060",
        grupo: "Neutros"
    }
};
// CONFIGURACIÓN DE MÓDULOS
const modulos = {
   
    ventas: {
        nombre: "Ventas",
        items: [
            {
                id: "cotizaciones",
                nombre: "Cotizaciones",
                icono: "file-earmark-text",
                descripcion: "Crea y administra tus cotizaciones comerciales."
            },
            {
                id: "listado",
                nombre: "Ventas",
                icono: "receipt",
                descripcion: "Consulta y administra las ventas de tu negocio."
            },
            {
                id: "captura",
                nombre: "Nueva venta",
                icono: "cart-plus",
                descripcion: "Agrega artículos y registra una nueva operación."
            },
            {
                id: "cotizador",
                nombre: "Costos y precios",
                icono: "calculator",
                descripcion: "Administra los precios de materiales y las tarifas de entrega."
            }
        ]
    },

    compras: {
        nombre: "Compras",
        items: [
            {
                id: "ordenes_compra",
                nombre: "Órdenes de compra",
                icono: "clipboard-check",
                descripcion: "Genera y administra tus órdenes de compra."
            },
            {
                id: "compras_inventario",
                nombre: "Compras de inventario",
                icono: "box-arrow-in-down",
                descripcion: "Registra compras directas y recepciones de mercancía."
            }
        ]
    },

    caja: {
        nombre: "Caja y egresos",
        items: [
            {id:"arqueo",nombre:"Control de caja",icono:"wallet2",descripcion:"Apertura, movimientos de efectivo y cierre de caja."},
            {id:"egresos",nombre:"Gastos y salidas",icono:"arrow-up-right-circle",descripcion:"Registra gastos y pagos en efectivo o transferencia."}
        ]
    },
    cuentas: {
        nombre: "Cuentas",
        items: [
            {id:"cobrar",nombre:"Cuentas por cobrar",icono:"person-check",descripcion:"Consulta créditos, abonos y saldos pendientes."},
            {id:"pagar",nombre:"Cuentas por pagar",icono:"credit-card",descripcion:"Control de compromisos y pagos a proveedores."}
        ]
    },
    panel: {
        nombre: "Panel y reportes",
        items: [
            {id:"resumen",nombre:"Resumen general",icono:"grid-1x2",descripcion:"Indicadores de ingresos, egresos y movimientos recientes."},
            {id:"reportes",nombre:"Reportes",icono:"bar-chart",descripcion:"Reportes de ventas, egresos, clientes y caja."}
        ]
    },

    almacenes: {
    nombre: "Almacenes",
    items: [
        {
            id:"inventario",
            nombre:"Inventario",
            icono:"boxes",
            descripcion:"Consulta y administra las existencias de tus productos."
        },
        {
            id:"transito",
            nombre:"Inventario en tránsito",
            icono:"truck",
            descripcion:"Control de mercancía enviada y pendiente de recibir."
        },
        {
            id:"solicitudes",
            nombre:"Solicitudes de inventario",
            icono:"clipboard-check",
            descripcion:"Administra las solicitudes de mercancía entre almacenes."
        },
        {
            id:"mermas",
            nombre:"Mermas",
            icono:"box-seam",
            descripcion:"Registra pérdidas, daños y mercancía inutilizable."
        },
        {
            id:"consignacion",
            nombre:"En consignación",
            icono:"box-arrow-right",
            descripcion:"Control de mercancía entregada o recibida en consignación."
        }
    ]
},

};

const state = {
    moduloActual: null,
    submoduloActual: null,
    versionVista: 0
};

state.ventaNota = crearBorradorVentaNota();
state.filtrosVentas = {buscar:"",tipo:"TODAS",inicio:"",fin:""};
state.peticionVentas = 0;
state.escaneandoVenta = false;
state.imprimiendoTicket = false;
state.configurandoImpresora = false;

$(document).ready(function() {
    $.ajax({
        type: "POST",
        url: "php/login.php",
        dataType: "json",
        data: {action: "estado"},
        cache: false
    }).done(function(data) {
        if (!data || data.status !== "ok" || !data.results ||
            !data.results.autenticado || !data.results.csrf) {
            window.location.replace("login.html");
            return;
        }

        window.CSM_CSRF = data.results.csrf;
        window.CSM_TOKEN = data.results.tokenColaborador || "";
        window.CSM_MODO_AUTH = data.results.modo_auth || "php";

        window.CSM_CORP_ID = String(data.results.corp_id);
        window.CSM_CORP_MATRIZ_ID = String(
            data.results.corp_matriz_id || data.results.corp_id
        );

        if (
            window.CSM_MODO_AUTH === "jwt" &&
            !window.CSM_TOKEN
        ) {
            window.location.replace("login.html");
            return;
        }

window.CSM_ES_ADMIN = Number(data.results.role_id) === 1;
$("#btnModuloAlmacenes").toggleClass(
    "d-none",
    !window.CSM_ES_ADMIN
);
$("#btnModuloCompras").toggleClass(
    "d-none",
    !window.CSM_ES_ADMIN
);
$("#btnCategorias").toggleClass("d-none", !window.CSM_ES_ADMIN);
$("#btnCatalogosCosteo").toggleClass("d-none", !window.CSM_ES_ADMIN);
$("#btnClientes").toggleClass("d-none", !window.CSM_ES_ADMIN);
$("#btnProveedores").toggleClass("d-none", !window.CSM_ES_ADMIN);
$("#btnColaboradores").toggleClass("d-none", !window.CSM_ES_ADMIN);
$("#btnProductos").toggleClass(
    "d-none",
    !window.CSM_ES_ADMIN
);

$("#btnTasasFinanciamiento").toggleClass(
    "d-none",
    !window.CSM_ES_ADMIN
);

$("#btnComisiones").toggleClass(
    "d-none",
    !window.CSM_ES_ADMIN
);

$("#btnAbrirCotizador").toggleClass(
    "d-none",
    !window.CSM_ES_ADMIN
);

window.CSM_NOMBRE_OPERADOR = data.results.nombre || data.results.username || "Usuario";

const rolesMenu = {1:"Administrador",2:"Usuario",3:"Ventas"};
const nombreUsuario = data.results.nombre || data.results.username || "Usuario";
const nombreRol = rolesMenu[data.results.role_id] || ("Rol " + data.results.role_id);

$("#menuUsuarioActual").text(nombreUsuario);
$("#menuRolActual").text(nombreRol);
$("#menuAdministracion").toggleClass("d-none", !window.CSM_ES_ADMIN);
$("#btnConfigImpresoraUsuario").toggleClass("d-none", window.CSM_ES_ADMIN);

if (!window.CSM_ES_ADMIN) {
    bootstrap.Collapse.getOrCreateInstance(
        document.getElementById("menuPerfil"), {toggle:false}
    ).show();
}


        // AÑADIR EL JWT A TODAS LAS PETICIONES DEL SISTEMA
        $.ajaxPrefilter(function(opciones, originales, xhr) {

            const destino = new URL(
                opciones.url || window.location.href,
                document.baseURI
            );

            const api = new URL(
                "php/index.php",
                document.baseURI
            );

            const metodo = (
                opciones.method ||
                opciones.type ||
                "GET"
            ).toUpperCase();

            if (
                metodo !== "POST" ||
                destino.origin !== api.origin ||
                destino.origin !== window.location.origin ||
                destino.pathname !== api.pathname
            ) {
                return;
            }

            xhr.setRequestHeader(
                "X-CSRF-Token",
                window.CSM_CSRF || ""
            );

            // COMPATIBILIDAD CON LAS SESIONES PHP ANTERIORES

            if (window.CSM_MODO_AUTH !== "jwt") {
                return;
            }

            if (!window.CSM_TOKEN) {
                xhr.abort();

                window.location.replace("login.html");
                return;
            }

            let formData;

            if (opciones.data instanceof FormData) {
                formData = opciones.data;

            } else {
                formData = new FormData();

                const datos = typeof opciones.data === "string"
                    ? opciones.data
                    : $.param(opciones.data || {});

                const parametros = new URLSearchParams(datos);

                parametros.forEach(function(valor, campo) {
                    formData.append(campo, valor);
                });
            }

            formData.set(
                "tokenColaborador",
                window.CSM_TOKEN
            );

            opciones.data = formData;
            opciones.processData = false;
            opciones.contentType = false;
        });

        // DETECTAR SESIONES EXPIRADAS
        $(document).ajaxError(function(evento, xhr, opciones) {
            if (xhr.status === 401 &&
                /(^|\/)php\/index\.php(?:\?|$)/.test(opciones.url)) {
                window.location.replace("login.html");
            }
        });

        // INICIALIZAR EL SISTEMA DESPUÉS DE VALIDAR LA SESIÓN
        bindNavigation();
        bindConfiguracion(); 
        bindProveedores();
        bindVentaNota();
        bindUnidadesVenta();
        bindCajaEgresos();
        bindCuentas();
        bindCosteo();
        bindColaboradores();
        bindProductos();
        bindAlmacenes(data.results);
        bindComisiones();
        mostrarInicio();

        $("body").removeClass("csm-verificando");

    }).fail(function() {
        window.location.replace("login.html");
    });
});


// EVENTOS
function bindNavigation() {
    $(document).on("click", ".js-abrir-modulo", function() {
        abrirModulo($(this).data("modulo"));
    });

    $(document).on("click", ".tab-modulo", function() {
        mostrarSubmodulo($(this).data("submodulo"));
    });

    //$("#btnInicio").on("click", mostrarInicio);
    //$("#btnConfiguracion").on("click", mostrarConfiguracion);

    $("#btnInicio").on("click", mostrarInicio);

    $(document).on("click", "#btnCatalogosCosteo, #btnCatalogosDesdeCotizador", function() {
    if (!window.CSM_ES_ADMIN) return;
    renderAdminCosteo();
});

$(document).on("submit", "#formFiltroResumen", function(e) {
    e.preventDefault();
    const inicio = $("#resumenFechaInicio").val();
    const fin = $("#resumenFechaFin").val();
    if (!inicio || !fin) return;
    getResumenInicial(inicio, fin);
});

$(document).on("click", "#btnCategorias", function() {
    if (window.CSM_ES_ADMIN) renderAdminCategorias();
});

$(document).on("submit", "#formBuscarVentas", function(e) {
    e.preventDefault();
    const buscar = $("#ventasBuscar").val().trim();
    const tipo = $("#ventasTipo").val();
    const inicio = $("#ventasDesde").val();
    const fin = $("#ventasHasta").val();

    if (inicio && fin && inicio > fin) {
        return Swal.fire("Aviso", "La fecha inicial no puede ser mayor que la final.", "warning");
    }

    state.filtrosVentas = {buscar:buscar,tipo:tipo,inicio:inicio,fin:fin};
    consultarListadoVentas(1);
});

$(document).on("click", "#btnLimpiarFiltrosVentas", function() {
    state.filtrosVentas = {buscar:"",tipo:"TODAS",inicio:"",fin:""};
    $("#formBuscarVentas")[0].reset();
    consultarListadoVentas(1);
});

$(document).on("click", ".js-pagina-ventas", function() {
    consultarListadoVentas(Number($(this).attr("data-pagina")));
});

$(document).on("click", ".js-nueva-venta", function() {
    if (state.guardandoVentaNota || state.guardandoVentaRapida) return;

    salirEdicionVenta();
    mostrarSubmodulo("captura");
    window.scrollTo(0, 0);
});

$(document).on("click", "#btnAbrirCotizador", function() {

    if (!window.CSM_ES_ADMIN) return;

    abrirModulo("ventas", "cotizador");

});

$(document).on("click", "#btnVolverListadoVentas", async function() {
    if (state.guardandoVentaNota || state.guardandoVentaRapida) return;

    const venta = state.ventaNota;

    if (venta.edicion) {
        const r = await Swal.fire({
            icon: "question",
            title: "¿Salir de la edición?",
            text: "Los cambios que no hayas guardado se descartarán.",
            showCancelButton: true,
            confirmButtonText: "Salir sin guardar",
            cancelButtonText: "Continuar editando",
            confirmButtonColor: "#086b47",
            reverseButtons: true
        });

        if (!r.isConfirmed || state.ventaNota !== venta) return;
    }

    mostrarSubmodulo("listado");
    window.scrollTo(0, 0);
});

$(document).on("click", ".js-pdf-venta", function() {
    const id = Number($(this).attr("data-id"));
    if (Number.isInteger(id) && id > 0) generarPdfNotaVenta(id);
});

$(document).on("change", ".js-seleccionar-nota", function() {

    const cantidad = $("#tablaListadoVentas .js-seleccionar-nota:checked").length;

    if (cantidad > 4) {

        this.checked = false;

        Swal.fire({
            icon: "info",
            title: "Máximo cuatro notas",
            text: "Puedes seleccionar hasta cuatro notas por impresión.",
            confirmButtonColor: "#086b47"
        });
    }

    actualizarAccionesNotasSeleccionadas();
});

$(document).on("click", "#btnImprimirNotasSeleccionadas", function() {

    const ids = $("#tablaListadoVentas .js-seleccionar-nota:checked")
        .map(function() {
            return Number(this.value);
        })
        .get();

    if (!ids.length) return;

    generarPdfNotaVenta(ids);
});

$(document).on("click", ".js-editar-venta", function() {
    const id = Number($(this).attr("data-id"));

    if (window.CSM_ES_ADMIN && Number.isSafeInteger(id) && id > 0) {
        abrirEdicionVenta(id);
    }
});

$(document).on("click", ".js-cancelar-venta", function() {
    const id = Number($(this).attr("data-id"));

    if (window.CSM_ES_ADMIN && Number.isSafeInteger(id) && id > 0) {
        cancelarVenta(id);
    }
});

$(document).on("click", ".js-ticket-venta", function() {
    const id = Number($(this).attr("data-id"));

    if (Number.isInteger(id) && id > 0) {
        abrirTicketVenta(id);
    }
});

$(document).on("click",".js-ticket-directo",function() {

    const id = Number($(this).attr("data-id"));

    if (Number.isSafeInteger(id) && id > 0) {
        imprimirTicketDirecto(id);
    }

});

}

// CONFIGURACIÓN GENERAL

function bindConfiguracion() {
    const menu = document.getElementById("btnConfiguracion");
    const perfil = document.getElementById("menuPerfil");
    const modalEmpresa = document.getElementById("modalDatosEmpresa");
    const modalSucursales = document.getElementById("modalSucursales");

    $(".menu-config-destino").on("click", function() {
        bootstrap.Dropdown.getOrCreateInstance(menu).hide();
    });

    $("#tabConfigEmpresa, #tabConfigCatalogos, #tabConfigIntegraciones")
        .on("show.bs.tab", function() {
            bootstrap.Collapse.getOrCreateInstance(perfil, {
                toggle:false
            }).hide();
        });

    // CONFIGURACIÓN DE IMPRESORAS

    $("#btnConfigImpresora, #btnConfigImpresoraUsuario").on("click", configurarImpresionTicket);

        // DATOS DE LA EMPRESA

    const formularioEmpresa = document.getElementById("formDatosEmpresa");
    const $camposEmpresa = $("#configEmpresaCampos");
    const $guardarEmpresa = $("#btnGuardarDatosEmpresa");
    const $mensajeEmpresa = $("#configEmpresaMensaje");
    const $monedaPrincipal = $("#configMonedaPrincipal");
    const $divisasEmpresa = $("#configMonedasAdicionales");

    let peticionEmpresa = 0;
    let empresaCargada = false;
    let guardandoEmpresa = false;
    let logoEmpresaActual = "";

    const $copiasNota = $("#configCopiasNota");
    const $colorNotaCliente = $("#configColorNotaCliente");
    const $colorNotaEmpresa = $("#configColorNotaEmpresa");

    prepararSelectorColorNota($colorNotaCliente, "COLOR");
    prepararSelectorColorNota($colorNotaEmpresa, "GRIS");
    const $btnVistaNota = $("#btnVistaNotaConfig");
    const $marcoVistaNota = $("#configVistaNota");
    const $estadoVistaNota = $("#configVistaNotaEstado");

    let peticionVistaNota = 0;
    let urlVistaNota = "";
    let generandoVistaNota = false;

    function limpiarVistaNota() {

        $colorNotaCliente.add($colorNotaEmpresa)
            .trigger("change.colorNota");

        peticionVistaNota++;

        $marcoVistaNota
            .addClass("d-none")
            .attr("src", "about:blank");

        if (urlVistaNota) {
            URL.revokeObjectURL(urlVistaNota);
            urlVistaNota = "";
        }

        $estadoVistaNota.text(
            generandoVistaNota
                ? "Esperando a que finalice la generación anterior..."
                : ""
        );

        $btnVistaNota.prop(
            "disabled",
            !empresaCargada || guardandoEmpresa || generandoVistaNota
        );
    }

    // MODIFICAR LAS PREFERENCIAS SIN GENERAR EL PDF

    $copiasNota.add($colorNotaCliente).add($colorNotaEmpresa)
        .on("change", limpiarVistaNota);

    // GENERAR ÚNICAMENTE CUANDO EL ADMINISTRADOR LO SOLICITE

    $btnVistaNota.on("click", async function() {

        if (
            !empresaCargada ||
            guardandoEmpresa ||
            generandoVistaNota
        ) return;

        limpiarVistaNota();

        const solicitud = peticionVistaNota;

        generandoVistaNota = true;

        $btnVistaNota.prop("disabled", true);

        $estadoVistaNota.text("Generando vista previa...");

        try {

            const pdf = await solicitarPdfNota({
                vista_previa: "1",
                copias_nota: $copiasNota.val(),
                color_nota_cliente: $colorNotaCliente.val(),
                color_nota_empresa: $colorNotaEmpresa.val()
            });

            if (
                solicitud !== peticionVistaNota ||
                !empresaCargada
            ) return;

            urlVistaNota = URL.createObjectURL(pdf);

            $marcoVistaNota
                .attr("src", urlVistaNota)
                .removeClass("d-none");

            $estadoVistaNota.text(
                "Documento de ejemplo · Sin valor comercial."
            );

        } catch (error) {

            if (solicitud === peticionVistaNota) {

                $estadoVistaNota.text(
                    error.message ||
                    "No se pudo generar la vista previa."
                );
            }

        } finally {

            generandoVistaNota = false;

            $btnVistaNota.prop(
                "disabled",
                !empresaCargada || guardandoEmpresa
            );

            if (
                solicitud !== peticionVistaNota &&
                empresaCargada &&
                !guardandoEmpresa
            ) {
                $estadoVistaNota.text(
                    "Genera la vista previa con las nuevas preferencias."
                );
            }
        }
    });

    function mostrarLogoEmpresa(ruta) {
        const $imagen = $("#configLogoPreview");

        if (ruta) {
            $imagen.attr("src", ruta).removeClass("d-none");
            $("#configLogoPlaceholder").addClass("d-none");
        } else {
            $imagen.removeAttr("src").addClass("d-none");
            $("#configLogoPlaceholder").removeClass("d-none");
        }
    }

    $("#btnDatosEmpresa").on("click", async function() {
        if (!window.CSM_ES_ADMIN || guardandoEmpresa) return;

        const solicitud = ++peticionEmpresa;

        empresaCargada = false;
        logoEmpresaActual = "";

        formularioEmpresa.reset();

        $camposEmpresa.prop("disabled", true);
        $guardarEmpresa.prop("disabled", true);

        mostrarLogoEmpresa("");

        $("#configLogoError").addClass("d-none").empty();

        $mensajeEmpresa
            .removeClass("text-danger")
            .text("Consultando datos de la empresa...");

        bootstrap.Modal.getOrCreateInstance(modalEmpresa).show(this);

        try {
            const [r, catalogo] = await Promise.all([
                api({action: "getDatosEmpresa"}),
                api({action: "getMonedas"})
            ]);

            if (solicitud !== peticionEmpresa) return;

            if (!r || r.status !== "ok" || !r.results) {
                throw new Error(
                    r?.answer || "No fue posible consultar la empresa."
                );
            }

            const empresa = r.results;

            // CARGAR CAMPOS DEL FORMULARIO

            Object.entries(empresa).forEach(([nombre, valor]) => {
                if (
                    nombre === "moneda_principal" ||
                    nombre === "monedas_adicionales"
                ) return;

                const campo = formularioEmpresa.elements.namedItem(nombre);

                if (!campo || campo.type === "file") return;

                if (campo.type === "checkbox") {
                    campo.checked = Number(valor) === 1;
                    return;
                }

                campo.value = valor ?? "";
            });

            // VALIDAR CATÁLOGO DE MONEDAS

            if (
                !catalogo ||
                catalogo.status !== "ok" ||
                !Array.isArray(catalogo.results) ||
                !catalogo.results.length
            ) {
                throw new Error("No fue posible cargar el catálogo de monedas.");
            }

            const monedas = catalogo.results.slice().sort((a, b) =>
                a.moneda.localeCompare(b.moneda, "es")
            );

            const codigos = new Set(monedas.map(item => item.code));

            const principal = String(empresa.moneda_principal || "");

            if (!codigos.has(principal)) {
                throw new Error(
                    "La moneda principal registrada no existe en el catálogo."
                );
            }

            const adicionales = empresa.monedas_adicionales
                ? JSON.parse(empresa.monedas_adicionales)
                : [];

            if (
                !Array.isArray(adicionales) ||
                adicionales.some(codigo =>
                    typeof codigo !== "string" || !codigos.has(codigo)
                )
            ) {
                throw new Error(
                    "Existen divisas registradas que no están en el catálogo."
                );
            }

            if ($divisasEmpresa.hasClass("select2-hidden-accessible")) {
                $divisasEmpresa.select2("destroy");
            }

            $monedaPrincipal.empty();
            $divisasEmpresa.empty();

            // LLENAR AMBOS SELECTORES DESDE EL MISMO CATÁLOGO

            monedas.forEach(moneda => {
                const nombre = moneda.moneda + " (" + moneda.code + ")";

                $monedaPrincipal.append(
                    new Option(nombre, moneda.code)
                );

                if (moneda.code !== principal) {
                    $divisasEmpresa.append(
                        new Option(nombre, moneda.code)
                    );
                }
            });

            $monedaPrincipal.val(principal);

            $divisasEmpresa.val(
                [...new Set(adicionales.filter(codigo => codigo !== principal))]
            );

            // IMAGEN EMPRESARIAL ALMACENADA
            logoEmpresaActual = empresa.img_empresa || "";

            mostrarLogoEmpresa(logoEmpresaActual);

            $("#configEmpresaColor").trigger("input");

            $camposEmpresa.prop("disabled", false);

            $monedaPrincipal.prop("disabled", true);
            $divisasEmpresa.prop("disabled", false);

            if ($.fn.select2) {
                $divisasEmpresa.select2({
                    dropdownParent: $(modalEmpresa),
                    width: "100%",
                    placeholder: "Selecciona las monedas",
                    closeOnSelect: false,
                    allowClear: true,
                    tags: false,
                    language: {
                        noResults: function() {
                            return "No se encontraron monedas.";
                        },
                        searching: function() {
                            return "Buscando...";
                        },
                        removeAllItems: function() {
                            return "Quitar todas las monedas";
                        }
                    }
                });
            }

            empresaCargada = true;

            limpiarVistaNota();
            $guardarEmpresa.prop("disabled", false);
            $mensajeEmpresa.empty();

            iniciarMapaEmpresa();

        } catch (error) {
            if (solicitud !== peticionEmpresa) return;

            empresaCargada = false;

            $camposEmpresa.prop("disabled", true);
            $guardarEmpresa.prop("disabled", true);

            $mensajeEmpresa
                .addClass("text-danger")
                .text(
                    error.responseJSON?.answer ||
                    error.message ||
                    "No fue posible consultar los datos."
                );
        }
    });

    // UBICACIÓN GEOGRÁFICA DE LA EMPRESA

    const $latitudEmpresa = $("#configEmpresaLatitud");
    const $longitudEmpresa = $("#configEmpresaLongitud");
    const $buscarLugarEmpresa = $("#configEmpresaBuscarLugar");
    const $lugaresEmpresa = $("#configEmpresaLugares");
    const $avisoMapaEmpresa = $("#configMapaEmpresaAviso");

    let mapaEmpresa = null;
    let marcadorEmpresa = null;
    let modalEmpresaVisible = false;

    let temporizadorLugarEmpresa = null;
    let solicitudLugarEmpresa = null;
    let folioLugarEmpresa = 0;

    function colocarPinEmpresa(latitud, longitud, centrar = true) {
        if (
            !empresaCargada ||
            guardandoEmpresa ||
            !Number.isFinite(latitud) ||
            !Number.isFinite(longitud) ||
            latitud < -90 ||
            latitud > 90 ||
            longitud < -180 ||
            longitud > 180
        ) return;

        $latitudEmpresa.val(latitud.toFixed(6));
        $longitudEmpresa.val(longitud.toFixed(6));

        if (!mapaEmpresa) return;

        const posicion = [latitud, longitud];

        if (!marcadorEmpresa) {
            marcadorEmpresa = L.marker(posicion, {
                draggable: true,
                autoPan: true,
                icon: iconoDestinoCosteo()
            }).addTo(mapaEmpresa);

            marcadorEmpresa.on("dragend", function() {
                const punto = this.getLatLng().wrap();

                colocarPinEmpresa(
                    punto.lat,
                    punto.lng,
                    false
                );
            });

        } else {
            marcadorEmpresa.setLatLng(posicion);
        }

        if (centrar) {
            mapaEmpresa.setView(
                posicion,
                Math.max(mapaEmpresa.getZoom(), 16)
            );
        }
    }

    // INICIALIZAR MAPA CUANDO EL MODAL Y LOS DATOS ESTÉN LISTOS

    function iniciarMapaEmpresa() {
        if (
            !modalEmpresaVisible ||
            !empresaCargada ||
            mapaEmpresa
        ) return;

        const posicion = coordenadasDestino({
            latitud: $latitudEmpresa.val(),
            longitud: $longitudEmpresa.val()
        });

        $avisoMapaEmpresa.empty();

        try {
            mapaEmpresa = crearMapaCosteo(
                "configMapaEmpresa",
                posicion || CENTRO_MAPA,
                posicion ? 16 : 10,
                true
            );

            mapaEmpresa.on("click", function(e) {
                const punto = e.latlng.wrap();

                colocarPinEmpresa(
                    punto.lat,
                    punto.lng,
                    false
                );
            });

            if (posicion) {
                colocarPinEmpresa(
                    posicion[0],
                    posicion[1],
                    false
                );
            }

            requestAnimationFrame(function() {
                mapaEmpresa?.invalidateSize();
            });

        } catch (error) {
            $avisoMapaEmpresa.text(
                "El mapa no está disponible. Puedes introducir las coordenadas manualmente."
            );
        }
    }

    // SINCRONIZAR LAS COORDENADAS ESCRITAS MANUALMENTE

    $("#configEmpresaLatitud, #configEmpresaLongitud")
        .on("change", function() {
            if (!empresaCargada || guardandoEmpresa) return;

            const posicion = coordenadasDestino({
                latitud: $latitudEmpresa.val(),
                longitud: $longitudEmpresa.val()
            });

            if (posicion) {
                colocarPinEmpresa(posicion[0], posicion[1]);

            } else if (marcadorEmpresa) {
                marcadorEmpresa.remove();
                marcadorEmpresa = null;
            }
        });

    // CANCELAR BÚSQUEDAS ANTERIORES

    function cancelarBusquedaEmpresa() {
        folioLugarEmpresa++;

        clearTimeout(temporizadorLugarEmpresa);

        if (solicitudLugarEmpresa) {
            solicitudLugarEmpresa.abort();
            solicitudLugarEmpresa = null;
        }

        $lugaresEmpresa.empty().addClass("d-none");
    }

    // BUSCADOR DE UBICACIONES CON LOCATIONIQ

    $buscarLugarEmpresa.on("input", function() {
        cancelarBusquedaEmpresa();

        const texto = this.value.trim();
        const folio = folioLugarEmpresa;

        if (
            texto.length < 3 ||
            !empresaCargada ||
            guardandoEmpresa ||
            !modalEmpresaVisible
        ) return;

        temporizadorLugarEmpresa = setTimeout(function() {
            if (
                folio !== folioLugarEmpresa ||
                !empresaCargada ||
                guardandoEmpresa
            ) return;

            if (
                typeof CLAVE_LOCATIONIQ === "undefined" ||
                !CLAVE_LOCATIONIQ.trim()
            ) {
                $avisoMapaEmpresa.text(
                    "El servicio de búsqueda no está configurado."
                );
                return;
            }

            const parametros = {
                key: CLAVE_LOCATIONIQ.trim(),
                q: texto,
                "accept-language": "es",
                limit: 6
            };

            const pais = String(
                $("#configEmpresaPais").val() || ""
            ).trim().toLowerCase();

            if (/^[a-z]{2}$/.test(pais)) {
                parametros.countrycodes = pais;
            }

            $lugaresEmpresa.empty().removeClass("d-none")
                .append($("<div>", {
                    class: "list-group-item text-secondary",
                    text: "Buscando ubicaciones..."
                }));

            solicitudLugarEmpresa = $.ajax({
                url: "https://api.locationiq.com/v1/autocomplete",
                method: "GET",
                dataType: "json",
                timeout: 10000,
                data: parametros

            }).done(function(resultados) {
                if (
                    folio !== folioLugarEmpresa ||
                    !empresaCargada ||
                    guardandoEmpresa ||
                    !modalEmpresaVisible
                ) return;

                $lugaresEmpresa.empty();

                (Array.isArray(resultados) ? resultados : [])
                    .forEach(function(lugar) {
                        const posicion = coordenadasDestino({
                            latitud: lugar.lat,
                            longitud: lugar.lon
                        });

                        if (!posicion) return;

                        const nombre = lugar.display_place ||
                            lugar.display_name || "Ubicación";

                        const direccion = lugar.display_address ||
                            lugar.display_name || "";

                        const $opcion = $("<button>", {
                            type: "button",
                            class: "list-group-item list-group-item-action"
                        });

                        $opcion.append(
                            $("<strong>", {
                                class: "d-block",
                                text: nombre
                            }),
                            $("<small>", {
                                class: "text-secondary",
                                text: direccion
                            })
                        );

                        $opcion.data("lugar", lugar).appendTo($lugaresEmpresa);
                    });

                if (!$lugaresEmpresa.children().length) {
                    $lugaresEmpresa.append($("<div>", {
                        class: "list-group-item text-secondary",
                        text: "No se encontraron ubicaciones."
                    }));
                }

            }).fail(function(xhr, estado) {
                if (
                    estado === "abort" ||
                    folio !== folioLugarEmpresa
                ) return;

                $lugaresEmpresa.empty().removeClass("d-none")
                    .append($("<div>", {
                        class: "list-group-item text-secondary",
                        text: xhr.status === 429
                            ? "Se alcanzó el límite de búsquedas. Inténtalo después."
                            : "No se pudieron consultar ubicaciones."
                    }));

            }).always(function() {
                if (folio === folioLugarEmpresa) {
                    solicitudLugarEmpresa = null;
                }
            });

        }, 350);
    });

    // SELECCIONAR RESULTADO DEL BUSCADOR

    $lugaresEmpresa.on("click", "button", function() {
        if (!empresaCargada || guardandoEmpresa) return;

        const lugar = $(this).data("lugar");

        if (!lugar) return;

        const posicion = coordenadasDestino({
            latitud: lugar.lat,
            longitud: lugar.lon
        });

        if (!posicion) return;

        cancelarBusquedaEmpresa();

        $buscarLugarEmpresa.val(
            lugar.display_name || lugar.display_place || ""
        );

        colocarPinEmpresa(posicion[0], posicion[1]);

        $buscarLugarEmpresa.trigger("focus");
    });

    // NAVEGACIÓN POR TECLADO

    $buscarLugarEmpresa.on("keydown", function(e) {
        const $opciones = $lugaresEmpresa.find("button:visible");

        if (e.key === "Enter") {
            e.preventDefault();

            if ($opciones.length) {
                $opciones.first().trigger("click");
            }

        } else if (e.key === "ArrowDown" && $opciones.length) {
            e.preventDefault();
            $opciones.first().trigger("focus");

        } else if (
            e.key === "Escape" &&
            !$lugaresEmpresa.hasClass("d-none")
        ) {
            e.preventDefault();
            e.stopPropagation();

            cancelarBusquedaEmpresa();
        }
    });

    $lugaresEmpresa.on("keydown", "button", function(e) {
        const $opciones = $lugaresEmpresa.find("button:visible");
        const indice = $opciones.index(this);

        if (e.key === "ArrowDown") {
            e.preventDefault();
            $opciones.eq(
                Math.min(indice + 1, $opciones.length - 1)
            ).trigger("focus");

        } else if (e.key === "ArrowUp") {
            e.preventDefault();

            if (indice === 0) {
                $buscarLugarEmpresa.trigger("focus");
            } else {
                $opciones.eq(indice - 1).trigger("focus");
            }

        } else if (e.key === "Escape") {
            e.preventDefault();
            e.stopPropagation();

            cancelarBusquedaEmpresa();
            $buscarLugarEmpresa.trigger("focus");
        }
    });

    // CERRAR RESULTADOS AL PULSAR FUERA

    $(modalEmpresa).on("click", function(e) {
        if (!$(e.target).closest("#configEmpresaBusqueda").length) {
            cancelarBusquedaEmpresa();
        }
    });

    $("#configEmpresaPais").on("change", cancelarBusquedaEmpresa);

    // QUITAR UBICACIÓN

    $("#configEmpresaQuitarUbicacion").on("click", function() {
        if (!empresaCargada || guardandoEmpresa) return;

        $latitudEmpresa.val("");
        $longitudEmpresa.val("");
        $buscarLugarEmpresa.val("");

        cancelarBusquedaEmpresa();

        if (marcadorEmpresa) {
            marcadorEmpresa.remove();
            marcadorEmpresa = null;
        }
    });

    // MOSTRAR EL MAPA DESPUÉS DE ABRIR EL MODAL

    $(modalEmpresa).on("shown.bs.modal", function() {
        modalEmpresaVisible = true;
        iniciarMapaEmpresa();
    });

    // COLOR INSTITUCIONAL

    $("#configEmpresaColor").on("input change", function() {
        $("#configColorHex").text(this.value.toUpperCase());
    });

    // VISTA PREVIA DEL LOGOTIPO

    $("#configLogo").on("change", function() {
        const campo = this;
        const archivo = campo.files[0];
        const $error = $("#configLogoError");

        $error.addClass("d-none").empty();

        mostrarLogoEmpresa(logoEmpresaActual);

        if (!archivo) return;

        if (
            !["image/png", "image/jpeg", "image/webp"].includes(archivo.type) ||
            archivo.size > 2 * 1024 * 1024
        ) {
            campo.value = "";

            $error
                .text("Selecciona una imagen PNG, JPG o WebP de hasta 2 MB.")
                .removeClass("d-none");

            return;
        }

        const lector = new FileReader();

        lector.onload = function() {
            if (campo.files[0] === archivo) {
                mostrarLogoEmpresa(lector.result);
            }
        };

        lector.onerror = function() {
            if (campo.files[0] !== archivo) return;

            campo.value = "";

            mostrarLogoEmpresa(logoEmpresaActual);

            $error
                .text("No se pudo leer la imagen.")
                .removeClass("d-none");
        };

        lector.readAsDataURL(archivo);
    });

    // GUARDAR DATOS DE LA EMPRESA

    $("#formDatosEmpresa").on("submit", async function(e) {
        e.preventDefault();

        if (
            !window.CSM_ES_ADMIN ||
            !empresaCargada ||
            guardandoEmpresa
        ) return;

        if (!this.reportValidity()) return;

        const datos = new FormData(this);

        datos.set("action", "guardarDatosEmpresa");

        // ENVIAR MONEDA PRINCIPAL Y SELECCIÓN MÚLTIPLE

        datos.set("moneda_principal", $monedaPrincipal.val() || "");
        datos.set("monedas_adicionales", JSON.stringify($divisasEmpresa.val() || []));

        // INCLUIR TAMBIÉN LOS SWITCHES DESACTIVADOS
        this.querySelectorAll(
            'input[type="checkbox"][name]'
        ).forEach(campo => {
            datos.set(campo.name, campo.checked ? "1" : "0");
        });

        guardandoEmpresa = true;
        limpiarVistaNota();

        cancelarBusquedaEmpresa();

        if ($divisasEmpresa.hasClass("select2-hidden-accessible")) {
            $divisasEmpresa.select2("close");
        }

        $divisasEmpresa.prop("disabled", true);

        marcadorEmpresa?.dragging?.disable();

        $camposEmpresa.prop("disabled", true);

        $guardarEmpresa
            .prop("disabled", true)
            .html(
                '<span class="spinner-border spinner-border-sm me-2"></span>' +
                'Guardando...'
            );

        $mensajeEmpresa
            .removeClass("text-danger")
            .text("Guardando datos...");

        try {
            const r = await $.ajax({
                url: "php/index.php",
                type: "POST",
                dataType: "json",
                data: datos,
                processData: false,
                contentType: false
            });

            if (!r || r.status !== "ok") {
                throw new Error(
                    r?.answer || "No fue posible guardar los datos."
                );
            }

            empresaCargada = false;
            guardandoEmpresa = false;

            $(modalEmpresa).one("hidden.bs.modal", function() {
                Swal.fire({
                    icon: "success",
                    title: "Datos actualizados",
                    text: r.answer,
                    timer: 1800,
                    showConfirmButton: false
                });
            });

            bootstrap.Modal.getOrCreateInstance(modalEmpresa).hide();

        } catch (error) {
            $mensajeEmpresa
                .addClass("text-danger")
                .text(
                    error.responseJSON?.answer ||
                    error.message ||
                    "No fue posible guardar los datos."
                );

        } finally {
            guardandoEmpresa = false;

            $camposEmpresa.prop("disabled", !empresaCargada);

            $divisasEmpresa.prop("disabled", !empresaCargada);

            if (empresaCargada) {
                marcadorEmpresa?.dragging?.enable();
                limpiarVistaNota();
            }

            $guardarEmpresa
                .prop("disabled", !empresaCargada)
                .html(
                    '<i class="bi bi-check2 me-1"></i> Guardar cambios'
                );
        }
    });

    // EVITAR CERRAR EL MODAL MIENTRAS SE ESTÁ GUARDANDO

    $(modalEmpresa).on("hide.bs.modal", function(e) {
        if (guardandoEmpresa) {
            e.preventDefault();
        }
    });

    // LIMPIAR EL FORMULARIO DE EMPRESA AL CERRAR

    $(modalEmpresa).on("hidden.bs.modal", function() {
        peticionEmpresa++;
        empresaCargada = false;
        logoEmpresaActual = "";

        // LIBERAR MAPA Y BÚSQUEDAS

        modalEmpresaVisible = false;

        cancelarBusquedaEmpresa();

        if (mapaEmpresa) {
            mapaEmpresa.remove();
            mapaEmpresa = null;
        }

        marcadorEmpresa = null;

        $buscarLugarEmpresa.val("");
        $avisoMapaEmpresa.empty();

        // LIBERAR SELECT2

        if ($divisasEmpresa.hasClass("select2-hidden-accessible")) {
            $divisasEmpresa.select2("destroy");
        }

        $monedaPrincipal.empty();
        $divisasEmpresa.empty();

        formularioEmpresa.reset();
        limpiarVistaNota();

        $camposEmpresa.prop("disabled", true);
        $guardarEmpresa.prop("disabled", true);
        $mensajeEmpresa.removeClass("text-danger").empty();

        mostrarLogoEmpresa("");

        $("#configLogoError").addClass("d-none").empty();
        $("#configEmpresaColor").trigger("input");
        $("#btnConfiguracion").trigger("focus");
    });

        // ADMINISTRACIÓN DE SUCURSALES

    const $formSucursal = $("#formNuevaSucursal");
    const $tablaSucursales = $("#tablaSucursales");
    const $btnCrearSucursal = $("#btnCrearSucursal");
    const $btnNuevaSucursal = $("#btnNuevaSucursal");

    let guardandoSucursal = false;
    let peticionSucursales = 0;

    // MOSTRAR LISTADO

    function mostrarListadoSucursales() {

        $formSucursal[0].reset();
        $formSucursal.addClass("d-none");

        $("#configSucursalListado").removeClass("d-none");

        $("#configSucursalPassword").attr("type", "password");

        $("#btnVerPasswordSucursal")
            .attr("aria-pressed", "false")
            .attr("aria-label", "Mostrar contraseña")
            .html('<i class="bi bi-eye"></i>');
    }

    // CONSULTAR SUCURSALES

    async function cargarSucursales() {

        const peticion = ++peticionSucursales;

        $btnNuevaSucursal.prop("disabled", true);

        $tablaSucursales.html(`
            <tr>
                <td colspan="5" class="text-center py-4">
                    <span class="spinner-border spinner-border-sm me-2"></span>
                    Consultando sucursales...
                </td>
            </tr>
        `);

        try {

            const r = await api({
                action: "getSucursales"
            });

            if (peticion !== peticionSucursales) return;

            if (!r || r.status !== "ok" || !Array.isArray(r.results)) {
                throw new Error(
                    r?.answer || "No fue posible consultar las sucursales."
                );
            }

            $tablaSucursales.empty();

            if (!r.results.length) {

                $tablaSucursales.html(`
                    <tr>
                        <td colspan="5" class="config-listado-vacio">

                            <span class="config-vacio-icon">
                                <i class="bi bi-shop-window"></i>
                            </span>

                            <strong>Aún no tienes sucursales</strong>

                            <p>Agrega tu primer establecimiento.</p>

                        </td>
                    </tr>
                `);

                return;
            }

            r.results.forEach(sucursal => {

                const activa = Number(sucursal.activo) === 1;

                const $fila = $("<tr>")
                    .data("sucursal", sucursal);

                const $nombre = $("<td>");

                $("<strong>")
                    .text(sucursal.nombre)
                    .appendTo($nombre);

                $("<small>", {
                    class: "d-block text-secondary"
                })
                    .text(sucursal.clave_acceso)
                    .appendTo($nombre);

                $fila.append($nombre);

                $("<td>")
                    .text(Number(sucursal.usuarios || 0))
                    .appendTo($fila);

                $("<td>")
                    .text(Number(sucursal.ventas || 0))
                    .appendTo($fila);

                const $estado = $("<td>");

                $("<span>", {
                    class: activa
                        ? "badge text-bg-success"
                        : "badge text-bg-warning"
                })
                    .text(activa ? "Activa" : "Pendiente")
                    .appendTo($estado);

                $fila.append($estado);

                const $acciones = $("<td>", {
                    class: "text-end text-nowrap"
                });

                if (!activa) {

                    $acciones.append(`
                        <button type="button"
                                class="btn btn-sm btn-outline-danger"
                                data-accion="eliminar"
                                title="Eliminar sucursal"
                                aria-label="Eliminar sucursal">
                            <i class="bi bi-trash"></i>
                        </button>
                    `);

                } else {

                    $acciones.text("—");
                }

                $fila.append($acciones);

                $tablaSucursales.append($fila);
            });

        } catch (error) {

            if (peticion !== peticionSucursales) return;

            $tablaSucursales.empty();

            const $fila = $("<tr>");

            $("<td>", {
                colspan: 5,
                class: "text-center text-danger py-4"
            })
                .text(
                    error.responseJSON?.answer ||
                    error.message ||
                    "No fue posible consultar las sucursales."
                )
                .appendTo($fila);

            $tablaSucursales.append($fila);

        } finally {

            if (peticion === peticionSucursales) {
                $btnNuevaSucursal.prop("disabled", guardandoSucursal);
            }
        }
    }

    // EJECUTAR OPERACIÓN DE SUCURSAL

    async function ejecutarCambioSucursal(accion, datos) {

        if (guardandoSucursal) return;

        guardandoSucursal = true;

        const $controles = $(
            "#configSucursalCampos, #btnCrearSucursal, " +
            "#btnVolverSucursales, #btnCancelarNuevaSucursal, " +
            "#btnNuevaSucursal, #tablaSucursales button"
        );

        $controles.prop("disabled", true);

        if (accion === "guardarSucursal") {

            $btnCrearSucursal.html(`
                <span class="spinner-border spinner-border-sm me-2"></span>
                Creando sucursal...
            `);
        }

        try {

            const r = await api({
                ...datos,
                action: accion
            });

            if (!r || r.status !== "ok") {
                throw new Error(
                    r?.answer || "No fue posible completar la operación."
                );
            }

            mostrarListadoSucursales();

            await cargarSucursales();

            await Swal.fire({
                icon: "success",
                title: accion === "guardarSucursal"
                    ? "Sucursal creada"
                    : "Sucursal eliminada",
                text: r.answer,
                target: modalSucursales,
                keydownListenerCapture: true,
                confirmButtonColor: "#086b47"
            });

        } catch (error) {

            await Swal.fire({
                icon: "warning",
                title: "No fue posible continuar",
                text:
                    error.responseJSON?.answer ||
                    error.message ||
                    "Intenta nuevamente.",
                target: modalSucursales,
                keydownListenerCapture: true,
                confirmButtonColor: "#086b47"
            });

        } finally {

            guardandoSucursal = false;

            $controles.prop("disabled", false);

            $("#tablaSucursales button").prop("disabled", false);

            $btnCrearSucursal.html(`
                <i class="bi bi-plus-lg me-1"></i>
                Crear sucursal
            `);
        }
    }

    // ABRIR MODAL DE SUCURSALES

    $("#btnSucursales").on("click", function() {

        if (!window.CSM_ES_ADMIN) return;

        mostrarListadoSucursales();

        bootstrap.Modal
            .getOrCreateInstance(modalSucursales)
            .show(this);

        cargarSucursales();
    });

    // NUEVA SUCURSAL

    $btnNuevaSucursal.on("click", function() {

        if (!window.CSM_ES_ADMIN || guardandoSucursal) return;

        $formSucursal[0].reset();

        $("#configSucursalListado").addClass("d-none");

        $formSucursal.removeClass("d-none");

        $("#configSucursalNombre").trigger("focus");
    });

    // REGRESAR AL LISTADO

    $("#btnVolverSucursales, #btnCancelarNuevaSucursal")
        .on("click", function() {

            if (guardandoSucursal) return;

            mostrarListadoSucursales();

            $btnNuevaSucursal.trigger("focus");
        });

    // MOSTRAR U OCULTAR CONTRASEÑA INICIAL

    $("#btnVerPasswordSucursal").on("click", function() {

        const $password = $("#configSucursalPassword");

        const visible = $password.attr("type") === "password";

        $password.attr("type", visible ? "text" : "password");

        $(this)
            .attr("aria-pressed", visible ? "true" : "false")
            .attr(
                "aria-label",
                visible ? "Ocultar contraseña" : "Mostrar contraseña"
            )
            .html(
                visible
                    ? '<i class="bi bi-eye-slash"></i>'
                    : '<i class="bi bi-eye"></i>'
            );
    });

    // GUARDAR NUEVA SUCURSAL

    $formSucursal.on("submit", function(e) {

        e.preventDefault();

        if (
            !window.CSM_ES_ADMIN ||
            guardandoSucursal ||
            !this.reportValidity()
        ) return;

        const datos = Object.fromEntries(new FormData(this));

        // ENVIAR LOS CUATRO SWITCHES

        [
            "productos",
            "proveedores",
            "clientes",
            "prospectos"
        ].forEach(catalogo => {

            const campo = "copiar_" + catalogo;

            datos[campo] = $formSucursal
                .find(`input[name="${campo}"]`)
                .is(":checked") ? 1 : 0;
        });

        ejecutarCambioSucursal("guardarSucursal", datos);
    });

    // ELIMINAR SUCURSAL

    $tablaSucursales.on(
        "click",
        'button[data-accion="eliminar"]',
        async function() {

            if (!window.CSM_ES_ADMIN || guardandoSucursal) return;

            const sucursal = $(this)
                .closest("tr")
                .data("sucursal");

            if (!sucursal || Number(sucursal.activo) === 1) return;

            const r = await Swal.fire({
                icon: "warning",
                title: "¿Eliminar sucursal?",
                text: `Se dará de baja la sucursal "${sucursal.nombre}".`,
                showCancelButton: true,
                confirmButtonText: "Sí, eliminar",
                cancelButtonText: "Cancelar",
                confirmButtonColor: "#dc3545",
                target: modalSucursales,
                keydownListenerCapture: true
            });

            if (!r.isConfirmed) return;

            await ejecutarCambioSucursal(
                "eliminarSucursal",
                {
                    corp_id: sucursal.corp_id
                }
            );
        }
    );

    // EVITAR CERRAR EL MODAL DURANTE UNA OPERACIÓN

    $(modalSucursales).on("hide.bs.modal", function(e) {

        if (guardandoSucursal) {
            e.preventDefault();
        }
    });

    // LIMPIAR FORMULARIO AL CERRAR

    $(modalSucursales).on("hidden.bs.modal", function() {

        peticionSucursales++;

        mostrarListadoSucursales();

        $("#btnConfiguracion").trigger("focus");
    });
}

// NAVEGACIÓN
function mostrarInicio() {
    if (state.ventaNota.edicion && (state.guardandoVentaNota || state.guardandoVentaRapida)) return;
    if (typeof salirVistaCotizaciones === "function" && !salirVistaCotizaciones()) return;
    if (!salirVistaCompras()) return;
    salirEdicionVenta();
    state.moduloActual = null;
    state.submoduloActual = null;
    state.versionVista++;

    $("#vistaInicio").removeClass("d-none");
    $("#vistaModulo").addClass("d-none");
    $("#marcaSistema").removeClass("d-none");
    $("#navSubmodulos").addClass("d-none").empty();
    window.scrollTo(0, 0);
}

function abrirModulo(id, submoduloInicial = null) {
    if (state.ventaNota.edicion &&
        (state.guardandoVentaNota || state.guardandoVentaRapida)) return;

    if (!Object.prototype.hasOwnProperty.call(modulos, id)) return;
    if (["almacenes", "compras"].includes(id) && !window.CSM_ES_ADMIN) return;

    if (typeof salirVistaCotizaciones === "function" &&
        !salirVistaCotizaciones()) return;

    if (!salirVistaCompras()) return;

    state.moduloActual = id;

    $("#vistaInicio").addClass("d-none");
    $("#vistaModulo").removeClass("d-none");
    $("#marcaSistema").addClass("d-none");

    const $nav = $("#navSubmodulos")
        .empty()
        .removeClass("d-none")
        .toggleClass("alm-nav", id === "almacenes");

    const itemsVisibles = modulos[id].items.filter(function(item) {
        if (id === "ventas") {
            return ["cotizaciones", "listado"].includes(item.id);
        }

        return true;
    });

    itemsVisibles.forEach(function(item) {
        const $boton = $("<button>", {
            type: "button",
            class: "tab-modulo"
        }).attr("data-submodulo", item.id);

        if (["almacenes", "compras"].includes(id)) {

    $boton.append(
        $("<i>", {
            class: "bi bi-" + item.icono + " me-2",
            "aria-hidden": "true"
        })
    );

}

        $boton.append(
            $("<span>").text(item.nombre)
        ).appendTo($nav);
    });

    mostrarSubmodulo(
        submoduloInicial || (id === "ventas" ? "listado" : itemsVisibles[0].id)
    );

    window.scrollTo(0, 0);
}

function mostrarSubmodulo(id) {
    if (state.ventaNota.edicion && (state.guardandoVentaNota || state.guardandoVentaRapida)) return;
    if (!state.moduloActual || !modulos[state.moduloActual]) return;

    const item = modulos[state.moduloActual].items.find(function(x) {
        return x.id === id;
    });
    if (!item) return;

    // EVITAR RECARGAR EL IFRAME SI YA ESTAMOS EN LA MISMA PESTAÑA

    if (
        state.moduloActual === "compras" &&
        state.submoduloActual === id &&
        $("#iframeOrdenesCompra").length
    ) {

        return;

    }

    if (state.moduloActual === "ventas" && id === "cotizador" && !window.CSM_ES_ADMIN) return;

    if (typeof salirVistaCotizaciones === "function" && !salirVistaCotizaciones()) return;

    if (!salirVistaCompras()) return;

    if (state.moduloActual !== "ventas" || id !== "captura") {
        salirEdicionVenta();
    }

    state.submoduloActual = id;
    state.versionVista++;

    $("#categoriaModulo").text(modulos[state.moduloActual].nombre.toUpperCase());
    $("#tituloPantalla").text(item.nombre);
    $("#descripcionPantalla").text(item.descripcion);
    $("#iconoPantalla").attr("class", "bi bi-" + item.icono);

    $(".tab-modulo").removeClass("active").removeAttr("aria-current");
    $(".tab-modulo").filter(function() {
        const activo = state.moduloActual === "ventas" &&
    id === "captura"
        ? "listado"
        : id;

return $(this).data("submodulo") === activo;
    }).addClass("active").attr("aria-current", "page");

        $("#vistaModulo").toggleClass(
        "ventas-unificadas",
        state.moduloActual === "ventas" &&
        ["listado", "captura", "cotizaciones"].includes(id)
    );
    cargarContenidoModulo(state.moduloActual, id, item);
}

// CONTENIDO DE MÓDULOS
function cargarContenidoModulo(modulo, submodulo, item) {
    if (modulo === "compras") {
        if (["ordenes_compra", "compras_inventario"].includes(submodulo)) {
            renderOrdenesCompra(submodulo);
            return;
        }
    }

    if (modulo === "almacenes") {
        renderAlmacenes(submodulo);
        return;
    }

    if (modulo === "ventas" && submodulo === "cotizaciones") {
        renderCotizaciones();
        return;
    }
    
    if (modulo === "ventas" && submodulo === "listado") {
        renderListadoVentas();
        return;
    }

    if (modulo === "ventas" && submodulo === "captura") {
        renderVentaConNota();
        return;
    }

if (modulo === "caja" && submodulo === "arqueo") { renderControlCaja(); return; }
if (modulo === "caja" && submodulo === "egresos") { renderEgresos(); return; }
    if (modulo === "panel" && submodulo === "resumen") {
        getResumenInicial();
        return;
    }

    if (modulo === "panel" && submodulo === "reportes") {
        renderReportesFinancieros();
        return;
    }


if (modulo === "cuentas" && submodulo === "cobrar") { renderCuentas("COBRAR"); return; }
if (modulo === "cuentas" && submodulo === "pagar") { renderCuentas("PAGAR"); return; }


if (modulo === "ventas" && submodulo === "cotizador") {
    renderCotizadorCosteo();
    return;
}



    mostrarContenidoPendiente(item.nombre);
}

// ÓRDENES DE COMPRA

function renderOrdenesCompra(
    tipoOperacion = "ordenes_compra"
) {

    if (!window.CSM_ES_ADMIN) return;

    if (![
        "ordenes_compra",
        "compras_inventario"
    ].includes(tipoOperacion)) {

        return;

    }

    const titulo = tipoOperacion === "compras_inventario"
        ? "Compras de inventario"
        : "Órdenes de compra";

    $(".contenedor-principal")
        .addClass("contenedor-compras");

    $("#vistaModulo")
        .addClass("compras-integradas");

    $("#contenidoModulo").html(`

        <iframe id="iframeOrdenesCompra"
                src="modulos/ordenes_compra/get.html?tipo_operacion=${tipoOperacion}"
                title="${titulo}">
        </iframe>

    `);

    $(window)
        .off("resize.ocCompras")
        .on("resize.ocCompras", ajustarIframeOrdenesCompra);

    requestAnimationFrame(ajustarIframeOrdenesCompra);

}

// AJUSTAR ALTURA DISPONIBLE DEL MÓDULO

function ajustarIframeOrdenesCompra() {

    const iframe = document.getElementById(
        "iframeOrdenesCompra"
    );

    if (!iframe) return;

    const posicion = iframe.getBoundingClientRect();

    const superior = posicion.top + window.scrollY;

    const altura = Math.max(
        360,
        Math.floor(window.innerHeight - superior - 16)
    );

    iframe.style.height = altura + "px";

}

// COMPRAS DE INVENTARIO

function renderComprasInventarioPendiente() {

    $("#vistaModulo").removeClass("compras-integradas");

    $("#contenidoModulo").html(`

        <div class="estado-vacio">

            <div class="modulo-icono mx-auto mb-3">
                <i class="bi bi-box-arrow-in-down"></i>
            </div>

            <h2 class="h5 fw-bold">
                Compras de inventario
            </h2>

            <p class="texto-secundario mb-3">
                Próximamente podrás registrar compras directas
                y recibir mercancía de tus órdenes de compra.
            </p>

            <button type="button"
                    class="btn btn-outline-success tab-modulo"
                    data-submodulo="ordenes_compra">

                <i class="bi bi-clipboard-check me-1"></i>
                Ir a órdenes de compra

            </button>

        </div>

    `);

}

// SALIR DEL MÓDULO DE COMPRAS

function salirVistaCompras() {

    const iframe = document.getElementById(
        "iframeOrdenesCompra"
    );

    if (!iframe) return true;

    try {

        const ventana = iframe.contentWindow;

        if (
            ventana &&
            typeof ventana.ocEstadoSalida === "function"
        ) {

            const estado = ventana.ocEstadoSalida();

            if (estado === "OPERANDO") {

                Swal.fire(
                    "Operación en proceso",
                    "Espera a que termine la operación antes de salir.",
                    "info"
                );

                return false;

            }

            if (estado === "CAMBIOS") {

                const salir = window.confirm(
                    "Tienes cambios sin guardar en la orden de compra. " +
                    "¿Deseas salir y descartarlos?"
                );

                if (!salir) return false;

            }

            if (estado === "INCIERTO") {

                const salir = window.confirm(
                    "No se pudo confirmar el guardado de la orden. " +
                    "Verifica el listado antes de crear otra. ¿Deseas salir?"
                );

                if (!salir) return false;

            }

            if (typeof ventana.ocConfirmarSalida === "function") {

                ventana.ocConfirmarSalida();

            }

        }

    } catch (e) {

        console.warn(
            "No fue posible consultar el estado del módulo de Compras.",
            e
        );

    }

    iframe.remove();

$("#vistaModulo")
    .removeClass("compras-integradas");

$(".contenedor-principal")
    .removeClass("contenedor-compras");

$(window).off("resize.ocCompras");

return true;

}


//if (modulo === "cuentas" && submodulo === "cobrar") { renderCuentas("COBRAR"); return; }
//if (modulo === "cuentas" && submodulo === "pagar") { renderCuentas("PAGAR"); return; }

function obtenerFechaHoraLocal() {
    const ahora = new Date();
    const dos = n => String(n).padStart(2, "0");

    return {
        fecha:
            ahora.getFullYear() + "-" +
            dos(ahora.getMonth() + 1) + "-" +
            dos(ahora.getDate()),

        hora:
            dos(ahora.getHours()) + ":" +
            dos(ahora.getMinutes())
    };
}



function crearBorradorVentaNota(tipo = "rapida") {

    return {
        tipo: tipo === "nota" ? "nota" : "rapida",
        edicion: null,
        tipoBloqueado: false,
        datosEnviados: null,
        solicitud_id: generarIdSolicitudVenta(),
        caja_id: "",
        fecha_operacion: "",
        hora_operacion: "",
        fechaManual: false,
        inventario_omitido: false,
        folio: "",
        cliente: "",
        cliente_id: null,
        destino_id: "0",
        tipo_precio_manual: "0",
        clienteDomicilio: "",
        contextoCatalogos: null,
        comercialVersion: 0,
        comercialTimer: null,
        comercialPendiente: false,
        errorContexto: "",
        direccion: "",
        telefono: "",
        vendedor: "",
        observaciones: "",
        forma_pago: "EFECTIVO",
        metodo_pago: "EFECTIVO",
        comision_id: "0",
        comisionesVenta: null,
        contextoSolicitud: 0,
        referencia: "",
        abono: "",
        metodo_abono: "EFECTIVO",
        referencia_abono: "",
        items: [],
        siguienteId: 1
    };

}

function abrirEdicionVenta(id) {
    if (!window.CSM_ES_ADMIN || state.guardandoVentaNota ||
        state.guardandoVentaRapida || state.cargandoEdicionVenta) return;

    const versionVista = state.versionVista;
    state.cargandoEdicionVenta = true;

    Swal.fire({
        title: "Consultando venta",
        text: "Recuperando la información original...",
        allowOutsideClick: false,
        allowEscapeKey: false,
        showConfirmButton: false,
        didOpen: function() { Swal.showLoading(); }
    });

    $.ajax({
        url: "php/index.php",
        type: "POST",
        dataType: "json",
        data: {action: "getVentaEdicion", id: id}
    }).done(function(r) {
        if (state.versionVista !== versionVista) {
            Swal.close();
            return;
        }

        if (!r || r.status !== "ok" || !r.results) {
            return Swal.fire("Aviso", r?.answer || "No se pudo consultar la venta.", "warning");
        }

        const original = r.results;
        const venta = crearBorradorVentaNota(original.tipo);
        const fecha = String(original.fecha_operacion || "").split("T");

        Object.assign(venta, {
            edicion: {
                id: Number(original.id),
                version: original.version,
                folio: original.folio,
                totalOriginal: Number(original.total),
                formaPagoOriginal: original.forma_pago,
                cajaIdOriginal: String(original.caja_id || ""),
                cajaNombre: original.caja_nombre || "",
                fechaEdicion: original.fecha_edicion || null,
                estadoInventario: Number(
    original.inventario_estado
)
            },
            folio: String(original.folio || ""),
            cliente_id: Number(original.cliente_id) || null,
            cliente: String(original.cliente || ""),
            vendedor: String(original.vendedor || ""),
            telefono: String(original.telefono || ""),
            direccion: String(original.direccion || ""),
            observaciones: String(original.observaciones || ""),
            forma_pago: original.forma_pago,
            metodo_pago: original.metodo_pago || (["EFECTIVO", "TRANSFERENCIA"].includes(original.forma_pago) ? original.forma_pago : "POR_DEFINIR"),
            referencia: String(original.referencia || ""),
            caja_id: String(original.caja_id || ""),
            fecha_operacion: fecha[0] || "",
            hora_operacion: fecha[1] || "",
            fechaManual: true,
            inventario_omitido: Number(original.inventario_omitido) === 1,
            destino_id: Number(original.entrega_libre) === 1
                ? "LIBRE" : String(original.destino_id || 0),
            tipo_precio_manual: "0",
            comision_id: String(original.comision_id || 0)
        });

        venta.items = original.items.map(function(item, indice) {
            const detalle = item.detalle_comercial || {};
            const productoId = Number(item.product_id) || null;

            return {
                id: indice + 1,
                origen: productoId ? "CATALOGO" : "MANUAL",
                product_id: productoId,
                image_path: "",
                barcode: "",
                especial: Boolean(item.especial || detalle.especial),
                variable: Boolean(item.variable || detalle.variable),
                presentacion_id: Number(item.presentacion_id || 0),
                vehiculo_id: Number(item.vehiculo_cotizado_id || 0),
                cotizacion: null,
                precio_manual_venta: item.precio_manual_venta ?? null,
                codigo: String(item.codigo || ""),
                nombre: String(detalle.nombre || item.nombre || ""),
                cantidad: String(item.cantidad),
                unidad: String(item.unidad || ""),
                unidadCatalogo: Boolean(productoId),
                precio: String(item.precio)
            };
        });

        venta.siguienteId = venta.items.length + 1;

        // Conservar la captura nueva que pudiera estar pendiente.
        state.borradorAntesEdicion = state.ventaNota;
        state.ventaNota = venta;

        Swal.close();
        abrirModulo("ventas", "captura");

    }).fail(function(xhr) {
        Swal.fire({
            icon: xhr.responseJSON?.status === "warning" ? "warning" : "error",
            title: "No se puede editar la venta",
            text: xhr.responseJSON?.answer || "No fue posible consultar la información."
        });
    }).always(function() {
        state.cargandoEdicionVenta = false;
    });
}

async function cancelarVenta(id) {
    if (!window.CSM_ES_ADMIN || state.cancelandoVenta ||
        state.guardandoVentaNota || state.guardandoVentaRapida) return;

    state.cancelandoVenta = true;

    try {
        Swal.fire({
            title: "Consultando venta",
            text: "Verificando inventario y operaciones contables...",
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: function() { Swal.showLoading(); }
        });

        const consulta = await $.ajax({
            url: "php/index.php",
            type: "POST",
            dataType: "json",
            data: {action:"getVentaEdicion",id:id,modo:"CANCELACION"}
        });

        if (consulta.status !== "ok" || !consulta.results) {
            throw new Error(consulta.answer || "No se puede cancelar la venta.");
        }

        const venta = consulta.results;

        if (
    typeof venta.requiere_devolucion_inventario !== "boolean"
) {

    throw new Error(
        "No fue posible verificar si la venta descontó inventario."
    );

}

const requiereDevolucionInventario =
    venta.requiere_devolucion_inventario;

        if (typeof venta.importe_reembolso !== "string" || !/^\d{1,8}\.\d{2}$/.test(venta.importe_reembolso)
        ) {
            throw new Error("No fue posible verificar el importe del reembolso.");
        }

        const totalReembolso = Math.round(Number(venta.importe_reembolso)*100);

        if (!Number.isSafeInteger(totalReembolso) || totalReembolso < 0 ||
            totalReembolso > Math.round(Number(venta.total)*100)) {
            throw new Error("El importe del reembolso no es válido.");
        }

        let cajas = [];

        if (totalReembolso > 0) {
            const respuestaCajas = await $.ajax({
                url:"php/index.php",
                type:"POST",
                dataType:"json",
                data:{action:"getCajasVenta"}
            });

            if (respuestaCajas.status !== "ok") {
                throw new Error("No fue posible consultar las cajas abiertas.");
            }

            cajas = respuestaCajas.results || [];
        }

        const $contenido = $(
    '<div class="text-start small"></div>'
);

$contenido.append(

    $('<div class="fw-bold text-center fs-5 mb-3"></div>')
        .text(venta.folio),

    $('<p class="mb-2"></p>')
        .text("Importe original: " + monedaMXN(venta.total)),

    $('<p class="mb-3"></p>')
        .text("Adeudo a cancelar: " + monedaMXN(venta.saldo)),

    $('<div class="alert mb-3"></div>')

        .addClass(
            requiereDevolucionInventario
                ? "alert-warning"
                : "alert-success"
        )

        .text(

            requiereDevolucionInventario

                ? "Se reincorporarán únicamente las existencias descontadas por esta venta."

                : Number(venta.inventario_omitido) === 1

                    ? "Registro histórico: no se devolverá mercancía al inventario."

                    : "Esta venta no tiene existencias descontadas. El inventario no se modificará."

        )

);

        const $efectivo = $('<input type="number" class="form-control" min="0" step="0.01">');
        const $caja = $('<select class="form-select"></select>');
        const $referencia = $('<input type="text" class="form-control" maxlength="64">');
        const $confirmarMercancia = $('<input type="checkbox" class="form-check-input me-2">');
        const $confirmarReembolso = $('<input type="checkbox" class="form-check-input me-2">');

        const $grupoCaja = $('<div class="mb-3"></div>');
        const $grupoBanco = $('<div class="mb-3"></div>');
        const $transferencia = $('<strong class="d-block mb-2"></strong>');

        if (totalReembolso > 0) {
            $contenido.append(
                $('<div class="border rounded-3 bg-light p-3 mb-3"></div>').append(
                    $('<span class="d-block text-secondary"></span>').text("Total a reembolsar"),
                    $('<strong class="fs-4"></strong>').text(monedaMXN(totalReembolso/100))
                )
            );

            const cajaOriginal = cajas.find(function(c) {
                return Number(c.id) === Number(venta.caja_id) &&
                    Math.round(Number(c.current_balance)*100) >= totalReembolso;
            });

            $efectivo.attr("max",(totalReembolso/100).toFixed(2))
                .val(cajaOriginal ? (totalReembolso/100).toFixed(2) : "0.00");

            $caja.append($("<option>").val("").text("Selecciona una caja"));

            cajas.forEach(function(c) {
                $caja.append(
                    $("<option>").val(c.id).text(
                        c.name+" · Disponible: "+monedaMXN(c.current_balance)
                    )
                );
            });

            if (cajaOriginal) $caja.val(String(cajaOriginal.id));

            $grupoCaja.append(
                $('<label class="form-label fw-semibold"></label>').text("Caja de devolución"),
                $caja
            );

            $grupoBanco.append(
                $('<label class="form-label fw-semibold"></label>').text("Devolución por transferencia"),
                $transferencia,
                $('<label class="form-label"></label>').text("Referencia bancaria"),
                $referencia
            );

            $contenido.append(
                $('<label class="form-label fw-semibold"></label>').text("Importe devuelto en efectivo"),
                $efectivo.addClass("mb-3"),
                $grupoCaja,
                $grupoBanco
            );

            const actualizarDistribucion = function() {
                const centavos = Math.round(Number($efectivo.val())*100);
                const transferencia = Math.max(0,totalReembolso-centavos);

                $grupoCaja.toggle(centavos > 0);
                $grupoBanco.toggle(transferencia > 0);
                $transferencia.text(monedaMXN(transferencia/100));
            };

            $efectivo.on("input change",actualizarDistribucion);
            actualizarDistribucion();
        }

        if (requiereDevolucionInventario) {

    $contenido.append(

        $('<label class="d-flex align-items-start border rounded-3 p-3 mb-2"></label>')

            .append(

                $confirmarMercancia,

                $("<span>").text(
                    "Confirmo que la mercancía descontada fue devuelta."
                )

            )

    );

}

        if (totalReembolso > 0) {
            $contenido.append(
                $('<label class="d-flex align-items-start border rounded-3 p-3"></label>').append(
                    $confirmarReembolso,
                    $("<span>").text("Confirmo que el dinero fue devuelto al cliente.")
                )
            );
        }

        const confirmacion = await Swal.fire({
            icon:"warning",
            title:"¿Cancelar esta venta?",
            html:$contenido[0],
            showCancelButton:true,
            confirmButtonText:"Sí, cancelar venta",
            cancelButtonText:"Conservar venta",
            confirmButtonColor:"#b12631",
            reverseButtons:true,
            focusConfirm:false,
            preConfirm:function() {
                if (
    requiereDevolucionInventario &&
    !$confirmarMercancia.prop("checked")
) {

    return Swal.showValidationMessage(
        "Confirma la devolución de mercancía."
    );

}

                if (totalReembolso === 0) {
                    return {
                        confirmar_mercancia: requiereDevolucionInventario ? 1 : 0,
                        confirmar_reembolso:0,
                        reembolso_efectivo:"0.00",
                        caja_id:"",
                        referencia_reembolso:""
                    };
                }

                const valor = String($efectivo.val()).trim();
                const centavos = Math.round(Number(valor)*100);

                if (!/^\d{1,8}(?:\.\d{1,2})?$/.test(valor) ||
                    centavos < 0 || centavos > totalReembolso) {
                    return Swal.showValidationMessage("Captura un importe de efectivo válido.");
                }

                if (centavos > 0) {
                    const caja = cajas.find(function(c) {
                        return String(c.id) === String($caja.val());
                    });

                    if (!caja) {
                        return Swal.showValidationMessage("Selecciona una caja abierta.");
                    }

                    if (Math.round(Number(caja.current_balance)*100) < centavos) {
                        return Swal.showValidationMessage("La caja no tiene suficiente efectivo.");
                    }
                }

                const transferencia = totalReembolso-centavos;
                const referencia = String($referencia.val()).trim();

                if (transferencia > 0 && !referencia) {
                    return Swal.showValidationMessage("Captura la referencia bancaria.");
                }

                if (!$confirmarReembolso.prop("checked")) {
                    return Swal.showValidationMessage("Confirma que el dinero fue devuelto.");
                }

                return {
                    confirmar_mercancia: requiereDevolucionInventario ? 1 : 0,
                    confirmar_reembolso:1,
                    reembolso_efectivo:(centavos/100).toFixed(2),
                    caja_id:centavos > 0 ? $caja.val() : "",
                    referencia_reembolso:transferencia > 0 ? referencia : ""
                };
            }
        });

        if (!confirmacion.isConfirmed) return;

        Swal.fire({
            title: "Cancelando venta",
            text: requiereDevolucionInventario

    ? "Actualizando inventario y movimientos contables..."

    : "Registrando la cancelación sin modificar inventario...",
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: function() { Swal.showLoading(); }
        });

        const r = await $.ajax({
            url: "php/index.php",
            type: "POST",
            dataType: "json",
            data: {
                action:"cancelarVenta",
                id:id,
                version:venta.version,
                ...confirmacion.value
            }
        });

        if (r.status !== "ok") {
            throw new Error(r.answer || "No fue posible cancelar la venta.");
        }

        if (state.moduloActual === "ventas" &&
            state.submoduloActual === "listado") {
            consultarListadoVentas(1);
        }

        const pendiente = Boolean(r.results?.inventario_pendiente);

        Swal.fire({
            icon: pendiente ? "warning" : "success",
            title: "Venta cancelada",
            text: r.answer,
            confirmButtonColor: "#086b47"
        });

    } catch (error) {
        Swal.fire({
            icon: error.responseJSON?.status === "warning" ? "warning" : "error",
            title: "Revisa la cancelación",
            text: error.responseJSON?.answer || error.message ||
                "Consulta el historial antes de reintentar. No repitas una devolución de dinero.",
            confirmButtonColor: "#086b47"
        });

    } finally {
        state.cancelandoVenta = false;
    }
}

function salirEdicionVenta() {
    const venta = state.ventaNota;

    if (!venta.edicion) return;

    clearTimeout(venta.comercialTimer);

    state.ventaNota = state.borradorAntesEdicion ||
        crearBorradorVentaNota();

    state.borradorAntesEdicion = null;
}

function agregarProductoEscaneadoVenta(producto) {

    const venta = state.ventaNota;

    const id = Number(producto?.id);

    if (!Number.isSafeInteger(id) || id < 1) {

        return {

            ok: false,

            mensaje: "El producto recibido no es válido."

        };

    }

   const especial =
    producto.modo_precio === "ESPECIAL";

if (
    especial &&
    Number(producto.configurado_venta) !== 1
) {

    return {
        ok: false,
        mensaje: "El material " + producto.nombre +
            " todavía no tiene completa su configuración comercial."
    };

}

const variable =
    Number(producto.precio_variable) === 1;


    // AGRUPAR PRODUCTOS NORMALES CON PRECIO FIJO

    const existente = !especial && !variable

        ? venta.items.find(function(item) {

            return Number(item.product_id) === id &&

                !item.especial &&

                !item.variable &&

                item.origen === "CATALOGO";

        })

        : null;


    if (existente) {

        const actual = cantidadVentaValida(existente.cantidad);

        if (actual === null || actual + 1 > 100000) {

            return {

                ok: false,

                mensaje:
                    "Revisa la cantidad actual del producto."

            };

        }

        existente.cantidad = String(

            (Math.round(actual * 1000) + 1000) / 1000

        );

        existente.cotizacion = null;

        const $fila = $(

            "#detalleVentaNota tr[data-item-id='" +

            existente.id +

            "']"

        );

        $fila.find('[data-item-campo="cantidad"]')

            .val(existente.cantidad);

        actualizarPreciosVenta();

        return {

            ok: true,

            id: id,

            mensaje:
                existente.nombre +
                " · Cantidad: " +
                existente.cantidad

        };

    }


    // APROVECHAR UNA FILA VACÍA EXISTENTE

    let item = venta.items.find(function(i) {

        return !i.product_id &&

            !String(i.codigo || "").trim() &&

            !String(i.nombre || "").trim() &&

            !String(i.precio || "").trim() &&

            !String(i.unidad || "").trim() &&

            String(i.cantidad) === "1";

    });


    // CREAR UNA FILA SOLAMENTE SI ES NECESARIO

    if (!item) {

        if (venta.items.length >= 100) {

            return {

                ok: false,

                mensaje:
                    "La venta admite hasta 100 renglones."

            };

        }

        item = agregarItemVentaNota(false);

    }


    // UTILIZAR LA MISMA LÓGICA DEL AUTOCOMPLETADO

    if (!aplicarProductoCatalogoVenta(item, producto)) {

        return {

            ok: false,

            mensaje:
                "No fue posible agregar el artículo."

        };

    }

    let mensaje = item.nombre + " · Agregado";

    if (especial) {

        mensaje += ". Selecciona su presentación al terminar.";

    } else if (variable) {

        mensaje += ". Captura su precio al terminar.";

    }

    return {

        ok: true,

        id: id,

        mensaje: mensaje

    };

}

async function escanearProductosVenta() {

    const venta = state.ventaNota;

    const versionVista = state.versionVista;

    const tipoVenta = venta.tipo;

    const formulario = document.getElementById(
        "formVentaNota"
    );

    if (

        !formulario ||

        state.moduloActual !== "ventas" ||

        state.submoduloActual !== "captura" ||

        venta.tipoBloqueado ||

        state.guardandoVentaNota ||

        state.guardandoVentaRapida ||

        state.escaneandoVenta

    ) return;

    state.escaneandoVenta = true;

    $("#btnEscanearVenta").prop("disabled", true);


    function ventaVigente() {

        return state.ventaNota === venta &&

            state.versionVista === versionVista &&

            state.submoduloActual === "captura" &&

            state.moduloActual === "ventas" &&

            venta.tipo === tipoVenta &&

            document.getElementById("formVentaNota")
                === formulario &&

            !venta.tipoBloqueado &&

            !state.guardandoVentaNota &&

            !state.guardandoVentaRapida;

    }


    try {

        await escanearCodigoCSM({

            continuo: true,

            titulo: "Escanear productos",

            descripcion:
                "Escanea los artículos de la venta. " +
                "La cámara permanecerá abierta.",

            target: document.body,

            alCodigo: async function(codigo, vigente) {

                if (!vigente() || !ventaVigente()) {

                    return {

                        ok: false,

                        mensaje: "La captura ya no está disponible."

                    };

                }

                let respuesta;

                try {

                    respuesta = await $.ajax({

                        type: "POST",

                        url: "php/index.php",

                        dataType: "json",

                        timeout: 10000,

                        data: {

                            action: "buscarProductosVenta",

                            buscar: codigo,

                            modo: "BARCODE"

                        }

                    });

                } catch (error) {

                    return {

                        ok: false,

                        mensaje:

                            error.responseJSON?.answer ||

                            "No fue posible consultar el catálogo."

                    };

                }


                // EVITAR MODIFICAR UNA VENTA CERRADA O DIFERENTE

                if (!vigente() || !ventaVigente()) {

                    return {

                        ok: false,

                        mensaje: "La lectura fue cancelada."

                    };

                }

                if (
                    respuesta.status !== "ok" ||
                    !Array.isArray(respuesta.results)
                ) {

                    return {

                        ok: false,

                        mensaje:

                            respuesta.answer ||

                            "Respuesta del catálogo inválida."

                    };

                }

                const productos = respuesta.results;


                // PRODUCTO NO REGISTRADO

                if (!productos.length) {

                    return {

                        ok: false,

                        mensaje:
                            "Código " + codigo +
                            " no registrado en el catálogo."

                    };

                }


                // CÓDIGO DUPLICADO

                if (productos.length !== 1) {

                    return {

                        ok: false,

                        mensaje:
                            "El código pertenece a varios productos. " +
                            "Revisa el catálogo."

                    };

                }


                // AGREGAR PRODUCTO A LA VENTA

                return agregarProductoEscaneadoVenta(

                    productos[0]

                );

            }

        });

    } catch (error) {

        console.error(
            "Error del escáner de ventas:",
            error
        );

        if (ventaVigente()) {

            Swal.fire({

                icon: "error",

                title: "Escáner no disponible",

                text: error.message ||
                    "No fue posible iniciar el escaneo.",

                confirmButtonColor: "#086b47"

            });

        }

    } finally {

        state.escaneandoVenta = false;

        if (ventaVigente()) {

            $("#btnEscanearVenta").prop("disabled", false);

        }

    }
}

// CATÁLOGO DE PROVEEDORES

function bindProveedores() {

    const modal = document.getElementById(
        "modalProveedores"
    );

    const iframe = document.getElementById(
        "iframeProveedores"
    );

    if (!modal || !iframe) return;

    $("#btnProveedores").on("click", function() {

        if (!window.CSM_ES_ADMIN) return;

        iframe.src = "modulos/proveedores/get.html";

        bootstrap.Modal
            .getOrCreateInstance(modal)
            .show(this);

    });

    $(modal).on("hide.bs.modal", function(evento) {

        try {

            const ventana = iframe.contentWindow;

            if (
                !ventana ||
                typeof ventana.proveedoresEstadoSalida !== "function"
            ) {
                return;
            }

            const estado = ventana.proveedoresEstadoSalida();

            if (estado === "OPERANDO") {

                evento.preventDefault();

                window.alert(
                    "Espera a que termine la operación antes de salir."
                );

                return;

            }

            if (estado === "CAMBIOS") {

                const salir = window.confirm(
                    "Tienes cambios sin guardar en el proveedor. " +
                    "¿Deseas salir y descartarlos?"
                );

                if (!salir) {

                    evento.preventDefault();

                    return;

                }

            }

            if (estado === "INCIERTO") {

                const salir = window.confirm(
                    "No se pudo confirmar el resultado de la operación. " +
                    "¿Deseas salir?"
                );

                if (!salir) {

                    evento.preventDefault();

                    return;

                }

            }

            if (
                typeof ventana.proveedoresConfirmarSalida === "function"
            ) {

                ventana.proveedoresConfirmarSalida();

            }

        } catch (e) {

            const salir = window.confirm(
                "No fue posible verificar el estado del catálogo. " +
                "¿Deseas salir?"
            );

            if (!salir) {

                evento.preventDefault();

            }

        }

    });

    $(modal).on("hidden.bs.modal", function() {

        iframe.src = "about:blank";

        $("#btnConfiguracion").trigger("focus");

    });

}

function actualizarInventarioVentaUI() {

    const venta = state.ventaNota;

    if (!venta || !$("#ventaInventarioBox").length) {
        return;
    }

    const omitido = venta.inventario_omitido === true;

    const sinInventarioAnterior =
        Boolean(venta.edicion) &&
        Number(venta.edicion.estadoInventario) === 0 &&
        !omitido;

    const bloqueado =
        window.CSM_ES_ADMIN !== true ||
        Boolean(venta.edicion) ||
        Boolean(venta.tipoBloqueado) ||
        state.guardandoVentaNota ||
        state.guardandoVentaRapida;

    $("#notaDescontarInventario")
        .prop("checked", !omitido && !sinInventarioAnterior)
        .prop("disabled", bloqueado);

    $("#ventaInventarioBox")
        .toggleClass("es-historica", omitido);

    $("#ventaInventarioAviso")
        .toggleClass("d-none", !omitido);

    let descripcion;

    if (sinInventarioAnterior) {

        descripcion =
            "La venta original no tiene inventario integrado.";

    } else if (omitido) {

        descripcion = venta.edicion
            ? "Se conservará el inventario original sin aplicar descuentos."
            : "Las existencias actuales no serán modificadas.";

    } else {

        descripcion =
            "Se actualizarán las existencias de los productos del catálogo.";

    }

    $("#ventaInventarioDescripcion").text(descripcion);

    $("#ventaResumenInventario")
        .toggleClass("text-success", !omitido && !sinInventarioAnterior)
        .toggleClass("text-warning-emphasis", omitido)
        .toggleClass("text-secondary", sinInventarioAnterior)
        .text(
            omitido
                ? "Sin descuento"
                : sinInventarioAnterior
                    ? "No integrado"
                    : "Descontar"
        );

}


function validarInventarioVentaHistorica() {

    const venta = state.ventaNota;

    if (
        venta.edicion ||
        venta.inventario_omitido !== true
    ) {
        return true;
    }

    if (window.CSM_ES_ADMIN !== true) {

        return errorVentaNota(
            "Solo un administrador puede omitir el descuento de inventario."
        );

    }

    const fecha = String(
        venta.fecha_operacion || ""
    ).trim();

    const hora = String(
        venta.hora_operacion || ""
    ).trim();

    const actual = obtenerFechaHoraLocal();

    const esAnterior = fecha !== "" && (

        fecha < actual.fecha ||

        (
            fecha === actual.fecha &&
            hora !== "" &&
            hora < actual.hora
        )

    );

    if (!venta.fechaManual || !esAnterior) {

        return errorVentaNota(
            "Selecciona la fecha y, cuando corresponda, " +
            "la hora original de la venta histórica.",
            "#notaFechaOperacion"
        );

    }

    return true;

}

function bindVentaNota() {
        $(document).on(
        "change",
        "#notaDescontarInventario",
        function() {

            const venta = state.ventaNota;

            if (
                window.CSM_ES_ADMIN !== true ||
                venta.edicion ||
                venta.tipoBloqueado ||
                state.guardandoVentaNota ||
                state.guardandoVentaRapida
            ) {

                actualizarInventarioVentaUI();
                return;

            }

            venta.inventario_omitido = !this.checked;

            actualizarInventarioVentaUI();

        }
    );
    $(document).on(
        "click",
        "#btnMaterialesEspecialesVenta",
        abrirMaterialesEspecialesVenta
    );

    $(document).on(
        "click",
        ".js-ver-producto-venta",
    function() {

        const item = obtenerItemUnidad(
            $(this).closest("tr")
        );

        if (!item || !item.product_id) return;

        verDetalleProductoVenta(item);

    }
);

$(document).on(
    "change",
    "input[name='notaCondicionPago'], #notaMedioPago",
    function() {

        actualizarModalidadPagoNota();

    }
);

$(document).on(
    "click",
    "#btnActualizarComisionesVenta",
    function() {

        if (
            state.ventaNota.tipoBloqueado ||
            state.guardandoVentaNota ||
            state.guardandoVentaRapida
        ) return;

        cargarContextoComercialVenta();

    }
);

    $(document).on("click", ".js-tipo-venta", function() {

    const tipo = $(this).attr("data-tipo");
    const venta = state.ventaNota;
    if (venta.edicion) return;

    if (!["nota", "rapida"].includes(tipo)) return;

    if (venta.tipo === tipo) return;

    if (
        venta.tipoBloqueado ||
        state.guardandoVentaNota ||
        state.guardandoVentaRapida
    ) {
        return;
    }

    const requiereNota = [
        "CREDITO",
        "PARCIALIDADES"
    ].includes(venta.forma_pago);

    if (tipo === "rapida" && requiereNota) {

        Swal.fire({
            icon: "question",
            title: "¿Cambiar a venta rápida?",
            text: "Las ventas rápidas no admiten crédito. " +
                  "La forma de pago cambiará a efectivo.",
            showCancelButton: true,
            confirmButtonText: "Cambiar modalidad",
            cancelButtonText: "Cancelar",
            confirmButtonColor: "#086b47"
        }).then(function(r) {

            if (!r.isConfirmed) return;

            if (state.ventaNota !== venta) return;

            venta.forma_pago = "EFECTIVO";
venta.metodo_pago = "EFECTIVO";
venta.metodo_abono = "EFECTIVO";
venta.abono = "";
venta.referencia_abono = "";

            $("#notaAbono").val("");
            $("#notaRefAbono").val("");

            venta.tipo = tipo;

            actualizarModoVenta();

        });

        return;

    }

    venta.tipo = tipo;

    actualizarModoVenta();

});


    $(document).on("click","#btnAgregarItemNota",function(){agregarItemVentaNota();});

    $(document).on(

    "click",

    "#btnEscanearVenta",

    function() {

        escanearProductosVenta();

    }

);

    $(document).on("click",".btnEliminarItemNota",function(){
        const id = Number($(this).closest("tr").attr("data-item-id"));
        state.ventaNota.items = state.ventaNota.items.filter(function(item){return item.id !== id;});
        $(this).closest("tr").remove();
        if (!state.ventaNota.items.length) agregarItemVentaNota();
        actualizarTotalesVentaNota();
        actualizarPreciosVenta();
        
    });

    /*$(document).on("input change","#formVentaNota [data-campo-nota]",function(){
        const campo = $(this).attr("data-campo-nota");
        state.ventaNota[campo] = this.value;
        $(this).removeClass("is-invalid");
        if (campo === "forma_pago" || campo === "metodo_abono") alternarCamposPagoNota();
        actualizarTotalesVentaNota();
    });*/

    $(document).on(
    "input change",
    "#formVentaNota [data-campo-nota]",
    function() {

        const campo = $(this).attr("data-campo-nota");
        const venta = state.ventaNota;

        if (state.guardandoVentaNota || state.guardandoVentaRapida) return;

        if (venta.edicion) {
            const camposBloqueados = ["folio", "forma_pago", "caja_id"];

            if (venta.forma_pago !== "CREDITO") {
                camposBloqueados.push("fecha_operacion", "hora_operacion");
            }

            if (camposBloqueados.includes(campo)) {
                $(this).val(venta[campo] ?? "");
                return;
            }
        }

        venta[campo] = this.value;

        // DETECTAR CAMBIOS MANUALES EN LA FECHA
        if (
            campo === "fecha_operacion" ||
            campo === "hora_operacion"
        ) {
            venta.fechaManual = true;
        }

        $(this).removeClass("is-invalid");

// ACTUALIZAR AUTOMÁTICAMENTE LA MODALIDAD
// CUANDO CAMBIE EL ABONO INICIAL

if (campo === "abono") {

    actualizarModalidadPagoNota();
    return;

}

if (
    campo === "forma_pago" ||
    campo === "metodo_abono"
) {

    alternarCamposPagoNota();

}

actualizarTotalesVentaNota();

    }
);

    $(document).on("input","#detalleVentaNota [data-item-campo]",function(){
        const id = Number($(this).closest("tr").attr("data-item-id"));
        const item = state.ventaNota.items.find(function(fila){return fila.id === id;});
        if (!item) return;
        item[$(this).attr("data-item-campo")] = this.value;
        $(this).removeClass("is-invalid");
        actualizarTotalesVentaNota();
    });

    $(document).on("submit","#formVentaNota",function(e){
        e.preventDefault();
        revisarVentaNota();
    });

    $(document).on("click",".js-finalizar-venta",function() {
        const modo = $(this).attr("data-modo");

        if (!["IMPRIMIR","LIMPIAR"].includes(modo)) return;
        
        revisarVentaNota(modo);
    });
    
    $(document).on("change","#ventaAnchoTicket",function() {
        cambiarAnchoTicketVenta(this.value);
    });

    $(document).on("click", "#btnLimpiarVentaNota", function() {

    if (
        state.guardandoVentaNota ||
        state.guardandoVentaRapida
    ) return;

    const venta = state.ventaNota;
    if (venta.edicion) return;

    Swal.fire({
        title: venta.tipoBloqueado
            ? "¿Descartar la solicitud?"
            : "¿Limpiar la captura?",

        text: venta.tipoBloqueado
            ? "Verifica primero en el historial que esta venta " +
              "no se haya registrado. Al limpiar se generará " +
              "un nuevo identificador de operación."
            : "Se eliminarán los artículos y datos capturados.",

        icon: venta.tipoBloqueado
            ? "warning"
            : "question",

        showCancelButton: true,

        confirmButtonText: "Limpiar captura",
        cancelButtonText: "Continuar editando",
        confirmButtonColor: "#086b47",
        reverseButtons: true

    }).then(function(r) {

        if (!r.isConfirmed) return;

        if (
            state.ventaNota !== venta ||
            state.submoduloActual !== "captura" ||
            state.guardandoVentaNota ||
            state.guardandoVentaRapida
        ) return;

        state.ventaNota = crearBorradorVentaNota(
            venta.tipo
        );

        renderVentaConNota();

    });

});
}

function renderVentaConNota() {

    const template = document.getElementById("tplVentaNota");

    if (!template) {
        console.error("No existe tplVentaNota");
        return;
    }

    $("#contenidoModulo")
    .empty()
    .append(template.content.cloneNode(true));

    $("#ventaAnchoTicket").val(anchoTicketVenta());

$("#ventaDireccionBox").after(`
    <div id="ventaDireccionLibreBox" class="d-none mt-3">
        <label for="ventaDireccionLibre" class="form-label">
            Dirección o lugar de entrega
        </label>

        <input type="text"
               id="ventaDireccionLibre"
               data-campo-nota="direccion"
               class="form-control"
               maxlength="255"
               autocomplete="off"
               placeholder="Escribe el nombre del lugar o dirección">

        <small class="text-secondary d-block mt-2">
            No es necesario registrar el domicilio completo.
            Se utilizarán los precios de patio sin flete automático.
        </small>
    </div>
`);

/*prepararFechasAdmin();

    const venta = state.ventaNota;

    if (!venta.vendedor) {
        venta.vendedor = window.CSM_NOMBRE_OPERADOR || "";
    }*/

    prepararFechasAdmin();

const venta = state.ventaNota;

// ASIGNAR FECHA Y HORA PREDETERMINADAS
if (
    window.CSM_ES_ADMIN === true &&
    !venta.fechaManual &&
    !venta.tipoBloqueado
) {
    const actual = obtenerFechaHoraLocal();

    venta.fecha_operacion = actual.fecha;
    venta.hora_operacion = actual.hora;
}

// ASIGNAR OPERADOR PREDETERMINADO
if (!venta.vendedor) {
    venta.vendedor = window.CSM_NOMBRE_OPERADOR || "";
}

    $("#formVentaNota [data-campo-nota]").each(function() {

        const campo = $(this).attr("data-campo-nota");

        $(this).val(venta[campo] ?? "");

    });

    if (!venta.items.length) {
        agregarItemVentaNota(false);
    } else {
        venta.items.forEach(insertarFilaVentaNota);
    }

    iniciarSelectorNotaClientesLibre();
actualizarModoVenta();

if (venta.edicion) {
    const esCredito = venta.forma_pago === "CREDITO";
    
    $("#tituloPantalla").text(venta.tipo === "rapida" ? "Editar venta rápida" : "Editar venta con nota");
    $("#descripcionPantalla").text("Modifica la información de una venta existente.");
    $("#iconoPantalla").attr("class", "bi bi-pencil-square");

    $("#formVentaNota .venta-selector").addClass("d-none");
    $("#ventaDescripcionTipo").text("Venta " + venta.edicion.folio);
    $("#notaFolio").prop("readonly", true);
    $("#notaFormaPago").prop("disabled", true);

    $(".js-finalizar-venta, #btnLimpiarVentaNota").addClass("d-none");

    $("#formVentaNota button[type='submit']")
        .removeClass("btn-link btn-sm text-secondary text-decoration-none")
        .addClass("btn-success venta-btn-confirmar")
        .html('<i class="bi bi-check2-circle me-2"></i>Guardar cambios');

    $(".venta-resumen-aviso span").text(
    esCredito
        ? "Se actualizará la cuenta por cobrar conservando el folio."
        : "Se conservará el cobro original y se ajustará su importe."
);

    $("#ventaPreviewTicket").closest("details")
        .find("small").last()
        .text("Vista previa de la venta modificada.");

    const $aviso = $('<div class="alert alert-light border mb-3"></div>');

    $aviso.append(
        $("<strong>").text("Editando venta " + venta.edicion.folio),
        $("<div>", {class: "small text-secondary mt-1"}).text(
            "El folio se conservará. Revisa los precios y las cantidades antes de guardar."
        )
    );

    $("#formVentaNota .venta-cabecera").after($aviso);

    $("#notaTotal").closest(".venta-total-principal").before(
        $('<div class="border rounded-3 p-3 mb-3 small"></div>').append(
            $('<div class="d-flex justify-content-between mb-2"></div>').append(
                $("<span>").text("Total anterior"),
                $("<strong>").text(monedaMXN(venta.edicion.totalOriginal))
            ),
            $('<div class="d-flex justify-content-between"></div>').append(
                $("<span>").text("Diferencia"),
                $("<strong>", {id: "ventaDiferenciaEdicion"}).text("—")
            )
        )
    );
if (venta.forma_pago === "EFECTIVO") {
    $("#notaCaja").empty().append(
        new Option(
            venta.edicion.cajaNombre || "Caja original",
            venta.edicion.cajaIdOriginal
        )
    ).val(venta.edicion.cajaIdOriginal).prop("disabled", true);
}

$("#notaFechaOperacion, #notaHoraOperacion")
    .prop("readonly", !esCredito);

} else {
    getCajasVenta();
}

cargarContextoComercialVenta();

   

}

function actualizarModoVenta() {

    const venta = state.ventaNota;
    const esNota = venta.tipo === "nota";

    $(".js-tipo-venta").each(function() {

        const activo = $(this).attr("data-tipo") === venta.tipo;

        $(this)
            .toggleClass("active", activo)
            .attr("aria-pressed", activo ? "true" : "false")
            .prop("disabled", venta.tipoBloqueado || Boolean(venta.edicion));

    });

    $(".js-solo-nota")
        .toggleClass("d-none", !esNota)
        .find(":input")
        .prop("disabled", !esNota);

    $("#ventaDescripcionTipo").text(
    venta.edicion
        ? "Editando venta " + venta.edicion.folio
        : (esNota
            ? "Venta con cliente, entrega de materiales y opciones de crédito."
            : "Venta de mostrador o recolección de materiales en patio.")
);

   $("#ventaDatosDescripcion").text(
    esNota
        ? "Fecha y responsable de la operación."
        : "Fecha en la que se realizó la operación."
);

    /*$("#ventaAyudaFecha").text(
    "Se utiliza la fecha y hora actuales automáticamente. " +
    "Modifícalas únicamente si necesitas registrar otra fecha."
);*/

    

    $("#notaFormaPago").val(venta.forma_pago).prop("disabled", Boolean(venta.edicion));

    $("#notaFolio").prop("readonly", Boolean(venta.edicion));

    alternarCamposPagoNota();

    if (venta.edicion) {
    $("#notaCaja").prop("disabled", true);

    $("#notaFechaOperacion, #notaHoraOperacion")
        .prop("readonly", venta.forma_pago !== "CREDITO");
}


    actualizarTotalesVentaNota();

    actualizarContextoVentaUI();
    actualizarPreciosVenta();

}

function agregarItemVentaNota(enfocar = true) {
    const item = {
        id:state.ventaNota.siguienteId++,
        origen:"MANUAL",
        product_id:null,
        image_path:"",
        barcode:"",
        especial: false,
        variable: false,
        presentacion_id: 0,
        vehiculo_id: 0,
        cotizacion: null,
        precio_manual_venta: null,
        codigo:"",
        nombre:"",
        cantidad:"1",
        unidad:"",
        unidadCatalogo:false,
        precio:""
    };
    state.ventaNota.items.push(item);
    insertarFilaVentaNota(item);
    actualizarTotalesVentaNota();
    if (enfocar) {

    $("#detalleVentaNota tr:last [data-item-campo='nombre']")

        .trigger("focus");

}

return item;
}

function insertarFilaVentaNota(item) {
    const template = document.getElementById("tplFilaVentaNota");
    const fila = template.content.firstElementChild.cloneNode(true);
    $(fila).attr("data-item-id",item.id);
    $(fila).find("[data-item-campo]").each(function(){
        $(this).val(item[$(this).attr("data-item-campo")]);
    });
    $("#detalleVentaNota").append(fila);
    //$(fila).find('[data-item-campo="unidad"]').val(item.unidad || "");
    const $unidad = $(fila).find('[data-item-campo="unidad"]');

const valorUnidad = String(item.unidad || "");

if (valorUnidad) {

    const existe = $unidad.find("option").filter(function() {
        return this.value === valorUnidad;
    }).length > 0;

    if (!existe) {
        $unidad.append(
            new Option(valorUnidad, valorUnidad)
        );
    }

}

$unidad.val(valorUnidad)
    .prop("disabled", Boolean(item.unidadCatalogo));
    $(fila).find(".unidad-info").text(
    item.unidadCatalogo
        ? "Unidad del catálogo"
        : ""
);
    activarAutocompleteProducto(fila);

if (item.product_id) {
    pintarArticuloComercialVenta(item);
}
}

function numeroNotaValido(texto,minimo,maximo) {
    const valor = String(texto).trim();
    if (!/^\d+(?:\.\d{1,2})?$/.test(valor)) return null;
    const numero = Number(valor);
    return Number.isFinite(numero) && numero >= minimo && numero <= maximo ? numero : null;
}

function cantidadVentaValida(texto) {

    const valor = String(texto).trim();

    if (!/^(?:\d+(?:\.\d{1,3}0*)?|\.\d{1,3}0*)$/.test(valor)) {
        return null;
    }

    const numero = Number(valor);

    return Number.isFinite(numero) &&
        numero >= 0.001 &&
        numero <= 100000
            ? numero
            : null;

}

function importeItemVentaNota(item) {

    if (item.product_id) {
    const venta = state.ventaNota;
    const r = item.cotizacion;

    if (venta.comercialPendiente || venta.errorContexto ||
        !r || r.error || !r.total) {
        return null;
    }

    return Math.round(Number(r.total) * 100);
}

    const cantidad = cantidadVentaValida(
        item.cantidad
    );

    const precio = numeroNotaValido(
        item.precio,
        0,
        1000000
    );

    if (cantidad === null || precio === null) {
        return null;
    }

    const cantidad1000 = Math.round(cantidad * 1000);
    const precioCentavos = Math.round(precio * 100);

    return Math.floor(cantidad1000 / 1000) * precioCentavos +
        Math.floor(
            ((cantidad1000 % 1000) * precioCentavos + 500) / 1000
        );

}

function obtenerImportesVentaNota() {

    const venta = state.ventaNota;

    let subtotalCentavos = 0;

    venta.items.forEach(function(item) {

        const importe = importeItemVentaNota(item);

        if (importe !== null) {
            subtotalCentavos += importe;
        }

    });


const comision = (venta.comisionesVenta || []).find(function(item) {

    return String(item.id) === String(venta.comision_id || "0");

}) || null;

    let comisionCentavos = 0;

    // CALCULAR COMISIÓN

    if (
        comision &&
        subtotalCentavos > 0 &&
        subtotalCentavos <= 9999999999
    ) {

        const tasa = Math.round(
            Number(comision.porcentaje) * 10000
        );

        const fijo = Math.round(
            Number(comision.monto_extra) * 10000
        );

        const divisor = 1000000;

        comisionCentavos =

            Math.floor(subtotalCentavos / divisor) * tasa +

            Math.floor(fijo / 100) +

            Math.floor(
                (
                    (subtotalCentavos % divisor) * tasa +
                    (fijo % 100) * 10000 +
                    500000
                ) / divisor
            );

    }

    // SUMAR ÚNICAMENTE SI ES RECARGO

    const recargoCentavos =

        comision &&
        comision.tipo_aplicacion === "RECARGO"

            ? comisionCentavos

            : 0;

    const totalCentavos = subtotalCentavos + recargoCentavos;

    // CALCULAR IMPORTE PAGADO

    let abonadoCentavos = 0;

    if (["EFECTIVO", "TRANSFERENCIA"].includes(
        venta.forma_pago
    )) {

        abonadoCentavos = totalCentavos;

    }

    if (venta.forma_pago === "PARCIALIDADES") {

        const abono = numeroNotaValido(
            venta.abono,
            0,
            99999999.99
        );

        abonadoCentavos = abono === null

            ? 0

            : Math.min(
                Math.round(abono * 100),
                totalCentavos
            );

    }

    // VALIDACIÓN DE TARIFA PARA EL BACKEND

    const comisionCotizacion = comision ? {

        nombre: String(comision.nombre),
        porcentaje: String(comision.porcentaje),
        monto_extra: String(comision.monto_extra),
        tipo_aplicacion: comision.tipo_aplicacion,
        subtotal_centavos: subtotalCentavos,
        importe_centavos: comisionCentavos

    } : null;

    return {
        subtotalCentavos,
        comision,
        comisionCentavos,
        comisionCotizacion,
        totalCentavos,
        abonadoCentavos,
        saldoCentavos: totalCentavos - abonadoCentavos
    };

}

function actualizarSelectorComisionVenta() {

    const venta = state.ventaNota;
    const $select = $("#notaComision");

    if (!$select.length) return;

    const bloqueado = Boolean(
        venta.tipoBloqueado ||
        state.guardandoVentaNota ||
        state.guardandoVentaRapida
    );

    // DISPONIBLE PARA TODAS LAS MODALIDADES DE PAGO

    $("#ventaComisionBox").removeClass("d-none");

    $("#btnActualizarComisionesVenta")
        .prop("disabled", bloqueado);

    // VALIDAR DISPONIBILIDAD DEL CATÁLOGO

    if (!Array.isArray(venta.comisionesVenta)) {

        $select.empty()
            .append(
                new Option("Comisiones no disponibles", "")
            )
            .prop("disabled", true);

        return;

    }

    // OPCIÓN PREDETERMINADA

    $select.empty().append(
        new Option("Sin comisión", "0")
    );

    const formato = new Intl.NumberFormat("es-MX", {
        maximumFractionDigits: 4
    });

    const moneda = new Intl.NumberFormat("es-MX", {
        style: "currency",
        currency: "MXN",
        minimumFractionDigits: 2,
        maximumFractionDigits: 4
    });

    // CARGAR COMISIONES REGISTRADAS

    venta.comisionesVenta.forEach(function(item) {

        const partes = [];

        if (Number(item.porcentaje) > 0) {

            partes.push(
                formato.format(item.porcentaje) + "%"
            );

        }

        if (
            Number(item.monto_extra) > 0 ||
            !partes.length
        ) {

            partes.push(
                moneda.format(item.monto_extra)
            );

        }

        $select.append(
            new Option(
                item.nombre + " · " + partes.join(" + "),
                String(item.id)
            )
        );

    });

    // CONSERVAR LA COMISIÓN SELECCIONADA

    const id = String(venta.comision_id || "0");

    const disponible = id === "0" ||
        venta.comisionesVenta.some(function(item) {

            return String(item.id) === id;

        });

    // EVITAR CAMBIAR AUTOMÁTICAMENTE UNA COMISIÓN
    // QUE FUE ELIMINADA DEL CATÁLOGO

    if (!disponible) {

        $select.append(
            new Option(
                "Comisión no disponible — selecciona otra",
                id
            )
        );

    }

    $select.val(id).prop("disabled", bloqueado);

}

// FORMAS DE PAGO DE LAS VENTAS

const FORMAS_PAGO_VENTA = Object.freeze({

    EFECTIVO: "Efectivo",
    CHEQUE: "Cheque nominativo",
    TRANSFERENCIA: "Transferencia electrónica",
    TARJETA_CREDITO: "Tarjeta de crédito",
    TARJETA_DEBITO: "Tarjeta de débito",
    MONEDERO_ELECTRONICO: "Monedero electrónico",
    DINERO_ELECTRONICO: "Dinero electrónico",
    TARJETA_SERVICIOS: "Tarjeta de servicios",
    INTERMEDIARIO_PAGO: "Intermediario de pago"

});


// CANAL INTERNO DEL COBRO

function canalPagoVenta(metodo) {

    if (!Object.prototype.hasOwnProperty.call(
        FORMAS_PAGO_VENTA,
        metodo
    )) {

        return null;

    }

    return metodo === "EFECTIVO"
        ? "EFECTIVO"
        : "TRANSFERENCIA";

}

function obtenerTipoPagoVentaNota() {

    const venta = state.ventaNota;

    return [
        "CREDITO",
        "PARCIALIDADES"
    ].includes(venta.forma_pago)

        ? "PPD"
        : "PUE";

}

function actualizarModalidadPagoNota() {

    const venta = state.ventaNota;

    if (
        venta.edicion ||
        venta.tipoBloqueado ||
        state.guardandoVentaNota ||
        state.guardandoVentaRapida
    ) return;

    const credito =
        venta.tipo === "nota" &&
        $("#notaCondicionCredito").prop("checked");

    const metodo = String(
        $("#notaMedioPago").val() || ""
    );

    const canal = canalPagoVenta(metodo);

    if (!canal) return;

    // LIMPIAR REFERENCIAS AL CAMBIAR LA FORMA DE PAGO

    if (venta.metodo_pago !== metodo) {

        venta.referencia = "";
        venta.referencia_abono = "";

        $("#notaReferencia, #notaRefAbono").val("");

    }

    // CONSERVAR LA FORMA REAL Y EL CANAL CONTABLE

    venta.metodo_pago = metodo;
    venta.metodo_abono = canal;

    if (credito) {

        const abono = numeroNotaValido(
            venta.abono,
            0,
            99999999.99
        );

        venta.forma_pago =
            abono !== null && abono > 0

                ? "PARCIALIDADES"
                : "CREDITO";

    } else {

        venta.forma_pago = canal;
        venta.abono = "";
        venta.referencia_abono = "";

        $("#notaAbono").val("");
        $("#notaRefAbono").val("");

    }

    $("#notaFormaPago").val(venta.forma_pago);
    $("#notaMetodoAbono").val(venta.metodo_abono);

    alternarCamposPagoNota();
    actualizarTotalesVentaNota();

}

function alternarCamposPagoNota() {

    const venta = state.ventaNota;

    const parcial =
        venta.forma_pago === "PARCIALIDADES";

    const credito =
        venta.forma_pago === "CREDITO" || parcial;

    const transferencia =
        venta.forma_pago === "TRANSFERENCIA";

    const pagaEfectivo =
        venta.forma_pago === "EFECTIVO" ||
        (
            parcial &&
            venta.metodo_abono === "EFECTIVO"
        );

    const bloqueado = Boolean(
        venta.edicion ||
        venta.tipoBloqueado ||
        state.guardandoVentaNota ||
        state.guardandoVentaRapida
    );

    // CONDICIÓN DE PAGO

    $("#notaCondicionContado")
        .prop("checked", !credito)
        .prop("disabled", bloqueado);

    $("#notaCondicionCredito")
        .prop("checked", credito)
        .prop(
            "disabled",
            bloqueado || venta.tipo !== "nota"
        );

    // FORMA DE PAGO

    $("#notaMedioPago option[value='POR_DEFINIR']")
        .prop(
            "hidden",
            venta.metodo_pago !== "POR_DEFINIR"
        );

    $("#notaMedioPago")
        .val(venta.metodo_pago)
        .prop("disabled", bloqueado);

    // MÉTODO DE PAGO PUE O PPD

    $("#notaTipoPago").val(
        obtenerTipoPagoVentaNota()
    );

    $("#notaDescripcionTipoPago").text(
        credito
            ? "Pago en parcialidades o diferido"
            : "Pago en una sola exhibición"
    );

    // REFERENCIA DE TRANSFERENCIA

    $("#notaReferenciaBox")
        .toggleClass("d-none", !transferencia);

    // ABONO INICIAL

    $("#notaParcialidadBox")
        .toggleClass(
            "d-none",
            !credito || Boolean(venta.edicion)
        );

    $("#notaAbono")
        .prop(
            "disabled",
            !credito || bloqueado
        );

    $("#notaRefAbonoBox").toggleClass(
        "d-none",
        !parcial ||
        venta.metodo_abono !== "TRANSFERENCIA"
    );

    // CAJA DE EFECTIVO

    $("#notaCajaBox")
        .toggleClass("d-none", !pagaEfectivo);

    // CLIENTE OBLIGATORIO EN VENTAS A CRÉDITO

    $("#ventaEtiquetaCliente").text(
        credito
            ? "Cliente *"
            : "Cliente (opcional)"
    );

    $("#notaCliente").attr(
        "aria-required",
        credito ? "true" : "false"
    );

   actualizarSelectorComisionVenta();

   actualizarInventarioVentaUI();

}

function actualizarTotalesVentaNota() {

    if (!$("#formVentaNota").length) return;

    $("#detalleVentaNota tr").each(function() {

        const id = Number(
            $(this).attr("data-item-id")
        );

        const item = state.ventaNota.items.find(
            fila => fila.id === id
        );

        const importe = item
            ? importeItemVentaNota(item)
            : null;

        $(this).find(".nota-importe-fila").text(

            importe === null
                ? "—"
                : monedaMXN(importe / 100)

        );

    });

    const total = obtenerImportesVentaNota();
    const venta = state.ventaNota;

    // FLETES EXISTENTES

    const fleteCentavos =
        venta.comercialPendiente || venta.errorContexto

            ? 0

            : venta.items.reduce(function(suma, item) {

                return suma + (

                    item.product_id &&
                    item.cotizacion &&
                    !item.cotizacion.error

                        ? Math.round(
                            Number(item.cotizacion.flete || 0) * 100
                        )

                        : 0

                );

            }, 0);

    $("#ventaResumenFleteBox").toggleClass(
        "d-none",
        fleteCentavos <= 0
    );

    $("#ventaResumenFlete").text(
        monedaMXN(fleteCentavos / 100)
    );

    // ACTUALIZAR TOTAL FINAL

    $("#notaTotal").text(
        monedaMXN(total.totalCentavos / 100)
    );

    $("#notaAbonado").text(
        monedaMXN(total.abonadoCentavos / 100)
    );

    $("#notaSaldo").text(
        monedaMXN(total.saldoCentavos / 100)
    );

    // INFORMACIÓN DE PAGO
    const nombresPago = FORMAS_PAGO_VENTA;

    const conceptos = venta.items.filter(function(item) {

        return String(item.nombre || "").trim() !== "";

    }).length;

    $("#ventaCantidadArticulos").text(conceptos);

    const tipoPago = obtenerTipoPagoVentaNota();

const condicionPago = tipoPago === "PPD"
    ? "A crédito"
    : "De contado";

$("#ventaMetodoResumen").text(
    condicionPago + " · " +
    (nombresPago[venta.metodo_pago] || "Por definir") +
    " · " + tipoPago
);

    $("#notaSaldo").toggleClass(
        "venta-saldo-pendiente",
        total.saldoCentavos > 0
    );

    // INFORMACIÓN DEL SELECTOR DE COMISIÓN

var comisionPendiente = false;
var mensaje = "Sin comisión seleccionada.";

if (!Array.isArray(venta.comisionesVenta)) {

    comisionPendiente = true;

    mensaje = "Actualiza el catálogo de comisiones.";

} else if (
    String(venta.comision_id || "0") !== "0" &&
    !total.comision
) {

    comisionPendiente = true;

    mensaje = "La comisión ya no está disponible.";

} else if (total.comision) {

    mensaje = total.comision.tipo_aplicacion === "RECARGO"

        ? "La comisión se aplica al total de la venta."

        : "La empresa absorbe la comisión. El total no cambia.";

}

$("#ventaAyudaComision").text(mensaje);

    // VALIDAR QUE LOS PRECIOS ESTÉN DISPONIBLES

    const preciosPendientes =
        venta.comercialPendiente ||
        Boolean(venta.errorContexto) ||
        venta.items.some(function(item) {

            return item.product_id &&
                (
                    !item.cotizacion ||
                    item.cotizacion.error
                );

        });

    if (preciosPendientes || comisionPendiente) {

        $("#notaTotal, #notaAbonado, #notaSaldo")
            .text("—");

    }

    actualizarVistaTicketVenta(
        preciosPendientes || comisionPendiente
    );

    if (venta.edicion) {
    const pendiente = preciosPendientes || comisionPendiente;
    const diferencia = total.totalCentavos -
        Math.round(venta.edicion.totalOriginal * 100);

    $("#ventaDiferenciaEdicion")
        .toggleClass("text-danger", !pendiente && diferencia > 0)
        .toggleClass("text-success", !pendiente && diferencia < 0)
        .text(pendiente ? "—" :
            (diferencia > 0 ? "+" : "") + monedaMXN(diferencia / 100));
}

}

function errorVentaNota(mensaje,selector) {
    if (selector) $(selector).addClass("is-invalid").trigger("focus");
    Swal.fire({icon:"warning",title:"Revisa la venta",text:mensaje,confirmButtonColor:"#086b47"});
    return false;
}

function validarVentaNota() {

    const venta = state.ventaNota;
    const esNota = venta.tipo === "nota";

    if (!validarInventarioVentaHistorica()) {
        return false;
    }

    if (esNota && String($("#ventaBuscarDestino").val() || "").trim() !== "") {

        return errorVentaNota(

            "Selecciona un destino de las coincidencias " +
            "o limpia el buscador.",

            "#ventaBuscarDestino"

        );

    }

    if (venta.comercialPendiente) {
    return errorVentaNota("Espera a que se actualicen los precios.");
}

if (venta.errorContexto) {
    actualizarPreciosVenta();
    return errorVentaNota("No se confirmaron los precios. Revisa la consulta.");
}

if (esNota && !venta.contextoCatalogos) {
    return errorVentaNota("Consulta nuevamente los destinos y listas de precios.");
}
if (esNota) {
    const destino = String(venta.destino_id || "0");
    const direccion = String(venta.direccion || "").trim();

    if (destino === "LIBRE") {

        if (!direccion) {
            return errorVentaNota(
                "Escribe el nombre del lugar de entrega.",
                "#ventaDireccionLibre"
            );
        }

    } else if (destino !== "0") {

        const existe = (venta.contextoCatalogos.destinos || []).some(
            d => String(d.id) === destino
        );

        if (!existe) {
            return errorVentaNota(
                "Selecciona un destino o utiliza Otro destino.",
                "#ventaDestino"
            );
        }
    }

    if (new TextEncoder().encode(direccion).length > 255) {
        return errorVentaNota(
            "La dirección de entrega es demasiado larga.",
            destino === "LIBRE" ? "#ventaDireccionLibre" : "#notaDireccion"
        );
    }
}

    const formasPermitidas = esNota
        ? ["EFECTIVO", "TRANSFERENCIA", "CREDITO", "PARCIALIDADES"]
        : ["EFECTIVO", "TRANSFERENCIA"];

    if (!formasPermitidas.includes(venta.forma_pago)) {
        return errorVentaNota(
            "Selecciona una forma de pago válida.",
            "#notaMedioPago"
        );
    }

    // VALIDACIONES EXCLUSIVAS DE NOTA

    if (esNota) {

        const folio = String(venta.folio || "").trim();

        if (
            folio &&
            !/^[A-Za-z0-9][A-Za-z0-9._/-]{0,49}$/.test(folio)
        ) {
            return errorVentaNota(
                "El folio contiene caracteres no permitidos.",
                "#notaFolio"
            );
        }

        const cliente = String(venta.cliente || "").trim();

        const requiereCliente = [
            "CREDITO",
            "PARCIALIDADES"
        ].includes(venta.forma_pago);

        if (cliente.length > 100) {
            return errorVentaNota(
                "El nombre del cliente es demasiado largo.",
                "#notaCliente"
            );
        }

        if (requiereCliente && !cliente) {
            return errorVentaNota(
                "Indica el cliente para registrar el saldo pendiente.",
                "#notaCliente"
            );
        }

        if (!cliente) {
            venta.cliente_id = null;
        }

        if (!String(venta.vendedor || "").trim()) {
            return errorVentaNota(
                "Indica el nombre del vendedor.",
                "#notaVendedor"
            );
        }

    }

    // VALIDAR ARTÍCULOS

    if (!venta.items.length || venta.items.length > 100) {
        return errorVentaNota(
            "Agrega entre 1 y 100 artículos."
        );
    }

    for (let i = 0; i < venta.items.length; i++) {
    const item = venta.items[i];
    const fila = '#detalleVentaNota tr[data-item-id="' + item.id + '"]';

    if (item.product_id && (!item.cotizacion || item.cotizacion.error)) {
        return errorVentaNota(
            item.cotizacion?.error ||
            "No se ha confirmado el precio de " + item.nombre + "."
        );
    }

    if (item.especial && !item.presentacion_id) {
        return errorVentaNota(
            "Selecciona una presentación para " + item.nombre + ".",
            fila + " .js-presentacion-venta"
        );
    }

        if (!String(item.nombre || "").trim()) {
            return errorVentaNota(
                "Captura la descripción del artículo " + (i + 1) + ".",
                fila + ' [data-item-campo="nombre"]'
            );
        }

        if (cantidadVentaValida(item.cantidad) === null) {
            return errorVentaNota(
                "Revisa la cantidad del artículo " + (i + 1) + ".",
                fila + ' [data-item-campo="cantidad"]'
            );
        }

        if (!item.unidad) {
            return errorVentaNota(
                "Selecciona la unidad del artículo " + (i + 1) + ".",
                fila + ' [data-item-campo="unidad"]'
            );
        }

        if (numeroNotaValido(item.precio, 0, 1000000) === null) {
            return errorVentaNota(
                "Revisa el precio del artículo " + (i + 1) + ".",
                fila + ' [data-item-campo="precio"]'
            );
        }

    }

    // VALIDAR IMPORTES

const importes = obtenerImportesVentaNota();

// VALIDAR DISPONIBILIDAD DE COMISIONES

if (!Array.isArray(venta.comisionesVenta)) {

    return errorVentaNota(
        "Actualiza el catálogo de comisiones."
    );

}

// VALIDAR COMISIÓN SELECCIONADA

if (
    String(venta.comision_id || "0") !== "0" &&
    !importes.comision
) {

    return errorVentaNota(
        "Selecciona una comisión disponible o Sin comisión.",
        "#notaComision"
    );

}

// VALIDAR IMPORTE DE COMISIÓN

if (
    importes.comision &&
    (
        !Number.isSafeInteger(importes.comisionCentavos) ||
        importes.comisionCentavos < 0
    )
) {

    return errorVentaNota(
        "El importe de la comisión no es válido.",
        "#notaComision"
    );

}

    if (
    importes.subtotalCentavos <= 0 ||
    !Number.isSafeInteger(importes.totalCentavos) ||
    importes.totalCentavos <= 0 ||
    importes.totalCentavos > 9999999999
) {

    return errorVentaNota(
        "El total de la venta no es válido."
    );

}

    // VALIDAR FORMA DE PAGO

if (
    !venta.edicion &&
    !canalPagoVenta(venta.metodo_pago)
) {

    return errorVentaNota(
        "Selecciona una forma de pago válida.",
        "#notaMedioPago"
    );

}

// VALIDAR ABONO INICIAL

const esCredito = [
    "CREDITO",
    "PARCIALIDADES"
].includes(venta.forma_pago);

if (esCredito && !venta.edicion) {

    const textoAbono = String(
        venta.abono ?? ""
    ).trim();

    const abono = numeroNotaValido(
        textoAbono === "" ? "0" : textoAbono,
        0,
        99999999.99
    );

    if (abono === null) {

        return errorVentaNota(
            "Introduce un importe válido para el abono.",
            "#notaAbono"
        );

    }

    if (
        Math.round(abono * 100) >=
        importes.totalCentavos
    ) {

        return errorVentaNota(
            "El abono debe ser menor que el total. " +
            "Si se pagará completamente, selecciona De contado.",
            "#notaAbono"
        );

    }

    if (
        abono > 0 &&
        venta.forma_pago !== "PARCIALIDADES"
    ) {

        return errorVentaNota(
            "Revisa el importe del abono inicial.",
            "#notaAbono"
        );

    }

    if (
        abono === 0 &&
        venta.forma_pago !== "CREDITO"
    ) {

        return errorVentaNota(
            "Revisa la condición de pago.",
            "#notaAbono"
        );

    }

    if (
    venta.metodo_abono !==
    canalPagoVenta(venta.metodo_pago)
) {

        return errorVentaNota(
            "La forma de pago del abono no coincide.",
            "#notaMedioPago"
        );

    }

}

    // VALIDAR CAJA

    const requiereCaja =
        venta.forma_pago === "EFECTIVO" ||
        (
            venta.forma_pago === "PARCIALIDADES" &&
            venta.metodo_abono === "EFECTIVO"
        );

    if (
    requiereCaja &&
    (
        (!venta.edicion && $("#notaCaja").prop("disabled")) ||
        !Number.isInteger(Number(venta.caja_id)) ||
        Number(venta.caja_id) <= 0 ||
        String($("#notaCaja").val()) !== String(venta.caja_id) ||
        (venta.edicion && String(venta.caja_id) !== venta.edicion.cajaIdOriginal)
    )
) {
        return errorVentaNota(
            "Selecciona una caja disponible para recibir el efectivo.",
            "#notaCaja"
        );
    }

    return true;

}

function revisarVentaNota(modo = "REVISAR") {
    if (state.escaneandoVenta) return;

    if (!validarVentaNota()) return;

    if (state.guardandoVentaNota || state.guardandoVentaRapida) return;

    const venta = state.ventaNota;
    const esNota = venta.tipo === "nota";

    /*if (venta.edicion) {
        modo = "REVISAR";
        
         if (venta.forma_pago === "CREDITO" && !venta.cliente_id) {

            return errorVentaNota(
                "Selecciona un cliente registrado del catálogo.",
                "#notaCliente"
            );
        }
    }*/

    if (venta.edicion) {
        modo = "REVISAR";
    }

    const usarFechaManual =
    window.CSM_ES_ADMIN === true &&
    venta.fechaManual === true;

const fecha = usarFechaManual
    ? String(venta.fecha_operacion || "").trim()
    : "";

const hora = usarFechaManual
    ? String(venta.hora_operacion || "").trim()
    : "";

    if (!fecha && hora) {
        return errorVentaNota(
            "Selecciona la fecha de venta.",
            "#notaFechaOperacion"
        );
    }

    if (!esNota && fecha && !hora) {
        return errorVentaNota(
            "Indica la hora de la venta rápida.",
            "#notaHoraOperacion"
        );
    }

    const fechaSeleccionada = fecha ? fecha + (hora ? "T" + hora : "") : "";

    // REGISTRO DIRECTO DESDE LOS BOTONES DE COBRO
    if (["IMPRIMIR","LIMPIAR"].includes(modo)) {
        if (modo === "IMPRIMIR" && state.imprimiendoTicket) {
            return Swal.fire({
                icon:"warning",
                title:"Impresión en proceso",
                text:"Finaliza la impresión anterior.",
                confirmButtonColor:"#086b47"
            });
        }
        if (esNota) {
            guardarVentaNota(fechaSeleccionada,modo);
        } else {
            guardarVentaRapida(fechaSeleccionada,modo);
        }
    
        return;
    }

    const importes = obtenerImportesVentaNota();

    const $resumen = $('<div class="venta-confirmacion text-start"></div>');

    const nombresPago = FORMAS_PAGO_VENTA;

    function agregarDato(etiqueta, valor) {

        const $fila = $('<div class="venta-confirmacion-fila"></div>');

        $("<span>").text(etiqueta).appendTo($fila);
        $("<strong>").text(valor).appendTo($fila);

        $resumen.append($fila);

    }

    agregarDato(
        "Modalidad",
        esNota ? "Venta con nota" : "Venta rápida"
    );

    agregarDato(
    "Inventario",

    venta.inventario_omitido === true
        ? "Sin descuento · Registro histórico"
        : venta.edicion &&
          Number(venta.edicion.estadoInventario) === 0
            ? "Sin inventario integrado"
            : "Descontar existencias"
);

if (venta.inventario_omitido === true) {

    $("<div>", {
        class: "alert alert-warning small mt-3 mb-2",
        text:
            "Esta operación no modificará las existencias " +
            "del almacén. Los cobros y adeudos se " +
            "registrarán normalmente."
    }).appendTo($resumen);

}

    agregarDato(
        "Fecha",
        fecha
    ? fecha.split("-").reverse().join("/") +
        (hora ? " " + hora : " · Hora automática")
    : "Automática al guardar"
    );

    agregarDato(
        "Cliente",
        esNota
            ? (venta.cliente.trim() || "Público general")
            : "Mostrador"
    );

    if (esNota) {

        agregarDato("Vendedor", venta.vendedor);

        agregarDato(
            "Folio",
            venta.folio || "Automático"
        );

        if (venta.cliente.trim() && !venta.cliente_id) {

            $resumen.append(
                $('<p class="small text-secondary mt-2"></p>').text(
                    "Si el cliente no existe, se registrará al guardar."
                )
            );

        }

    }

    const libre = venta.tipo === "nota" &&
    String(venta.destino_id) === "LIBRE";

const destino = venta.tipo === "nota" && !libre
    ? (venta.contextoCatalogos?.destinos || []).find(
        d => Number(d.id) === Number(venta.destino_id)
    )
    : null;

if (libre) {

    agregarDato("Entrega", "Destino libre");

    agregarDato(
        "Lugar de entrega",
        String(venta.direccion || "").trim()
    );

   agregarDato(
    "Flete automático",
    "No aplicado. Verifica si debes cobrar el traslado."
);

} else {

    agregarDato(
        "Entrega",
        destino ? destino.nombre : "Recoger en patio"
    );

    if (destino) {
        const direccion = String(venta.direccion || "").trim()
            || destino.direccion || destino.nombre;

        agregarDato("Dirección de entrega", direccion);
    }
}

const flete = venta.items.reduce(
    (suma,i) => suma + Math.round(Number(i.cotizacion?.flete || 0) * 100),0
);

if (flete > 0) {
    agregarDato("Flete incluido",monedaMXN(flete / 100));
}

    agregarDato(
    "Condición de pago",
    obtenerTipoPagoVentaNota() === "PPD"
        ? "A crédito"
        : "De contado"
);

agregarDato(
    "Forma de pago",
    nombresPago[venta.metodo_pago] || "Por definir"
);

agregarDato(
    "Método de pago",
    obtenerTipoPagoVentaNota()
);

    const requiereCaja =
    venta.forma_pago === "EFECTIVO" ||
    (
        venta.forma_pago === "PARCIALIDADES" &&
        venta.metodo_abono === "EFECTIVO"
    );

if (requiereCaja) {

    agregarDato(
        "Caja receptora",
        $("#notaCaja option:selected").text()
    );

}

if (
    venta.forma_pago === "TRANSFERENCIA" &&
    venta.referencia.trim()
) {

    agregarDato(
        "Referencia bancaria",
        venta.referencia.trim()
    );

}

if (venta.forma_pago === "PARCIALIDADES") {

    if (
        venta.metodo_abono === "TRANSFERENCIA" &&
        venta.referencia_abono.trim()
    ) {

        agregarDato(
            "Referencia del abono",
            venta.referencia_abono.trim()
        );

    }

}

if (venta.observaciones.trim()) {

    agregarDato(
        "Observaciones",
        venta.observaciones.trim()
    );

}

    const $articulos = $('<div class="venta-confirmacion-items"></div>');

    venta.items.forEach(function(item) {

        const $fila = $('<div class="venta-confirmacion-fila"></div>');

        $("<span>").text(
            item.cantidad + " " +
            item.unidad + " × " +
            item.nombre
        ).appendTo($fila);

        $("<strong>").text(
            monedaMXN(importeItemVentaNota(item) / 100)
        ).appendTo($fila);

        $articulos.append($fila);

    });

    $resumen.append($articulos);

    agregarDato(
        "Importe a recibir",
        monedaMXN(importes.abonadoCentavos / 100)
    );

    agregarDato(
        "Saldo pendiente",
        monedaMXN(importes.saldoCentavos / 100)
    );

    const $total = $('<div class="venta-confirmacion-total"></div>');

    $("<small>").text(venta.edicion ? "Nuevo total de la venta" : "Total de la venta").appendTo($total);

    $("<strong>").text(
        monedaMXN(importes.totalCentavos / 100)
    ).appendTo($total);

   if (venta.edicion) {
    const diferencia = importes.totalCentavos -
        Math.round(venta.edicion.totalOriginal * 100);

    agregarDato("Total anterior", monedaMXN(venta.edicion.totalOriginal));
    agregarDato("Diferencia", monedaMXN(diferencia / 100));

    if (venta.forma_pago !== "CREDITO") {
        $("<p>", {
            class: "alert alert-warning small mt-3 mb-2",
            text: "Confirma que el nuevo importe corresponde al dinero realmente recibido."
        }).appendTo($resumen);
    }
}

$resumen.append($total);

Swal.fire({
    title: venta.edicion ? "Confirmar cambios" : "Confirmar venta",
        html: $resumen[0],
        showCancelButton: true,
        confirmButtonText: venta.edicion
    ? (venta.forma_pago === "CREDITO"
        ? "Confirmar y actualizar"
        : "Confirmar cobro y cambios")
    : "Confirmar y registrar",
        cancelButtonText: "Seguir editando",
        confirmButtonColor: "#086b47",
        reverseButtons: true,
        width: "620px"
    }).then(function(r) {

        if (!r.isConfirmed) return;

        if (
            state.ventaNota !== venta ||
            state.submoduloActual !== "captura"
        ) return;

        const totalConfirmado = venta.edicion ? importes.totalCentavos : null;
        
        if (esNota) {
            guardarVentaNota(fechaSeleccionada, "REVISAR", totalConfirmado);
        } else {
            guardarVentaRapida(fechaSeleccionada, "REVISAR", totalConfirmado);
        }

    });

}

function mostrarContenidoPendiente(nombre) {
    $("#contenidoModulo").html('<div class="estado-vacio"><i class="bi bi-ui-checks-grid"></i><h2 class="h5 mt-3">Área lista para desarrollar</h2><p class="texto-secundario mb-0"></p></div>');
    $("#contenidoModulo .estado-vacio p").text("Aquí construiremos " + nombre.toLowerCase() + ".");
}


// PANEL GENERAL - MYSQL

function getResumenInicial(inicio = "", fin = "") {
    const version = state.versionVista;
    const parametros = {action:"getResumenInicial"};
    if (inicio && fin) {
        parametros.fecha_inicio = inicio;
        parametros.fecha_fin = fin;
    }

    if (!$("#formFiltroResumen").length) {
        $("#contenidoModulo").html('<div class="text-center py-5"><div class="spinner-border text-success"></div><p class="text-secondary mt-3">Cargando resumen...</p></div>');
    } else {
        $("#btnFiltrarResumen").prop("disabled", true).text("Consultando...");
    }

    $.ajax({
        type:"POST",
        url:"php/index.php",
        data:parametros,
        dataType:"json"
    }).done(function(data) {
        if (version !== state.versionVista) return;
        if (!data || data.status !== "ok") {
    mostrarErrorConsulta(data && data.answer ? data.answer : "No fue posible consultar el resumen.");
    return;
}
        renderResumenInicial(data.results);
    }).fail(function(xhr) {
        if (version !== state.versionVista) return;
        const respuesta = xhr.responseJSON || {};
        Swal.fire("Error",respuesta.answer || "No fue posible conectar con PHP.","error");
    }).always(function() {
        if (version === state.versionVista) $("#btnFiltrarResumen").prop("disabled",false).text("Consultar");
    });
}

function monedaMXN(valor) {
    return new Intl.NumberFormat("es-MX",{style:"currency",currency:"MXN"}).format(Number(valor) || 0);
}

function renderResumenInicial(datos) {

    const a = datos.analitica;
    const esc = vmEscapar;

    function tarjeta(titulo, valor, icono, detalle, color = "") {

        return `
            <div class="rs-indicador">

                <div class="rf-icono ${color}">
                    <i class="bi ${icono}"></i>
                </div>

                <div class="rs-indicador-titulo">
                    ${esc(titulo)}
                </div>

                <div class="rs-indicador-valor ${color}">
                    ${esc(valor)}
                </div>

                <div class="small text-secondary">
                    ${esc(detalle)}
                </div>

            </div>
        `;
    }

    $("#contenidoModulo").html(`

        <div class="sm-reportes sm-resumen">

            <form id="formFiltroResumen"
                  class="rf-panel mb-4">

                <div class="rf-periodos mb-3">

                    ${[
                        ["HOY", "Hoy"],
                        ["SEMANA", "Semana"],
                        ["MES", "Mes"],
                        ["ANIO", "Año"],
                        ["PERSONALIZADO", "Personalizado"]
                    ].map(function(p) {

                        return `
                            <button type="button"
                                    class="rf-periodo"
                                    data-rs-periodo="${p[0]}">
                                ${p[1]}
                            </button>
                        `;

                    }).join("")}

                </div>

                <div class="row g-3 align-items-end">

                    <div class="col-sm-6 col-lg-4">

                        <label for="resumenFechaInicio"
                               class="form-label fw-semibold">
                            Desde
                        </label>

                        <input type="date"
                               id="resumenFechaInicio"
                               class="form-control"
                               max="${esc(datos.hoy)}"
                               required>

                    </div>

                    <div class="col-sm-6 col-lg-4">

                        <label for="resumenFechaFin"
                               class="form-label fw-semibold">
                            Hasta
                        </label>

                        <input type="date"
                               id="resumenFechaFin"
                               class="form-control"
                               max="${esc(datos.hoy)}"
                               required>

                    </div>

                    <div class="col-lg-4">

                        <button type="submit"
                                id="btnFiltrarResumen"
                                class="btn btn-success w-100">

                            <i class="bi bi-search me-2"></i>
                            Consultar

                        </button>

                    </div>

                </div>

            </form>

            <div class="rs-seccion-titulo">
                <h3>Resultados del periodo</h3>
                <span class="small text-secondary">
                    ${esc(datos.periodo.inicio)}
                    al ${esc(datos.periodo.fin)}
                </span>
            </div>

            <div class="rs-kpis mb-4">

                ${tarjeta(
                    "Ventas registradas",
                    monedaMXN(datos.ventas.importe),
                    "bi-receipt",
                    datos.ventas.cantidad + " operaciones"
                )}

                ${tarjeta(
                    "Ingresos recibidos",
                    rfMoneda(a.ingresos),
                    "bi-arrow-down-left",
                    "Efectivo y banco",
                    "text-success"
                )}

                ${tarjeta(
                    "Egresos pagados",
                    rfMoneda(a.egresos),
                    "bi-arrow-up-right",
                    "Pagos realizados",
                    "text-danger"
                )}

                ${tarjeta(
                    "Flujo neto",
                    rfMoneda(a.neto),
                    "bi-graph-up-arrow",
                    "Ingresos menos egresos",
                    a.neto >= 0
                        ? "text-success"
                        : "text-danger"
                )}

            </div>

            ${rfPanelFlujoAutomatico(a, "resumen")}

            <div class="rs-seccion-titulo mt-4">

                <h3>Saldos actuales</h3>

                <span class="small text-secondary">
                    Al ${esc(datos.hoy)}
                </span>

            </div>

            <div class="rs-kpis mb-4">

                ${tarjeta(
                    "Disponible en cajas",
                    monedaMXN(datos.caja.saldo),
                    "bi-wallet2",
                    datos.caja.cantidad + " cajas activas",
                    "text-success"
                )}

                ${tarjeta(
                    "Cuentas por cobrar",
                    monedaMXN(datos.cobrar.saldo),
                    "bi-person-check",
                    datos.cobrar.cantidad + " cuentas pendientes"
                )}

                ${tarjeta(
                    "Cuentas por pagar",
                    monedaMXN(datos.pagar.saldo),
                    "bi-credit-card",
                    datos.pagar.cantidad + " cuentas pendientes"
                )}

            </div>

            <div class="row g-3">

                <div class="col-xl-6">

                    <section class="rf-panel h-100">

                        <h3 class="h6 fw-bold mb-3">
                            Ventas recientes
                        </h3>

                        ${rfTabla(
                            ["Fecha", "Cliente", "Total"],

                            datos.ultimas_ventas.map(function(v) {

                                return [
                                    v.created_at,
                                    v.client_name || "Mostrador",
                                    monedaMXN(v.total_amount)
                                ];
                            }),

                            [2]
                        )}

                    </section>

                </div>

                <div class="col-xl-6">

                    <section class="rf-panel h-100">

                        <h3 class="h6 fw-bold mb-3">
                            Movimientos recientes
                        </h3>

                        ${rfTabla(
                            ["Fecha", "Movimiento", "Estado", "Monto"],

                            datos.movimientos.map(function(m) {

                                return [
                                    m.date,
                                    m.type + " · " + m.origin,
                                    m.status,
                                    monedaMXN(m.amount)
                                ];
                            }),

                            [3]
                        )}

                    </section>

                </div>

            </div>

            <p class="small text-secondary mt-3 mb-0">

                Las ventas registradas pueden incluir créditos.
                Los saldos actuales no corresponden necesariamente
                al último día del periodo consultado.

            </p>

        </div>

    `);

    $("#resumenFechaInicio").val(datos.periodo.inicio);
    $("#resumenFechaFin").val(datos.periodo.fin);

    function fechasPeriodo(periodo) {

        const hoy = new Date(datos.hoy + "T12:00:00Z");
        const inicio = new Date(hoy);

        if (periodo === "SEMANA") {

            const dia = (hoy.getUTCDay() + 6) % 7;

            inicio.setUTCDate(
                inicio.getUTCDate() - dia
            );

        } else if (periodo === "MES") {

            inicio.setUTCDate(1);

        } else if (periodo === "ANIO") {

            inicio.setUTCMonth(0, 1);
        }

        return {
            inicio: inicio.toISOString().slice(0, 10),
            fin: datos.hoy
        };
    }

    function activarPeriodo(periodo) {

        $("[data-rs-periodo]").each(function() {

            const activo =
                $(this).data("rs-periodo") === periodo;

            $(this)
                .toggleClass("active", activo)
                .attr("aria-pressed", activo);
        });
    }

    const periodoActivo = [
        "MES",
        "SEMANA",
        "HOY",
        "ANIO"
    ].find(function(periodo) {

        const fechas = fechasPeriodo(periodo);

        return fechas.inicio === datos.periodo.inicio &&
               fechas.fin === datos.periodo.fin;

    }) || "PERSONALIZADO";

    activarPeriodo(periodoActivo);

    $("[data-rs-periodo]").on("click", function() {

        const periodo = $(this).data("rs-periodo");

        activarPeriodo(periodo);

        if (periodo === "PERSONALIZADO") {

            $("#resumenFechaInicio").trigger("focus");
            return;
        }

        const fechas = fechasPeriodo(periodo);

        $("#resumenFechaInicio").val(fechas.inicio);
        $("#resumenFechaFin").val(fechas.fin);

        $("#formFiltroResumen").trigger("submit");
    });

    $("#resumenFechaInicio, #resumenFechaFin")
        .on("change", function() {

            activarPeriodo("PERSONALIZADO");

        });

    rfActivarGraficasFlujo(a, "resumen");
}

function mostrarErrorConsulta(mensaje) {
    $("#contenidoModulo").html('<div class="alert alert-danger mb-0">No fue posible cargar la información.</div>');
    Swal.fire({icon:"error",title:"Error de consulta",text:mensaje,confirmButtonColor:"#086b47"});
}

function protegerSolicitudVenta(venta, datos) {

    const contenido = JSON.stringify(datos);

    if (
        venta.datosEnviados !== null &&
        venta.datosEnviados !== contenido
    ) {

        Swal.fire({
            icon: "warning",
            title: "Verifica la operación anterior",
            text: "Esta venta ya se intentó registrar y los datos " +
                  "fueron modificados. Verifica el historial antes " +
                  "de generar otra operación.",
            confirmButtonColor: "#086b47"
        });

        return false;

    }

    venta.datosEnviados = contenido;
    venta.tipoBloqueado = true;

    return true;

}

function obtenerArticulosComercialesVenta() {
    return state.ventaNota.items.map(function(item) {
        return {
            origen: item.product_id ? "CATALOGO" : "MANUAL",
            product_id: item.product_id || null,
            codigo: item.codigo,
            nombre: item.nombre,
            cantidad: item.cantidad,
            unidad: item.unidad,
            precio: item.precio,
            precio_manual_venta: item.precio_manual_venta ?? null,
            presentacion_id: item.presentacion_id || 0,
            vehiculo_id: item.vehiculo_id || 0,
            vehiculo_cotizado_id: Number(item.cotizacion?.vehiculo_id || 0),
            viajes_cotizados: Number(item.cotizacion?.logistica?.viajes || 0),
            tipo_precio_aplicado: item.cotizacion?.tipo_precio_id || 0,
            total_cotizado: item.cotizacion?.total || ""
        };
    });
}

async function mostrarDocumentosVentaNota(resultado, esEdicion = false) {
    const id = Number(resultado.id);

    if (!Number.isSafeInteger(id) || id <= 0) {
        return Swal.fire({
            icon: "warning",
            title: "Venta registrada",
            text: "No se recibió un identificador válido. Consulta el historial antes de realizar otra venta.",
            confirmButtonColor: "#086b47"
        });
    }

    const folio = $("<div>")
        .text(resultado.folio || "#" + id)
        .html();

    const total = resultado.total != null &&
        Number.isFinite(Number(resultado.total))
        ? monedaMXN(resultado.total)
        : "";

    while (true) {
        const ancho = obtenerConfiguracionTicket()?.ancho || anchoTicketVenta();

        const r = await Swal.fire({
            icon: "success",
            title: esEdicion
                ? "Venta actualizada"
                : (resultado.duplicada
                    ? "Venta ya registrada"
                    : "Venta registrada"),

            html: `
                <div class="small text-secondary">
                    Folio: ${folio}
                </div>

                ${total ? `
                    <div class="fs-3 fw-bold text-success my-2">
                        ${total}
                    </div>
                ` : ""}

                <p class="fw-semibold mb-0 mt-3">
                    ¿Qué deseas imprimir?
                </p>
            `,

            width: "450px",
            showConfirmButton: true,
            showDenyButton: true,
            showCancelButton: true,

            confirmButtonText: `
                <span class="venta-documento-contenido">
                    <i class="bi bi-file-earmark-pdf"></i>
                    <span>
                        <strong>Nota de venta</strong>
                        <small>Vista previa, imprimir o descargar PDF</small>
                    </span>
                    <i class="bi bi-chevron-right venta-doc-flecha"></i>
                </span>
            `,

            denyButtonText: `
                <span class="venta-documento-contenido">
                    <i class="bi bi-receipt-cutoff"></i>
                    <span>
                        <strong>Ticket térmico</strong>
                        <small>Impresión directa · ${ancho} mm</small>
                    </span>
                    <i class="bi bi-chevron-right venta-doc-flecha"></i>
                </span>
            `,

            cancelButtonText: "Finalizar",
            buttonsStyling: false,

            customClass: {
                popup: "venta-documentos-popup",
                actions: "venta-documentos-acciones",
                confirmButton: "venta-documento-opcion",
                denyButton: "venta-documento-opcion",
                cancelButton: "btn btn-outline-secondary w-100"
            },

            allowOutsideClick: false,
            focusConfirm: false
        });

        if (r.isConfirmed) {
            await generarPdfNotaVenta(id);

        } else if (r.isDenied) {
            await imprimirTicketDirecto(id, resultado);

        } else {
            return;
        }
    }
}

async function finalizarVentaMostrador(resultado, venta, modo) {
    const id = Number(resultado.id);

    // PREPARAR UNA NUEVA CAPTURA

    if (state.ventaNota === venta) {
        state.ventaNota = crearBorradorVentaNota(venta.tipo);

        if (
            state.moduloActual === "ventas" &&
            state.submoduloActual === "captura"
        ) {
            mostrarSubmodulo("captura");
        }
    }

    Swal.close();

    // SELECCIONAR DOCUMENTO PARA VENTAS CON NOTA

    if (modo === "IMPRIMIR" && venta.tipo === "nota") {
        return mostrarDocumentosVentaNota(resultado);
    }

    // NOTIFICACIÓN DE VENTA REGISTRADA

    Swal.fire({
        toast: true,
        position: "top-end",
        icon: "success",
        title: resultado.duplicada
            ? "La venta ya estaba registrada"
            : "Venta registrada correctamente",
        showConfirmButton: false,
        timer: 2200,
        timerProgressBar: true
    });

    // IMPRESIÓN DIRECTA PARA VENTAS RÁPIDAS

    if (modo === "IMPRIMIR") {
        await imprimirTicketDirecto(id, resultado);
    }

}

function guardarVentaRapida(fechaSeleccionada = "", modo = "REVISAR", totalConfirmado = null) {
    if (state.ventaNota.tipo === "rapida" && state.ventaNota.edicion) {
        return guardarVentaNota(fechaSeleccionada, "REVISAR", totalConfirmado);
    }
    if (
    state.guardandoVentaRapida ||
    state.guardandoVentaNota
) return;

if (state.ventaNota.tipo !== "rapida") return;

if (!validarVentaNota()) return;

const venta = state.ventaNota;
const importes = obtenerImportesVentaNota();

const datos = {
        solicitud_id:venta.solicitud_id,
        inventario_omitido: venta.inventario_omitido === true ? 1 : 0,
        //caja_id:venta.caja_id,
        caja_id: venta.forma_pago === "EFECTIVO" ? venta.caja_id : "",
        forma_pago: venta.forma_pago,
        tipo_pago: obtenerTipoPagoVentaNota(),
        metodo_pago: venta.metodo_pago,
        comision_id: importes.comision ? Number(importes.comision.id) : 0,

comision_cotizacion: importes.comisionCotizacion,
        referencia:venta.forma_pago === "TRANSFERENCIA" ? venta.referencia : "",
        observaciones:venta.observaciones,
        
modo_fecha: window.CSM_ES_ADMIN && fechaSeleccionada
    ? "MANUAL"
    : "AUTOMATICA",
fecha_operacion: fechaSeleccionada,

        /*items:venta.items.map(function(item){
            return {
                origen:"MANUAL",
                codigo:item.codigo,
                nombre:item.nombre,
                cantidad:item.cantidad,
                unidad:item.unidad,
                precio:item.precio
            };
        })*/

        items: obtenerArticulosComercialesVenta()
    };

    /*state.guardandoVentaRapida = true;
    venta.tipoBloqueado = true;
actualizarModoVenta();*/

if (!protegerSolicitudVenta(venta, datos)) return;

state.guardandoVentaRapida = true;

actualizarModoVenta();

    Swal.fire({
        title:"Registrando venta",
        text:"Guardando artículos y movimiento de cobro...",
        allowOutsideClick:false,
        allowEscapeKey:false,
        showConfirmButton:false,
        didOpen:function(){Swal.showLoading();}
    });

    $.ajax({
        type:"POST",
        url:"php/index.php",
        data: {
            action: "guardarVentaRapida",
            venta: JSON.stringify(datos)
        },
        dataType:"json"
    }).done(function(data) {
        if (!data || data.status !== "ok") {
            Swal.fire({
                icon:"warning",
                title:"No se pudo guardar",
                text:data && data.answer ? data.answer : "No fue posible registrar la venta.",
                confirmButtonColor:"#086b47"
            });
            return;
        }

        const resultado = data.results || {};
        if (avisarInventarioPendiente(resultado,venta)) return;
        const referencia = resultado.referencia || "Registrada";
        const total = resultado.total || "0.00";

        if (["IMPRIMIR","LIMPIAR"].includes(modo)) {
            finalizarVentaMostrador(resultado,venta,modo);
            return;
        }

        //state.ventaRapida = crearBorradorVentaRapida();
        state.ventaNota = crearBorradorVentaNota();

        if (state.moduloActual === "ventas" && state.submoduloActual === "captura") {
            state.filtrosVentas = {buscar:"",tipo:"TODAS",inicio:"",fin:""};
    mostrarSubmodulo("listado");
        }

        Swal.fire({
            icon:"success",
            title:resultado.duplicada ? "Venta ya registrada" : "Venta guardada",
            html:"<p class='mb-2'>Referencia interna: <strong id='referenciaVentaRapida'></strong></p>" +
                 "<p class='mb-0'>Total cobrado: <strong id='totalVentaRapida'></strong></p>",
            //confirmButtonText:"Nueva venta",
            confirmButtonText:"Cerrar",
            confirmButtonColor:"#086b47",
            didOpen:function(){
                $("#referenciaVentaRapida").text(referencia);
                $("#totalVentaRapida").text(monedaMXN(total));
            }
        });
    }).fail(function(xhr) {
        const data = xhr.responseJSON || {};

        if (xhr.status === 409 && data.recalcular === true) {

    venta.tipoBloqueado = false;
    venta.datosEnviados = null;

    if (
        state.ventaNota === venta &&
        state.moduloActual === "ventas" &&
        state.submoduloActual === "captura"
    ) {

        actualizarModoVenta();
        cargarContextoComercialVenta();

    }

    return Swal.fire({
        icon: "warning",
        title: "Revisa los importes",
        text: data.answer +
              " Verifica nuevamente el total de la venta.",
        confirmButtonColor: "#086b47"
    });

}

        Swal.fire({
            icon:data.status === "warning" ? "warning" : "error",
            title:"No se pudo confirmar la venta",
            text:(data.answer || "No fue posible completar la petición.") +
                 " Si necesitas reintentar, conserva este borrador para evitar duplicados.",
            confirmButtonColor:"#086b47"
        });
    }).always(function() {

    state.guardandoVentaRapida = false;

    if ($("#formVentaNota").length) {

        alternarCamposPagoNota();

    }

});
}

function avisarInventarioPendiente(resultado, venta) {
    if (!resultado.inventario_pendiente) return false;

    if (state.ventaNota === venta) {
        if (venta.edicion) {
            salirEdicionVenta();
        } else {
            state.ventaNota = crearBorradorVentaNota();
        }

        if (state.moduloActual === "ventas") {
            mostrarSubmodulo("listado");
        }
    }

    Swal.fire({
        icon: "warning",
        title: "Venta registrada",
        text: "El inventario está pendiente de aplicar. No vuelvas a registrar esta venta.",
        confirmButtonColor: "#086b47"
    });

    return true;
}

function generarIdSolicitudVenta() {
    if (!window.crypto || !window.crypto.getRandomValues) {
        throw new Error("Se necesita un navegador con generación criptográfica de identificadores.");
    }
    const bytes = new Uint8Array(16);
    window.crypto.getRandomValues(bytes);
    return Array.from(bytes).map(function(b) {
        return b.toString(16).padStart(2, "0");
    }).join("");
}

function getCajasVenta() {

    const $select = $("#notaCaja");

    if (!$select.length) return;

    const venta = state.ventaNota;
    const versionVista = state.versionVista;

    function vistaVigente() {
        return (
            state.ventaNota === venta &&
            state.versionVista === versionVista &&
            document.body.contains($select[0])
        );
    }

    function mostrarEstado(mensaje) {
        $select
            .empty()
            .append($("<option>", {
                value: "",
                text: mensaje
            }))
            .prop("disabled", true);
    }

    mostrarEstado("Consultando cajas...");

    $.ajax({
        type: "POST",
        url: "php/index.php",
        data: {
            action: "getCajasVenta"
        },
        dataType: "json"

    }).done(function(data) {

        if (!vistaVigente()) return;

        if (!data || data.status !== "ok") {

            mostrarEstado("Cajas no disponibles");

            return Swal.fire(
                "Aviso",
                data?.answer ||
                "No fue posible consultar las cajas.",
                "warning"
            );
        }

        // OBTENER CAJAS CON IDENTIFICADORES VÁLIDOS
        const cajas = Array.isArray(data.results)
            ? data.results.filter(function(item) {

                const id = Number(item?.id);

                return Number.isSafeInteger(id) && id > 0;

            })
            : [];

        if (!cajas.length) {
            mostrarEstado("No hay cajas activas");
            return;
        }

        // CONSTRUIR OPCIONES
        $select.empty().append(
            $("<option>", {
                value: "",
                text: "Selecciona una caja"
            })
        );

        cajas.forEach(function(item) {

    $select.append(
        $("<option>", {
            value: String(item.id),
            text: item.name
        })
    );

});

        const cajaActual = String(venta.caja_id || "");

        const existeCaja = cajas.some(function(item) {
            return String(item.id) === cajaActual;
        });

        // CONSERVAR UNA CAJA YA SELECCIONADA
        if (existeCaja) {

            venta.caja_id = cajaActual;

        // SELECCIONAR LA PRIMERA CAJA POR DEFECTO
        } else if (
    !cajaActual &&
    !venta.tipoBloqueado &&
    cajas.length === 1
) {

    venta.caja_id = String(cajas[0].id);

}

        // NO CAMBIAR SILENCIOSAMENTE UNA CAJA ANTERIOR
        // QUE YA NO ESTÁ DISPONIBLE
        const seleccionValida = cajas.some(function(item) {
            return String(item.id) === String(venta.caja_id);
        });

        $select
            .val(seleccionValida ? venta.caja_id : "")
            .prop("disabled", false)
            .removeClass("is-invalid");

        actualizarTotalesVentaNota();

    }).fail(function(xhr) {

        if (!vistaVigente()) return;

        mostrarEstado("Error al consultar cajas");

        const data = xhr.responseJSON || {};

        Swal.fire(
            "Error",
            data.answer || "No fue posible consultar las cajas.",
            "error"
        );

    });

}

function getCajasVenta_old() {
    const $select = $("#notaCaja");
    if (!$select.length) return;

    $select.empty().append($("<option>",{value:"",text:"Consultando cajas..."})).prop("disabled",true);

    $.ajax({
        type:"POST",
        url:"php/index.php",
        data:{action:"getCajasVenta"},
        dataType:"json"
    }).done(function(data) {
        if (!document.body.contains($select[0])) return;

const $caja = $select.empty();
        $caja.append($("<option>",{value:"",text:"Selecciona una caja"}));

        if (!data || data.status !== "ok") {
            Swal.fire("Aviso",data && data.answer ? data.answer : "No fue posible consultar las cajas.","warning");
            return;
        }

        const cajas = Array.isArray(data.results) ? data.results : [];

        cajas.forEach(function(item) {
            $caja.append($("<option>",{value:String(item.id),text:item.name+" · Caja #"+item.id}));
        });

        if (cajas.some(function(item){return String(item.id) === String(state.ventaNota.caja_id);})) {
            $caja.val(String(state.ventaNota.caja_id));
        } else {
            state.ventaNota.caja_id = "";
        }

        if (!cajas.length) $caja.find("option:first").text("No hay cajas activas");
    }).fail(function(xhr) {
        if (!document.body.contains($select[0])) return;
        const data = xhr.responseJSON || {};
        Swal.fire("Error",data.answer || "No fue posible consultar las cajas.","error");
    }).always(function(){
       if (document.body.contains($select[0])) {
    $select.prop("disabled", false);
}
    });
}

function guardarVentaNota(fechaSeleccionada = "", modo = "REVISAR", totalConfirmado = null) {
    
    //if (state.guardandoVentaNota) return;
    //if (!validarVentaNota()) return;

    if (
        state.guardandoVentaNota ||
        state.guardandoVentaRapida
    ) return;

    if (state.ventaNota.tipo !== "nota" && !state.ventaNota.edicion) return;

    if (!validarVentaNota()) return;


const venta = state.ventaNota;
const esEdicion = Boolean(venta.edicion);
const esRapida = venta.tipo === "rapida";
const importes = obtenerImportesVentaNota();

if (esEdicion) {
    modo = "REVISAR";

    if (!window.CSM_ES_ADMIN ||
        !Number.isSafeInteger(venta.edicion.id) ||
        venta.edicion.id <= 0 ||
        !/^[a-f0-9]{64}$/.test(venta.edicion.version || "")) {
        return errorVentaNota("Consulta nuevamente la venta original.");
    }

    if (venta.forma_pago !== venta.edicion.formaPagoOriginal) {
    return errorVentaNota("Debe conservarse la forma de pago original.");
}

/*if (venta.forma_pago === "CREDITO" && !venta.cliente_id) {
    return errorVentaNota("Selecciona un cliente registrado.");
}*/

if (totalConfirmado !== importes.totalCentavos) {
    return errorVentaNota("Los importes cambiaron. Confirma nuevamente la venta.");
}
}

const datos = {
    solicitud_id: venta.solicitud_id,
    inventario_omitido: venta.inventario_omitido === true ? 1 : 0,
    cliente_id: venta.cliente_id || null,
    destino_id: String(venta.destino_id) === "LIBRE"
    ? 0 : Number(venta.destino_id || 0),

entrega_libre: String(venta.destino_id) === "LIBRE" ? 1 : 0,
tipo_precio_manual: Number(venta.tipo_precio_manual || 0),
    folio: venta.folio,
    cliente: venta.cliente,
    direccion: venta.direccion,
    telefono: venta.telefono,
    vendedor: venta.vendedor,
    observaciones: venta.observaciones,
    forma_pago: venta.forma_pago,
    tipo_pago: obtenerTipoPagoVentaNota(),
    metodo_pago: venta.metodo_pago,
    comision_id: importes.comision
    ? Number(importes.comision.id)
    : 0,

comision_cotizacion: importes.comisionCotizacion,

    referencia: venta.forma_pago === "TRANSFERENCIA"
        ? venta.referencia
        : "",

    abono: venta.forma_pago === "PARCIALIDADES" ? (importes.abonadoCentavos / 100).toFixed(2) : "",

    metodo_abono: venta.forma_pago === "PARCIALIDADES"
        ? venta.metodo_abono
        : "",

    referencia_abono:
        venta.forma_pago === "PARCIALIDADES" &&
        venta.metodo_abono === "TRANSFERENCIA"
            ? venta.referencia_abono
            : "",

    caja_id:
        venta.forma_pago === "EFECTIVO" ||
        (
            venta.forma_pago === "PARCIALIDADES" &&
            venta.metodo_abono === "EFECTIVO"
        )
            ? venta.caja_id
            : "",

    modo_fecha: window.CSM_ES_ADMIN && fechaSeleccionada
        ? "MANUAL"
        : "AUTOMATICA",

    fecha_operacion: fechaSeleccionada,

    /*items: venta.items.map(function(item) {
        return {
            origen: "MANUAL",
            codigo: item.codigo,
            nombre: item.nombre,
            cantidad: item.cantidad,
            unidad: item.unidad,
            precio: item.precio
        };
    })*/

    items: obtenerArticulosComercialesVenta()

};

    /*venta.tipoBloqueado = true;
actualizarModoVenta();

    state.guardandoVentaNota = true;*/
// PREPARAR SOLICITUD DE GUARDADO

const peticion = {
    action: esRapida ? "guardarVentaRapida" : "guardarVentaNota"
};

if (esEdicion) {
    peticion.id_venta_anterior = venta.edicion.id;
    datos.version = venta.edicion.version;
    datos.total_confirmado = (totalConfirmado / 100).toFixed(2);
    datos.confirmar_cobro = venta.forma_pago !== "CREDITO" ? 1 : 0;
} else {
    if (!protegerSolicitudVenta(venta, datos)) return;
}

peticion.venta = JSON.stringify(datos);

state.guardandoVentaNota = true;

actualizarSelectorComisionVenta();

if (!esEdicion) {
    actualizarModoVenta();
}


    Swal.fire({
    title: esEdicion ? "Actualizando venta" : "Registrando venta",
    text: esEdicion
        ? "Guardando los cambios de la venta..."
        : "Guardando nota, artículos y movimientos...",
    allowOutsideClick: false,
    allowEscapeKey: false,
    showConfirmButton: false,
    didOpen: function() {
        Swal.showLoading();
    }
});

    $.ajax({
        type:"POST",
        url:"php/index.php",
        data: peticion,
        dataType:"json"
    }).done(function(data) {
        if (!data || data.status !== "ok") {
            Swal.fire("Aviso",data && data.answer ? data.answer : "No fue posible guardar la venta.","warning");
            return;
        }

        const resultado = data.results || {};
        if (avisarInventarioPendiente(resultado,venta)) return;
const folio = resultado.folio || "Sin folio";

if (esEdicion && (Number(resultado.id) !== venta.edicion.id ||
    resultado.editada !== true)) {
    return Swal.fire(
        "Revisa la operación",
        "La respuesta no corresponde a la venta editada. Consulta el historial.",
        "warning"
    );
}

if (!esEdicion && ["IMPRIMIR", "LIMPIAR"].includes(modo)) {
    finalizarVentaMostrador(resultado, venta, modo);
    return;
}

if (state.ventaNota === venta) {
    if (esEdicion) {
        salirEdicionVenta();
    } else {
        state.ventaNota = crearBorradorVentaNota();

        state.filtrosVentas = {
            buscar: "",
            tipo: "TODAS",
            inicio: "",
            fin: ""
        };
    }

    if (state.moduloActual === "ventas" &&
        state.submoduloActual === "captura") {
        mostrarSubmodulo("listado");
    }
}

if (!esRapida) {
    return mostrarDocumentosVentaNota(resultado, esEdicion);
}    

Swal.fire({
    icon: "success",
    title: esEdicion
        ? "Venta actualizada"
        : (resultado.duplicada ? "Venta ya registrada" : "Venta guardada"),
    html: "<strong>Folio:</strong> " + $("<div>").text(folio).html() +
        "<p class='mb-0 mt-2'>" +
        (esEdicion
            ? "Los cambios se guardaron correctamente."
            : "La operación quedó registrada correctamente.") +
        "</p>",
    showCancelButton: true,
    confirmButtonText: esRapida
    ? '<i class="bi bi-receipt me-2"></i>Obtener ticket PDF'
    : '<i class="bi bi-file-earmark-pdf me-2"></i>Generar nota PDF',
    cancelButtonText: "Cerrar",
    confirmButtonColor: "#086b47",
    reverseButtons: true
}).then(function(r) {
    if (!r.isConfirmed) return;

    if (esRapida) {
        abrirTicketVenta(resultado.id);
    } else {
        generarPdfNotaVenta(resultado.id);
    }
});

        
    }).fail(function(xhr) {
        const data = xhr.responseJSON || {};
        if (xhr.status === 409 && data.recalcular === true) {

    venta.tipoBloqueado = false;
    venta.datosEnviados = null;

    if (
        state.ventaNota === venta &&
        state.moduloActual === "ventas" &&
        state.submoduloActual === "captura"
    ) {

        actualizarModoVenta();
        cargarContextoComercialVenta();

    }

    return Swal.fire({
        icon: "warning",
        title: "Revisa los importes",
        text: data.answer +
              " Verifica nuevamente el total de la venta.",
        confirmButtonColor: "#086b47"
    });

}
        Swal.fire({
    icon: data.status === "warning" ? "warning" : "error",
    title: esEdicion
        ? "No se pudo actualizar la venta"
        : "No se pudo confirmar la venta",
    text: (data.answer || "No fue posible completar la petición.") +
        (esEdicion
            ? " Verifica el historial antes de volver a intentar la edición."
            : " Puedes reintentar desde el mismo borrador para evitar registros duplicados."),
    confirmButtonColor: "#086b47"
});
    }).always(function() {

    state.guardandoVentaNota = false;

    if ($("#formVentaNota").length) {

        alternarCamposPagoNota();

    }

});
}

function generarPdfNotaVenta_ikd(idVenta) {
    if (!Number.isInteger(Number(idVenta)) || Number(idVenta)<=0) return;

    const html = `
        <div class="text-start">
            <label class="form-label fw-semibold">¿Qué documentos deseas generar?</label>
            <div class="d-grid gap-2 mb-3">
                <label class="border rounded-3 p-3">
                    <input class="form-check-input me-2" type="radio" name="formatoDocumento" value="COMPACTA" checked>
                    <strong>Nota compacta</strong>
                    <small class="d-block text-secondary ms-4">Formato original · 140 × 216 mm</small>
                </label>
                <label class="border rounded-3 p-3">
                    <input class="form-check-input me-2" type="radio" name="formatoDocumento" value="CORPORATIVA">
                    <strong>Nota corporativa</strong>
                    <small class="d-block text-secondary ms-4">Hoja A4 · encabezado, tabla, marca de agua y firma</small>
                </label>
                <label class="border rounded-3 p-3">
                    <input class="form-check-input me-2" type="radio" name="formatoDocumento" value="AMBAS">
                    <strong>Ambas notas</strong>
                    <small class="d-block text-secondary ms-4">Dos archivos PDF de la misma venta</small>
                </label>
            </div>
            <label class="form-label fw-semibold" for="firmaTipoDocumento">Firma de autorización</label>
            <select class="form-select mb-2" id="firmaTipoDocumento">
                <option value="PREDEFINIDA">Utilizar firma existente</option>
                <option value="DIBUJADA">Firmar ahora en pantalla</option>
            </select>
            <div id="firmaPredeterminadaDoc" class="rounded-3 border bg-light text-center p-2">
                <img src="recursos/firma.png" alt="Firma existente del negocio" style="max-height:72px;max-width:100%;object-fit:contain">
            </div>
            <div id="firmaDibujadaDoc" class="d-none">
                <label for="firmaNombreDocumento" class="form-label mt-2">Nombre de quien firma *</label>
                <input class="form-control mb-2" id="firmaNombreDocumento" maxlength="100" placeholder="Nombre completo">
                <canvas id="firmaCanvasDocumento" width="620" height="170" style="width:100%;height:auto;display:block;background:white;border:1px solid #ccd9d0;border-radius:12px;touch-action:none"></canvas>
                <button id="btnLimpiarFirmaDocumento" type="button" class="btn btn-sm btn-outline-secondary mt-2">
                    <i class="bi bi-eraser me-1"></i>Limpiar y volver a firmar
                </button>
            </div>
            <p class="small text-secondary mt-3 mb-0">Se conservará la primera firma registrada en esta venta. Los documentos no generan nuevos cobros.</p>
        </div>`;

    let trazos=0;
    Swal.fire({
        title:'Documentos de la venta',
        html:html,
        width:'660px',
        showCancelButton:true,
        confirmButtonText:'Guardar firma y generar',
        cancelButtonText:'Cancelar',
        confirmButtonColor:'#086b47',
        didOpen:function(){
            const canvas=document.getElementById('firmaCanvasDocumento');
            const ctx=canvas.getContext('2d');
            const limpiar=function(){
                ctx.fillStyle='#fff';
                ctx.fillRect(0,0,canvas.width,canvas.height);
                trazos=0;
            };

            limpiar();
            ctx.strokeStyle='#173d2a';
            ctx.lineWidth=2.7;
            ctx.lineCap='round';
            ctx.lineJoin='round';

            let activo=false;
            const coords=function(e){
                const r=canvas.getBoundingClientRect();
                return {
                    x:(e.clientX-r.left)*canvas.width/r.width,
                    y:(e.clientY-r.top)*canvas.height/r.height
                };
            };

            canvas.addEventListener('pointerdown',function(e){
                e.preventDefault();
                activo=true;
                canvas.setPointerCapture(e.pointerId);
                const p=coords(e);
                ctx.beginPath();
                ctx.moveTo(p.x,p.y);
                ctx.lineTo(p.x+.1,p.y+.1);
                ctx.stroke();
                trazos++;
            });

            canvas.addEventListener('pointermove',function(e){
                if(!activo)return;
                e.preventDefault();
                const p=coords(e);
                ctx.lineTo(p.x,p.y);
                ctx.stroke();
            });

            ['pointerup','pointercancel','lostpointercapture'].forEach(function(ev){
                canvas.addEventListener(ev,function(){activo=false;});
            });

            document.getElementById('btnLimpiarFirmaDocumento').addEventListener('click',limpiar);
            document.getElementById('firmaTipoDocumento').addEventListener('change',function(){
                const manual=this.value==='DIBUJADA';
                document.getElementById('firmaDibujadaDoc').classList.toggle('d-none',!manual);
                document.getElementById('firmaPredeterminadaDoc').classList.toggle('d-none',manual);
            });
        },
        preConfirm:function(){
            const formato=document.querySelector('input[name="formatoDocumento"]:checked').value;
            const firma_tipo=document.getElementById('firmaTipoDocumento').value;
            const firmante=document.getElementById('firmaNombreDocumento').value.trim();

            if(firma_tipo==='DIBUJADA' && (!trazos || !firmante)) {
                Swal.showValidationMessage('Escribe el nombre y dibuja la firma antes de guardar.');
                return false;
            }

            return {
                formato:formato,
                firma_tipo:firma_tipo,
                firmante:firmante,
                firma_png:firma_tipo==='DIBUJADA'
                    ? document.getElementById('firmaCanvasDocumento').toDataURL('image/png')
                    : ''
            };
        }
    }).then(function(r){
        if(r.isConfirmed && r.value) enviarDocumentosNotaVenta(idVenta,r.value);
    });
}

function enviarDocumentosNotaVenta(idVenta,opciones) {
    Swal.fire({
        title:'Generando documentos',
        text:'Preparando los archivos PDF...',
        allowOutsideClick:false,
        allowEscapeKey:false,
        showConfirmButton:false,
        didOpen:()=>Swal.showLoading()
    });

    $.ajax({
        url:'php/index.php',
        type:'POST',
        dataType:'json',
        data:Object.assign({action:'generarDocumentosNotaVenta',id:idVenta},opciones)
    }).done(function(r){
        if(!r || r.status!=='ok') {
            return Swal.fire('Aviso',r && r.answer||'No se generaron los documentos.','warning');
        }

        const $lista=$('<div class="d-grid gap-2 mt-3"></div>');
        const carpeta=new URL('pdf_generados/notas_venta/',window.location.href);

        (r.results.archivos||[]).forEach(function(a){
            const url=new URL(a.archivo,window.location.href);
            if(url.origin!==carpeta.origin || !url.pathname.startsWith(carpeta.pathname)) return;

            const nombre=a.tipo==='COMPACTA'?'Nota compacta':'Nota corporativa';

            $lista.append(
                $('<a class="btn btn-success py-2" target="_blank" rel="noopener noreferrer"></a>')
                    .attr('href',url.href)
                    .text('Ver e imprimir '+nombre)
            );
            $lista.append(
                $('<a class="btn btn-outline-success btn-sm"></a>')
                    .attr({href:url.href,download:a.nombre})
                    .text('Descargar '+nombre)
            );
        });

        if(!$lista.children().length) {
            return Swal.fire('Error','PHP no devolvió archivos válidos.','error');
        }

        Swal.fire({
            icon:'success',
            title:'Documentos listos',
            html:$lista[0],
            confirmButtonText:'Cerrar',
            confirmButtonColor:'#086b47'
        });
    }).fail(function(xhr){
        Swal.fire(
            'No se generaron los documentos',
            (xhr.responseJSON&&xhr.responseJSON.answer)||'Error de comunicación con PHP.',
            'error'
        );
    });
}

function abrirPestanaPreparacionNota() {

    const pestana = window.open("about:blank", "_blank");

    if (!pestana) return null;

    try {

        const doc = pestana.document;

        doc.documentElement.lang = "es";
        doc.title = "Preparando nota · SM Corp";

        doc.head.insertAdjacentHTML("beforeend", `
            <meta name="viewport" content="width=device-width, initial-scale=1">

            <style>

                * {
                    box-sizing: border-box;
                }

                body {
                    margin: 0;
                    min-height: 100vh;
                    min-height: 100dvh;
                    display: grid;
                    place-items: center;
                    padding: 24px;
                    background: #f4f7f5;
                    color: #25352e;
                    font: 16px system-ui, sans-serif;
                }

                .preparacion {
                    width: min(100%, 420px);
                    padding: 42px 30px;
                    text-align: center;
                    background: #fff;
                    border: 1px solid #dce5df;
                    border-radius: 24px;
                    box-shadow: 0 16px 48px rgba(21, 53, 39, .08);
                    animation: entrada .3s ease-out;
                }

                .logo {
                    width: 58px;
                    height: 58px;
                    object-fit: contain;
                    margin-bottom: 22px;
                }

                .carga {
                    width: 44px;
                    height: 44px;
                    margin: 0 auto 24px;
                    border: 4px solid #e4f1e9;
                    border-top-color: #086b47;
                    border-radius: 50%;
                    animation: girar .9s linear infinite;
                }

                h1 {
                    margin: 0 0 10px;
                    font-size: 23px;
                    letter-spacing: -.4px;
                }

                p {
                    margin: 0;
                    color: #6b7b72;
                    line-height: 1.55;
                }

                .accion {
                    display: inline-block;
                    margin-top: 24px;
                    padding: 12px 20px;
                    border: 0;
                    border-radius: 10px;
                    background: #086b47;
                    color: white;
                    font: inherit;
                    font-weight: 600;
                    text-decoration: none;
                    cursor: pointer;
                }

                [hidden] {
                    display: none !important;
                }

                @keyframes girar {
                    to {
                        transform: rotate(360deg);
                    }
                }

                @keyframes entrada {
                    from {
                        opacity: 0;
                        transform: translateY(8px);
                    }
                    to {
                        opacity: 1;
                        transform: translateY(0);
                    }
                }

                @media (prefers-reduced-motion: reduce) {
                    *, *::before, *::after {
                        animation: none !important;
                    }
                }

            </style>
        `);

        doc.body.innerHTML = `

            <main class="preparacion">

                <img id="logoPreparacion"
                     class="logo"
                     alt="Corporativo San Martín">

                <div id="cargaPreparacion"
                     class="carga"
                     aria-hidden="true"></div>

                <h1 id="tituloPreparacion">
                    Preparando tu nota
                </h1>

                <p id="mensajePreparacion" role="status">
                    El documento se abrirá automáticamente.
                </p>

                <a id="abrirPdfPreparado"
                   class="accion"
                   hidden>
                    Abrir PDF
                </a>

                <button id="cerrarPreparacion"
                        class="accion"
                        type="button"
                        hidden>
                    Cerrar pestaña
                </button>

            </main>
        `;

        const logo = doc.getElementById("logoPreparacion");

        logo.onerror = function() {
            logo.hidden = true;
        };

        logo.src = new URL(
            "recursos/logo.png",
            window.location.href
        ).href;

        doc.getElementById("cerrarPreparacion").onclick = function() {

            pestana.close();
        };

    } catch (error) {

        console.error("Pantalla de preparación:", error);
    }

    return pestana;
}

function actualizarPestanaPreparacionNota(pestana, titulo, mensaje, url = "") {

    if (!pestana || pestana.closed) return;

    try {

        const doc = pestana.document;

        doc.title = titulo + " · SM Corp";

        const cabecera = doc.getElementById("tituloPreparacion");
        const estado = doc.getElementById("mensajePreparacion");
        const carga = doc.getElementById("cargaPreparacion");
        const abrir = doc.getElementById("abrirPdfPreparado");
        const cerrar = doc.getElementById("cerrarPreparacion");

        if (!cabecera || !estado) {

            if (doc.body) {
                doc.body.textContent = mensaje;
            }

            return;
        }

        cabecera.textContent = titulo;
        estado.textContent = mensaje;

        if (carga) {
            carga.hidden = true;
        }

        if (abrir && url) {

            abrir.href = url;
            abrir.hidden = false;
        }

        if (cerrar && !url) {

            cerrar.hidden = false;
        }

    } catch (error) {

        console.error("Estado del documento:", error);
    }
}

let peticionPdfNotaActiva = false;

async function solicitarPdfNota(datos) {

    if (peticionPdfNotaActiva) {
        throw new Error(
            "Ya se está preparando un documento. Espera a que termine."
        );
    }

    peticionPdfNotaActiva = true;

    let xhrNativo = null;

    const decodificador = new TextDecoder();

    function obtenerMensaje(cuerpo, mensaje) {

        if (!(cuerpo instanceof ArrayBuffer)) {
            return mensaje;
        }

        const inicio = decodificador.decode(
            cuerpo.slice(0, 64)
        ).trimStart();

        if (inicio.startsWith("JVBER")) {
            return "El servidor todavía está devolviendo el PDF en Base64.";
        }

        if (inicio.startsWith("{")) {

            if (cuerpo.byteLength <= 65536) {

                try {

                    const r = JSON.parse(
                        decodificador.decode(cuerpo)
                    );

                    if (r.status !== "ok" && r.answer) {
                        return r.answer;
                    }

                } catch (error) {
                    // CONSERVAR EL MENSAJE ORIGINAL
                }
            }

            return "El servidor devolvió JSON en lugar del PDF.";
        }

        if (inicio.startsWith("<")) {
            return "El servidor devolvió HTML en lugar del PDF.";
        }

        return mensaje;
    }

    try {

        const respuesta = await new Promise(function(resolve, reject) {

            $.ajax({
                url: "php/index.php",
                type: "POST",
                dataType: "binary",
                timeout: 120000,
                data: {
                    ...datos,
                    action: "generarPdfNotaVenta"
                },
                xhrFields: {
                    responseType: "arraybuffer"
                },
                xhr: function() {
                    xhrNativo = $.ajaxSettings.xhr();
                    return xhrNativo;
                }

            }).done(function(cuerpo, estado, xhr) {

                resolve({
                    cuerpo: xhrNativo?.response ?? cuerpo,
                    tipo: xhr.getResponseHeader("Content-Type"),
                    copias: xhr.getResponseHeader("X-CSM-Copias-Nota")
                });

            }).fail(function(xhr, estado) {

                const mensaje = estado === "timeout"
                    ? "El servidor tardó demasiado en generar el documento."
                    : "No fue posible generar el documento.";

                reject(new Error(
                    obtenerMensaje(xhrNativo?.response, mensaje)
                ));
            });
        });

        const cuerpo = respuesta.cuerpo;

        // VALIDAR LOS BYTES REALES DEL DOCUMENTO

        if (
            !(cuerpo instanceof ArrayBuffer) ||
            decodificador.decode(cuerpo.slice(0, 5)) !== "%PDF-"
        ) {

            console.warn("Respuesta PDF inválida:", {
                tipo: respuesta.tipo,
                bytes: cuerpo?.byteLength ?? 0
            });

            throw new Error(
                obtenerMensaje(
                    cuerpo,
                    "El servidor no devolvió un PDF válido."
                )
            );
        }

        // COMPROBAR QUE EL DOCUMENTO ESTÉ COMPLETO

        if (
            !decodificador.decode(cuerpo.slice(-1024))
                .trimEnd().endsWith("%%EOF")
        ) {
            throw new Error(
                "El documento PDF se recibió incompleto."
            );
        }

        return {
            blob: new Blob(
                [cuerpo],
                {type: "application/pdf"}
            ),
            copias: respuesta.copias
        };

    } finally {

        peticionPdfNotaActiva = false;
    }
}

async function generarPdfNotaVenta(idVenta) {

    const ids = Array.isArray(idVenta)
        ? idVenta.map(Number)
        : [Number(idVenta)];

    if (
        !ids.length ||
        ids.length > 4 ||
        new Set(ids).size !== ids.length ||
        ids.some(id => !Number.isSafeInteger(id) || id <= 0)
    ) {
        return Swal.fire(
            "Aviso",
            "Selecciona notas de venta válidas.",
            "warning"
        );
    }

    let documento = null;
    let urlPdf = "";
    let cerrado = false;

    const documentos = new Map();

    const nombrePdf = ids.length === 1
        ? "nota-" + ids[0] + ".pdf"
        : "notas-de-venta.pdf";

    function liberarPdf() {

        if (urlPdf) {
            URL.revokeObjectURL(urlPdf);
            urlPdf = "";
        }

        documento = null;
    }

    function cerrarModal() {

        cerrado = true;

        liberarPdf();
        documentos.clear();
    }

    return Swal.fire({

        title: ids.length === 1
            ? "Imprimir nota de venta"
            : "Imprimir notas de venta",

        width: "960px",

        html: `
            <div class="text-start">

                <div class="rounded-3 border p-3 mb-3">

                    <div class="row g-3 align-items-end">

                        <div class="col-md-6">

                            <label for="impNotaCopias"
                                   class="form-label fw-semibold">
                                Cantidad de copias
                            </label>

                            <select id="impNotaCopias"
                                    class="form-select"
                                    disabled>

                                <option value="1">
                                    1 copia · Cliente
                                </option>

                                <option value="2">
                                    2 copias · Empresa y cliente
                                </option>

                            </select>

                        </div>

                        <div class="col-md-6 d-none"
                             id="impNotaReintentarBox">

                            <button id="btnReintentarNota"
                                    type="button"
                                    class="btn btn-outline-success w-100">

                                <i class="bi bi-arrow-clockwise me-2"></i>
                                Reintentar

                            </button>

                        </div>

                    </div>

                    <div class="small text-secondary mt-3">

                        <i class="bi bi-info-circle me-1"></i>

                        Los colores se toman de la configuración
                        de la empresa.

                    </div>

                </div>

                <div id="impNotaEstado"
                     class="small text-secondary text-center py-3"
                     aria-live="polite">

                    Preparando documento...
                </div>

                <iframe id="impNotaVista"
                        title="Vista previa de la nota de venta"
                        class="d-none w-100 border rounded-3"
                        style="height:48vh"
                        src="about:blank">
                </iframe>

                <div class="d-flex flex-wrap
                            justify-content-end gap-2 mt-3">

                    <button type="button"
                            id="btnDescargarNota"
                            class="btn btn-outline-success"
                            disabled>

                        <i class="bi bi-download me-1"></i>
                        Descargar PDF

                    </button>

                    <button type="button"
                            id="btnImprimirNota"
                            class="btn btn-success"
                            disabled>

                        <i class="bi bi-printer me-1"></i>
                        Abrir para imprimir

                    </button>

                </div>

            </div>
        `,

        showConfirmButton: false,
        showCancelButton: true,
        cancelButtonText: "Cerrar",
        showCloseButton: true,
        allowOutsideClick: false,

                didOpen: function() {

            const $modal = $(Swal.getPopup());

            const $copias = $modal.find("#impNotaCopias");
            const $estado = $modal.find("#impNotaEstado");
            const $vista = $modal.find("#impNotaVista");

            const $reintentar = $modal.find("#btnReintentarNota");
            const $reintentarBox = $modal.find("#impNotaReintentarBox");

            const $imprimir = $modal.find("#btnImprimirNota");
            const $descargar = $modal.find("#btnDescargarNota");

            let preferenciasListas = false;
            let generando = false;

            function actualizarControles() {

                $copias.prop(
                    "disabled",
                    !preferenciasListas || generando
                );

                $reintentar.prop("disabled", generando);

                $imprimir.add($descargar).prop(
                    "disabled",
                    generando || !documento
                );
            }

            // MOSTRAR EL PDF GENERADO

            function mostrarDocumento(pdf, copias) {

                urlPdf = URL.createObjectURL(pdf);

                documento = pdf;

                $copias.val(copias);

                preferenciasListas = true;

                $vista
                    .attr("src", urlPdf)
                    .removeClass("d-none");

                $estado
                    .removeClass("text-danger")
                    .text("Documento listo para imprimir.");
            }

            // GENERAR O REUTILIZAR LA VISTA PREVIA

            async function generarVista(copias = null) {

                if (cerrado || generando) return;

                $vista
                    .attr("src", "about:blank")
                    .addClass("d-none");

                liberarPdf();

                $reintentarBox.addClass("d-none");

                // REUTILIZAR EL DOCUMENTO SI YA EXISTE

                if (copias !== null && documentos.has(copias)) {

                    mostrarDocumento(
                        documentos.get(copias),
                        copias
                    );

                    actualizarControles();

                    return;
                }

                generando = true;

                actualizarControles();

                $estado.removeClass("text-danger").html(
                    '<span class="spinner-border spinner-border-sm text-success me-2" aria-hidden="true"></span>' +
                    'Preparando documento...'
                );

                try {

                    const datos = {
                        id: ids[0],
                        ids: JSON.stringify(ids),
                        previsualizar_venta: "1"
                    };

                    // UTILIZAR LAS PREFERENCIAS DE LA EMPRESA
                    // SI TODAVÍA NO SE HA ELEGIDO OTRA CANTIDAD

                    if (copias !== null) {
                        datos.copias_nota = copias;
                    }

                    const respuesta = await solicitarPdfNota(datos);

                    if (cerrado) return;

                    const cantidad = String(respuesta.copias ?? "");

                    if (
                        !["1", "2"].includes(cantidad) ||
                        (copias !== null && cantidad !== copias)
                    ) {
                        throw new Error(
                            "No se pudo validar la cantidad de copias del documento."
                        );
                    }

                    documentos.set(cantidad, respuesta.blob);

                    mostrarDocumento(
                        respuesta.blob,
                        cantidad
                    );

                } catch (error) {

                    if (cerrado) return;

                    $estado
                        .addClass("text-danger")
                        .text(error.message);

                    $reintentarBox.removeClass("d-none");

                } finally {

                    generando = false;

                    if (!cerrado) {
                        actualizarControles();
                    }
                }
            }

            // ACTUALIZAR AL CAMBIAR LA CANTIDAD DE COPIAS

            $copias.on("change", function() {

                generarVista(this.value);
            });

            // REINTENTAR ÚNICAMENTE EN CASO DE ERROR

            $reintentar.on("click", function() {

                generarVista(
                    preferenciasListas ? $copias.val() : null
                );
            });

            // DESCARGAR EL DOCUMENTO GENERADO

            $descargar.on("click", function() {

                if (cerrado || !documento || generando) return;

                const urlDescarga = URL.createObjectURL(documento);

                const enlace = document.createElement("a");

                enlace.href = urlDescarga;
                enlace.download = nombrePdf;

                document.body.appendChild(enlace);

                enlace.click();
                enlace.remove();

                setTimeout(function() {
                    URL.revokeObjectURL(urlDescarga);
                }, 60000);
            });

            // ABRIR EL DOCUMENTO PARA IMPRIMIR

            $imprimir.on("click", function() {

                if (cerrado || !documento || generando) return;

                const pestana = window.open("about:blank", "_blank");

                if (!pestana) {

                    $estado
                        .addClass("text-danger")
                        .text(
                            "Permite las ventanas emergentes para imprimir."
                        );

                    return;
                }

                const urlImpresion = URL.createObjectURL(documento);

                pestana.opener = null;
                pestana.location.replace(urlImpresion);

                $estado
                    .removeClass("text-danger")
                    .text("Documento listo para imprimir.");

                setTimeout(function() {
                    URL.revokeObjectURL(urlImpresion);
                }, 600000);
            });

            // GENERAR AUTOMÁTICAMENTE AL ABRIR LA VENTANA

            generarVista();
        },

        willClose: cerrarModal,
        didDestroy: cerrarModal
    });
}

state.cajaId = 0;
state.peticionCaja = 0;
state.guardandoEgreso = false;
state.tokenEgreso = generarIdSolicitudVenta();

function bindCajaEgresos() {
    //$(document).on("change","#cajaSeleccionada",function(){state.cajaId = Number(this.value)||0; consultarControlCaja();});

$(document).on("change", "#cajaSeleccionada", function() {
    state.cajaId = Number(this.value) || 0;
    $(".js-denominacion-caja").val("");
    actualizarDenominacionesCaja();
    consultarControlCaja();
});

$(document).on(
    "click",
    "#btnAgregarCategoriaEgreso",
    abrirNuevaCategoriaEgreso
);

    $(document).on("submit","#formAperturaCaja",function(e){
        e.preventDefault();
        operarCaja("abrirCaja",{caja_id:state.cajaId,fondo:$("#fondoCaja").val()},"¿Confirmar apertura de caja?");
    });
    
    $(document).on("change","#egresoMetodo",alternarMetodoEgreso);
    $(document).on("submit","#formEgreso",function(e){e.preventDefault(); confirmarEgreso();});
    $(document).on("input", ".js-denominacion-caja", actualizarDenominacionesCaja);
}

function renderControlCaja() {
    const tpl = document.getElementById("tplControlCaja");
    if (!tpl) return console.error("Falta tplControlCaja");
    //$("#contenidoModulo").empty().append(tpl.content.cloneNode(true));
    //consultarControlCaja();
    $("#contenidoModulo").empty().append(tpl.content.cloneNode(true));
    prepararFechasAdmin();
    renderDenominacionesCaja();
    consultarControlCaja();
}

function consultarControlCaja() {
    const version = state.versionVista, solicitud = ++state.peticionCaja;
    $.ajax({url:"php/index.php",type:"POST",dataType:"json",data:{action:"getControlCaja",caja_id:state.cajaId}}).done(function(r){
        if (version !== state.versionVista || solicitud !== state.peticionCaja) return;
        if (!r || r.status !== "ok") return Swal.fire("Aviso",r && r.answer || "No se pudo consultar la caja.","warning");
        const d = r.results, turno = d.turno;
        state.cajaId = Number(d.caja_id)||0;
        const $sel = $("#cajaSeleccionada").empty();
        d.cajas.forEach(function(c){$("<option>").val(c.id).text(c.name+" · #"+c.id).appendTo($sel);});
        $sel.val(String(state.cajaId));
        $("#sinCajas").toggleClass("d-none",d.cajas.length>0);
        $("#panelAbrirCaja").toggleClass("d-none",!state.cajaId || !!(turno && turno.status==="ABIERTO"));
        $("#panelCerrarCaja").toggleClass("d-none",!turno || turno.status!=="ABIERTO");
        const caja = d.cajas.find(function(c){return Number(c.id)===state.cajaId;});
        $("#fondoCaja").val(caja ? Number(caja.current_balance).toFixed(2) : "0.00");
        const datos = turno ? [
            ["Fondo inicial",turno.opening_balance],
            ["Entradas en efectivo",turno.ingresos],
            ["Salidas en efectivo",turno.salidas],
            ["Efectivo esperado",turno.esperado]
        ] : [["Saldo registrado",caja ? caja.current_balance : 0]];
        const $res = $("#cajaResumen").empty();
        datos.forEach(function(f){
            const $card = $('<div class="col-sm-6 col-lg-3"></div>');
            $card.append($('<div class="border bg-white rounded-4 p-3 h-100"></div>')
                .append($('<small class="text-secondary"></small>').text(f[0]))
                .append($('<h3 class="h5 fw-bold mt-2 mb-0"></h3>').text(monedaMXN(f[1]))));
            $res.append($card);
        });
        $("#cajaEsperado").text(monedaMXN(turno ? turno.esperado : 0)).attr("data-valor",turno ? turno.esperado : 0);
        actualizarDenominacionesCaja();
        $("#cajaEstado").text(!turno ? "Sin turnos registrados" : turno.status==="ABIERTO" ? "Turno #"+turno.id+" abierto desde "+turno.opened_at : "Último turno cerrado · "+turno.closed_at);
        $("#cajaUltimoCierre").text(turno && turno.status==="CERRADO" ? "Último arqueo: "+monedaMXN(turno.counted_balance)+" · Diferencia: "+monedaMXN(turno.difference_amount) : "");
        
        
const $ultimoDesglose = $("#cajaUltimoDesglose").empty();

if (turno && turno.status === "CERRADO" && turno.denomination_breakdown) {
    try {
        const cantidades = JSON.parse(turno.denomination_breakdown);

        DENOMINACIONES_CAJA.forEach(function(d) {
            const cantidad = Number(cantidades[String(d.centavos)] || 0);
            if (cantidad <= 0) return;

            const $col = $('<div class="col-6 col-md-4 col-xl-3"></div>');
            const $card = $('<div class="border rounded-3 bg-white p-2 small"></div>');

            $card.text(d.nombre + " × " + cantidad + " = " + monedaMXN(d.centavos * cantidad / 100));
            $col.append($card);
            $ultimoDesglose.append($col);
        });
    } catch (error) {
        console.error("No se pudo mostrar el desglose del arqueo:", error);
    }
}

        
        const $tbody = $("#tablaFlujosCaja").empty();
        if (!d.movimientos.length) $tbody.append('<tr><td colspan="4" class="text-center text-secondary py-3">Sin movimientos en este turno</td></tr>');
        d.movimientos.forEach(function(m){
            const $tr = $("<tr>");
            $tr.append($("<td>").text(m.created_at),$("<td>").text(m.description),$("<td>").text(m.type==="IN"?"Entrada":"Salida"),$('<td class="text-end fw-semibold">').text(monedaMXN(m.amount)));
            $tbody.append($tr);
        });
    }).fail(function(x){
        if (version===state.versionVista) Swal.fire("Error",x.responseJSON && x.responseJSON.answer || "Error de conexión.","error");
    });
}

function operarCaja(action,data,titulo) {
    if (!data.caja_id || (action==="abrirCaja" && numeroNotaValido(data.fondo,0,99999999.99)===null)) return Swal.fire("Aviso","Revisa la caja y el monto.","warning");
    Swal.fire({title:titulo,icon:"question",showCancelButton:true,confirmButtonText:"Confirmar",cancelButtonText:"Cancelar",confirmButtonColor:"#086b47"}).then(function(r){
        if (!r.isConfirmed) return;
        $.ajax({url:"php/index.php",type:"POST",dataType:"json",data:Object.assign({action:action},data)}).done(function(resp){
            if (!resp || resp.status!=="ok") return Swal.fire("Aviso",resp && resp.answer || "Operación no realizada.","warning");
            if (state.moduloActual==="caja" && state.submoduloActual==="arqueo") consultarControlCaja();
            Swal.fire("Correcto",resp.answer,"success");
        }).fail(function(x){Swal.fire("Error",x.responseJSON && x.responseJSON.answer || "Error al guardar.","error");});
    });
}

function renderEgresos() {
    const tpl = document.getElementById("tplEgresos");
    if (!tpl) return console.error("Falta tplEgresos");
    $("#contenidoModulo").empty().append(tpl.content.cloneNode(true));
    prepararFechasAdmin();
    alternarMetodoEgreso();
    consultarEgresos();
}

function alternarMetodoEgreso() {
    const efectivo = $("#egresoMetodo").val()==="EFECTIVO";
    $("#egresoCajaBox").toggleClass("d-none",!efectivo);
    $("#egresoReferenciaBox").toggleClass("d-none",efectivo);
}

function aplicarCategoriasEgreso(
    categorias,
    seleccion = null
) {

    const $select = $("#egresoCategoria");

    if (!$select.length) return;

    const anterior = seleccion === null
        ? $select.val()
        : seleccion;

    $select.empty();

    $("<option>")
        .val("")
        .text("Selecciona una categoría")
        .appendTo($select);

    Object.entries(categorias || {}).forEach(
        function([codigo, nombre]) {

            $("<option>")
                .val(codigo)
                .text(nombre)
                .appendTo($select);
        }
    );

    const existe = Object.prototype.hasOwnProperty.call(
        categorias || {},
        anterior
    );

    $select
        .val(existe ? anterior : "")
        .prop("disabled", false);

    $("#btnAgregarCategoriaEgreso")
        .prop("disabled", false);
}

function abrirNuevaCategoriaEgreso() {

    if (state.guardandoEgreso) return;

    const version = state.versionVista;

    Swal.fire({

        icon: "question",

        title: "Nueva categoría de gasto",

        input: "text",

        inputLabel: "Nombre de la categoría",

        inputPlaceholder: "Ej. Nómina, luz, internet...",

        inputAttributes: {
            maxlength: 60,
            autocomplete: "off"
        },

        showCancelButton: true,

        confirmButtonText: "Guardar categoría",

        cancelButtonText: "Cancelar",

        confirmButtonColor: "#086b47",

        cancelButtonColor: "#64748b",

        showLoaderOnConfirm: true,

        allowOutsideClick: () => !Swal.isLoading(),

        allowEscapeKey: () => !Swal.isLoading(),

        preConfirm: async function(valor) {

            const nombre = String(valor || "")
                .trim()
                .replace(/\s+/g, " ");

            if (
                nombre.length < 2 ||
                nombre.length > 60
            ) {

                Swal.showValidationMessage(
                    "Escribe un nombre de 2 a 60 caracteres."
                );

                return false;
            }

            try {

                const respuesta = await $.ajax({

                    url: "php/index.php",

                    type: "POST",

                    dataType: "json",

                    data: {
                        action: "guardarCategoriaEgreso",
                        nombre: nombre
                    }
                });

                if (
                    !respuesta ||
                    respuesta.status !== "ok"
                ) {

                    Swal.showValidationMessage(
                        respuesta?.answer ||
                        "No fue posible guardar la categoría."
                    );

                    return false;
                }

                return respuesta.results;

            } catch (error) {

                Swal.showValidationMessage(
                    error.responseJSON?.answer ||
                    "Error de conexión. Intenta nuevamente."
                );

                return false;
            }
        }

    }).then(function(resultado) {

        if (
            !resultado.isConfirmed ||
            !resultado.value ||
            version !== state.versionVista
        ) {
            return;
        }

        aplicarCategoriasEgreso(
            resultado.value.categorias,
            resultado.value.codigo
        );

        $("#egresoCategoria").trigger("focus");

        Swal.fire({

            toast: true,

            position: "top-end",

            icon: "success",

            title: "Categoría disponible",

            text: resultado.value.nombre,

            showConfirmButton: false,

            timer: 2200,

            timerProgressBar: true
        });
    });
}

function consultarEgresos() {

    const version = state.versionVista;

    $("#egresoCategoria, #btnAgregarCategoriaEgreso")
        .prop("disabled", true);

    $.ajax({

        url: "php/index.php",

        type: "POST",

        dataType: "json",

        data: {
            action: "getEgresos"
        }

    }).done(function(r) {

        if (version !== state.versionVista) return;

        if (!r || r.status !== "ok" || !r.results) {

            return Swal.fire(
                "Aviso",
                r?.answer || "No se pudieron consultar los egresos.",
                "warning"
            );
        }

        aplicarCategoriasEgreso(
            r.results.categorias
        );

        const $caja = $("#egresoCaja")
            .empty()
            .append(
                '<option value="">Selecciona una caja abierta</option>'
            );

        r.results.cajas.forEach(function(c) {

            $("<option>")
                .val(c.id)
                .text(c.name + " · #" + c.id)
                .appendTo($caja);

        });

        const $tabla = $("#tablaEgresos").empty();

        if (!r.results.egresos.length) {

            $tabla.append(
                '<tr><td colspan="6" class="text-center text-secondary py-3">Sin egresos registrados</td></tr>'
            );
        }

        r.results.egresos.forEach(function(m) {

            const $tr = $("<tr>");

            [
                m.date,
                m.ticket_number,
                m.user_reference_name,
                m.categoria_nombre || m.expense_category,
                m.origin,
                monedaMXN(m.amount)

            ].forEach(function(v) {

                $tr.append(
                    $("<td>").text(v || "—")
                );
            });

            $tabla.append($tr);
        });

    }).fail(function(x) {

        if (version !== state.versionVista) return;

        Swal.fire(
            "Error",
            x.responseJSON?.answer || "Error de conexión.",
            "error"
        );
    });
}

function confirmarEgreso() {
    if (state.guardandoEgreso) return;
    const d = {
        action:"guardarEgreso",solicitud_id:state.tokenEgreso,
        beneficiario:$("#egresoBeneficiario").val().trim(),categoria:$("#egresoCategoria").val(),
        metodo:$("#egresoMetodo").val(),caja_id:$("#egresoCaja").val(),
        monto:$("#egresoMonto").val(),referencia:$("#egresoReferencia").val().trim(),
        notas:$("#egresoNotas").val().trim(),
        fecha_operacion: window.CSM_ES_ADMIN ? $("#egresoFechaMovimiento").val() : ""
    };
    if (!d.beneficiario || !d.categoria || numeroNotaValido(d.monto,0.01,99999999.99)===null || (d.metodo==="EFECTIVO" && !d.caja_id)) {
        return Swal.fire("Aviso","Completa beneficiario, categoría, importe y caja si pagas en efectivo.","warning");
    }
    Swal.fire({title:"¿Registrar gasto de "+monedaMXN(d.monto)+"?",text:d.beneficiario+" · "+d.metodo,icon:"question",showCancelButton:true,confirmButtonText:"Registrar gasto",cancelButtonText:"Cancelar",confirmButtonColor:"#086b47"}).then(function(c){
        if (!c.isConfirmed || state.guardandoEgreso) return;
        state.guardandoEgreso = true;
        $.ajax({url:"php/index.php",type:"POST",dataType:"json",data:d}).done(function(r){
            if (!r || r.status!=="ok") return Swal.fire("Aviso",r && r.answer || "No se registró el gasto.","warning");
            state.tokenEgreso = generarIdSolicitudVenta();
            if ($("#formEgreso").length) {$("#formEgreso")[0].reset(); alternarMetodoEgreso(); consultarEgresos();}
            Swal.fire("Gasto registrado","Folio "+r.results.folio,"success");
        }).fail(function(x){
            Swal.fire("Error",x.responseJSON && x.responseJSON.answer || "No se pudo confirmar el registro. Puedes reintentar sin duplicar.","error");
        }).always(function(){state.guardandoEgreso=false;});
    });
}



state.tipoCuentaActual = null;
state.clienteCuentaId = null;
state.filtroClienteCuentasId = null;

state.peticionCuentas = 0;
state.guardandoCuenta = false;
state.guardandoAbono = false;
state.tokenAbonoGlobal = null;
state.clienteAbonoGlobal = null;
state.guardandoAbonoGlobal = false;
state.tokenNuevaCuenta = null;
state.tokenAbonoCuenta = null;
state.abonoCuentaIdentidad = "";
state.vistaCuentas = "CREDITOS";

function bindCuentas() {
    $(document).on("click","#btnNuevaCuenta",function(){$("#panelNuevaCuenta").removeClass("d-none");$("#cuentaNombre").trigger("focus");});
    
    $(document).on("click", "#btnCancelarCuentaNueva", function() {
        if (state.guardandoCuenta) return;

        $("#panelNuevaCuenta").addClass("d-none");

        const formulario = $("#formCuentaNueva")[0];

        if (formulario) {
            formulario.reset();
        }

        state.clienteCuentaId = null;
        state.tokenNuevaCuenta = generarIdSolicitudVenta();

        $("#cuentaNombre").removeClass("is-invalid");
    });

    //$(document).on("submit","#formFiltroCuentas",function(e){e.preventDefault();consultarCuentas();});
    $(document).on("submit","#formFiltroCuentas",function(e){e.preventDefault();consultarVistaCuentas();});
    $(document).on("submit","#formCuentaNueva",function(e){e.preventDefault();guardarCuentaNueva();});
    $(document).on("click",".btnCuentaHistorial",function(){verDetalleCuenta(Number($(this).attr("data-id")));});
    
    $(document).on("click", ".btnCuentaAbonar", function() {
        abrirAbonoCuenta(
            Number($(this).attr("data-id")),
            Number($(this).attr("data-saldo")),
            Number($(this).attr("data-cliente-id"))
        );
    });

    $(document).on("change","#abonoMetodo",function(){
        const efectivo = $(this).val()==="EFECTIVO";
        $("#abonoCajaBox").toggleClass("d-none",!efectivo);
        $("#abonoReferenciaBox").toggleClass("d-none",efectivo);
    });


$(document).on("click",".btnCuentaReporte",function(){
    if (state.tipoCuentaActual!=="COBRAR") return;
    const id=Number($(this).attr("data-id"));
    mostrarConcentradoCxc(id);
});

$(document).on("click",".js-vista-cuentas",function(){mostrarVistaCuentas($(this).attr("data-vista"));});
$(document).on("click",".js-filtro-cuentas",function(){
    const filtro=$(this).attr("data-filtro");
    $("#cuentasEstado").val(filtro);
    $(".js-filtro-cuentas").removeClass("active").attr("aria-pressed","false");
    $(this).addClass("active").attr("aria-pressed","true");
    consultarCuentas();
});

    $(document).on("click", ".btnPersonaCreditos", function() {
        const nombre = $(this).attr("data-nombre") || "";

        if (state.tipoCuentaActual === "COBRAR") {
            const clienteId = Number(
                $(this).attr("data-cliente-id")
            );

            if (!Number.isSafeInteger(clienteId) || clienteId <= 0) {
                return Swal.fire(
                    "Cliente no vinculado",
                    "Esta cuenta todavía no tiene un cliente registrado.",
                    "warning"
                );
            }

            mostrarVistaCuentas(
                "CREDITOS",
                "",
                clienteId,
                nombre
            );
        } else {
            mostrarVistaCuentas("CREDITOS", nombre);
        }
    });

    $(document).on("input", "#cuentasBuscar", function() {
        if (state.filtroClienteCuentasId) {
            state.filtroClienteCuentasId = null;

            $(this).attr(
                "placeholder",
                state.tipoCuentaActual === "COBRAR"
                    ? "Cliente, documento o cuenta"
                    : "Proveedor, factura o cuenta"
            );
        }
    });


$(document).on("click",".btnMovimientoCuenta",function(){verDetalleCuenta(Number($(this).attr("data-id")));});

    $(document).on("click", ".btnAbonoGlobal", function() {
        const clienteId = Number(
            $(this).attr("data-cliente-id")
        );

        abrirAbonoGlobalCliente(clienteId);
    });

}

function renderCuentas(tipo) {
    state.tipoCuentaActual = tipo;
    state.clienteCuentaId = null;
    state.filtroClienteCuentasId = null;
    const tpl = document.getElementById("tplCuentas");
    if (!tpl) return console.error("No existe tplCuentas");
    $("#contenidoModulo").empty().append(tpl.content.cloneNode(true));
    prepararFechasAdmin();
    $("#tituloNuevaCuenta").text(tipo==="COBRAR" ? "Registrar cuenta por cobrar" : "Registrar cuenta por pagar");
    $("#cuentaNombreLabel").text(tipo==="COBRAR" ? "Cliente *" : "Proveedor *");
    $("#cuentasBuscar").attr("placeholder",tipo==="COBRAR" ? "Nombre del cliente, folio o ID" : "Proveedor, factura o ID");
    if (!state.tokenNuevaCuenta) state.tokenNuevaCuenta = generarIdSolicitudVenta();
    //consultarCuentas();
    mostrarVistaCuentas("CREDITOS");

    if (tipo === "COBRAR") {
        iniciarSelectorCreditoClientes();
    }
}

function iniciarSelectorCreditoClientes() {
    const $campo = $("#cuentaNombre");

    if (!$campo.length) return;

    $campo.attr({
        placeholder: "Buscar cliente registrado...",
        autocomplete: "off"
    });

    $.ajax({
        url: "php/index.php",
        type: "POST",
        dataType: "json",
        data: {
            action: "getClientes"
        }
    }).done(function(r) {
        if (!document.body.contains($campo[0])) return;
        if (state.tipoCuentaActual !== "COBRAR") return;

        if (!r || r.status !== "ok") {
            return Swal.fire(
                "Aviso",
                r && r.answer || "No se pudieron consultar clientes.",
                "warning"
            );
        }

        const clientes = (Array.isArray(r.results) ? r.results : [])
            .filter(function(c) {
                return Number(c.tipo) === 1;
            });

        $campo.autocomplete({
            minLength: 0,
            source: function(p, devolver) {
                const buscar = String(p.term || "")
                    .toLocaleLowerCase("es");

                const encontrados = clientes.filter(function(c) {
                    return [
                        c.nombre,
                        c.apellido,
                        c.alias,
                        c.numero,
                        c.movil
                    ].join(" ").toLocaleLowerCase("es").includes(buscar);
                });

                devolver(encontrados.slice(0, 12).map(function(c) {
                    const nombre = [c.nombre, c.apellido]
                        .filter(Boolean).join(" ").trim();

                    return {
                        label: nombre,
                        value: nombre,
                        cliente: c
                    };
                }));
            },
            select: function(e, ui) {
                const c = ui.item.cliente;

                state.clienteCuentaId = Number(c.id);
                $campo.val(ui.item.value);
                $campo.removeClass("is-invalid");

                return false;
            }
        });

        $campo.off("input.cuentaCliente")
            .on("input.cuentaCliente", function() {
                state.clienteCuentaId = null;
            });

        $campo.off("focus.cuentaCliente")
            .on("focus.cuentaCliente", function() {
                $(this).autocomplete("search", this.value);
            });

    }).fail(function(xhr) {
        Swal.fire(
            "Error",
            xhr.responseJSON && xhr.responseJSON.answer ||
                "No se pudieron consultar los clientes.",
            "error"
        );
    });
}

function mostrarVistaCuentas(vista, buscar, clienteId = null, clienteNombre = "") {
    if (!["PERSONAS","CREDITOS","MOVIMIENTOS"].includes(vista)) return;
    const id = Number(clienteId);

    state.filtroClienteCuentasId =
        vista === "CREDITOS" &&
        state.tipoCuentaActual === "COBRAR" &&
        Number.isSafeInteger(id) && id > 0
            ? id
            : null;
    state.vistaCuentas = vista;
    state.peticionCuentas++;
    const cobrar = state.tipoCuentaActual==="COBRAR";
    $("#cuentasVistaPersonas").text(cobrar ? "Deudores" : "Proveedores");
    $("#cuentasVistaCreditos").text(cobrar ? "Créditos" : "Deudas");
    $("#cuentasVistaMovimientos").text(cobrar ? "Abonos" : "Pagos");
    $(".js-vista-cuentas").each(function(){
        const activo = $(this).attr("data-vista")===vista;
        $(this).toggleClass("active",activo).attr("aria-selected",activo ? "true":"false");
    });
    $("#tituloListadoCuentas").text(vista==="PERSONAS" ? (cobrar?"Resumen de deudores":"Resumen de proveedores") : vista==="CREDITOS" ? (cobrar?"Créditos registrados":"Deudas registradas") : (cobrar?"Historial de abonos":"Historial de pagos"));
    $("#pillsEstadoCuenta").toggleClass("d-none",vista!=="CREDITOS");
    $("#cuentasKpis").toggleClass("d-none",vista!=="CREDITOS");
    $("#cuentasRangoFechas").toggleClass("d-none",vista!=="MOVIMIENTOS");
    $("#cuentasFiltroHoy").text(cobrar ? "Cobrar hoy":"Pagar hoy");
    $("#cuentasBuscar").val(buscar||"");
    $("#cuentasBuscar").attr(
        "placeholder",
        state.filtroClienteCuentasId
            ? "Créditos de " + clienteNombre
            : (cobrar ? "Cliente, documento o cuenta" : "Proveedor, factura o cuenta")
    );


    //$("#cuentasEstado").val("PENDIENTE");
    const filtroInicial = (buscar || state.filtroClienteCuentasId)
        ? "TODAS"
        : "PENDIENTE";
$("#cuentasEstado").val(filtroInicial);
    $(".js-filtro-cuentas").removeClass("active").attr("aria-pressed","false");
    //$(".js-filtro-cuentas[data-filtro='PENDIENTE']").addClass("active").attr("aria-pressed","true");
    $(".js-filtro-cuentas").filter(function(){return $(this).attr("data-filtro")===filtroInicial;}).addClass("active").attr("aria-pressed","true");
    const columnas = vista==="PERSONAS" ? [cobrar?"Deudor":"Proveedor","Cuentas","Total","Abonado","Deuda actual","Vencidas","Próximo pago","Acciones"] : vista==="CREDITOS" ? ["No.",cobrar?"Cliente":"Proveedor","Documento","Fechas","Total","Abonado","Saldo","Estado","Acciones"] : ["No.",cobrar?"Cliente":"Proveedor","Cuenta","Fecha","Origen","Método","Referencia","Importe","Acciones"];
    const $fila = $("<tr>");
    columnas.forEach(function(c){$fila.append($("<th>").text(c));});
    $("#cabeceraCuentas").empty().append($fila);
    consultarVistaCuentas();
}

function consultarVistaCuentas() {
    if (state.vistaCuentas==="CREDITOS") return consultarCuentas();
    const vista=state.vistaCuentas, tipo=state.tipoCuentaActual;
    const version=state.versionVista, solicitud=++state.peticionCuentas;
    const datos={action:vista==="PERSONAS" ? "getPersonasCuentas" : "getAbonosCuentas",tipo:tipo,buscar:$("#cuentasBuscar").val()||""};
    //if(vista==="MOVIMIENTOS") {datos.fecha_inicio=$("#cuentasFechaInicio").val();datos.fecha_fin=$("#cuentasFechaFin").val();}
    
if (vista==="MOVIMIENTOS") {
    const inicio=$("#cuentasFechaInicio").val(), fin=$("#cuentasFechaFin").val();
    if ((inicio&&!fin)||(!inicio&&fin)||(inicio&&fin&&inicio>fin)) {
        return Swal.fire("Revisa las fechas","Indica ambas fechas en un rango válido, o deja ambas vacías.","warning");
    }
    datos.fecha_inicio=inicio;
    datos.fecha_fin=fin;
}

    $("#tablaCuentas").html('<tr><td colspan="9" class="text-center text-secondary py-4">Consultando...</td></tr>');
    $.ajax({url:"php/index.php",type:"POST",dataType:"json",data:datos}).done(function(r){
        if(version!==state.versionVista || solicitud!==state.peticionCuentas || tipo!==state.tipoCuentaActual || vista!==state.vistaCuentas) return;
        if(!r || r.status!=="ok") {$("#tablaCuentas").empty();return Swal.fire("Aviso",r && r.answer || "No fue posible consultar la información.","warning");}
        const registros=vista==="PERSONAS" ? (r.results.personas||[]) : (r.results.movimientos||[]);
        const $tabla=$("#tablaCuentas").empty();
        if(!registros.length) return $tabla.append('<tr><td colspan="9" class="text-center text-secondary py-4">No hay registros con estos filtros.</td></tr>');
        registros.forEach(function(x){
            const $tr=$("<tr>");
            const datosFila=vista==="PERSONAS" ? [x.nombre,x.creditos,monedaMXN(x.total),monedaMXN(x.abonado),monedaMXN(x.pendiente),x.vencidos,x.proximo_pago||"Sin fecha"] : [x.origen==="INICIAL" ? "Inicial" : x.id,x.nombre,"#"+x.account_id,x.created_at,x.origen==="INICIAL"?"Anticipo inicial":(tipo==="COBRAR"?"Abono":"Pago"),x.method,x.reference||"—",monedaMXN(x.amount)];
            datosFila.forEach(function(valor){$tr.append($("<td>").text(valor));});
            
            let $boton;

            if (vista === "PERSONAS") {
                const clienteId = Number(x.cliente_id);

                if (tipo === "COBRAR" &&
                    (!Number.isSafeInteger(clienteId) || clienteId <= 0)) {

                    $boton = $("<span>")
                        .addClass("text-secondary small")
                        .text("Sin cliente vinculado");

                } else {
                    $boton = $("<button>", {
                        type: "button",
                        class: "btn btn-outline-success btn-sm btnPersonaCreditos",
                        text: "Ver cuentas"
                    }).attr("data-nombre", x.nombre);

                    if (tipo === "COBRAR") {
                        $boton.attr("data-cliente-id", clienteId);
                    }
                }
            } else {
                $boton = $("<button>", {
                    type: "button",
                    class: "btn btn-outline-success btn-sm btnMovimientoCuenta",
                    text: "Ver cuenta"
                }).attr("data-id", x.account_id);
            }

            //$tabla.append($tr.append($("<td>").append($boton)));


            const $acciones = $("<td>")
                .addClass("text-nowrap");

            $acciones.append($boton);

            if (vista === "PERSONAS" && tipo === "COBRAR") {
                const clienteId = Number(x.cliente_id);
                const saldo = Number(x.pendiente);

                if (
                    Number.isSafeInteger(clienteId) &&
                    clienteId > 0 &&
                    saldo > 0
                ) {
                    $("<button>", {
                        type: "button",
                        class: "btn btn-success btn-sm ms-2 btnAbonoGlobal",
                        html: '<i class="bi bi-cash-coin me-1"></i>' +
                              'Abonar al total'
                    }).attr(
                        "data-cliente-id",
                        clienteId
                    ).appendTo($acciones);
                }
            }

            $tabla.append($tr.append($acciones));

        });
    }).fail(function(xhr){
        if(version===state.versionVista && solicitud===state.peticionCuentas && tipo===state.tipoCuentaActual && vista===state.vistaCuentas) Swal.fire("Error",xhr.responseJSON && xhr.responseJSON.answer || "No fue posible conectar con PHP.","error");
    });
}


function consultarCuentas() {
    const version = state.versionVista, solicitud = ++state.peticionCuentas, tipo = state.tipoCuentaActual;
    const buscar = $("#cuentasBuscar").val() || "", estado = $("#cuentasEstado").val() || "TODAS";
    $("#tablaCuentas").html('<tr><td colspan="9" class="text-center py-4 text-secondary">Consultando cuentas...</td></tr>');
    
    const parametros = {
        action: "getCuentas",
        tipo: tipo,
        buscar: buscar,
        estado: estado
    };

    if (tipo === "COBRAR" && state.filtroClienteCuentasId) {
        parametros.cliente_id = state.filtroClienteCuentasId;
    }

    $.ajax({
        url: "php/index.php",
        type: "POST",
        dataType: "json",
        data: parametros
    })
.done(function(r){
        if (version!==state.versionVista || solicitud!==state.peticionCuentas || tipo!==state.tipoCuentaActual) return;
        if (!r || r.status!=="ok") return Swal.fire("Aviso",r && r.answer || "No se pudieron consultar las cuentas.","warning");
        const resumen = r.results.resumen || {}, registros = r.results.cuentas || [];
        const tarjetas = [
            {titulo:"Cuentas registradas",valor:Number(resumen.total)||0,icono:"bi-journal-text",moneda:false},
            {titulo:"Saldo pendiente",valor:resumen.pendiente,icono:"bi-wallet2",moneda:true},
            {titulo:"Importe vencido",valor:resumen.vencido,icono:"bi-exclamation-circle",moneda:true}
        ];
        const $kpis = $("#cuentasKpis").empty();
        tarjetas.forEach(function(t){
            const $contenido = $('<div class="border bg-white rounded-4 p-3 h-100"></div>');
            $contenido.append($('<div class="d-flex justify-content-between align-items-center gap-2"></div>')
                .append($("<small>").addClass("text-secondary").text(t.titulo))
                .append($("<i>").addClass("bi "+t.icono+" text-success")));
            $contenido.append($('<h3 class="h4 fw-bold mt-2 mb-0"></h3>').text(t.moneda ? monedaMXN(t.valor) : t.valor));
            $kpis.append($('<div class="col-md-4"></div>').append($contenido));
        });
        const $tabla = $("#tablaCuentas").empty();
        if (!registros.length) $tabla.append('<tr><td colspan="9" class="text-center text-secondary py-4">No hay cuentas con estos filtros.</td></tr>');
        const hoy = new Date(), hoyTexto = hoy.getFullYear()+"-"+String(hoy.getMonth()+1).padStart(2,"0")+"-"+String(hoy.getDate()).padStart(2,"0");
        registros.forEach(function(c){
            const vencida = c.status==="PENDIENTE" && c.due_date && c.due_date<hoyTexto && Number(c.pending_amount)>0;
            const estadoTexto = vencida ? "Vencida" : c.status==="PENDIENTE" ? "Pendiente" : c.status==="PAGADO" ? "Pagada" : "Cancelada";
            const clase = vencida ? "text-bg-danger" : c.status==="PAGADO" ? "text-bg-success" : c.status==="CANCELADO" ? "text-bg-secondary" : "text-bg-warning";
            const $tr = $("<tr>");
            
[
    c.id,
    c.nombre,
    c.document_reference || "—"
].forEach(function(valor) {
    $tr.append($("<td>").text(valor));
});

const fechaOrigen = c.fecha_venta || c.created_at;

const $fechas = $('<td class="small"></td>');

$fechas.append(
    $('<div class="fw-semibold text-success"></div>')
        .text("Origen: " + (fechaOrigen || "No disponible"))
);

if (c.fecha_registro) {
    $fechas.append(
        $('<div class="text-secondary mt-1"></div>')
            .text("Registro: " + c.fecha_registro)
    );
}

$fechas.append(
    $('<div class="text-secondary mt-1"></div>')
        .text("Vence: " + (c.due_date || "No establecido"))
);

$tr.append($fechas);

[
    monedaMXN(c.total_amount),
    monedaMXN(c.paid_amount),
    monedaMXN(c.pending_amount)
].forEach(function(valor) {
    $tr.append($("<td>").text(valor));
});

            $tr.append($("<td>").append($('<span class="badge"></span>').addClass(clase).text(estadoTexto)));
            //const $acciones = $('<td class="text-nowrap"></td>');
            //$acciones.append($('<button type="button" class="btn btn-outline-secondary btn-sm btnCuentaHistorial me-1"><i class="bi bi-clock-history"></i> Historial</button>').attr("data-id",c.id));
            //if (c.status==="PENDIENTE" && Number(c.pending_amount)>0) $acciones.append($('<button type="button" class="btn btn-success btn-sm btnCuentaAbonar"><i class="bi bi-cash-coin"></i> '+(tipo==="COBRAR"?"Cobrar":"Pagar")+'</button>').attr("data-id",c.id).attr("data-saldo",c.pending_amount));
            
const $acciones = $('<td class="text-nowrap"></td>');
const $dropdown = $('<div class="dropdown"></div>');
const $toggle = $('<button type="button" class="btn btn-outline-success btn-sm dropdown-toggle px-3" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false"><i class="bi bi-three-dots-vertical me-1"></i>Acciones</button>');
const $menu = $('<ul class="dropdown-menu dropdown-menu-end shadow-sm border rounded-3 p-2"></ul>');

const agregarAccion = function(texto, icono, clase, datos) {
    const $btn = $('<button type="button" class="dropdown-item rounded-2 py-2"></button>');
    $btn.addClass(clase);
    $btn.append($('<i class="bi me-2"></i>').addClass("bi-"+icono));
    $btn.append(document.createTextNode(texto));
    Object.keys(datos).forEach(function(k){
        $btn.attr("data-"+k,datos[k]);
    });
    $menu.append($('<li></li>').append($btn));
};

agregarAccion("Ver historial","clock-history","btnCuentaHistorial",{id:c.id});

if (c.status==="PENDIENTE" && Number(c.pending_amount)>0) {
    agregarAccion(
        tipo==="COBRAR" ? "Registrar cobro" : "Registrar pago",
        "cash-coin",
        "btnCuentaAbonar",
        {
            id: c.id,
            saldo: c.pending_amount,
            "cliente-id": c.cliente_id || ""
        }
    );

    if (tipo==="COBRAR") {
        agregarAccion(
            "Generar concentrado PDF",
            "file-earmark-pdf",
            "btnCuentaReporte",
            {id:c.id}
        );
    }
}

$dropdown.append($toggle,$menu);
$acciones.append($dropdown);

            
            $tabla.append($tr.append($acciones));
        });
    }).fail(function(xhr){
        if (version===state.versionVista && solicitud===state.peticionCuentas) Swal.fire("Error",xhr.responseJSON && xhr.responseJSON.answer || "Error de conexión.","error");
    });
}

function guardarCuentaNueva() {
    if (state.guardandoCuenta) return;
    const d = {
        action:"crearCuenta",tipo:state.tipoCuentaActual,solicitud_id:state.tokenNuevaCuenta,
        nombre:$("#cuentaNombre").val().trim(),
        cliente_id: state.tipoCuentaActual === "COBRAR" ? state.clienteCuentaId : null,
        referencia:$("#cuentaReferencia").val().trim(),
        concepto:$("#cuentaConcepto").val().trim(),
        monto:$("#cuentaMonto").val(),
        vencimiento:$("#cuentaVencimiento").val(),
        fecha_operacion: window.CSM_ES_ADMIN ? $("#cuentaFechaOperacion").val() : ""
    };
    if (!d.nombre || !d.concepto || numeroNotaValido(d.monto,0.01,99999999.99)===null) return Swal.fire("Aviso","Completa el nombre, concepto e importe.","warning");
    
    if (d.tipo === "COBRAR" &&
        (!Number.isSafeInteger(Number(d.cliente_id)) ||
        Number(d.cliente_id) <= 0)) {

        $("#cuentaNombre").addClass("is-invalid").trigger("focus");

        return Swal.fire({
            icon: "warning",
            title: "Selecciona un cliente",
            text: "Debes elegir un cliente registrado del catálogo.",
            confirmButtonText: "Entendido"
        });
    }

    
    Swal.fire({title:"¿Registrar esta cuenta?",text:d.nombre+" · "+monedaMXN(d.monto),icon:"question",showCancelButton:true,confirmButtonText:"Registrar",cancelButtonText:"Cancelar",confirmButtonColor:"#086b47"}).then(function(c){
        if (!c.isConfirmed || state.guardandoCuenta) return;
        state.guardandoCuenta = true;
        $("#btnGuardarCuenta").prop("disabled",true);
        $.ajax({url:"php/index.php",type:"POST",dataType:"json",data:d}).done(function(r){
            if (!r || r.status!=="ok") return Swal.fire("Aviso",r && r.answer || "No se registró la cuenta.","warning");
            state.tokenNuevaCuenta = generarIdSolicitudVenta();
            state.clienteCuentaId = null;
            if ($("#formCuentaNueva").length){$("#formCuentaNueva")[0].reset();$("#panelNuevaCuenta").addClass("d-none");}
            //if (state.moduloActual==="cuentas" && state.tipoCuentaActual===d.tipo) consultarCuentas();
            if (state.moduloActual==="cuentas" && state.tipoCuentaActual===d.tipo) consultarVistaCuentas();
            Swal.fire("Cuenta registrada",r.answer,"success");
        }).fail(function(xhr){Swal.fire("Error",xhr.responseJSON && xhr.responseJSON.answer || "No se pudo confirmar la operación. Reintenta sin modificar los datos.","error");})
        .always(function(){state.guardandoCuenta=false;$("#btnGuardarCuenta").prop("disabled",false);});
    });
}


function verDetalleCuenta(id) {
    const tipo = state.tipoCuentaActual;
    $.ajax({url:"php/index.php",type:"POST",dataType:"json",data:{action:"getDetalleCuenta",tipo:tipo,id:id}}).done(function(r){
        if (!r || r.status!=="ok") return Swal.fire("Aviso",r && r.answer || "No se encontró la cuenta.","warning");
        const c = r.results.cuenta, movimientos = r.results.historial || [];
        const $contenido = $('<div class="text-start"></div>');
        $contenido.append($('<h5 class="fw-bold mb-2"></h5>').text(c.nombre));
        $contenido.append($('<p class="text-secondary small"></p>').text("Documento: "+(c.document_reference||"Sin referencia")+" · Vencimiento: "+(c.due_date||"No establecido")));
        
const $infoFechas = $('<div class="border rounded-3 p-3 mb-3 bg-light small"></div>');

$infoFechas.append(
    $('<div class="mb-1"></div>').text(
        "Fecha de origen: " + (c.fecha_venta || c.created_at || "No disponible")
    )
);

if (c.fecha_registro) {
    $infoFechas.append(
        $('<div></div>').text(
            "Fecha de registro: " + c.fecha_registro
        )
    );
}

$contenido.append($infoFechas);

        
        $contenido.append($('<p class="small mb-3"></p>').text(c.description||""));
        const $saldos = $('<div class="row g-2 mb-3"></div>');
        [["Total",c.total_amount],["Pagado",c.paid_amount],["Pendiente",c.pending_amount]].forEach(function(a){

$saldos.append(
    $('<div class="col-sm-4"></div>').append(
        $('<div class="border rounded-3 p-2"></div>').append(
            $('<small class="d-block text-secondary"></small>').text(a[0]),
            $('<strong></strong>').text(monedaMXN(a[1]))
        )
    )
);

        });
        $contenido.append($saldos,$('<h6 class="fw-bold"></h6>').text(tipo==="COBRAR"?"Historial de abonos":"Historial de pagos"));
        const $tabla = $('<table class="table table-sm table-hover small"></table>');
        $tabla.append('<thead><tr><th>Fecha</th><th>Método</th><th>Referencia</th><th class="text-end">Importe</th></tr></thead>');
        const $tbody = $("<tbody></tbody>");
        if (!movimientos.length) $tbody.append('<tr><td colspan="4" class="text-center text-secondary">Todavía no hay pagos registrados.</td></tr>');
        movimientos.forEach(function(m){
            const $fila = $("<tr>");
            [m.created_at,m.method,m.reference||"—",monedaMXN(m.amount)].forEach(function(v){$fila.append($("<td>").text(v));});
            $tbody.append($fila);
        });
        $tabla.append($tbody);
        $contenido.append($('<div class="table-responsive"></div>').append($tabla));
        const reembolsos = r.results.reembolsos || [];

        if (reembolsos.length) {
            const $reembolsos = $('<div class="border rounded-3 p-3 mt-3"></div>');

            $reembolsos.append(
                $('<h6 class="fw-bold text-danger mb-3"></h6>').text("Reembolsos registrados")
            );

            let totalDevuelto = 0;

            reembolsos.forEach(function(m) {
                totalDevuelto += Math.round(Number(m.amount)*100);

                $reembolsos.append(
                    $('<div class="d-flex justify-content-between gap-2 border-bottom py-2"></div>').append(
                        $("<div>").append(
                            $('<strong class="d-block"></strong>').text(
                                m.origin === "CAJA" ? "Efectivo" : "Transferencia"
                            ),
                            $('<small class="d-block text-secondary"></small>').text(m.created_at),
                            $('<small class="d-block text-secondary"></small>').text(
                                m.bank_reference || m.code
                            )
                        ),
                        $('<strong class="text-danger"></strong>').text(
                            "-"+monedaMXN(m.amount)
                        )
                    )
                );
            });

            $reembolsos.append(
                $('<div class="d-flex justify-content-between fw-bold pt-3"></div>').append(
                    $("<span>").text("Total devuelto"),
                    $("<span>").text(monedaMXN(totalDevuelto/100))
                )
            );

            $contenido.append($reembolsos);
        }
        Swal.fire({title:"Detalle de cuenta #"+id,html:$contenido[0],width:"780px",confirmButtonText:"Cerrar",confirmButtonColor:"#086b47"});
    }).fail(function(xhr){Swal.fire("Error",xhr.responseJSON && xhr.responseJSON.answer || "No se pudo consultar el historial.","error");});
}


function abrirAbonoCuenta(id, saldo, clienteId = 0) {
    id = Number(id);
    saldo = Number(saldo);
    clienteId = Number(clienteId);

    if (
        !Number.isSafeInteger(id) ||
        id <= 0 ||
        !Number.isFinite(saldo) ||
        saldo <= 0 ||
        state.guardandoAbono ||
        state.guardandoAbonoGlobal
    ) {
        return;
    }

    const tipo = state.tipoCuentaActual;
    const identidad = tipo + "-" + id;

    const permiteGlobal = tipo === "COBRAR" &&
        Number.isSafeInteger(clienteId) &&
        clienteId > 0;

    if (state.abonoCuentaIdentidad !== identidad) {
        state.abonoCuentaIdentidad = identidad;
        state.tokenAbonoCuenta = generarIdSolicitudVenta();
    }

    if (!state.tokenAbonoCuenta) {
        state.tokenAbonoCuenta = generarIdSolicitudVenta();
    }

    const plantilla = document.getElementById("tplAbonoCuenta");

    if (!plantilla || !plantilla.content.firstElementChild) {
        Swal.fire(
            "Error",
            "No se encontró el formulario de abonos.",
            "error"
        );
        return;
    }

    const contenido = plantilla.content.firstElementChild.cloneNode(true);
    const $contenido = $(contenido);

    let modo = "INDIVIDUAL";
    let cartera = null;
    let consultando = false;

    $contenido.find("#abonoModoNav")
        .toggleClass("d-none", !permiteGlobal);

    $contenido.find("#abonoDetalleGlobal")
        .addClass("d-none");

    $contenido.find("#abonoSaldoDisponible")
        .text(monedaMXN(saldo));

    $contenido.find("#abonoTextoSaldo")
        .text("Saldo del crédito seleccionado");

    $contenido.find("#abonoNotas")
        .attr("maxlength", 450);

    function pintarReparto() {
        const $filas = $contenido.find("#abonoRepartoGlobal");
        $filas.empty();

        if (!cartera || modo !== "GLOBAL") {
            return;
        }

        const monto = numeroNotaValido(
            $contenido.find("#abonoMonto").val(),
            0.01,
            99999999.99
        );

        let disponible = monto === null
            ? 0
            : Math.round(monto * 100);

        (cartera.cuentas || []).forEach(function(cuenta) {
            const saldoCuenta = Math.round(
                Number(cuenta.saldo) * 100
            );

            const aplicado = Math.min(
                Math.max(0, disponible),
                saldoCuenta
            );

            disponible -= aplicado;

            const saldoFinal = saldoCuenta - aplicado;

            const $fila = $("<tr>");

            $fila.append(
                $("<td>").text("#" + cuenta.id)
            );

            $fila.append(
                $("<td>").text(
                    String(cuenta.fecha_origen || "—").slice(0, 10) +
                    " · " +
                    (cuenta.vencimiento || "Sin vencimiento")
                )
            );

            $fila.append(
                $("<td>")
                    .addClass("text-end")
                    .text(monedaMXN(aplicado / 100))
            );

            const $saldoFinal = $("<td>")
                .addClass("text-end fw-semibold")
                .text(monedaMXN(saldoFinal / 100));

            if (saldoFinal === 0) {
                $saldoFinal.addClass("text-success");
            }

            $fila.append($saldoFinal);
            $filas.append($fila);
        });
    }

    function mostrarModo(nuevoModo) {
        if (nuevoModo === "GLOBAL" && !cartera) {
            return;
        }

        modo = nuevoModo;

        $contenido.find(".js-abono-modo").each(function() {
            const $boton = $(this);

            const activo = $boton.attr("data-modo") === modo;

            $boton
                .toggleClass("active", activo)
                .attr("aria-selected", activo ? "true" : "false");
        });

        $contenido.find("#abonoDetalleGlobal")
            .toggleClass("d-none", modo !== "GLOBAL");

        const saldoActual = modo === "GLOBAL"
            ? Number(cartera.saldo_total)
            : saldo;

        $contenido.find("#abonoSaldoDisponible")
            .text(monedaMXN(saldoActual));

        $contenido.find("#abonoTextoSaldo")
            .text(
                modo === "GLOBAL"
                    ? "Saldo pendiente total del cliente"
                    : "Saldo del crédito seleccionado"
            );

        $contenido.find("#abonoMonto").val("");

        $contenido.find("#abonoModoAviso")
            .addClass("d-none")
            .removeClass("text-danger text-secondary")
            .text("");

        const titulo = Swal.getTitle();

        if (titulo) {
            titulo.textContent = modo === "GLOBAL"
                ? "Abono global por cliente"
                : "Registrar cobro";
        }

        const confirmar = Swal.getConfirmButton();

        if (confirmar) {
            confirmar.textContent = modo === "GLOBAL"
                ? "Confirmar abono global"
                : "Confirmar cobro";
        }

        const popup = Swal.getPopup();

        if (popup) {
            popup.style.width = modo === "GLOBAL"
                ? "820px"
                : "600px";
        }

        pintarReparto();
    }

    Swal.fire({
        title: tipo === "COBRAR"
            ? "Registrar cobro"
            : "Registrar pago",

        html: contenido,
        width: "600px",
        showCancelButton: true,

        confirmButtonText: tipo === "COBRAR"
            ? "Confirmar cobro"
            : "Confirmar pago",

        cancelButtonText: "Cancelar",
        confirmButtonColor: "#086b47",

        didOpen: function() {
            prepararFechasAdmin(Swal.getHtmlContainer());

            $contenido.find("#abonoMetodo").trigger("change");

            $contenido.on("input", "#abonoMonto", function() {
                pintarReparto();
            });

            // Cambiar entre cobro individual y global.
            $contenido.on("click", ".js-abono-modo", function() {
                const seleccionado = $(this).attr("data-modo");

                if (seleccionado === "INDIVIDUAL") {
                    mostrarModo("INDIVIDUAL");
                    return;
                }

                if (
                    seleccionado !== "GLOBAL" ||
                    !permiteGlobal ||
                    consultando
                ) {
                    return;
                }

                // Si la cartera ya fue consultada, reutilizarla.
                if (cartera) {
                    mostrarModo("GLOBAL");
                    return;
                }

                consultando = true;

                $contenido.find("#abonoModoAviso")
                    .removeClass("d-none text-danger")
                    .addClass("text-secondary")
                    .text("Consultando los créditos del cliente...");

                $.ajax({
                    url: "php/index.php",
                    type: "POST",
                    dataType: "json",
                    data: {
                        action: "getAbonoGlobalCliente",
                        cliente_id: clienteId
                    }
                }).done(function(respuesta) {
                    if (!document.body.contains(contenido)) {
                        return;
                    }

                    if (
                        !respuesta ||
                        respuesta.status !== "ok" ||
                        !respuesta.results ||
                        !Array.isArray(respuesta.results.cuentas) ||
                        !respuesta.results.cuentas.length
                    ) {
                        $contenido.find("#abonoModoAviso")
                            .removeClass("d-none text-secondary")
                            .addClass("text-danger")
                            .text(
                                respuesta && respuesta.answer ||
                                "No se pudo consultar la cartera."
                            );
                        return;
                    }

                    cartera = respuesta.results;

                    const total = Number(cartera.saldo_total);

                    if (!Number.isFinite(total) || total <= 0) {
                        cartera = null;

                        $contenido.find("#abonoModoAviso")
                            .removeClass("d-none text-secondary")
                            .addClass("text-danger")
                            .text("El cliente no tiene saldo pendiente.");

                        return;
                    }

                    if (
                        state.clienteAbonoGlobal !== clienteId ||
                        !state.tokenAbonoGlobal
                    ) {
                        state.clienteAbonoGlobal = clienteId;
                        state.tokenAbonoGlobal = generarIdSolicitudVenta();
                    }

                    mostrarModo("GLOBAL");

                }).fail(function(xhr) {
                    if (!document.body.contains(contenido)) {
                        return;
                    }

                    $contenido.find("#abonoModoAviso")
                        .removeClass("d-none text-secondary")
                        .addClass("text-danger")
                        .text(
                            xhr.responseJSON &&
                            xhr.responseJSON.answer ||
                            "No se pudieron consultar los créditos."
                        );

                }).always(function() {
                    consultando = false;
                });
            });

            // Consultar cajas con turno abierto.
            $.ajax({
                url: "php/index.php",
                type: "POST",
                dataType: "json",
                data: {
                    action: "getCajasVenta"
                }
            }).done(function(respuesta) {
                if (!document.body.contains(contenido)) {
                    return;
                }

                const $caja = $contenido.find("#abonoCaja");

                $caja.empty().append(
                    $("<option>", {
                        value: "",
                        text: "Selecciona una caja abierta"
                    })
                );

                if (!respuesta || respuesta.status !== "ok") {
                    return;
                }

                (respuesta.results || []).forEach(function(caja) {
                    $caja.append(
                        $("<option>")
                            .val(caja.id)
                            .text(caja.name + " · #" + caja.id)
                    );
                });

            }).fail(function() {
                if (!document.body.contains(contenido)) {
                    return;
                }

                $contenido.find("#abonoCaja").html(
                    '<option value="">No se pudieron consultar las cajas</option>'
                );
            });
        },

        preConfirm: function() {
            if (consultando) {
                Swal.showValidationMessage(
                    "Espera a que termine la consulta de cartera."
                );
                return false;
            }

            if (modo === "GLOBAL" && !cartera) {
                Swal.showValidationMessage(
                    "Primero debes consultar la deuda del cliente."
                );
                return false;
            }

            const monto = $contenido.find("#abonoMonto").val();
            const metodo = $contenido.find("#abonoMetodo").val();
            const cajaId = $contenido.find("#abonoCaja").val();

            const referencia = String(
                $contenido.find("#abonoReferencia").val() || ""
            ).trim();

            const notas = String(
                $contenido.find("#abonoNotas").val() || ""
            ).trim();

            const cantidad = numeroNotaValido(
                monto,
                0.01,
                99999999.99
            );

            const limiteCentavos = modo === "GLOBAL"
                ? Math.round(Number(cartera.saldo_total) * 100)
                : Math.round(saldo * 100);

            if (
                cantidad === null ||
                Math.round(cantidad * 100) > limiteCentavos
            ) {
                Swal.showValidationMessage(
                    "El importe debe ser mayor que cero " +
                    "y no superar el saldo disponible."
                );
                return false;
            }

            if (!["EFECTIVO", "TRANSFERENCIA"].includes(metodo)) {
                Swal.showValidationMessage(
                    "Selecciona un método de cobro válido."
                );
                return false;
            }

            if (metodo === "EFECTIVO" && !cajaId) {
                Swal.showValidationMessage(
                    "Selecciona una caja con turno abierto."
                );
                return false;
            }

            if (metodo === "TRANSFERENCIA" && !referencia) {
                Swal.showValidationMessage(
                    "Captura la referencia bancaria."
                );
                return false;
            }

            const global = modo === "GLOBAL";

            const datos = {
                action: global
                    ? "registrarAbonoGlobalCliente"
                    : "registrarAbonoCuenta",

                solicitud_id: global
                    ? state.tokenAbonoGlobal
                    : state.tokenAbonoCuenta,

                monto: monto,
                metodo: metodo,

                caja_id: metodo === "EFECTIVO"
                    ? cajaId
                    : "",

                referencia: metodo === "TRANSFERENCIA"
                    ? referencia
                    : "",

                notas: notas,

                fecha_operacion: window.CSM_ES_ADMIN
                    ? $contenido.find("#abonoFechaOperacion").val()
                    : ""
            };

            if (global) {
                datos.cliente_id = clienteId;
                datos.firma = cartera.firma;
            } else {
                datos.tipo = tipo;
                datos.id = id;
            }

            return datos;
        }
    }).then(function(confirmacion) {
        if (
            !confirmacion.isConfirmed ||
            !confirmacion.value ||
            state.guardandoAbono ||
            state.guardandoAbonoGlobal
        ) {
            return;
        }

        const datos = confirmacion.value;

        const global = datos.action ===
            "registrarAbonoGlobalCliente";

        if (global) {
            state.guardandoAbonoGlobal = true;
        } else {
            state.guardandoAbono = true;
        }

        $.ajax({
            url: "php/index.php",
            type: "POST",
            dataType: "json",
            data: datos
        }).done(function(respuesta) {
            if (!respuesta || respuesta.status !== "ok") {
                Swal.fire(
                    "No se registró el movimiento",
                    respuesta && respuesta.answer ||
                        "No fue posible confirmar el cobro.",
                    "warning"
                );
                return;
            }

            if (global) {
                state.tokenAbonoGlobal = null;
                state.clienteAbonoGlobal = null;
            } else {
                state.tokenAbonoCuenta = null;
                state.abonoCuentaIdentidad = "";
            }

            if (
                state.moduloActual === "cuentas" &&
                state.tipoCuentaActual === tipo
            ) {
                consultarVistaCuentas();

                if (
                    typeof cargarPillsClientesCuentas === "function"
                ) {
                    cargarPillsClientesCuentas();
                }
            }

            const duplicado = !!(
                respuesta.results &&
                respuesta.results.duplicado
            );

            const resultado = respuesta.results || {};

            const saldoFinal = global
                ? resultado.saldo_total
                : resultado.saldo;

            Swal.fire({
                icon: "success",

                title: duplicado
                    ? "Operación ya registrada"
                    : global
                        ? "Abono global registrado"
                        : tipo === "COBRAR"
                            ? "Cobro registrado"
                            : "Pago registrado",

                text: duplicado
                    ? "Este movimiento ya estaba registrado " +
                      "y no se duplicó."
                    : "Saldo pendiente: " + monedaMXN(saldoFinal),

                confirmButtonColor: "#086b47"
            });

        }).fail(function(xhr) {
            Swal.fire({
                icon: "error",
                title: "No se pudo confirmar",
                text: xhr.responseJSON &&
                    xhr.responseJSON.answer ||
                    "No se pudo comprobar el resultado. " +
                    "Conserva el identificador de la solicitud " +
                    "y verifica el movimiento antes de reintentarlo.",
                confirmButtonColor: "#086b47"
            });

        }).always(function() {
            if (global) {
                state.guardandoAbonoGlobal = false;
            } else {
                state.guardandoAbono = false;
            }
        });
    });
}



function abrirAbonoGlobalCliente(clienteId) {
    if (
        !Number.isSafeInteger(clienteId) ||
        clienteId <= 0 ||
        state.guardandoAbonoGlobal
    ) {
        return;
    }

    $.ajax({
        url: "php/index.php",
        type: "POST",
        dataType: "json",
        data: {
            action: "getAbonoGlobalCliente",
            cliente_id: clienteId
        }
    }).done(function(r) {
        if (!r || r.status !== "ok") {
            return Swal.fire(
                "Aviso",
                r && r.answer ||
                    "No se pudo consultar la cartera.",
                "warning"
            );
        }

        const datos = r.results;
        const cuentas = datos.cuentas || [];

        const totalCentavos = Math.round(
            Number(datos.saldo_total) * 100
        );

        if (!cuentas.length || totalCentavos <= 0) {
            return Swal.fire(
                "Sin adeudos",
                "El cliente no tiene créditos pendientes.",
                "info"
            );
        }

        if (
            state.clienteAbonoGlobal !== clienteId ||
            !state.tokenAbonoGlobal
        ) {
            state.clienteAbonoGlobal = clienteId;
            state.tokenAbonoGlobal = generarIdSolicitudVenta();
        }

        const tpl = document.getElementById("tplAbonoCuenta");

        if (!tpl) {
            return;
        }

        const contenido = tpl.content.firstElementChild
            .cloneNode(true);

        const $contenido = $(contenido);

        $contenido.find("#abonoSaldoDisponible")
            .text(monedaMXN(datos.saldo_total));

        $contenido.prepend(
            $("<p>").addClass("fw-semibold mb-2")
                .text(datos.nombre)
        );

        $contenido.append(
            $("<p>")
                .addClass("small text-secondary mt-3 mb-2")
                .text(
                    "El abono se distribuye primero en créditos " +
                    "vencidos, después por vencimiento y finalmente " +
                    "por antigüedad."
                )
        );

        const $tabla = $("<table>")
            .addClass("table table-sm table-hover small");

        $tabla.append(
            "<thead><tr>" +
                "<th>Crédito</th>" +
                "<th>Origen / vencimiento</th>" +
                "<th class='text-end'>Abono</th>" +
                "<th class='text-end'>Saldo nuevo</th>" +
            "</tr></thead>"
        );

        const $filas = $("<tbody>");
        $tabla.append($filas);

        $contenido.append(
            $("<div>")
                .addClass("table-responsive")
                .append($tabla)
        );

        function pintarReparto() {
            const valor = numeroNotaValido(
                $("#abonoMonto").val(),
                0.01,
                99999999.99
            );

            let disponible = valor === null
                ? 0
                : Math.round(valor * 100);

            $filas.empty();

            cuentas.forEach(function(c) {
                const saldo = Math.round(
                    Number(c.saldo) * 100
                );

                const aplicado = Math.min(
                    disponible,
                    saldo
                );

                disponible -= aplicado;

                const $fila = $("<tr>");

                $fila.append(
                    $("<td>").text("#" + c.id)
                );

                $fila.append(
                    $("<td>").text(
                        (c.fecha_origen || "—").slice(0, 10) +
                        " / " +
                        (c.vencimiento || "Sin fecha")
                    )
                );

                $fila.append(
                    $("<td>")
                        .addClass("text-end")
                        .text(monedaMXN(aplicado / 100))
                );

                $fila.append(
                    $("<td>")
                        .addClass("text-end fw-semibold")
                        .text(
                            monedaMXN(
                                (saldo - aplicado) / 100
                            )
                        )
                );

                $filas.append($fila);
            });
        }

        Swal.fire({
            title: "Abono global por cliente",
            html: contenido,
            width: "820px",
            showCancelButton: true,
            confirmButtonText: "Confirmar cobro global",
            cancelButtonText: "Cancelar",
            confirmButtonColor: "#086b47",

            didOpen: function() {
                prepararFechasAdmin(
                    Swal.getHtmlContainer()
                );

                $("#abonoMonto")
                    .on("input", pintarReparto)
                    .trigger("input");

                $.ajax({
                    url: "php/index.php",
                    type: "POST",
                    dataType: "json",
                    data: {
                        action: "getCajasVenta"
                    }
                }).done(function(rCajas) {
                    const $caja = $("#abonoCaja")
                        .empty()
                        .append(
                            $("<option>", {
                                value: "",
                                text: "Selecciona una caja abierta"
                            })
                        );

                    if (
                        rCajas &&
                        rCajas.status === "ok"
                    ) {
                        (rCajas.results || []).forEach(function(c) {
                            $caja.append(
                                $("<option>")
                                    .val(c.id)
                                    .text(c.name)
                            );
                        });
                    }
                });
            },

            preConfirm: function() {
                const monto = $("#abonoMonto").val();

                const cantidad = numeroNotaValido(
                    monto,
                    0.01,
                    99999999.99
                );

                const metodo = $("#abonoMetodo").val();
                const cajaId = $("#abonoCaja").val();

                const referencia = $("#abonoReferencia")
                    .val()
                    .trim();

                if (
                    cantidad === null ||
                    Math.round(cantidad * 100) > totalCentavos
                ) {
                    Swal.showValidationMessage(
                        "El abono debe ser mayor que cero " +
                        "y no superar la deuda."
                    );
                    return false;
                }

                if (
                    metodo === "EFECTIVO" &&
                    !cajaId
                ) {
                    Swal.showValidationMessage(
                        "Selecciona una caja con turno abierto."
                    );
                    return false;
                }

                if (
                    metodo === "TRANSFERENCIA" &&
                    !referencia
                ) {
                    Swal.showValidationMessage(
                        "Captura la referencia bancaria."
                    );
                    return false;
                }

                return {
                    action: "registrarAbonoGlobalCliente",
                    cliente_id: clienteId,
                    solicitud_id: state.tokenAbonoGlobal,
                    firma: datos.firma,
                    monto: monto,
                    metodo: metodo,
                    caja_id: metodo === "EFECTIVO"
                        ? cajaId
                        : "",
                    referencia: metodo === "TRANSFERENCIA"
                        ? referencia
                        : "",
                    notas: $("#abonoNotas").val().trim(),
                    fecha_operacion: window.CSM_ES_ADMIN
                        ? $("#abonoFechaOperacion").val()
                        : ""
                };
            }
        }).then(function(c) {
            if (
                !c.isConfirmed ||
                !c.value ||
                state.guardandoAbonoGlobal
            ) {
                return;
            }

            state.guardandoAbonoGlobal = true;

            $.ajax({
                url: "php/index.php",
                type: "POST",
                dataType: "json",
                data: c.value
            }).done(function(res) {
                if (!res || res.status !== "ok") {
                    return Swal.fire(
                        "Aviso",
                        res && res.answer ||
                            "No se pudo registrar el cobro.",
                        "warning"
                    );
                }

                state.tokenAbonoGlobal = null;
                state.clienteAbonoGlobal = null;

                if (state.moduloActual === "cuentas") {
                    consultarVistaCuentas();
                }

                const detalle = res.results || {};

                const texto = detalle.duplicado
                    ? "Este cobro ya estaba registrado " +
                      "y no se duplicó."
                    : "Créditos abonados: " +
                      (detalle.aplicaciones || []).length +
                      " · Saldo restante: " +
                      monedaMXN(detalle.saldo_total);

                Swal.fire(
                    "Cobro confirmado",
                    texto,
                    "success"
                );

            }).fail(function(xhr) {
                Swal.fire(
                    "No se confirmó",
                    xhr.responseJSON &&
                    xhr.responseJSON.answer ||
                    "Reintenta con el mismo identificador " +
                    "para evitar duplicados.",
                    "error"
                );

            }).always(function() {
                state.guardandoAbonoGlobal = false;
            });
        });

    }).fail(function(xhr) {
        Swal.fire(
            "Error",
            xhr.responseJSON &&
            xhr.responseJSON.answer ||
                "No se pudo consultar el saldo del cliente.",
            "error"
        );
    });
}



function mostrarConcentradoCxc(id) {
    if (!Number.isInteger(id) || id<=0) return;

    Swal.fire({
        title:'Concentrado de cuentas por cobrar',
        html:`
            <div class="text-start">
                <p class="small text-secondary mb-3">Selecciona las cuentas que deseas incluir en el documento.</p>
                <label class="border rounded-3 p-3 d-block mb-2">
                    <input type="radio" name="scopeCxc" value="0" class="form-check-input me-2" checked>
                    <strong>Solo este crédito</strong>
                    <small class="d-block ms-4 text-secondary">Reporte individual del saldo pendiente.</small>
                </label>
                <label class="border rounded-3 p-3 d-block">
                    <input type="radio" name="scopeCxc" value="1" class="form-check-input me-2">
                    <strong>Concentrado completo del cliente</strong>
                    <small class="d-block ms-4 text-secondary">Incluye todas sus cuentas pendientes registradas.</small>
                </label>

            </div>`,
        width:'570px',
        showCancelButton:true,
        confirmButtonText:'Generar PDF',
        cancelButtonText:'Cancelar',
        confirmButtonColor:'#086b47',
        preConfirm:function(){
            return document.querySelector('input[name="scopeCxc"]:checked').value;
        }
    }).then(function(resultado){
        if (!resultado.isConfirmed) return;

        Swal.fire({
            title:'Generando concentrado',
            text:'Preparando las notas pendientes...',
            allowOutsideClick:false,
            allowEscapeKey:false,
            showConfirmButton:false,
            didOpen:function(){Swal.showLoading();}
        });

        $.ajax({
            type:'POST',
            url:'php/index.php',
            dataType:'json',
            data:{
                action:'generarConcentradoCxc',
                id:id,
                agrupar:resultado.value
            }
        }).done(function(r){
            if (!r || r.status!=='ok') {
                return Swal.fire('Aviso',r && r.answer || 'No se pudo generar el reporte.','warning');
            }

            const a=r.results||{};
            if (!a.archivo) {
                return Swal.fire('Error','No se recibió el archivo PDF.','error');
            }

            const carpeta=new URL('pdf_generados/cuentas_cobrar/',window.location.href);
            const url=new URL(a.archivo,window.location.href);

            if (url.origin!==carpeta.origin || !url.pathname.startsWith(carpeta.pathname)) {
                return Swal.fire('Error','La ruta del PDF no es válida.','error');
            }

            const $contenido=$('<div class="text-center"></div>');
            $contenido.append(
                $('<p class="mb-3"></p>').text(
                    a.cuentas+' cuenta(s) pendientes · '+monedaMXN(a.pendiente)
                )
            );

            $contenido.append(
                $('<a class="btn btn-success d-block mb-2" target="_blank" rel="noopener noreferrer"></a>')
                    .attr('href',url.href)
                    .text('Ver e imprimir concentrado')
            );

            $contenido.append(
                $('<a class="btn btn-outline-success d-block"></a>')
                    .attr({href:url.href,download:a.nombre})
                    .text('Descargar PDF')
            );

            Swal.fire({
                icon:'success',
                title:'Concentrado listo',
                html:$contenido[0],
                confirmButtonText:'Cerrar',
                confirmButtonColor:'#086b47'
            });
        }).fail(function(xhr){
            Swal.fire(
                'Error',
                xhr.responseJSON && xhr.responseJSON.answer || 'No se pudo generar el PDF.',
                'error'
            );
        });
    });
}



const DENOMINACIONES_CAJA = [
    {centavos:100000, nombre:"$1,000", tipo:"Billete"},
    {centavos:50000, nombre:"$500", tipo:"Billete"},
    {centavos:20000, nombre:"$200", tipo:"Billete"},
    {centavos:10000, nombre:"$100", tipo:"Billete"},
    {centavos:5000, nombre:"$50", tipo:"Billete"},
    {centavos:2000, nombre:"$20", tipo:"Billete"},
    {centavos:1000, nombre:"$10", tipo:"Moneda"},
    {centavos:500, nombre:"$5", tipo:"Moneda"},
    {centavos:200, nombre:"$2", tipo:"Moneda"},
    {centavos:100, nombre:"$1", tipo:"Moneda"},
    {centavos:50, nombre:"$0.50", tipo:"Moneda"}
];

function renderDenominacionesCaja() {
    const $contenedor = $("#denominacionesCaja").empty();

    DENOMINACIONES_CAJA.forEach(function(d) {
        const $col = $('<div class="col-6 col-md-4 col-xl-3"></div>');
        const $card = $('<div class="denom-caja-card"></div>');
        const $label = $('<label class="form-label small fw-semibold mb-2"></label>')
            .text(d.tipo + " " + d.nombre);

        const $input = $('<input type="number" class="form-control js-denominacion-caja" min="0" max="100000" step="1" inputmode="numeric" placeholder="0">')
            .attr("data-centavos", d.centavos)
            .attr("aria-label", d.tipo + " de " + d.nombre);

        const $subtotal = $('<small class="denom-subtotal"></small>').text("$0.00");

        $card.append($label, $input, $subtotal);
        $col.append($card);
        $contenedor.append($col);
    });

    actualizarDenominacionesCaja();
}

function actualizarDenominacionesCaja() {
    let total = 0;
    let valido = true;
    const desglose = {};

    $("#denominacionesCaja .js-denominacion-caja").each(function() {
        const centavos = Number($(this).attr("data-centavos"));
        const valor = this.value.trim();
        const correcto = valor === "" || (/^(0|[1-9][0-9]{0,5})$/.test(valor) && Number(valor) <= 100000);

        $(this).toggleClass("is-invalid", !correcto);

        if (!correcto) {
            valido = false;
            $(this).siblings(".denom-subtotal").text("Cantidad inválida");
            return;
        }

        const cantidad = valor === "" ? 0 : Number(valor);
        const subtotal = centavos * cantidad;

        desglose[String(centavos)] = cantidad;
        total += subtotal;

        $(this).siblings(".denom-subtotal").text(monedaMXN(subtotal / 100));
    });

    if (total > 9999999999) valido = false;

    $("#contadoCaja").val(valido ? (total / 100).toFixed(2) : "");

    const esperado = Math.round(Number($("#cajaEsperado").attr("data-valor") || 0) * 100);
    const diferencia = total - esperado;

    $("#diferenciaArqueoCaja")
        .text(valido ? monedaMXN(diferencia / 100) : "Revisa las cantidades")
        .toggleClass("text-danger", !valido || diferencia < 0)
        .toggleClass("text-success", valido && diferencia >= 0);

    return {valido:valido, total:total, desglose:desglose};
}



$(document).on("submit", "#formCierreCaja", function(e) {
    e.preventDefault();

    const arqueo = actualizarDenominacionesCaja();

    if (!arqueo.valido) {
        Swal.fire("Aviso", "Revisa las cantidades de billetes y monedas.", "warning");
        return;
    }

    if (!state.cajaId) {
        Swal.fire("Aviso", "Selecciona una caja válida.", "warning");
        return;
    }

    const contado = (arqueo.total / 100).toFixed(2);
    const esperado = Math.round(Number($("#cajaEsperado").attr("data-valor") || 0) * 100);
    const diferencia = (arqueo.total - esperado) / 100;

    operarCaja("cerrarCaja", {
        caja_id:state.cajaId,
        contado:contado,
        denominaciones:JSON.stringify(arqueo.desglose)
    }, "¿Cerrar turno? Diferencia: " + monedaMXN(diferencia));
});

function actualizarBotonNuevaVenta() {

    const venta = state.ventaNota;

    const tieneBorrador =
        venta.tipoBloqueado ||
        venta.items.some(function(item) {

            return String(item.nombre || "").trim() !== "" ||
                   String(item.codigo || "").trim() !== "" ||
                   String(item.precio || "").trim() !== "";

        }) ||
        [
            venta.cliente,
            venta.folio,
            venta.observaciones,
            venta.telefono,
            venta.direccion,
            venta.fecha_operacion,
            venta.hora_operacion
        ].some(function(valor) {

            return String(valor || "").trim() !== "";

        });

    const $boton = $(".js-nueva-venta");

    $boton.find("i").attr(
        "class",
        tieneBorrador
            ? "bi bi-pencil-square"
            : "bi bi-plus-lg"
    );

    $boton.find("span").text(
        tieneBorrador
            ? "Continuar venta"
            : "Nueva venta"
    );

}

function renderListadoVentas() {
    const tpl = document.getElementById("tplListadoVentas");
    $("#contenidoModulo").empty().append(tpl.content.cloneNode(true));
    actualizarBotonNuevaVenta();
    prepararFechasAdmin();
    $("#ventasBuscar").val(state.filtrosVentas.buscar);
    $("#ventasTipo").val(state.filtrosVentas.tipo);
    $("#ventasDesde").val(state.filtrosVentas.inicio);
    $("#ventasHasta").val(state.filtrosVentas.fin);
    consultarListadoVentas(1);
}

function actualizarAccionesNotasSeleccionadas(cantidad = null) {
    if (cantidad === null) {

        cantidad = $("#tablaListadoVentas .js-seleccionar-nota:checked").length;
    }

    const sinSeleccion = cantidad === 0;
    $("#barraAccionesNotasSeleccionadas").toggleClass("d-none", sinSeleccion);
    $("#btnAccionesNotasSeleccionadas").prop("disabled", sinSeleccion);
    $("#btnImprimirNotasSeleccionadas").prop("disabled", sinSeleccion);
    $("#cantidadNotasSeleccionadas").text(cantidad).toggleClass("d-none", sinSeleccion);
    $("#textoNotasSeleccionadas").text(cantidad === 1 ? "Imprimir nota": "Imprimir notas");
}

function consultarListadoVentas(pagina) {
    actualizarAccionesNotasSeleccionadas(0);
    const version = state.versionVista, solicitud = ++state.peticionVentas;
    const parametros = Object.assign({action:"getVentas",pagina:pagina},state.filtrosVentas);

    $("#ventasResultado").text("Consultando ventas...");
    $("#tablaListadoVentas").html('<tr><td colspan="5" class="text-center text-secondary py-5"><span class="spinner-border spinner-border-sm me-2"></span>Cargando historial...</td></tr>');
    $("#ventasPaginacion").empty();

    $.ajax({
        url:"php/index.php",type:"POST",dataType:"json",data:parametros
    }).done(function(r) {
        if (version !== state.versionVista || solicitud !== state.peticionVentas) return;

        if (!r || r.status !== "ok") {
            $("#tablaListadoVentas").html('<tr><td colspan="5" class="text-center text-danger py-4">No se pudo cargar el historial.</td></tr>');
            $("#ventasResultado").text("Consulta no disponible");
            return Swal.fire("Aviso",r && r.answer || "No fue posible consultar las ventas.","warning");
        }

        const datos = r.results, $tabla = $("#tablaListadoVentas").empty();
        $("#ventasResultado").text(datos.total + (Number(datos.total) === 1 ? " venta encontrada" : " ventas encontradas"));

        if (!datos.ventas.length) {
            $tabla.append('<tr><td colspan="5" class="text-center text-secondary py-5">No hay ventas que coincidan con la búsqueda.</td></tr>');
        }

        
datos.ventas.forEach(function(v) {
    const esNota = v.sale_kind === "NOTA";
    const cancelada = Number(v.cancelado) === 1;
    const pendiente = !cancelada && Number(v.pending_amount) > 0;
    const folio = (esNota ? v.note_folio : v.ticket_barcode) || ("#" + v.id);
    const items = Array.isArray(v.items) ? v.items : [];
    const $tr = $('<tr class="ventas-fila"></tr>');

        const entrega = v.entrega || {};

    const informacionEntrega = obtenerEstadoEntregaVenta(
        entrega.estado
    );

    const $acciones = $('<div class="ventas-acciones"></div>');
    if (esNota && !cancelada) {

    $acciones.append(

        $('<div class="form-check form-switch ventas-seleccion-nota"></div>')

            .append(

                $('<input type="checkbox" role="switch" class="form-check-input js-seleccionar-nota">')

                    .val(v.id)

                    .attr({
                        "aria-label": "Seleccionar nota " + folio,
                        "title": "Seleccionar nota " + folio
                    })
            )
    );
}
    $acciones.append($('<div class="ventas-folio"></div>').append(
        $("<span>").text((esNota ? "Nota " : "Venta ") + folio),
        $('<i class="bi bi-arrow-right"></i>')
    ));
    $acciones.append($('<span class="ventas-estado"></span>')
    .addClass(cancelada
        ? "bg-danger-subtle text-danger border"
        : pendiente ? "pendiente" : "pagada")
    .text(cancelada ? "CANCELADA" : pendiente ? "PENDIENTE" : "PAGADA"));

        // ESTADO DE ENTREGA

    if (entrega.estado && entrega.estado !== "NO_APLICA") {

        $acciones.append(

            $("<span>", {
                class: "ventas-estado-entrega " +
                    informacionEntrega.clase
            }).append(

                $("<i>", {
                    class: "bi " + informacionEntrega.icono
                }),

                $("<span>").text(informacionEntrega.texto)
            )
        );
    }


    if (v.fecha_edicion) {
    $acciones.append(
        $("<span>", {
            class: "badge rounded-pill bg-light text-secondary border mt-1",
            title: "Última edición: " + v.fecha_edicion
        }).append(
            $('<i class="bi bi-pencil-square me-1"></i>'),
            document.createTextNode("EDITADA")
        )
    );
}

if (Number(v.inventario_omitido) === 1) {

    $acciones.append(

        $("<span>", {

            class: "venta-insignia-historica mt-1",

            title:
                "Venta registrada sin modificar " +
                "las existencias del almacén."

        }).append(

            $("<i>", {
                class: "bi bi-clock-history"
            }),

            $("<span>").text(
                "HISTÓRICA"
            )

        )

    );

}
if (Number(v.inventario_estado) === 1) {
    $acciones.append(
        $("<span>", {
            class: "badge bg-warning-subtle text-warning-emphasis border mt-1",
            text: "INVENTARIO PENDIENTE"
        })
    );
}


if (!cancelada) {
    
const $menu = $('<ul class="dropdown-menu shadow-sm"></ul>');

if (esNota) {

    $menu.append(

        $("<li>").append(

            $('<button type="button" class="dropdown-item js-pdf-venta text-success fw-semibold"></button>')

                .attr("data-id", v.id)

                .append(
                    '<i class="bi bi-printer me-2"></i>',
                    document.createTextNode("Imprimir nota / PDF")
                )
        )
    );
}

// IMPRESIÓN DIRECTA

$menu.append(
    $("<li>").append(
        $('<button type="button" class="dropdown-item js-ticket-directo text-success fw-semibold"></button>')
            .attr("data-id",v.id)
            .append(
                '<i class="bi bi-printer me-2"></i>',
                document.createTextNode(
    esNota ? "Imprimir ticket" : "Impresión directa"
)
            )
    )
);

// IMPRESIÓN BLUETOOTH MEDIANTE PLUGIN

/*$menu.prepend(
    $("<li>").append(
        $('<button type="button" class="dropdown-item js-ticket-bluetooth text-success fw-semibold"></button>')
            .attr("data-id", v.id)
            .append(
                '<i class="bi bi-bluetooth me-2"></i>',
                document.createTextNode("Impresión Bluetooth")
            )
    )
);*/

// CONSERVAR GENERACIÓN DE PDF

$menu.append(
    $("<li>").append(
        $('<button type="button" class="dropdown-item js-ticket-venta"></button>')
            .attr("data-id",v.id)
            .append(
                '<i class="bi bi-file-earmark-pdf me-2"></i>',
                document.createTextNode("Obtener ticket PDF")
            )
    )
);


    // GESTIONAR ENTREGAS

    if (
        window.CSM_ES_ADMIN &&
        entrega.estado &&
        entrega.estado !== "NO_APLICA"
    ) {

        $menu.append('<li><hr class="dropdown-divider"></li>');

        $menu.append(

            $("<li>").append(

                $("<button>", {
                    type: "button",
                    class: "dropdown-item js-entregas-venta"
                })

                    .attr({
                        "data-id": v.id,
                        "data-pagina": datos.pagina
                    })

                    .append(

                        $('<i class="bi bi-truck me-2 text-success"></i>'),

                        document.createTextNode(
                            entrega.estado === "ENTREGADA"
                                ? "Consultar entregas"
                                : "Gestionar entregas"
                        )
                    )
            )
        );
    }
// EDICIÓN DE VENTAS

const formaVenta = String(v.payment_method || "").toUpperCase();

const creditoEditable = esNota &&
    formaVenta === "CREDITO" &&
    Number(v.initial_paid) === 0 &&
    Number(v.pending_amount) === Number(v.total_amount);

const contadoEditable = ["EFECTIVO", "TRANSFERENCIA"].includes(formaVenta) &&
    Number(v.pending_amount) === 0 &&
    Number(v.initial_paid) === Number(v.total_amount);

const tipoEditable = ["NOTA", "RAPIDA"].includes(v.sale_kind);

const estadoInventario = Number(v.inventario_estado);
const tienePlan = Number(v.tiene_plan_inventario) === 1;

const inventarioEditable =
    (estadoInventario === 0 && !tienePlan) ||
    (estadoInventario === 2 && tienePlan);

const sinFirma = Number(v.tiene_firma) === 0;
const puedeEditar = creditoEditable || contadoEditable;

const puedeCancelar = contadoEditable || (
    esNota && ["CREDITO","PARCIALIDADES"].includes(formaVenta)
);

if (
    window.CSM_ES_ADMIN &&
    tipoEditable &&
    inventarioEditable &&
    sinFirma &&
    entrega.tiene_entregas === false &&
    entrega.estado !== "REVISION" &&
    (puedeEditar || puedeCancelar)
) {

    $menu.append('<li><hr class="dropdown-divider"></li>');

    if (puedeEditar) {
        $menu.append(
            $("<li>").append(
                $('<button type="button" class="dropdown-item js-editar-venta"></button>')
                    .attr("data-id",v.id)
                    .append(
                        '<i class="bi bi-pencil-square me-2 text-success"></i>',
                        document.createTextNode("Editar venta")
                    )
            )
        );
    }

    if (puedeCancelar) {
        $menu.append(
            $("<li>").append(
                $('<button type="button" class="dropdown-item text-danger js-cancelar-venta"></button>')
                    .attr("data-id",v.id)
                    .append(
                        '<i class="bi bi-x-circle me-2"></i>',
                        document.createTextNode("Cancelar venta")
                    )
            )
        );
    }
}

    $acciones.append($('<div class="dropdown"></div>').append(
    $('<button class="ventas-accion-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Acciones</button>'),
    $menu
));
}

const $descripcion = $('<div class="ventas-descripcion"></div>');
    $descripcion.append($('<div class="ventas-meta"></div>').append(
        $('<span class="ventas-fecha"></span>').text(v.created_at || "Sin fecha"),
        $('<strong class="ventas-total"></strong>')
    .toggleClass("text-decoration-line-through text-secondary",cancelada)
    .text(monedaMXN(v.total_amount))
    ));

    if (items.length) {
        const $mini = $('<table class="ventas-mini-tabla"></table>');
        $mini.append('<thead><tr><th>Cant.</th><th>Concepto</th><th>Precio unit.</th></tr></thead>');
        const $cuerpo = $("<tbody></tbody>");

        items.forEach(function(item) {
            const cantidad = Number(item.quantity);
            $cuerpo.append($("<tr></tr>").append(
                //$("<td>").text(Number.isFinite(cantidad) ? cantidad.toLocaleString("es-MX", {maximumFractionDigits:2}) : "—"),

$("<td>").text(
    (Number.isFinite(cantidad)
        ? cantidad.toLocaleString("es-MX", {maximumFractionDigits:3})
        : "—") +
    (item.unidad ? " " + item.unidad : "")
),

                $("<td>").text(item.manual_name || item.manual_code || "Artículo"),
                $("<td>").text(monedaMXN(item.price))
            ));
        });
        $mini.append($cuerpo);

        if (items.length > 3) {
            const id = "detalle-venta-" + v.id;
            const $boton = $('<button type="button" class="ventas-detalles-btn" data-bs-toggle="collapse" aria-expanded="false"></button>')
                .attr({"data-bs-target":"#" + id,"aria-controls":id})
                .append(
                    $("<span>").text("Detalles · " + items.length + " artículos"),
                    '<i class="bi bi-chevron-down"></i>'
                );

            $descripcion.append(
                $boton,
                $('<div class="collapse"></div>').attr("id", id).append($mini)
            );
        } else {
            $descripcion.append($mini);
        }
    } else {
        $descripcion.append('<p class="small text-secondary mb-0">Sin artículos registrados</p>');
    }

    const $pago = $('<div class="ventas-pago"></div>');
    const esCreditoPago = [
    "CREDITO",
    "PARCIALIDADES"
].includes(v.payment_method);

const medioReal =
    FORMAS_PAGO_VENTA[v.metodo_pago] ||
    FORMAS_PAGO_VENTA[v.payment_method] ||
    "Por definir";

const descripcionPago = esCreditoPago
    ? "A crédito · " + medioReal
    : medioReal;

$pago.append(
    $('<span class="ventas-metodo"></span>')
        .text(descripcionPago)
);
    $pago.append($('<span class="ventas-pendiente"></span>')
    .addClass(cancelada ? "bg-light text-secondary"
        : pendiente ? "con-saldo" : "sin-saldo")
    .text(cancelada ? "Sin adeudo por cancelación"
        : pendiente ? "Pendiente: "+monedaMXN(v.pending_amount)
        : "Sin saldo pendiente"));

    $tr.append($('<td class="ventas-celda-acciones"></td>').append($acciones));
    $tr.append($('<td class="ventas-celda-descripcion"></td>').append($descripcion));
    $tr.append($('<td class="ventas-celda-pago"></td>').append($pago));
    $tr.append($('<td class="ventas-celda-vendedor"></td>').text(esNota ? (v.seller_name || "—") : "Mostrador"));
    $tr.append($('<td class="ventas-celda-cliente"></td>').text(esNota ? (v.client_name || "—") : "Mostrador"));
    $tabla.append($tr);
});


        const $pag = $("#ventasPaginacion").empty();

        if (Number(datos.paginas) > 1) {
            $pag.append($('<button type="button" class="btn btn-outline-secondary btn-sm js-pagina-ventas">Anterior</button>')
                .attr("data-pagina",Number(datos.pagina)-1)
                .prop("disabled",Number(datos.pagina)<=1));

            $pag.append($('<span class="small text-secondary px-2"></span>')
                .text("Página " + datos.pagina + " de " + datos.paginas));

            $pag.append($('<button type="button" class="btn btn-outline-secondary btn-sm js-pagina-ventas">Siguiente</button>')
                .attr("data-pagina",Number(datos.pagina)+1)
                .prop("disabled",Number(datos.pagina)>=Number(datos.paginas)));
        }

    }).fail(function(xhr) {
        if (version !== state.versionVista || solicitud !== state.peticionVentas) return;

        $("#ventasResultado").text("No se pudo consultar el historial");
        $("#tablaListadoVentas").html('<tr><td colspan="5" class="text-center text-danger py-4">Error al consultar las ventas.</td></tr>');
        Swal.fire("Error",xhr.responseJSON && xhr.responseJSON.answer || "Error de conexión.","error");
    });
}

function anchoTicketVenta() {

    if (!state.anchoTicket) {

        try {
            state.anchoTicket =
                localStorage.getItem("csm_ancho_ticket") || "80";
        } catch (error) {
            state.anchoTicket = "80";
        }
    }

    return state.anchoTicket === "58" ? "58" : "80";
}

function cambiarAnchoTicketVenta(ancho) {

    state.anchoTicket = String(ancho) === "58" ? "58" : "80";

    try {
        localStorage.setItem(
            "csm_ancho_ticket",state.anchoTicket
        );
    } catch (error) {}

    $("#ventaPreviewTicket").toggleClass(
        "ticket-58",state.anchoTicket === "58"
    );
}


/* ==========================================
   CONFIGURACIÓN DE IMPRESORAS
========================================== */

let dispositivoTicket = null;

function claveConfigTicket() {

    return "csm_impresion_ticket_v2_" +
        String(window.CSM_CORP_ID || "");

}

function configuracionTicketValida(c) {

    return Boolean(
        c &&
        ["SERIAL", "USB", "LOCAL"].includes(c.modo) &&
        [58, 80].includes(c.ancho) &&
        (
            c.ancho === 58
                ? [24, 32]
                : [32, 42, 48]
        ).includes(c.columnas) &&
        [1, 2, 3, 4, 5].includes(c.copias) &&
        ["NINGUNO", "PARCIAL", "COMPLETO"].includes(c.corte) &&
        typeof c.logo === "boolean" &&
        [0, 1, 2].includes(c.algoritmo) &&
        (c.modo === "LOCAL" || c.algoritmo === 0) &&
        Number.isInteger(c.avance) &&
        c.avance >= 0 &&
        c.avance <= 8 &&
        [9600, 19200, 38400, 57600, 115200].includes(c.velocidad) &&
        (c.firma == null || typeof c.firma === "string") &&
        (
            c.modo !== "LOCAL" ||
            (
                typeof c.impresora === "string" &&
                c.impresora.trim() !== ""
            )
        )
    );

}

function obtenerConfiguracionTicket() {

    try {

        const c = JSON.parse(
            localStorage.getItem(claveConfigTicket()) || "null"
        );

        return configuracionTicketValida(c)
            ? c
            : null;

    } catch (error) {

        return null;

    }

}

// RECUPERAR IMPRESORA DE LA SESIÓN

async function dispositivoTicketActual(config) {

    if (!config || config.modo === "LOCAL") {

        return null;

    }

    const clave = claveConfigTicket();

    if (
        dispositivoTicket &&
        dispositivoTicket.clave === clave &&
        dispositivoTicket.modo === config.modo &&
        ImpresoraDirecta.firma(dispositivoTicket) ===
            (config.firma ?? null) &&
        dispositivoTicket.equipo.connected !== false
    ) {

        return dispositivoTicket;

    }

    const recuperado = await ImpresoraDirecta.recuperar(
        config
    );

    if (
        !recuperado ||
        clave !== claveConfigTicket()
    ) {

        return null;

    }

    dispositivoTicket = {
        ...recuperado,
        clave
    };

    return dispositivoTicket;

}

// ENVIAR AL CONTROLADOR CORRESPONDIENTE

async function enviarTrabajoTicket(config, trabajo, dispositivo) {

    if (!configuracionTicketValida(config)) {

        throw new Error(
            "La configuración de impresión no es válida."
        );

    }

    const enviar = () => config.modo === "LOCAL"
        ? trabajo.imprimirEnImpresora(config.impresora)
        : ImpresoraDirecta.imprimir(
            dispositivo,
            trabajo.operaciones,
            config
        );

    // EVITAR IMPRESIONES SIMULTÁNEAS ENTRE PESTAÑAS

    if (navigator.locks) {

        return navigator.locks.request(
            "csm-ticket-impresion",
            {ifAvailable: true},
            async function(lock) {

                if (!lock) {

                    throw new Error(
                        "Otra pestaña está realizando una impresión."
                    );

                }

                return enviar();

            }
        );

    }

    return enviar();

} 

async function configurarImpresionTicket() {

    if (
        state.imprimiendoTicket ||
        state.configurandoImpresora
    ) return;

    state.configurandoImpresora = true;

    const anterior = obtenerConfiguracionTicket();
    const clave = claveConfigTicket();

    let dispositivo = null;
    let impresoras = [];
    let ocupado = false;

    // DETECTAR SISTEMA OPERATIVO

    const ua = navigator.userAgent || "";

    const plataforma =
        navigator.userAgentData?.platform ||
        navigator.platform ||
        "";

    const actual =
        /iPhone|iPad|iPod/i.test(ua) ||
        (/Mac/i.test(plataforma) && navigator.maxTouchPoints > 1)
            ? "IOS"
            : /Android/i.test(ua + " " + plataforma)
                ? "ANDROID"
                : /Win/i.test(plataforma)
                    ? "WINDOWS"
                    : /Mac/i.test(plataforma)
                        ? "MAC"
                        : /Linux/i.test(plataforma)
                            ? "LINUX"
                            : "OTRO";

    const sistemas = {
        WINDOWS: ["Windows", "windows"],
        MAC: ["macOS", "apple"],
        ANDROID: ["Android", "android2"],
        IOS: ["iOS", "phone"],
        LINUX: ["Linux", "pc-display"],
        OTRO: ["Otro", "laptop"]
    };

    const permitidos = {
        WINDOWS: ["LOCAL", "SERIAL", "USB"],
        MAC: ["SERIAL", "USB"],
        ANDROID: ["USB", "LOCAL"],
        IOS: [],
        LINUX: ["SERIAL", "USB", "LOCAL"],
        OTRO: ["SERIAL", "USB"]
    };

    const modos = {
        SERIAL: [
            "Serial / Bluetooth",
            "plug",
            "Sin servicio local · SPP"
        ],
        USB: [
            "USB directo",
            "usb-symbol",
            "Requiere un controlador USB compatible"
        ],
                LOCAL: [
            actual === "WINDOWS"
                ? "SM Corp Print"
                : "Servicio local",
            "hdd-network",
            actual === "WINDOWS"
                ? "Impresión directa · Impresoras instaladas en Windows"
                : "Requiere aplicación instalada"
        ]
    };

    let sistema = actual;

    // GENERAR TARJETAS SELECCIONABLES

    function tarjetas(grupo, datos) {

        return Object.entries(datos).map(([valor, d]) => `
            <div class="csm-opcion" data-opcion="${valor}">

                <input type="radio"
                       class="btn-check"
                       name="${grupo}"
                       id="${grupo}_${valor}"
                       value="${valor}"
                       autocomplete="off">

                <label class="csm-tarjeta"
                       for="${grupo}_${valor}">

                    <i class="bi bi-${d[1]}"
                       aria-hidden="true"></i>

                    <span>
                        <strong>${d[0]}</strong>
                        ${d[2] ? `<small>${d[2]}</small>` : ""}
                    </span>

                </label>

            </div>
        `).join("");

    }

    const elegir = nombre =>
        $("input[name='" + nombre + "']:checked").val() || "";

    // VALIDAR COMPATIBILIDAD DEL NAVEGADOR

    function disponible(modo) {

        return sistema === actual &&
            (permitidos[sistema] || []).includes(modo) &&
            window.isSecureContext &&
            (
                modo === "LOCAL" ||
                ImpresoraDirecta.disponible(modo)
            );

    }

    function vinculada() {

        const modo = elegir("csmModo");

        if (!disponible(modo)) return false;

        return modo === "LOCAL"
            ? impresoras.some(
                i => i.id === $("#csmImpresoraLocal").val()
            )
            : dispositivo?.modo === modo &&
                dispositivo.equipo.connected !== false;

    }

    // ACTUALIZAR ESTADO DE LOS BOTONES

    function actualizarControles() {

        const modo = elegir("csmModo");

        $("input[name='csmModo']").each(function() {

            this.disabled =
                ocupado || !disponible(this.value);

        });

        $("#csmBuscar").prop(
            "disabled",
            ocupado || !disponible(modo)
        );

        $("#csmPrueba").prop(
            "disabled",
            ocupado || !vinculada()
        );

        Swal.getConfirmButton().disabled =
            ocupado || !vinculada();

        Swal.getCancelButton().disabled = ocupado;

    }

    function bloquear(valor) {

        ocupado = valor;

        $(Swal.getHtmlContainer())
            .find("select, input, button")
            .prop("disabled", valor);

        actualizarControles();

    }

    // OBTENER PREFERENCIAS DEL FORMULARIO

    function leerFormulario() {

        const modo = elegir("csmModo");

        if (!vinculada()) {

            throw new Error(
                "Selecciona una impresora compatible."
            );

        }

        const c = {

            modo,

            firma: modo === "LOCAL"
                ? null
                : ImpresoraDirecta.firma(dispositivo),

            impresora: modo === "LOCAL"
                ? String($("#csmImpresoraLocal").val() || "")
                : "",

            ancho: Number(elegir("csmAncho")),
            columnas: Number($("#csmColumnas").val()),
            copias: Number($("#csmCopias").val()),
            corte: $("#csmCorte").val(),
            logo: $("#csmLogo").is(":checked"),
            avance: Number($("#csmAvance").val()),
            velocidad: Number($("#csmVelocidad").val()),

                        algoritmo: modo === "LOCAL" && actual !== "WINDOWS"
                ? Number($("#csmAlgoritmo").val())
                : 0

        };

        if (
            !configuracionTicketValida(c) ||
            $("#csmAvance").val() === ""
        ) {

            throw new Error(
                "Verifica las preferencias de impresión."
            );

        }

        return c;

    }

    // AJUSTAR COLUMNAS SEGÚN EL PAPEL

    function columnas(preferencia) {

        const valores = elegir("csmAncho") === "58"
            ? [24, 32]
            : [32, 42, 48];

        const $lista = $("#csmColumnas").empty();

        valores.forEach(function(n) {

            $lista.append(new Option(n, n));

        });

        $lista.val(String(
            valores.includes(preferencia)
                ? preferencia
                : valores[valores.length - 1]
        ));

    }

    // ACTUALIZAR MÉTODO DE CONEXIÓN

    function actualizarModo() {

        const modo = elegir("csmModo");

        dispositivo =
            dispositivo?.modo === modo &&
            sistema === actual
                ? dispositivo
                : null;

        impresoras = [];

        $("#csmImpresoraLocal")
            .empty()
            .addClass("d-none");

        $("#csmVelocidadBox").toggleClass(
            "d-none",
            modo !== "SERIAL"
        );

                $("#csmAlgoritmoBox").toggleClass(
            "d-none",
            modo !== "LOCAL" || actual === "WINDOWS"
        );

        $("#csmDescarga").toggleClass(
            "d-none",
            modo !== "LOCAL"
        );

                        $("#csmEstado").text(

            sistema !== actual
                ? "Abre SM Corp desde el equipo seleccionado."

                : sistema === "IOS"
                    ? "En iPhone y iPad utiliza la opción PDF."

                    : !disponible(modo)
                        ? "No hay una conexión compatible en este navegador."

                        : modo === "LOCAL"
                            ? (
                                actual === "WINDOWS"
                                    ? "Abre SM Corp Print y selecciona tu impresora de Windows."
                                    : "Ejecuta el servicio local y selecciona tu impresora instalada."
                            )

                            : dispositivo
                                ? "Dispositivo autorizado. Realiza una prueba."
                                : "Conecta y enciende la impresora antes de seleccionarla."

        );

        $("#csmPreferencias, #csmBuscar").toggleClass(
            "d-none",
            !disponible(modo)
        );

        actualizarControles();

    }

    // ACTUALIZAR SISTEMA OPERATIVO

    function actualizarSistema(preferencia) {

        sistema = elegir("csmSistema");

        $("#csmModos .csm-opcion").each(function() {

            const mostrar = permitidos[sistema].includes(
                $(this).attr("data-opcion")
            );

            $(this).toggleClass("d-none", !mostrar);

        });

        $("#csmModos").toggleClass(
            "d-none",
            !permitidos[sistema].length
        );

        const opciones = permitidos[sistema].filter(disponible);

        const modo = opciones.includes(preferencia)
            ? preferencia
            : opciones[0];

        $("input[name='csmModo']").prop("checked", false);

        if (modo) {

            $("#csmModo_" + modo).prop("checked", true);

        }

        actualizarModo();

    }

    try {

        dispositivo = anterior
            ? await dispositivoTicketActual(anterior)
            : null;

        let errorConexionUSB = "";

        if (dispositivo?.modo === "USB") {

            try {

                await ImpresoraDirecta.comprobarUSB(
                    dispositivo.equipo
                );

            } catch (error) {

                dispositivo = null;

                errorConexionUSB = error.message ||
                    "No se pudo abrir la impresora USB.";

            }

        }

        const preferenciaInicial =
            actual === "WINDOWS" &&
            anterior?.modo === "USB" &&
            !dispositivo

                ? "LOCAL"

                : anterior?.modo;

        const equipos = Object.fromEntries(
            Object.entries(sistemas).filter(([id]) =>
                ["WINDOWS", "MAC", "ANDROID", "IOS", actual].includes(id)
            )
        );

        const r = await Swal.fire({

            title: "Impresora de tickets",

            width: "600px",

            customClass: {
                popup: "csm-printer-popup"
            },

            html: `
                <div class="csm-printer text-start">

                    <fieldset class="mb-3">

                        <legend>Sistema operativo</legend>

                        <div class="csm-sistemas">
                            ${tarjetas("csmSistema", equipos)}
                        </div>

                    </fieldset>

                    <fieldset id="csmModos" class="mb-3">

                        <legend>Tipo de conexión</legend>

                        <div class="csm-modos">
                            ${tarjetas("csmModo", modos)}
                        </div>

                    </fieldset>

                    <div id="csmEstado"
                         class="csm-estado mb-2"
                         role="status"
                         aria-live="polite">
                    </div>

                    <button type="button"
                            id="csmBuscar"
                            class="btn btn-outline-success w-100 mb-2">

                        <i class="bi bi-plug me-1"></i>
                        Seleccionar impresora

                    </button>

                    <select id="csmImpresoraLocal"
                            class="form-select d-none mb-2"
                            aria-label="Impresora del sistema">
                    </select>

                                        <div id="csmDescarga"
                         class="d-none mb-3">

                        <a href="${actual === "WINDOWS"
                                ? "recursos/SMCorpPrint-Windows.zip"
                                : "https://parzibyte.me/http-esc-pos-desktop-docs/es/guia/descargar.html"}"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="small link-success">

                            <i class="bi bi-download me-1"></i>

                            ${actual === "WINDOWS"
                                ? "Descargar SM Corp Print para Windows"
                                : "Descargar servicio compatible"}

                        </a>

                    </div>

                    <div id="csmPreferencias">

                        <fieldset class="mb-3">

                            <legend>Tamaño del papel</legend>

                            <div class="csm-papel">

                                ${tarjetas("csmAncho", {

                                    58: [
                                        "58 mm",
                                        "receipt",
                                        "Compacto"
                                    ],

                                    80: [
                                        "80 mm",
                                        "receipt-cutoff",
                                        "Ancho"
                                    ]

                                })}

                            </div>

                        </fieldset>

                        <div class="row g-3">

                            <div class="col-6">

                                <label for="csmCopias"
                                       class="form-label">
                                    Copias por venta
                                </label>

                                <select id="csmCopias"
                                        class="form-select">

                                    ${[1, 2, 3, 4, 5].map(n => `
                                        <option value="${n}">
                                            ${n} ${n === 1 ? "copia" : "copias"}
                                        </option>
                                    `).join("")}

                                </select>

                            </div>

                            <div class="col-6">

                                <label for="csmCorte"
                                       class="form-label">
                                    Corte de papel
                                </label>

                                <select id="csmCorte"
                                        class="form-select">

                                    <option value="NINGUNO">
                                        Manual
                                    </option>

                                    <option value="PARCIAL">
                                        Parcial
                                    </option>

                                    <option value="COMPLETO">
                                        Completo
                                    </option>

                                </select>

                            </div>

                            <div class="col-12">

                                <div class="form-check form-switch">

                                    <input type="checkbox"
                                           id="csmLogo"
                                           class="form-check-input">

                                    <label for="csmLogo"
                                           class="form-check-label">

                                        Incluir logotipo

                                    </label>

                                </div>

                            </div>

                        </div>

                        <details class="csm-avanzado mt-3">

                            <summary>Ajustes avanzados</summary>

                            <div class="row g-3 mt-1">

                                <div class="col-6">

                                    <label for="csmColumnas"
                                           class="form-label">
                                        Caracteres por línea
                                    </label>

                                    <select id="csmColumnas"
                                            class="form-select">
                                    </select>

                                    <small>
                                        Según el cabezal de impresión.
                                    </small>

                                </div>

                                <div class="col-6">

                                    <label for="csmAvance"
                                           class="form-label">
                                        Avance final
                                    </label>

                                    <input id="csmAvance"
                                           class="form-control"
                                           type="number"
                                           min="0"
                                           max="8"
                                           step="1">

                                    <small>
                                        Líneas en blanco para facilitar el corte.
                                    </small>

                                </div>

                                <div id="csmVelocidadBox"
                                     class="col-12">

                                    <label for="csmVelocidad"
                                           class="form-label">

                                        Velocidad serial (bps)

                                    </label>

                                    <select id="csmVelocidad"
                                            class="form-select">

                                        ${[9600, 19200, 38400, 57600, 115200]
                                            .map(n => `
                                                <option value="${n}">
                                                    ${n}
                                                </option>
                                            `).join("")}

                                    </select>

                                </div>

                                <div id="csmAlgoritmoBox"
                                     class="col-12">

                                    <label for="csmAlgoritmo"
                                           class="form-label">

                                        Compatibilidad de imágenes

                                    </label>

                                    <select id="csmAlgoritmo"
                                            class="form-select">

                                        <option value="0">Raster</option>
                                        <option value="1">Bit Image</option>
                                        <option value="2">NV Graphics</option>

                                    </select>

                                </div>

                            </div>

                        </details>

                        <button type="button"
                                id="csmPrueba"
                                class="btn btn-outline-secondary w-100 mt-3">

                            <i class="bi bi-printer me-1"></i>
                            Imprimir prueba

                        </button>

                    </div>

                </div>
            `,

            showCancelButton: true,
            confirmButtonText: "Guardar configuración",
            cancelButtonText: "Cancelar",
            confirmButtonColor: "#086b47",
            focusConfirm: false,
            allowOutsideClick: false,
            allowEscapeKey: () => !ocupado,

            didOpen: function() {

                // RECUPERAR PREFERENCIAS

                $("#csmSistema_" + actual)
                    .prop("checked", true);

                $("#csmAncho_" + (
                    anterior?.ancho || anchoTicketVenta()
                )).prop("checked", true);

                $("#csmCopias").val(
                    String(anterior?.copias || 1)
                );

                $("#csmCorte").val(
                    anterior?.corte || "NINGUNO"
                );

                $("#csmLogo").prop(
                    "checked",
                    anterior?.logo !== false
                );

                $("#csmAvance").val(
                    anterior?.avance ?? 3
                );

                $("#csmVelocidad").val(
                    String(anterior?.velocidad || 9600)
                );

                $("#csmAlgoritmo").val(
                    String(anterior?.algoritmo || 0)
                );

                columnas(anterior?.columnas);

                actualizarSistema(preferenciaInicial);

                if (errorConexionUSB) {

                    $("#csmEstado").text(errorConexionUSB);

                }

                // EVENTOS DE LAS TARJETAS

                $("input[name='csmSistema']").on(
                    "change",
                    () => actualizarSistema()
                );

                $("input[name='csmModo']").on(
                    "change",
                    actualizarModo
                );

                $("input[name='csmAncho']").on(
                    "change",
                    () => columnas()
                );

                $("#csmImpresoraLocal").on(
                    "change",
                    actualizarControles
                );

                // SELECCIONAR IMPRESORA

                $("#csmBuscar").on("click", async function() {

                    const modo = elegir("csmModo");

                    if (!disponible(modo) || ocupado) return;

                    bloquear(true);

                    Swal.resetValidationMessage();

                    try {

                        if (modo === "LOCAL") {

                            impresoras =
                                await Impresora.obtenerImpresoras();

                            const $lista = $("#csmImpresoraLocal")
                                .empty()
                                .removeClass("d-none")
                                .append(
                                    new Option(
                                        "Selecciona una impresora",
                                        ""
                                    )
                                );

                            impresoras.forEach(function(i) {

                                $lista.append(
                                    new Option(

                                        i.nombre + (
                                            i.tipo === "BLUETOOTH"
                                                ? " · " + i.id
                                                : ""
                                        ),

                                        i.id

                                    )
                                );

                            });

                            if (
                                impresoras.some(
                                    i => i.id === anterior?.impresora
                                )
                            ) {

                                $lista.val(anterior.impresora);

                            } else if (impresoras.length === 1) {

                                $lista.val(impresoras[0].id);

                            }

                            $("#csmEstado").text(

                                impresoras.length
                                    ? "Selecciona una impresora del servicio local."
                                    : "No se encontraron impresoras."

                            );

                        } else {

                            dispositivo =
                                await ImpresoraDirecta.seleccionar(modo);

                            $("#csmEstado").text(
                                "Dispositivo autorizado. Realiza una prueba."
                            );

                        }

                    } catch (error) {

                        dispositivo = null;

                        impresoras = [];

                        $("#csmImpresoraLocal")
                            .empty()
                            .addClass("d-none");

                        $("#csmEstado").text(

                            error.name === "NotFoundError"
                                ? "No seleccionaste ninguna impresora."
                                : error.message ||
                                    "No se pudo seleccionar la impresora."

                        );

                    } finally {

                        bloquear(false);

                    }

                });

                // IMPRIMIR TICKET DE PRUEBA

                $("#csmPrueba").on("click", async function() {

                    if (ocupado || !vinculada()) return;

                    bloquear(true);

                    Swal.resetValidationMessage();

                    try {

                        const c = leerFormulario();

                        const t = new Impresora();

                        t.iniciar()
                            .fuente(0)
                            .tamanoFuente(1, 1)
                            .alinear(1);

                        if (c.logo) {

                            t.imagen(
                                await prepararLogoTicket(c.ancho),
                                c.ancho === 58 ? 128 : 160,
                                c.algoritmo,
                                false
                            );

                        }


                        t.enfatizar(true)
                            .escribirLinea("SM CORP")
                            .enfatizar(false)
                            .escribirLinea("PRUEBA DE IMPRESION")
                            .escribirLinea("Papel: " + c.ancho + " mm")
                            .alinear(0)
                            .escribirLinea(
                                "1234567890".repeat(5)
                                    .slice(0, c.columnas)
                            );

                        if (c.avance) {

                            t.avanzar(c.avance);

                        }

                        if (c.corte === "PARCIAL") {

                            t.corteParcial();

                        }

                        if (c.corte === "COMPLETO") {

                            t.corte();

                        }

                        await enviarTrabajoTicket(
                            c,
                            t,
                            dispositivo
                        );

                        $("#csmEstado").text(
                            "Prueba enviada. Verifica el resultado en papel."
                        );

                    } catch (error) {

                        if (error.codigo === "USB_NO_DISPONIBLE") {

                            dispositivo = null;

                        }

                        $("#csmEstado").text(

                            (
                                error.message ||
                                "Prueba no confirmada."
                            ) +

                            (
                                error.sinEnvio === true

                                    ? " No se enviaron datos a la impresora."

                                    : " Revisa la impresora antes de reintentar."
                            )

                        );

                    } finally {

                        bloquear(false);

                    }

                });

            },

            preConfirm: function() {

                if (ocupado) return false;

                try {

                    return leerFormulario();

                } catch (error) {

                    Swal.showValidationMessage(error.message);

                    return false;

                }

            }

        });

        if (!r.isConfirmed) return;

        if (clave !== claveConfigTicket()) {

            throw new Error(
                "La empresa cambió. Configura nuevamente la impresora."
            );

        }

        // GUARDAR CONFIGURACIÓN DEL EQUIPO

        localStorage.setItem(
            clave,
            JSON.stringify(r.value)
        );

        dispositivoTicket = r.value.modo === "LOCAL"
            ? null
            : {...dispositivo, clave};

        cambiarAnchoTicketVenta(r.value.ancho);

        $("#ventaAnchoTicket").val(
            String(r.value.ancho)
        );

        await Swal.fire({

            icon: "success",

            title: "Configuración guardada",

            text: "Los tickets utilizarán estas preferencias en este equipo.",

            confirmButtonColor: "#086b47"

        });

    } catch (error) {

        await Swal.fire(
            "No se pudo guardar la configuración",
            error.message,
            "warning"
        );

    } finally {

        state.configurandoImpresora = false;

    }

}

function htmlTicketVenta(venta, articulos, borrador = false) {

    const esc = valor => $("<div>")
        .text(String(valor ?? "")).html();

    const dinero = valor =>
        valor === null || valor === undefined ||
        valor === "" || !Number.isFinite(Number(valor))
            ? "—"
            : monedaMXN(valor);

    const pagos = FORMAS_PAGO_VENTA;

const modalidad = String(
    venta.payment_method || ""
).toUpperCase();

const credito = [
    "CREDITO",
    "PARCIALIDADES"
].includes(modalidad);

const contado = [
    "EFECTIVO",
    "TRANSFERENCIA"
].includes(modalidad);

const condicionPago = credito

    ? "A crédito"
    : (contado ? "De contado" : "No registrada");

const tipoPago = ["PUE", "PPD"].includes(venta.tipo_pago)

    ? venta.tipo_pago
    : (credito ? "PPD" : (contado ? "PUE" : "—"));

const metodoPago = String(
    venta.metodo_pago || modalidad
).toUpperCase();

let formaPago = pagos[metodoPago] || (
    modalidad === "CREDITO"
        ? "Por definir"
        : "No registrada"
);

if (pagos[metodoPago]) {

    if (modalidad === "CREDITO") {

        formaPago += " (prevista)";

    } else if (modalidad === "PARCIALIDADES") {

        formaPago += " (abono inicial)";

    }

}

    const folio = borrador
        ? "Pendiente de registrar"
        : venta.note_folio || venta.ticket_barcode || "#"+venta.id;

    const fecha = borrador
        ? "Fecha al registrar"
        : venta.created_at || "";

    // PREPARAR CÓDIGO QR DE LA VENTA

    let qr = "";

    if (!borrador) {

        const imagenQR = venta.qr_data_uri;

        if (
            typeof imagenQR !== "string" ||
            !/^data:image\/png;base64,[A-Za-z0-9+/]+={0,2}$/.test(imagenQR)
        ) {

            throw new Error(
                "El código QR del ticket no está disponible."
            );
        }

        qr = `
            <div class="ticket-qr">

                <img src="${imagenQR}" alt="Código QR de consulta">

                <strong>Consulta tu compra</strong>

            </div>
        `;
    }

    const filas = articulos.map(function(a) {

        return `
            <div class="ticket-articulo">

                <strong>${esc(a.descripcion)}</strong>

                <div class="ticket-linea">
                    <span>
                        ${esc(a.quantity)}
                        ${esc(a.unidad)}
                        × ${dinero(a.price)}
                    </span>

                    <strong>${dinero(a.total)}</strong>
                </div>

            </div>
        `;

    }).join("");

    return `
        <div class="ticket-cabecera">

            <img src="recursos/logo.png" alt="">

            <div><strong>CORPORATIVO SAN MARTÍN</strong></div>

            <div>Materiales para construcción</div>

        </div>

        <div class="ticket-separador"></div>

        <div><strong>${borrador ? "VISTA PREVIA" : "TICKET DE VENTA"}</strong></div>

        <div>Folio: ${esc(folio)}</div>
        <div>Fecha: ${esc(fecha)}</div>
        <div>Cliente: ${esc(venta.client_name || "Mostrador")}</div>
        <div>Atendió: ${esc(venta.seller_name || "Mostrador")}</div>

        <div class="ticket-separador"></div>

        ${filas || '<div class="ticket-cabecera">Sin artículos</div>'}

        <div class="ticket-separador"></div>

        <div class="ticket-linea ticket-total">
            <span>TOTAL</span>
            <strong>${dinero(venta.total_amount)}</strong>
        </div>

        <div class="ticket-linea">
    <span>Condición</span>
    <span>${esc(condicionPago)}</span>
</div>

<div class="ticket-linea">
    <span>Forma de pago</span>
    <span>${esc(formaPago)}</span>
</div>

<div class="ticket-linea">
    <span>Método de pago</span>
    <span>${esc(tipoPago)}</span>
</div>

        <div class="ticket-linea">
            <span>${borrador ? "Importe a recibir" : "Pago inicial"}</span>
            <strong>${dinero(venta.initial_paid)}</strong>
        </div>

        <div class="ticket-linea">
            <span>Saldo pendiente</span>
            <strong>${dinero(venta.saldo_ticket)}</strong>
        </div>

        ${venta.client_address ? `
            <div class="ticket-separador"></div>
            <div>Entrega: ${esc(venta.client_address)}</div>
        ` : ""}

        <div class="ticket-separador"></div>

        ${qr}

        <div class="ticket-cabecera">
            ${borrador
                ? "Documento preliminar"
                : "¡Gracias por su compra!"
            }
        </div>
    `;
}

function actualizarVistaTicketVenta(preciosPendientes = false) {

    if (!$("#ventaPreviewTicket").length) return;

    const venta = state.ventaNota;
    const importes = obtenerImportesVentaNota();

    /*const articulos = venta.items
        .filter(item => String(item.nombre || "").trim())
        .map(function(item) {

            const importe = importeItemVentaNota(item);

            return {
                descripcion:item.nombre,
                quantity:item.cantidad,
                unidad:item.unidad,
                price:item.precio,
                total:importe === null ? null : importe / 100
            };

        });*/

    const articulos = [];

venta.items.forEach(function(item, indice) {

    if (!String(item.nombre || "").trim()) return;

    const importe = importeItemVentaNota(item);

    const r = item.cotizacion;

    const confirmado =
        importe !== null &&
        item.product_id &&
        r &&
        !r.error;

    let descripcion = item.nombre;

    if (item.especial && r?.presentacion) {

        descripcion += " - " + r.presentacion;

    }

    articulos.push({

        descripcion: descripcion,

        quantity: item.cantidad,

        unidad: item.unidad,

        price: item.precio,

        total: importe === null
            ? null
            : confirmado
                ? Number(r.subtotal)
                : importe / 100

    });

    if (confirmado && Number(r.flete) > 0) {

        articulos.push({

            descripcion: "Flete del artículo " + (indice + 1),

            quantity: "1.00",

            unidad: "SERV",

            price: Number(r.flete),

            total: Number(r.flete)

        });

    }

});

    const incompleto = preciosPendientes ||
        articulos.some(a => a.total === null);

    const datos = {
        client_name:venta.tipo === "nota"
            ? venta.cliente || "Público general"
            : "Mostrador",

        client_address:venta.tipo === "nota"
            ? venta.direccion : "",

        seller_name:venta.vendedor ||
            window.CSM_NOMBRE_OPERADOR || "Mostrador",

        payment_method: venta.forma_pago,
        tipo_pago: obtenerTipoPagoVentaNota(),
        metodo_pago: venta.metodo_pago,

        total_amount:incompleto
            ? null : importes.totalCentavos / 100,

        initial_paid:incompleto
            ? null : importes.abonadoCentavos / 100,

        saldo_ticket:incompleto
            ? null : importes.saldoCentavos / 100
    };

    $("#ventaPreviewTicket")
        .toggleClass("ticket-58",anchoTicketVenta() === "58")
        .html(htmlTicketVenta(datos,articulos,true));

    const credito = ["CREDITO","PARCIALIDADES"]
        .includes(venta.forma_pago);

    $("#ventaTextoImprimir").text(
        credito ? "Registrar e imprimir" : "Cobrar e imprimir"
    );

    $("#ventaTextoLimpiar").text(
        credito ? "Registrar y limpiar" : "Cobrar y limpiar"
    );

}

function validarPdfTicket(datos, idVenta, ancho) {

    idVenta = Number(idVenta);
    ancho = Number(ancho);

    if (
        !datos ||
        Number(datos.id) !== idVenta ||
        Number(datos.ancho) !== ancho ||
        ![58, 80].includes(ancho) ||
        typeof datos.archivo !== "string" ||
        typeof datos.nombre !== "string"
    ) {

        throw new Error(
            "Los datos del ticket no son válidos."
        );
    }

    const carpeta = new URL(
        "pdf_generados/tickets/",
        document.baseURI
    );

    const url = new URL(
        datos.archivo,
        document.baseURI
    );

    const patron = new RegExp(
        "^ticket_" + idVenta + "_" +
        ancho + "mm_[a-f0-9]{12}\\.pdf$"
    );

    if (
        !patron.test(datos.nombre) ||
        url.origin !== carpeta.origin ||
        url.href !== new URL(datos.nombre, carpeta).href
    ) {

        throw new Error(
            "La ruta del ticket no es válida."
        );
    }

    const alto = Number(datos.alto_mm);

return {
    id: idVenta,
    ancho: ancho,
    alto: Number.isInteger(alto) &&
        alto >= 65 &&
        alto <= 1200
            ? alto
            : null,
    nombre: datos.nombre,
    url: url.href
};
}

async function solicitarPdfTicket(idVenta, ancho) {

    idVenta = Number(idVenta);
    ancho = Number(ancho);

    if (
        !Number.isSafeInteger(idVenta) ||
        idVenta <= 0 ||
        ![58, 80].includes(ancho)
    ) {

        throw new Error(
            "Selecciona una venta y un ancho de papel válidos."
        );
    }

    const r = await $.ajax({

        url: "php/index.php",
        type: "POST",
        dataType: "json",
        timeout: 30000,

        data: {
            action: "generarTicketVenta",
            id: idVenta,
            ancho: ancho,
            formato: "PDF"
        }
    });

    if (!r || r.status !== "ok") {

        throw new Error(
            r?.answer || "No fue posible generar el ticket."
        );
    }

    return validarPdfTicket(
        r.results,
        idVenta,
        ancho
    );
}

function mostrarPdfTicket(ticket) {

    const $contenido = $('<div class="text-start"></div>');

    const $estado = $('<p class="small text-secondary text-center mb-3"></p>');

    const $vista = $('<div class="border rounded-3 overflow-hidden mb-3"></div>');

    const $acciones = $('<div class="d-flex flex-wrap justify-content-end gap-2"></div>');

    $estado.text(
        "Preparando ticket de " + ticket.ancho + " mm..."
    );

    const $descargar = $(`
        <a class="btn btn-outline-success">

            <i class="bi bi-download me-2"></i>
            Descargar PDF

        </a>
    `).attr({
        href: ticket.url,
        download: ticket.nombre
    });

    const $imprimir = $(`
        <a class="btn btn-success"
           target="_blank"
           rel="noopener noreferrer">

            <i class="bi bi-printer me-2"></i>
            Abrir para imprimir

        </a>
    `).attr("href", ticket.url);

    $acciones.append($descargar, $imprimir);

    $contenido.append(
        $estado,
        $vista,
        $acciones
    );

    return Swal.fire({

        title: "Ticket de venta",

        width: "620px",

        html: $contenido[0],

        showConfirmButton: false,

        showCancelButton: true,

        cancelButtonText: "Cerrar",

        showCloseButton: true,

        allowOutsideClick: false,

        didOpen: function() {

            const iframe = document.createElement("iframe");

            iframe.title = "Ticket de venta";

            Object.assign(iframe.style, {
                display: "block",
                width: "100%",
                height: "58vh",
                border: "0",
                background: "#f4f5f6"
            });

            iframe.addEventListener("load", function() {

                $estado.text(
    "Ticket disponible · " +
    ticket.ancho +
    (ticket.alto ? " × " + ticket.alto : "") +
    " mm"
);

            }, {once: true});

            iframe.addEventListener("error", function() {

                $estado
                    .removeClass("text-secondary")
                    .addClass("text-danger")
                    .text(
                        "No fue posible cargar la vista previa."
                    );

            }, {once: true});

            iframe.src = ticket.url;

            $vista.append(iframe);
        }
    });
}

async function prepararLogoTicket(ancho) {

    const limite = ancho === 58 ? 128 : 160;

    try {

        const respuesta = await fetch(
            new URL("recursos/logo.png", window.location.href),
            {
                credentials: "same-origin",
                signal: AbortSignal.timeout(10000)
            }
        );

        if (!respuesta.ok) {

            throw new Error("No se encontró el logotipo.");

        }

        const imagen = await createImageBitmap(
            await respuesta.blob()
        );

        try {

            const escala = limite / Math.max(
                imagen.width,
                imagen.height
            );

            const canvas = document.createElement("canvas");

            canvas.width = Math.max(
                1, Math.round(imagen.width * escala)
            );

            canvas.height = Math.max(
                1, Math.round(imagen.height * escala)
            );

            const ctx = canvas.getContext("2d");

            ctx.fillStyle = "#ffffff";
            ctx.fillRect(0, 0, canvas.width, canvas.height);

            ctx.drawImage(
                imagen, 0, 0, canvas.width, canvas.height
            );

            const pixeles = ctx.getImageData(
                0, 0, canvas.width, canvas.height
            );

            const rgba = pixeles.data;

            for (let i = 0; i < rgba.length; i += 4) {

                const gris = rgba[i] * 0.299 +
                    rgba[i + 1] * 0.587 +
                    rgba[i + 2] * 0.114;

                const color = gris < 190 ? 0 : 255;

                rgba[i] = color;
                rgba[i + 1] = color;
                rgba[i + 2] = color;
                rgba[i + 3] = 255;

            }

            ctx.putImageData(pixeles, 0, 0);

            return canvas.toDataURL("image/png").split(",")[1];

        } finally {

            imagen.close();

        }

    } catch (error) {

        throw new Error(
            "No se pudo preparar el logotipo. " +
            "Verifica recursos/logo.png o desactiva temporalmente el logotipo."
        );

    }

}

async function solicitarDatosTicket(idVenta, config) {

    idVenta = Number(idVenta);

    if (
        !Number.isSafeInteger(idVenta) ||
        idVenta <= 0 ||
        ![58, 80].includes(config.ancho)
    ) {

        throw new Error(
            "Selecciona una venta y un ancho de papel válidos."
        );

    }

    const r = await $.ajax({

        url: "php/index.php",
        type: "POST",
        dataType: "json",
        timeout: 30000,

        data: {
            action: "generarTicketVenta",
            id: idVenta,
            ancho: config.ancho,
            formato: "DATOS",
            logo: "0"
        }

    });

    if (
        !r ||
        r.status !== "ok" ||
        Number(r.results?.id) !== idVenta ||
        Number(r.results?.ancho) !== config.ancho ||
        Number(r.results?.venta?.id) !== idVenta ||
        !Array.isArray(r.results?.articulos) ||
        !r.results.articulos.length
    ) {

        throw new Error(
            r?.answer || "No fue posible consultar el ticket."
        );

    }

    r.results.logo_base64 = config.logo
        ? await prepararLogoTicket(config.ancho)
        : null;

    return r.results;

}

function generarTicketTermico(datos, config) {

    const venta = datos.venta;
    const articulos = datos.articulos;

    const ticket = new Impresora();

    const columnas = config.columnas;
    const separador = "-".repeat(columnas);

    const C = CSM_COMANDOS_IMPRESION;

    // NORMALIZACIÓN DE TEXTO

    const texto = valor => String(valor ?? "")
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .replace(/[^\x20-\x7E]/g, " ")
        .replace(/\s+/g, " ")
        .trim();

    function numero(valor) {

        if (
            !["string", "number"].includes(typeof valor) ||
            String(valor).trim() === "" ||
            !Number.isFinite(Number(valor))
        ) {

            return null;

        }

        return Number(valor);

    }

    function dinero(valor, obligatorio = true) {

        const n = numero(valor);

        if (n === null) {

            if (obligatorio) {

                throw new Error(
                    "El ticket contiene un importe inválido."
                );

            }

            return "N/D";

        }

        return "$" + n.toLocaleString("es-MX", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });

    }

    function cantidad(valor) {

        const n = numero(valor);

        if (n === null) {

            throw new Error(
                "El ticket contiene una cantidad inválida."
            );

        }

        return n.toFixed(4).replace(/\.?0+$/, "");

    }

    // AJUSTAR TEXTO AL ANCHO DE IMPRESIÓN

    function partir(valor, limite = columnas) {

        const lineas = [];

        let actual = "";

        for (let palabra of texto(valor).split(" ")) {

            if (!palabra) continue;

            if (
                actual &&
                (actual + " " + palabra).length > limite
            ) {

                lineas.push(actual);

                actual = "";

            }

            while (palabra.length > limite) {

                lineas.push(
                    palabra.slice(0, limite)
                );

                palabra = palabra.slice(limite);

            }

            if (palabra) {

                actual = actual
                    ? actual + " " + palabra
                    : palabra;

            }

        }

        if (actual) {

            lineas.push(actual);

        }

        return lineas.length ? lineas : [""];

    }

    function escribir(valor) {

        ticket.escribirLinea(
            partir(valor).join("\n")
        );

    }

    // ALINEAR DESCRIPCIONES E IMPORTES

    function linea(izquierda, derecha) {

        derecha = texto(derecha);

        if (derecha.length > columnas) {

            throw new Error(
                "Un importe supera el ancho disponible."
            );

        }

        const espacio = columnas - derecha.length - 1;

        if (espacio < 8) {

            escribir(izquierda);

            ticket.escribirLinea(
                derecha.padStart(columnas)
            );

            return;

        }

        const partes = partir(izquierda, espacio);

        const salida = partes.map(function(parte, i) {

            return i === 0
                ? parte.padEnd(espacio) + " " + derecha
                : parte;

        });

        ticket.escribirLinea(
            salida.join("\n")
        );

    }

    // INICIALIZAR IMPRESORA

    ticket.iniciar();
    ticket.fuente(C.FUENTE_A);
    ticket.tamanoFuente(1, 1);
    ticket.alinear(C.CENTRO);

    // LOGOTIPO CORPORATIVO

    if (
        config.logo &&
        typeof datos.logo_base64 === "string" &&
        datos.logo_base64
    ) {

        ticket.imagen(
            datos.logo_base64,
            config.ancho === 58 ? 128 : 160,
            config.algoritmo,
            false
        );

    }

    // ENCABEZADO

    ticket.tamanoFuente(1, 2);
    ticket.enfatizar(true);

    escribir("CORPORATIVO SAN MARTIN");

    ticket.enfatizar(false);
    ticket.tamanoFuente(1, 1);

    escribir(
        "Renta de maquinaria y materiales para construccion"
    );

    escribir("RFC: PEBH790202CP5");

    escribir("Tel. 220 286 2755 / 951 287 04 99");

    escribir("jpebernabe@hotmail.com");

    escribir(separador);

    // INFORMACIÓN DE LA VENTA

    let folio = texto(venta.note_folio) ||
        texto(venta.ticket_barcode) ||
        "V-" + venta.id;

    if (!folio.startsWith("DIG-")) {

        folio = "DIG-" + folio;

    }

    const titulo = venta.sale_kind === "RAPIDA"
        ? "TICKET"
        : "NOTA DE VENTA";

    ticket.enfatizar(true);

    escribir(titulo + " " + folio);

    ticket.enfatizar(false);
    ticket.alinear(C.IZQUIERDA);

    escribir(
        "FECHA DE VENTA: " + texto(venta.fecha_ticket)
    );

    escribir(
        "CONSULTADO: " + texto(venta.fecha_consulta)
    );

    escribir(
        "CLIENTE: " +
        (texto(venta.client_name) || "Mostrador")
    );

    if (texto(venta.client_address)) {

        escribir(
            "DIRECCION: " + texto(venta.client_address)
        );

    }

    if (texto(venta.client_phone)) {

        escribir(
            "TELEFONO: " + texto(venta.client_phone)
        );

    }

    if (texto(venta.seller_name)) {

        escribir(
            "ATENDIO: " + texto(venta.seller_name)
        );

    }

    escribir(
        "CONDICION: " +
        (texto(venta.pago_condicion) || "No registrada")
    );

    escribir(
        "FORMA DE PAGO: " +
        (texto(venta.pago_forma) || "No registrada")
    );

    escribir(
        "METODO DE PAGO: " +
        (texto(venta.pago_tipo) || "No registrado")
    );

    if (texto(venta.bank_reference)) {

        escribir(
            "REFERENCIA: " + texto(venta.bank_reference)
        );

    }

    escribir(separador);

    // ARTÍCULOS DE LA VENTA

    ticket.alinear(C.CENTRO);
    ticket.enfatizar(true);

    escribir("ARTICULOS");

    ticket.enfatizar(false);
    ticket.alinear(C.IZQUIERDA);

    articulos.forEach(function(a) {

        let descripcion = texto(a.descripcion) ||
            "ARTICULO";

        if (texto(a.manual_code)) {

            descripcion += " [" +
                texto(a.manual_code) + "]";

        }

        ticket.enfatizar(true);

        escribir(descripcion);

        ticket.enfatizar(false);

        const unidad = texto(a.unidad);

        const detalle = cantidad(a.quantity) +
            (unidad && unidad !== "-" ? " " + unidad : "") +
            " x " + dinero(a.price);

        linea(
            detalle,
            dinero(a.total)
        );

    });

    escribir(separador);

    // TOTALES

    // TOTALES

    ticket.tamanoFuente(1, 2);
    ticket.enfatizar(true);

    linea(
        "TOTAL",
        dinero(venta.total_amount)
    );

    ticket.enfatizar(false);
    ticket.tamanoFuente(1, 1);

    const abonado = numero(venta.pagado_total);

    linea(
        abonado !== null
            ? "Total abonado"
            : "Pago inicial",

        dinero(
            abonado !== null
                ? abonado
                : venta.initial_paid,
            false
        )
    );

    ticket.enfatizar(true);

    linea(
        "Saldo pendiente",
        dinero(venta.saldo_ticket, false)
    );

    ticket.alinear(C.CENTRO);

    const saldo = numero(venta.saldo_ticket);

    escribir(
        saldo === null
            ? "SALDO NO DISPONIBLE"
            : (
                saldo <= 0
                    ? "PAGADO"
                    : "PENDIENTE DE PAGO"
            )
    );

    ticket.enfatizar(false);

    escribir(separador);

    // CÓDIGO QR DE CONSULTA

    let urlQR;

    try {

        urlQR = new URL(venta.qr_url);

        const token = urlQR.searchParams.get("ticket");

        if (
            urlQR.protocol !== "https:" ||
            !token ||
            !/^[A-Za-z0-9_-]{22}$/.test(token)
        ) {

            throw new Error("URL inválida.");

        }

    } catch (error) {

        throw new Error(
            "El ticket no tiene un QR de consulta válido."
        );

    }

    if (
        typeof datos.qr_base64 !== "string" ||
        !datos.qr_base64
    ) {

        throw new Error(
            "No se recibió la imagen del código QR."
        );

    }

    ticket.imagen(
        datos.qr_base64,
        config.ancho === 58 ? 200 : 224,
        config.algoritmo,
        false
    );

    ticket.enfatizar(true);

    escribir("Consulta tu compra");

    ticket.enfatizar(false);

    // PIE DEL TICKET

    escribir("Gracias por su preferencia");

    escribir(
        "Carretera a Yucudaa km 34.5, " +
        "San Martin Huamelulpam, Tlaxiaco, Oaxaca"
    );

    escribir("Este documento no es una factura.");

    ticket.alinear(C.IZQUIERDA);

    // AVANCE FINAL DEL PAPEL

    if (config.avance > 0) {

        ticket.avanzar(config.avance);

    }

    // CORTE DE PAPEL

    if (config.corte === "PARCIAL") {

        ticket.corteParcial();

    } else if (config.corte === "COMPLETO") {

        ticket.corte();

    }

    return ticket;

}

async function imprimirTicketDirecto(
    idVenta,
    resultadoVenta = null
) {

    idVenta = Number(idVenta);

    if (
        !Number.isSafeInteger(idVenta) ||
        idVenta <= 0
    ) {

        Swal.fire(
            "Ticket no disponible",
            "Consulta la venta desde el historial.",
            "warning"
        );

        return false;

    }

    if (
        state.imprimiendoTicket ||
        state.configurandoImpresora
    ) {

        return false;

    }

    state.imprimiendoTicket = true;

    let envioIniciado = false;

    try {

        if (typeof Impresora !== "function") {

            throw new Error(
                "No se cargó el módulo de impresión térmica."
            );

        }

        // OBTENER CONFIGURACIÓN DE IMPRESIÓN

        const config = obtenerConfiguracionTicket();

        if (!config) {

            throw new Error(
                "Configura la impresora en Configuración > Integraciones."
            );

        }

        // RECUPERAR CONEXIÓN AUTORIZADA

        const dispositivo = await dispositivoTicketActual(
            config
        );

        if (
            config.modo !== "LOCAL" &&
            !dispositivo
        ) {

            throw new Error(
                "Vuelve a seleccionar tu impresora en Integraciones."
            );

        }

        // CONFIRMAR REIMPRESIÓN

        if (resultadoVenta?.duplicada === true) {

            const confirmacion = await Swal.fire({

                icon: "warning",

                title: "Venta ya registrada",

                text: "¿Deseas volver a imprimir el ticket?",

                showCancelButton: true,

                confirmButtonText: "Reimprimir",

                cancelButtonText: "Cancelar",

                confirmButtonColor: "#086b47"

            });

            if (!confirmacion.isConfirmed) {

                return false;

            }

        }

        // CONSULTAR INFORMACIÓN DE LA VENTA

        Swal.fire({

            title: "Preparando ticket",

            text: "Consultando los datos de la venta.",

            allowOutsideClick: false,

            allowEscapeKey: false,

            showConfirmButton: false,

            didOpen: function() {

                Swal.showLoading();

            }

        });

        const datos = await solicitarDatosTicket(
            idVenta,
            config
        );

        // CONSTRUIR EL TICKET TÉRMICO

        const ticket = generarTicketTermico(
            datos,
            config
        );

        // PREPARAR TODAS LAS COPIAS

        const trabajo = new Impresora();

        for (let i = 0; i < config.copias; i++) {

            ticket.operaciones.forEach(function(operacion) {

                trabajo.agregar(
                    operacion.nombre,
                    ...operacion.argumentos
                );

            });

        }

        // ENVIAR TRABAJO DE IMPRESIÓN

        Swal.fire({

            title: "Enviando a impresora",

            text: config.copias === 1
                ? "Enviando ticket de " + config.ancho + " mm."
                : "Enviando " + config.copias + " copias.",

            allowOutsideClick: false,

            allowEscapeKey: false,

            showConfirmButton: false,

            didOpen: function() {

                Swal.showLoading();

            }

        });

        envioIniciado = true;

        await enviarTrabajoTicket(
            config,
            trabajo,
            dispositivo
        );

        // CONFIRMAR ENVÍO

        Swal.fire({

            toast: true,

            position: "top-end",

            icon: "success",

            title: config.copias === 1
                ? "Ticket enviado a la impresora"
                : config.copias + " copias enviadas",

            showConfirmButton: false,

            timer: 2800,

            timerProgressBar: true

        });

        return true;

    } catch (error) {

        if (error.sinEnvio === true) {

            envioIniciado = false;

        }

        const mensaje = error.responseJSON?.answer ||
            error.message ||
            "No fue posible completar la impresión.";

        await Swal.fire({

            icon: "warning",

            title: envioIniciado
                ? "Impresión no confirmada"
                : "No se pudo enviar el ticket",

            text: mensaje +
                " La venta permanece registrada." +
                (
                    envioIniciado
                        ? " Revisa si salió el ticket antes de reintentar."
                        : ""
                ),

            confirmButtonColor: "#086b47"

        });

        return false;

    } finally {

        state.imprimiendoTicket = false;

    }

}

async function abrirTicketVenta(idVenta) {

    idVenta = Number(idVenta);

    if (!Number.isSafeInteger(idVenta) || idVenta <= 0) {
        return;
    }

    const eleccion = await Swal.fire({

        title: "Obtener ticket PDF",

        text: "Selecciona el ancho del papel.",

        input: "radio",

        inputOptions: {
    "58": "Rollo de 58 mm",
    "80": "Rollo de 80 mm"
},

        inputValue: anchoTicketVenta(),

        showCancelButton: true,

        confirmButtonText: "Generar PDF",

        cancelButtonText: "Cancelar",

        confirmButtonColor: "#086b47",

        showLoaderOnConfirm: true,

        allowOutsideClick: () => !Swal.isLoading(),

        preConfirm: async function(ancho) {

            try {

                return await solicitarPdfTicket(
                    idVenta,
                    ancho
                );

            } catch (error) {

                Swal.showValidationMessage(
                    error.responseJSON?.answer ||
                    error.message ||
                    "No fue posible generar el ticket."
                );

                return false;
            }
        }
    });

    if (!eleccion.isConfirmed) return;

    const ticket = eleccion.value;

    cambiarAnchoTicketVenta(ticket.ancho);

    $("#ventaAnchoTicket").val(
        String(ticket.ancho)
    );

    return mostrarPdfTicket(ticket);
}

function cerrarSesion() {
    Swal.fire({
        title: "¿Cerrar sesión?",
        text: "¿Deseas salir de tu cuenta de SM Corp?",
        icon: "question",
        showCancelButton: true,
        confirmButtonText: "Sí, cerrar sesión",
        cancelButtonText: "Cancelar",
        confirmButtonColor: "#086b47",
        reverseButtons: true
    }).then(function(r) {
        if (!r.isConfirmed) return;

        $("#btnCerrarSesion").prop("disabled", true);

        $.ajax({
            type: "POST",
            url: "php/login.php",
            dataType: "json",
            data: {action: "salir"},
            headers: {"X-CSRF-Token": window.CSM_CSRF || ""}
        }).done(function(data) {
            if (data && data.status === "ok") {
                window.CSM_TOKEN = "";
                window.CSM_CSRF = "";

                window.location.replace("login.html");
                
                return;
            }

            Swal.fire("Aviso", data.answer || "No fue posible cerrar sesión.", "warning");
        }).fail(function(xhr) {
            if (xhr.status === 401) {
                window.location.replace("login.html");
                return;
            }

            const data = xhr.responseJSON || {};
            Swal.fire("Error", data.answer || "No fue posible cerrar sesión.", "error");
        }).always(function() {
            $("#btnCerrarSesion").prop("disabled", false);
        });
    });
}

function prepararFechasAdmin(contenedor) {
    const $raiz = contenedor ? $(contenedor) : $("#contenidoModulo");
    const admin = window.CSM_ES_ADMIN === true;

    const actual = obtenerFechaHoraLocal();
    
    const hoy = actual.fecha;
    const ahora = actual.fecha + "T" + actual.hora;

    $raiz.find(".fecha-admin").toggleClass("d-none", !admin);
    $raiz.find(".fecha-automatica").toggleClass("d-none", admin);

    // CAMPOS CON FECHA Y HORA
    $raiz.find(".fecha-admin input[type='datetime-local']").each(function() {
        this.max = ahora;
    });

    // CAMPOS CON FECHA INDEPENDIENTE
    $raiz.find(".fecha-admin input[type='date']").each(function() {
        this.max = hoy;
    });

    $raiz.find("#egresoResponsable").val(
        window.CSM_NOMBRE_OPERADOR || "Usuario"
    );
}

function obtenerItemUnidad($fila) {

    const id = Number($fila.attr("data-item-id"));

    return state.ventaNota.items.find(function(item) {
        return item.id === id;
    }) || null;

}

function consultarUnidadArticulo(fila) {
    const $fila = $(fila);
    const item = obtenerItemUnidad($fila);
    if (!item) return;

    const codigo = String($fila.find('[data-item-campo="codigo"]').val() || "").trim();
    const $unidad = $fila.find('[data-item-campo="unidad"]');

    if (!codigo) {
        $unidad.prop("disabled", false);
        return;
    }

    $.ajax({
        type: "POST",
        url: "php/index.php",
        dataType: "json",
        data: {
            action: "getUnidadProducto",
            codigo: codigo
        }
    }).done(function(data) {
        if (!$.contains(document.documentElement, $fila[0])) return;

        const codigoActual = String($fila.find('[data-item-campo="codigo"]').val() || "").trim();
        if (codigoActual !== codigo) return;

        if (data && data.status === "ok" && data.results &&
            data.results.encontrado && data.results.unidad) {

            const valor = String(data.results.unidad);

            const existe = $unidad.find("option").filter(function() {
                return this.value === valor;
            }).length > 0;

            if (!existe) {
                $unidad.append(new Option(valor, valor));
            }

            $unidad.val(valor).prop("disabled", true);
            item.unidad = valor;
            item.unidadCatalogo = true;
            $fila.find(".unidad-info").text("Unidad del catálogo");
        } else {
            $unidad.prop("disabled", false);
            item.unidadCatalogo = false;
            $fila.find(".unidad-info").text("Selecciona la unidad");
        }
    }).fail(function() {
        if (String($fila.find('[data-item-campo="codigo"]').val() || "").trim() !== codigo) return;
        $unidad.prop("disabled", false);
        $fila.find(".unidad-info").text("No se pudo consultar el catálogo");
    });
}

function contextoVentaPayload() {
    const v = state.ventaNota;
    const nota = v.tipo === "nota";
    const libre = nota && String(v.destino_id) === "LIBRE";

    return {
        tipo: v.tipo,
        cliente_id: nota ? v.cliente_id : null,
        cliente: nota ? v.cliente : "",
        destino_id: nota && !libre ? Number(v.destino_id || 0) : 0,
        entrega_libre: libre ? 1 : 0,
        tipo_precio_manual: nota ? Number(v.tipo_precio_manual || 0) : 0
    };
}

function actualizarContextoVentaUI() {
    const v = state.ventaNota;
    const nota = v.tipo === "nota";
    const disponibles = Boolean(v.contextoCatalogos);
    const libre = nota && String(v.destino_id) === "LIBRE";
    const entrega = nota && Number(v.destino_id) > 0;
    const admin = Boolean(window.CSM_ES_ADMIN);
    const bloqueado = Boolean(v.tipoBloqueado);

    const destino = (v.contextoCatalogos?.destinos || []).find(
        d => Number(d.id) === Number(v.destino_id)
    );

    $("#ventaDestino, #ventaBuscarDestino").prop(
        "disabled",
        !nota || !disponibles || bloqueado
    );

    $("#ventaTipoPrecioManual").prop(
        "disabled", !nota || !disponibles || !admin || bloqueado
    );

    // DESTINO REGISTRADO
    $("#ventaDireccionBox").toggleClass("d-none", !entrega);

    $("#ventaDireccionDestino").val(
        entrega ? destino?.direccion || destino?.nombre || "" : ""
    );

    $("#notaDireccion").prop(
        "disabled", !entrega || bloqueado
    ).prop("required", false);

    // DESTINO LIBRE
    $("#ventaDireccionLibreBox").toggleClass("d-none", !libre);

    if (!$("#ventaAvisoFleteLibre").length) {

    $("<div>", {
        id: "ventaAvisoFleteLibre",
        class: "alert alert-warning small mt-2 mb-0",
        text: "Este destino no incluye flete automático. " +
              "Si corresponde un cobro por traslado, " +
              "agrégalo como concepto separado."
    }).appendTo("#ventaDireccionLibreBox");

}

$("#ventaAvisoFleteLibre").toggleClass("d-none", !libre);

    $("#ventaDireccionLibre")
        .prop("disabled", !libre || bloqueado)
        .prop("required", libre)
        .val(libre ? v.direccion || "" : "");

    // CONFIGURACIÓN COMERCIAL
    $("#ventaPrecioManualBox, #btnConfigurarDestinoVenta")
        .toggleClass("d-none", !admin);

    $("#btnConfigurarDestinoVenta").prop("disabled", bloqueado);
}

function cargarContextoComercialVenta() {
    const venta = state.ventaNota;
const versionVista = state.versionVista;
const solicitud = ++venta.contextoSolicitud;

venta.contextoCatalogos = null;

if (!venta.tipoBloqueado) {
    venta.comisionesVenta = null;
}

actualizarSelectorComisionVenta();
actualizarTotalesVentaNota();

    $("#ventaDestino, #ventaTipoPrecioManual, #ventaBuscarDestino").prop("disabled", true);
    $("#ventaErrorCatalogos").addClass("d-none");

    $.ajax({
        url: "php/index.php",
        type: "POST",
        dataType: "json",
        data: {action: "getContextoVenta"}
    }).done(function(r) {
        if (
    state.ventaNota !== venta ||
    state.versionVista !== versionVista ||
    venta.contextoSolicitud !== solicitud
) return;

        if (r.status !== "ok" || !r.results) {
            $("#ventaErrorCatalogos").removeClass("d-none");
            return;
        }

        venta.contextoCatalogos = r.results;

        if (!venta.tipoBloqueado) {

    venta.comisionesVenta = Array.isArray(
        r.results.comisiones
    )
        ? r.results.comisiones
        : null;

}

actualizarSelectorComisionVenta();
actualizarTotalesVentaNota();

       const $destinos = $("#ventaDestino").empty()
    .append(
        new Option("Recoger en patio", "0"),
        new Option("Otro destino (escribir manualmente)", "LIBRE")
    );

        (r.results.destinos || []).forEach(function(d) {
            const nombre = [d.nombre,d.municipio,d.estado].filter(Boolean);
            $destinos.append(new Option([...new Set(nombre)].join(" · "), d.id));
        });

        if (!$destinos.find("option").filter(function() {
            return this.value === String(venta.destino_id);
        }).length) {
            $destinos.append(new Option(
                "Destino no disponible — selecciona otro", venta.destino_id
            ));
        }

        $destinos.val(String(venta.destino_id));

        const $listas = $("#ventaTipoPrecioManual").empty()
            .append(new Option("Automática según el cliente", "0"));

        (r.results.listas || []).forEach(function(l) {
            $listas.append(new Option(l.nombre,l.id));
        });

        $listas.val(String(venta.tipo_precio_manual || 0));

        $destinos.prop("disabled", venta.tipo === "rapida");
        $listas.prop("disabled", venta.tipo === "rapida");

        actualizarContextoVentaUI();
        actualizarPreciosVenta();

    }).fail(function() {
        if (
    state.ventaNota !== venta ||
    state.versionVista !== versionVista ||
    venta.contextoSolicitud !== solicitud
) return;
        $("#ventaErrorCatalogos").removeClass("d-none");
    });
}

function actualizarPreciosVenta() {
    const venta = state.ventaNota;

    if (!$("#formVentaNota").length || venta.tipoBloqueado) return;

    const version = ++venta.comercialVersion;
    const versionVista = state.versionVista;

    clearTimeout(venta.comercialTimer);

    venta.comercialPendiente = true;
    venta.errorContexto = "";

    $("#ventaEstadoPrecios").removeClass("d-none")
        .text("Actualizando precios...");

    $("#formVentaNota button[type='submit'], .js-finalizar-venta").prop("disabled",true);

    venta.items.filter(i => i.product_id).forEach(function(item) {
        $("#detalleVentaNota tr[data-item-id='" + item.id + "'] .venta-precio-info")
            .text("Calculando...");
    });

    actualizarTotalesVentaNota();

    venta.comercialTimer = setTimeout(function() {
        const datos = {
            ...contextoVentaPayload(),
            items: venta.items.filter(i => i.product_id).map(function(i) {
                return {
                    id: i.id,
                    product_id: i.product_id,
                    cantidad: i.cantidad,
                    precio: i.precio,
                    precio_manual_venta: i.precio_manual_venta ?? null,
                    presentacion_id: i.presentacion_id || 0,
                    vehiculo_id: i.vehiculo_id || 0
                };
            })
        };

        const vigente = function() {
            return state.ventaNota === venta &&
                state.versionVista === versionVista &&
                venta.comercialVersion === version &&
                $("#formVentaNota").length > 0;
        };

        if (!vigente()) return;

        $.ajax({
            url: "php/index.php",
            type: "POST",
            dataType: "json",
            data: {
                action: "calcularPreciosVenta",
                venta: JSON.stringify(datos)
            }
        }).done(function(r) {
            if (!vigente()) return;

            if (r.status !== "ok" || !Array.isArray(r.results?.items)) {
                venta.errorContexto = r.answer || "No fue posible calcular los precios.";
                return;
            }

            $("#ventaListaAplicada").text(r.results.lista_nombre);

            r.results.items.forEach(function(resultado) {
                const item = venta.items.find(i => i.id === Number(resultado.id));
                if (!item || !item.product_id) return;

                item.cotizacion = resultado;

                if (resultado.producto_id) {
                    item.nombre = resultado.nombre;
item.codigo = resultado.codigo;

const $fila = $("#detalleVentaNota tr[data-item-id='" + item.id + "']");

$fila.find('[data-item-campo="nombre"]').val(item.nombre);
$fila.find('[data-item-campo="codigo"]').val(item.codigo);
                    item.especial = Boolean(resultado.especial);
                    item.variable = Boolean(resultado.variable);
                    item.presentacion_id = Number(resultado.presentacion_id || 0);
                    item.unidad = resultado.unidad || "";
                    item.unidadCatalogo = true;

                    if (!resultado.error) {

                        item.precio = resultado.precio;

                    } else if (
                        !item.variable &&
                        item.precio_manual_venta == null
                    ) {

                        item.precio = "";

                    }
                }

                pintarArticuloComercialVenta(item);
            });

            if (r.results.items.length !== datos.items.length) {
                venta.errorContexto = "La consulta de precios quedó incompleta.";
            }

        }).fail(function(xhr) {
            if (!vigente()) return;

            venta.errorContexto = xhr.responseJSON?.answer ||
                "No se pudieron consultar los precios. Intenta nuevamente.";

        }).always(function() {
            if (!vigente()) return;

            venta.comercialPendiente = false;

            const errores = venta.items.filter(i =>
                i.product_id && (!i.cotizacion || i.cotizacion.error)
            ).length;

            $("#ventaEstadoPrecios")
                .toggleClass("d-none", !errores && !venta.errorContexto)
                .text(venta.errorContexto ||
                    (errores ? "Revisa " + errores + " artículo(s) antes de continuar." : ""));

            $("#formVentaNota button[type='submit'], .js-finalizar-venta").prop("disabled",false);

            actualizarTotalesVentaNota();
        });

    }, 250);
}

function pintarImagenProductoVenta(item, $fila) {

    const $boton = $fila.find(".js-ver-producto-venta");
    const $img = $boton.find(".venta-producto-img");
    const $placeholder = $boton.find(
        ".venta-producto-placeholder"
    );

    const catalogo = Boolean(item.product_id);

    const ruta = catalogo
        ? rutaImagenProducto(item.image_path)
        : "";

    $boton.prop("disabled", !catalogo);

    $boton.attr(
        "aria-label",
        catalogo
            ? "Ver detalle de " + item.nombre
            : "Producto sin seleccionar"
    );

    if (!ruta) {

        $img.off("error.ventaFoto")
            .removeAttr("src")
            .addClass("d-none");

        $placeholder.removeClass("d-none");

        return;
    }

    // EVITAR RECARGAR LA IMAGEN EN CADA CÁLCULO

    if ($img.attr("src") === ruta) return;

    $img.off("error.ventaFoto")
        .on("error.ventaFoto", function() {

            $(this).addClass("d-none");
            $placeholder.removeClass("d-none");

        });

    $placeholder.addClass("d-none");

    $img.removeClass("d-none")
        .attr("src", ruta);

}

function verDetalleProductoVenta(item) {

    if (!item || !item.product_id) return;

    const ruta = rutaImagenProducto(item.image_path);

    const $contenido = $("<div>", {
        class: "text-start"
    });

    // FOTOGRAFÍA AMPLIADA

    const $foto = $("<div>", {
        class: "venta-detalle-foto mb-3"
    });

    const $vacia = $(`
        <div class="sin-imagen">
            <i class="bi bi-image fs-1 d-block mb-2"></i>
            <small>Producto sin fotografía disponible</small>
        </div>
    `);

    $foto.append($vacia);

    if (ruta) {

        const $img = $("<img>", {
            alt: item.nombre,
            class: "d-none"
        });

        $img.on("load", function() {

            $vacia.addClass("d-none");
            $(this).removeClass("d-none");

        }).on("error", function() {

            $(this).addClass("d-none");
            $vacia.removeClass("d-none");

        });

        $foto.append($img);

        $img.attr("src", ruta);
    }

    $contenido.append($foto);

    // NOMBRE COMPLETO

    $("<h5>", {
        class: "fw-bold mb-3"
    }).text(item.nombre).appendTo($contenido);

    // DATOS DEL PRODUCTO

    const $datos = $("<div>", {
        class: "row g-2 mb-3"
    });

    function dato(etiqueta, valor) {

        const $col = $("<div>", {
            class: "col-6"
        });

        const $box = $("<div>", {
            class: "venta-detalle-dato"
        });

        $("<small>", {
            class: "text-secondary d-block mb-1"
        }).text(etiqueta).appendTo($box);

        $("<strong>").text(
            valor || "No disponible"
        ).appendTo($box);

        $datos.append($col.append($box));
    }

    dato("Código", item.codigo);
    dato("Unidad", item.unidad);
    dato("Código de barras", item.barcode);
    dato("Cantidad en venta", item.cantidad);

    $contenido.append($datos);

    // PRECIO ACTUAL DE LA VENTA

    const importe = importeItemVentaNota(item);

    const precioValido =
        importe !== null &&
        item.precio !== "" &&
        item.precio !== null &&
        item.precio !== undefined &&
        Number.isFinite(Number(item.precio));

    const $precio = $("<div>", {
        class: "venta-detalle-dato"
    });

    $("<small>", {
        class: "text-secondary d-block"
    }).text("Precio unitario de esta venta")
        .appendTo($precio);

    $("<strong>", {
        class: "fs-3 text-success"
    }).text(
        precioValido
            ? monedaMXN(item.precio)
            : "Por confirmar"
    ).appendTo($precio);

    $contenido.append($precio);

    Swal.fire({

        title: "Detalle del producto",

        html: $contenido[0],

        width: "480px",

        showCloseButton: true,

        confirmButtonText: "Cerrar detalle",

        confirmButtonColor: "#086b47",

        returnFocus: true,

        heightAuto: false

    });

}

function pintarArticuloComercialVenta(item) {
    const venta = state.ventaNota;
    const r = item.cotizacion;
    const $fila = $("#detalleVentaNota tr[data-item-id='" + item.id + "']");

    if (!$fila.length) return;

    pintarImagenProductoVenta(item, $fila);

    const $unidad = $fila.find('[data-item-campo="unidad"]');
    const $precio = $fila.find('[data-item-campo="precio"]');
    const $presentacion = $fila.find(".js-presentacion-venta");

    const entera = item.especial && Number(r?.cantidad_entera) === 1;

    const pasoCantidad = entera
        ? "1"
        : item.especial
            ? "0.01"
            : "0.001";

    $fila.find('[data-item-campo="cantidad"]')
        .attr("min", pasoCantidad)
        .attr("step", pasoCantidad);

    $unidad.toggleClass("d-none", item.especial);

    $precio.prop(

    "readonly",

    Boolean(
        venta.tipoBloqueado ||
        (item.product_id && item.especial)
    )

  );

    $presentacion.toggleClass("d-none", !item.especial);

$fila.find(
    ".js-vehiculo-box, " +
    ".js-configurar-flete-venta, " +
    ".js-restaurar-precio-venta"
).addClass("d-none");

    if (!item.product_id) {
        $unidad.prop("disabled", false);
        $presentacion.empty();
        $fila.find(".venta-precio-info, .venta-flete-info, .unidad-info").empty();
        return;
    }

    $precio.val(item.precio ?? "");

    if (item.especial) {
        $presentacion.empty()
            .append(new Option("Selecciona presentación", "0"));

        /*(r?.presentaciones || []).forEach(function(p) {
            $presentacion.append(new Option(p.nombre,p.id));
        });*/

        (r?.presentaciones || []).forEach(function(p) {

    const factor = Number(p.factor_numerador) /
                   Number(p.factor_denominador);

    let nombre = p.nombre;

    if (
        Number.isFinite(factor) &&
        factor > 0 &&
        p.codigo !== r.unidad_base &&
        !/m³|m3|kg|ton/i.test(nombre)
    ) {

        nombre += " · " +
            Number(factor.toFixed(4)) +
            " " +
            (r.unidad_base || "");

    }

    $presentacion.append(
        new Option(nombre, p.id)
    );

 });

        $presentacion.val(String(item.presentacion_id || 0))
            .prop("disabled", !r?.presentaciones?.length);

        $fila.find(".unidad-info").text("Material especial");

        const cantidadBase = Number(r?.cantidad_base);

 const unidadBase = r?.unidad_base === "M3"
    ? "m³"
    : (r?.unidad_base || "");

 $fila.find(".unidad-info").text(

    !r?.error &&
    Number.isFinite(cantidadBase) &&
    cantidadBase > 0

        ? "Total: " +
            cantidadBase.toLocaleString("es-MX", {
                maximumFractionDigits: 4
            }) +
            " " + unidadBase

        : "Material especial"

 );

        const requiereVehiculo =
    venta.tipo === "nota" &&
    Number(venta.destino_id) > 0;

 if (requiereVehiculo) {

    const plan = r?.logistica || null;

    const opciones = plan?.opciones || [];

    const recomendado = opciones.find(function(v) {

        return Number(v.id) === Number(plan.recomendado_id);

    });

    const seleccionado = plan?.seleccion || null;

    const $box = $fila.find(".js-vehiculo-box");

    const $vehiculo = $fila.find(".js-vehiculo-venta");

    $box.removeClass("d-none");

    $vehiculo.empty().append(

        new Option(

            recomendado

                ? "Automático · " + recomendado.nombre

                : "Selección automática",

            "0"

        )

    );

    opciones.forEach(function(v) {

        const texto = v.nombre + " · " +
            v.viajes +
            (v.viajes === 1 ? " viaje" : " viajes");

        $vehiculo.append(
            new Option(texto, String(v.id))
        );

    });

    const idManual = String(item.vehiculo_id || 0);

    const disponible = idManual === "0" ||
        opciones.some(function(v) {

            return String(v.id) === idManual;

        });

    if (!disponible) {

        $vehiculo.append(
            new Option(
                "Vehículo no compatible",
                idManual
            )
        );

    }

    $vehiculo.val(idManual).prop(

        "disabled",

        Boolean(
            venta.tipoBloqueado ||
            !plan
        )

    );

    const numero = new Intl.NumberFormat("es-MX", {
        maximumFractionDigits: 3
    });

    // LIMPIAR INFORMACIÓN DE LA COTIZACIÓN ANTERIOR

    $box.find(
        ".js-vehiculo-nombre," +
        ".js-vehiculo-carga," +
        ".js-vehiculo-viajes," +
        ".js-vehiculo-combustible," +
        ".js-vehiculo-costo," +
        ".js-vehiculo-capacidad-texto"
    ).empty();

    $box.find(".venta-logistica-capacidad")
        .addClass("d-none");

    if (!seleccionado) {

        $box.find(".js-vehiculo-nombre").text(

            plan?.error ||
            "Calculando transporte..."

        );

    } else {

        // VEHÍCULO ASIGNADO

        $box.find(".js-vehiculo-nombre").text(

            seleccionado.nombre +

            (idManual === "0"
                ? " · Recomendado"
                : " · Manual")

        );

        // PESO TOTAL DEL MATERIAL

        $box.find(".js-vehiculo-carga").text(

            "Carga total: " +
            numero.format(plan.peso_kg) +
            " kg"

        );

        // VIAJES

        $box.find(".js-vehiculo-viajes").text(

            seleccionado.viajes +

            (seleccionado.viajes === 1
                ? " viaje necesario"
                : " viajes necesarios")

        );

        // COMBUSTIBLE ESTIMADO

        if (seleccionado.litros_estimados !== null) {

            let combustible =

                numero.format(
                    seleccionado.litros_estimados
                ) +

                " L estimados";

            if (seleccionado.costo_combustible !== null) {

                combustible += " · " +

                    monedaMXN(
                        seleccionado.costo_combustible
                    );

            }

            $box.find(".js-vehiculo-combustible")
                .text(combustible);

        }

        // COSTO OPERATIVO

        $box.find(".js-vehiculo-costo").text(

            seleccionado.costo_operativo_estimado !== null

                ? "Costo operativo estimado: " +

                  monedaMXN(
                      seleccionado.costo_operativo_estimado
                  )

                : "Costo operativo pendiente de configurar."

        );

        // PORCENTAJE DE OCUPACIÓN POR PESO

        const cargaUtil = Number(
            seleccionado.carga_util_kg
        );

        const pesoViaje = Number(
            seleccionado.peso_maximo_viaje_kg
        );

        const ocupacion = cargaUtil > 0

            ? Math.min(
                100,
                pesoViaje / cargaUtil * 100
            )

            : 0;

        $box.find(".venta-logistica-capacidad")
            .removeClass("d-none");

        $box.find(".js-vehiculo-capacidad-barra")

            .css("width", ocupacion + "%")

            .toggleClass(
                "venta-logistica-casi-lleno",
                ocupacion >= 90
            );

        $box.find(".js-vehiculo-capacidad-texto").text(

            "Carga útil utilizada: " +

            numero.format(ocupacion) + "%"

        );

    }

 }

    } else {
        if (item.unidad && !$unidad.find("option").filter(function() {
            return this.value === item.unidad;
        }).length) {
            $unidad.append(new Option(item.unidad,item.unidad));
        }

        $unidad.val(item.unidad).prop("disabled", true);
        $fila.find(".unidad-info").text("Unidad del catálogo");
    }

    const lista = (venta.contextoCatalogos?.listas || []).find(
        l => Number(l.id) === Number(r?.tipo_precio_id)
    );

    const mensaje = r?.error_clave === "FLETE_NO_CONFIGURADO"
    ? "Sin tarifa de entrega. Configura el flete antes de cobrar."
    : r?.error || (item.variable ? "Precio variable" :
        r?.precio_destino ? "Precio final de entrega" :
        lista?.nombre || "Precio automático");

    $fila.find(".venta-precio-info")
        .text(mensaje)
        .toggleClass("text-danger", Boolean(r?.error));

        $fila.find(".js-configurar-flete-venta").toggleClass(
    "d-none",
    !window.CSM_ES_ADMIN ||
    venta.tipo !== "nota" ||
    !(Number(venta.destino_id) > 0) ||
    r?.error_clave !== "FLETE_NO_CONFIGURADO"
 );

    $fila.find(".venta-flete-info").text(
        Number(r?.flete) > 0
            ? "Incluye " + monedaMXN(r.flete) + " de flete"
            : r?.precio_destino ? "Precio de entrega" : ""
    );

    $fila.find(".js-restaurar-precio-venta")

    .toggleClass(

        "d-none",

        !item.product_id ||

        item.especial ||

        item.variable ||

        item.precio_manual_venta == null

    )

    .prop("disabled", Boolean(venta.tipoBloqueado));

 if (r?.precio_editado && !r.error) {

    $fila.find(".venta-precio-info").text(

        "Precio editado · Catálogo: " +

        monedaMXN(r.precio_catalogo)

    );

 }
}

function configurarFleteDesdeVenta(item) {
    const venta = state.ventaNota;
    const r = item.cotizacion;

    if (!window.CSM_ES_ADMIN || venta.tipo !== "nota" ||
        venta.tipoBloqueado || venta.comercialPendiente ||
        venta.errorContexto || !r ||
        r.error_clave !== "FLETE_NO_CONFIGURADO" ||
        Number(r.destino_id) !== Number(venta.destino_id) ||
        Number(r.destino_id) <= 0) return;

    const destino = Number(r.destino_id);
    const grupo = r.grupo_flete;
    const presentacion = r.unidad;
    const version = venta.comercialVersion;

    const unidades = {
        M3: [["M3","Por metro cúbico"]],
        PZA: [["PZA","Por pieza"],["MILLAR","Por millar"]],
        KG: [["TON","Por tonelada"]],
        TON: [["TON","Por tonelada"]]
    };

    const opciones = [
        ...(unidades[r.unidad_base] || []),
        ["ENTREGA","Por entrega del renglón"]
    ];

   opciones.push(
    ["VIAJE", "Por viaje de transporte"]
);

if (
    grupo === "PETREO" &&
    presentacion === "BOTE"
) {

    opciones.push(
        ["BOTE", "Por bote"]
    );

}

    Swal.fire({
        title: "Configurar flete",
        html: `
            <div class="text-start venta-flete-modal">
                <div class="venta-flete-contexto mb-3">
                    <strong id="vfDestino"></strong>
                    <small class="d-block mt-1" id="vfMaterial"></small>
                </div>
                <label for="vfAlcance" class="form-label">Aplicar tarifa a</label>
                <select id="vfAlcance" class="form-select mb-3">
                    <option value="ESPECIFICA">Esta presentación</option>
                    <option value="TODAS">Todas las presentaciones del grupo</option>
                </select>
                <label for="vfUnidad" class="form-label">Forma de cobro</label>
                <select id="vfUnidad" class="form-select mb-2"></select>
                <small id="vfAyuda" class="text-secondary d-block mb-3"></small>
                <label for="vfImporte" class="form-label">Importe de flete ($)</label>
                <div class="input-group">
                    <span class="input-group-text">$</span>
                    <input id="vfImporte" type="number" class="form-control"
                           min="0.01" max="1000000" step="0.01"
                           placeholder="0.00">
                </div>
                <div class="form-text mt-3">
                    La tarifa quedará disponible para futuras ventas
                    de este destino y grupo de materiales.
                </div>
            </div>`,
        confirmButtonText: "Guardar y recalcular",
        cancelButtonText: "Cancelar",
        confirmButtonColor: "#086b47",
        showCancelButton: true,
        showLoaderOnConfirm: true,
        allowOutsideClick: () => !Swal.isLoading(),
        allowEscapeKey: () => !Swal.isLoading(),
        focusConfirm: false,

        didOpen: function() {
            const $modal = $(Swal.getPopup());

            $modal.find("#vfDestino").text(r.destino_nombre);
            $modal.find("#vfMaterial").text(
                item.nombre + " · " + r.presentacion
            );

            const $unidad = $modal.find("#vfUnidad");
            opciones.forEach(([id,nombre]) =>
                $unidad.append(new Option(nombre,id))
            );

            $modal.find("#vfUnidad, #vfAlcance").on("change", function() {

    const todas = $modal.find("#vfAlcance").val() === "TODAS";

    $unidad.find(
        'option[value="VIAJE"], option[value="BOTE"]'
    ).prop("disabled", todas);

    if (
        todas &&
        ["VIAJE", "BOTE"].includes($unidad.val())
    ) {

        const primera = $unidad.find(
            "option:not(:disabled)"
        ).first().val();

        $unidad.val(primera);

    }

    const unidad = $unidad.val();

    const ayuda = {

        BOTE: "Se multiplica por el número de botes vendidos.",

        M3: "Se multiplica por el volumen total en m³.",

        PZA: "Se multiplica por el número de piezas.",

        MILLAR: "Se multiplica por la cantidad de millares.",

        TON: "Se multiplica por el peso total en toneladas.",

        VIAJE: "Se cobra por cada viaje de transporte necesario.",

        ENTREGA: "Se cobra una vez por este renglón, independientemente de su cantidad."

    };

    $modal.find("#vfAyuda").text(ayuda[unidad] || "");

});

            $unidad.trigger("change");
            $modal.find("#vfImporte").trigger("focus");
        },

        preConfirm: async function() {
            const $modal = $(Swal.getPopup());
            const importe = String($modal.find("#vfImporte").val() || "");
            const alcance = $modal.find("#vfAlcance").val();
            const unidad = $modal.find("#vfUnidad").val();

            if (state.ventaNota !== venta ||
                venta.comercialVersion !== version ||
                Number(venta.destino_id) !== destino ||
                venta.tipoBloqueado) {
                Swal.showValidationMessage("La venta cambió. Cierra y vuelve a configurar.");
                return false;
            }

            if (!/^\d{1,7}(?:\.\d{1,2})?$/.test(importe) ||
                Number(importe) <= 0 || Number(importe) > 1000000) {
                Swal.showValidationMessage("Captura un importe de flete válido.");
                return false;
            }

            if (!opciones.some(o => o[0] === unidad) || (alcance === "TODAS" &&["VIAJE", "BOTE"].includes(unidad))) {
                Swal.showValidationMessage("Selecciona una forma de cobro compatible.");
                return false;
            }

            try {
                const respuesta = await $.ajax({
                    url: "php/index.php",
                    type: "POST",
                    dataType: "json",
                    data: {
                        action: "operarCosteoComercial",
                        operacion: "publicar_flete",
                        datos: JSON.stringify({
                            destino_id: destino,
                            grupo_flete: grupo,
                            presentacion: alcance === "TODAS"
                                ? "TODAS" : presentacion,
                            unidad_cobro: unidad,
                            observaciones: "Tarifa configurada desde ventas.",
                            conceptos: [{
                                concepto: "Flete",
                                cantidad: "1",
                                precio: importe
                            }]
                        })
                    }
                });

                if (respuesta.status !== "ok") {
                    Swal.showValidationMessage(respuesta.answer);
                    return false;
                }

                return respuesta.results;

            } catch (xhr) {
                Swal.showValidationMessage(
                    xhr.responseJSON?.answer ||
                    "No se confirmó la publicación. Revisa las tarifas antes de reintentar."
                );
                return false;
            }
        }

    }).then(function(resultado) {
        if (!resultado.isConfirmed) return;

        if (state.ventaNota === venta && $("#formVentaNota").length) {
            actualizarPreciosVenta();
        }

        Swal.fire({
            toast: true,
            position: "top-end",
            icon: "success",
            title: "Tarifa guardada",
            showConfirmButton: false,
            timer: 2200
        });
    });
}

function bindUnidadesVenta() {
    const $doc = $(document);

    $doc.on("input",
        '#detalleVentaNota [data-item-campo="nombre"], #detalleVentaNota [data-item-campo="codigo"]',
        function() {
            const $fila = $(this).closest("tr");
            const item = obtenerItemUnidad($fila);

            if (!item || !item.product_id) return;

            const campo = $(this).attr("data-item-campo");

            if (campo === "nombre") {
                item.codigo = "";
                $fila.find('[data-item-campo="codigo"]').val("");
            } else {
                item.nombre = "";
                $fila.find('[data-item-campo="nombre"]').val("");
            }

            Object.assign(item, {
                product_id: null,
                image_path: "",
                barcode: "",
                origen: "MANUAL",
                especial: false,
                variable: false,
                presentacion_id: 0,
                precio_manual_venta: null,
                vehiculo_id: 0,
                cotizacion: null,
                unidad: "",
                unidadCatalogo: false,
                precio: ""
            });

            $fila.find('[data-item-campo="unidad"]').val("");
            $fila.find('[data-item-campo="precio"]').val("");

            pintarArticuloComercialVenta(item);
            actualizarPreciosVenta();
        }
    );

    $doc.on("input change",
        '#detalleVentaNota [data-item-campo="cantidad"], #detalleVentaNota [data-item-campo="precio"]',
        function() {
            const item = obtenerItemUnidad($(this).closest("tr"));

            if (!item || !item.product_id) return;

            if (state.ventaNota.tipoBloqueado) return;

            if ($(this).attr("data-item-campo") === "cantidad") {

                item.cantidad = this.value;

            } else if (!item.especial) {

                item.precio = this.value;

                if (!item.variable) {

                    item.precio_manual_venta = this.value;

                }

            }

            actualizarPreciosVenta();
        }
    );

    $doc.on("change",
        "#detalleVentaNota .js-presentacion-venta, #detalleVentaNota .js-vehiculo-venta",
        function() {
            const item = obtenerItemUnidad($(this).closest("tr"));
            if (!item || !item.product_id) return;

            if ($(this).hasClass("js-presentacion-venta")) {
                item.presentacion_id = Number(this.value || 0);
                item.vehiculo_id = 0;
            } else {
                item.vehiculo_id = Number(this.value || 0);
            }

            actualizarPreciosVenta();
        }
    );

    $doc.on("input change",
    "#notaCliente, #ventaDestino, #ventaTipoPrecioManual",
    function(event) {
        const v = state.ventaNota;
        if (v.tipoBloqueado) return;

        if (this.id === "ventaDestino") {
    if (event.type !== "change") return;

    v.destino_id = this.value;
    v.direccion = "";

    $("#ventaBuscarDestino").val("");

    $("#ventaBusquedaDestinoInfo").empty();

    v.items.forEach(i => i.vehiculo_id = 0);

    $("#notaDireccion, #ventaDireccionLibre")
        .val("")
        .removeClass("is-invalid");

    $("#ventaDireccionAlternativa").prop("open", false);

        } else if (this.id === "ventaTipoPrecioManual") {
            if (event.type !== "change") return;
            v.tipo_precio_manual = this.value;
        }

        actualizarContextoVentaUI();
        actualizarPreciosVenta();
    }

    
 );

   

    $doc.on("click","#btnReintentarContextoVenta",cargarContextoComercialVenta);

    $doc.on("click", ".js-configurar-flete-venta", function() {
        const item = obtenerItemUnidad($(this).closest("tr"));
        if (item) configurarFleteDesdeVenta(item);
    });

    $doc.on("click","#btnConfigurarDestinoVenta",function() {
        if (!window.CSM_ES_ADMIN) return;
        renderAdminCosteo();
    });

    $doc.on("hidden.bs.modal","#ccModalCatalogos",function() {
        if ($("#formVentaNota").length && !state.ventaNota.tipoBloqueado) {
            cargarContextoComercialVenta();
        }
    });

    $doc.on("focus", "#ventaBuscarDestino", function() {

    const $input = $(this);

    if (!$input.autocomplete("instance")) {

        $input.autocomplete({

            minLength: 0,

            delay: 0,

            source: function(request, response) {

                const normalizar = valor => String(valor || "")

                    .normalize("NFD")

                    .replace(/[\u0300-\u036f]/g, "")

                    .toLowerCase()

                    .trim();

                const buscar = normalizar(request.term);

                const destinos = $("#ventaDestino option")

                    .toArray()

                    .filter(function(option) {

                        return !option.disabled &&

                            option.value !== "LIBRE" &&

                            normalizar(option.text)
                                .includes(buscar);

                    })

                    .map(function(option) {

                        return {

                            label: option.text,

                            value: option.text,

                            id: option.value

                        };

                    });

                response(destinos.slice(0, 20));

                $("#ventaBusquedaDestinoInfo").text(

                    destinos.length

                        ? ""

                        : window.CSM_ES_ADMIN

                            ? "No encontramos ese destino. Puedes registrarlo desde Administrar destinos."

                            : "No encontramos ese destino. Solicita su registro a administración."

                );

            },

            select: function(event, ui) {

                event.preventDefault();

                $("#ventaDestino")

                    .val(String(ui.item.id))

                    .trigger("change");

                $input.val("");

                $("#ventaBusquedaDestinoInfo").empty();

            },

            focus: function(event) {

                event.preventDefault();

            }

        });

    }

    $input.autocomplete("search", this.value);

});

$doc.on("click", ".js-restaurar-precio-venta", function() {

    if (state.ventaNota.tipoBloqueado) return;

    const item = obtenerItemUnidad(
        $(this).closest("tr")
    );

    if (!item || !item.product_id) return;

    item.precio_manual_venta = null;

    actualizarPreciosVenta();

});

}

async function abrirMaterialesEspecialesVenta() {

    const venta = state.ventaNota;
    const versionVista = state.versionVista;

    const vistaValida = () =>
        state.ventaNota === venta &&
        state.versionVista === versionVista &&
        $("#formVentaNota").length > 0 &&
        !venta.tipoBloqueado &&
        !state.guardandoVentaNota &&
        !state.guardandoVentaRapida &&
        !state.escaneandoVenta;

    if (!vistaValida()) return;

    let peticion = null;
    let temporizador = null;
    let seleccionado = null;
    let secuencia = 0;

    await Swal.fire({

        title: "Materiales especiales",

        html: `
            <div class="text-start">

                <p class="small text-secondary">
                    Selecciona un material para agregarlo
                    directamente a la venta.
                </p>

                <div class="input-group mb-3">

                    <span class="input-group-text bg-white">
                        <i class="bi bi-search"></i>
                    </span>

                    <input type="search"
                           id="buscarEspecialVenta"
                           class="form-control"
                           maxlength="100"
                           autocomplete="off"
                           placeholder="Buscar material o código...">

                </div>

                <div id="listaEspecialesVenta"
                     class="venta-especial-lista"
                     aria-live="polite">
                </div>

                <small class="text-secondary d-block mt-3">
                    El precio se calculará según la presentación,
                    el cliente y el destino de entrega.
                </small>

            </div>
        `,

        width: "540px",

        showConfirmButton: false,

        showCloseButton: true,

        showCancelButton: true,

        cancelButtonText: "Cerrar",

        heightAuto: false,

        didOpen: function() {

            const $popup = $(Swal.getPopup());

            const $buscar = $popup.find("#buscarEspecialVenta");
            const $lista = $popup.find("#listaEspecialesVenta");

            function consultar() {

                const version = ++secuencia;

                if (peticion) peticion.abort();

                $lista.html(`
                    <div class="text-center py-4 text-secondary">
                        <span class="spinner-border
                                     spinner-border-sm me-2"></span>
                        Consultando materiales...
                    </div>
                `);

                peticion = $.ajax({

                    url: "php/index.php",
                    type: "POST",
                    dataType: "json",

                    data: {
                        action: "buscarProductosVenta",
                        modo: "ESPECIALES",
                        buscar: $buscar.val().trim()
                    }

                }).done(function(r) {

                    if (
                        version !== secuencia ||
                        !vistaValida() ||
                        !document.contains($lista[0])
                    ) return;

                    $lista.empty();

                    if (
                        r.status !== "ok" ||
                        !Array.isArray(r.results)
                    ) {

                        $lista.text(
                            r.answer ||
                            "No se pudieron consultar los materiales."
                        );

                        return;
                    }

                    if (!r.results.length) {

                        $lista.html(`
                            <div class="text-center py-4 text-secondary">
                                <i class="bi bi-box-seam
                                          fs-2 d-block mb-2"></i>
                                No se encontraron materiales.
                            </div>
                        `);

                        return;
                    }

                    r.results.forEach(function(p) {

                         const disponible = Number(p.configurado_venta) === 1;

    const $boton = $("<button>", {
        type: "button",
        class: "venta-especial-item",
        disabled: !disponible
    });

                        const $foto = $("<span>", {

                            class: "venta-especial-foto"

                        });

                        const $icono = $("<i>", {

                            class: "bi bi-layers fs-4"

                        }).appendTo($foto);

                        const ruta = rutaImagenProducto(
                            p.image_path
                        );

                        if (ruta) {

                            const $img = $("<img>", {

                                alt: p.nombre,

                                class: "d-none"

                            });

                            $img.on("load", function() {

                                $icono.addClass("d-none");

                                $(this).removeClass("d-none");

                            }).on("error", function() {

                                $(this).addClass("d-none");

                                $icono.removeClass("d-none");

                            });

                            $foto.append($img);

                            $img.attr("src", ruta);
                        }

                        const $info = $("<span>", {

                            class: "venta-especial-info"

                        });

                        $("<strong>").text(
                            p.nombre
                        ).appendTo($info);

                        $("<small>").text(
                            (p.codigo || "Sin código") +
                            " · " +
                            p.unidad
                        ).appendTo($info);

                        $("<small>", {

    class: disponible
        ? "text-success"
        : "text-warning"

}).text(
    disponible
        ? "Precio por presentación"
        : "Pendiente de configuración"
).appendTo($info);

                        $boton.append(

                            $foto,

                            $info,

                            $("<i>", {
    class: disponible
        ? "bi bi-plus-circle text-success fs-5"
        : "bi bi-lock text-secondary fs-5"
})

                        );

                        $boton.on("click", function() {

                            if (!vistaValida()) return;

                            seleccionado = p;

                            Swal.close();

                        });

                        $lista.append($boton);

                    });

                    if (r.results.length === 12) {

                        $("<small>", {
                            class: "text-secondary d-block p-2"
                        }).text(
                            "Se muestran hasta 12 resultados. " +
                            "Escribe un nombre para encontrar otros materiales."
                        ).appendTo($lista);

                    }

                }).fail(function(xhr, estado) {

                    if (
                        estado === "abort" ||
                        version !== secuencia ||
                        !document.contains($lista[0])
                    ) return;

                    $lista.text(
                        xhr.responseJSON?.answer ||
                        "No se pudieron consultar los materiales."
                    );

                });

            }

            $buscar.on("input", function() {

                clearTimeout(temporizador);

                secuencia++;

                if (peticion) peticion.abort();

                temporizador = setTimeout(
                    consultar, 280
                );

            });

            consultar();

        },

        willClose: function() {

            secuencia++;

            clearTimeout(temporizador);

            if (peticion) peticion.abort();

        }

    });

    if (!seleccionado || !vistaValida()) return;

    const resultado = agregarProductoEscaneadoVenta(
        seleccionado
    );

    if (!resultado.ok) {

        Swal.fire(
            "No fue posible agregar el material",
            resultado.mensaje,
            "warning"
        );

        return;
    }

    Swal.fire({

        toast: true,

        position: "top-end",

        icon: "success",

        title: seleccionado.nombre + " agregado",

        showConfirmButton: false,

        timer: 2200

    });

}

/* ==========================================
   ASIGNAR PRODUCTO DEL CATÁLOGO A LA VENTA
========================================== */

function aplicarProductoCatalogoVenta(item, producto) {

    if (
    producto?.modo_precio === "ESPECIAL" &&
    Number(producto.configurado_venta) !== 1
) {

    Swal.fire({
        icon: "warning",
        title: "Material no disponible",
        text: "El material todavía no tiene completa su configuración comercial.",
        confirmButtonColor: "#086b47"
    });

    return false;
}

    const id = Number(producto?.id);

    if (
        !item ||
        !Number.isSafeInteger(id) ||
        id < 1
    ) return false;

    const $fila = $(

        "#detalleVentaNota tr[data-item-id='" +

        item.id +

        "']"

    );

    if (!$fila.length) return false;

    Object.assign(item, {
        product_id: id,
        image_path: String(producto.image_path || ""),
        barcode: String(producto.barcode || ""),
        origen: "CATALOGO",
        codigo: String(producto.codigo || ""),
        nombre: String(producto.nombre || ""),
        unidad: String(producto.unidad || ""),
        unidadCatalogo: true,
        especial: producto.modo_precio === "ESPECIAL",
        variable: Number(producto.precio_variable) === 1,
        presentacion_id: 0,
        precio_manual_venta: null,
        vehiculo_id: 0,
        cotizacion: null,
        precio: producto.modo_precio !== "ESPECIAL" &&
            Number(producto.precio_variable) === 1
                ? String(producto.precio ?? "")
                : ""
    });

    $fila.find('[data-item-campo="codigo"]').val(item.codigo);
    $fila.find('[data-item-campo="nombre"]').val(item.nombre);

    pintarArticuloComercialVenta(item);

    actualizarPreciosVenta();

    return true;
}

function activarAutocompleteProducto(fila) {
    const $fila = $(fila);

    if (!$.fn.autocomplete) {
        console.error("No se cargó jQuery UI Autocomplete.");
        return;
    }

    const $campos = $fila.find(
        '[data-item-campo="nombre"], [data-item-campo="codigo"]'
    );

    $campos.autocomplete({
        minLength: 2,
        delay: 280,
        appendTo: "body",
        autoFocus: false,

        source: function(request, response) {
            $.ajax({
                type: "POST",
                url: "php/index.php",
                dataType: "json",
                data: {
                    action: "buscarProductosVenta",
                    buscar: request.term
                }
            }).done(function(data) {
                const productos = data &&
                    data.status === "ok" &&
                    Array.isArray(data.results)
                    ? data.results
                    : [];

                response(productos.map(function(p) {

                    const precio = p.modo_precio === "ESPECIAL"

    ? Number(p.configurado_venta) === 1
        ? "Por presentación"
        : "Pendiente de configuración"

    : Number(p.precio_variable) === 1
        ? "Precio variable"
        : p.precio === ""
            ? "Sin precio"
            : monedaMXN(p.precio) + " público";

                    const existencias = p.stock !== null && p.stock !== undefined
    ? " | Stock: " + String(p.stock)
        .replace(/(\.\d*?)0+$/, "$1")
        .replace(/\.$/, "")
    : "";

return {
    label: p.nombre +
        " | " + (p.codigo || "Sin código") +
        " | " + (p.unidad || "Sin unidad") +
        " | " + precio +
        existencias,
    value: p.nombre,
    producto: p
};
                }));
            }).fail(function() {
                response([]);
            });
        },

   select: function(event, ui) {

    const item = obtenerItemUnidad($fila);

    if (!aplicarProductoCatalogoVenta(
        item,
        ui.item.producto
    )) {

        return false;

    }

    if (item.variable) {

        $fila.find('[data-item-campo="precio"]')

            .trigger("focus");

    } else {

        $fila.find('[data-item-campo="cantidad"]')

            .trigger("focus")

            .select();

    }

    return false;

}
    });
}


//vales material


const vmEstado = {
    version: 0,
    ventaId: 0,
    datos: null,
    clientes: [],
    tipo: "CARGA",
    edicion: null,
    solicitud: null,
    operando: false
};

function bindValesMaterial() {
    $(document).on("click", ".js-vales-venta", function() {
        const id = Number($(this).attr("data-id"));

        if (!window.CSM_ES_ADMIN ||
            !Number.isSafeInteger(id) || id < 1) return;

        abrirValesMaterial(id);
    });

    $("#vmModal").on("hidden.bs.modal", function() {
        vmEstado.version++;
        vmEstado.ventaId = 0;
        vmEstado.datos = null;
        vmEstado.clientes = [];
        vmEstado.edicion = null;
        vmEstado.operando = false;
    });

    $("#vmReintentar").on("click", function() {
        if (vmEstado.ventaId) vmConsultar(vmEstado.version);
    });

    $("#vmNuevaCarga").on("click", function() {
        vmAbrirFormulario("CARGA");
    });

    
$("#vmNuevaDescarga").on("click", function() {
    if (!vmEstado.datos || vmEstado.operando) return;

    const cargas = (vmEstado.datos.vales || []).filter(function(v) {
        return v.tipo === "CARGA" &&
            v.estado !== "ANULADO";
    });

    const hayDisponible = cargas.some(function(c) {
        return vmDisponibleDescarga(c, null) > 0;
    });

    if (!hayDisponible) {
        const aviso = document.getElementById("vmAvisoDescarga");

        if (aviso) {
            aviso.classList.remove("d-none");
            aviso.scrollIntoView({
                behavior: "smooth",
                block: "center"
            });
        }

        return;
    }

    vmAbrirFormulario("DESCARGA");
});


    $("#vmVolver, #vmCancelar").on("click", vmVolverListado);
    $("#vmArticulo, #vmCarga").on("change", vmActualizarDisponible);

    $("#vmFormulario").on("submit", function(e) {
        e.preventDefault();
        vmGuardar();
    });

    $(document).on("click", ".js-vm-editar", function() {
        vmAbrirFormulario(null, Number($(this).attr("data-id")));
    });

    $(document).on("click", ".js-vm-confirmar", function() {
        vmConfirmar(Number($(this).attr("data-id")));
    });

    $(document).on("click", ".js-vm-anular", function() {
        vmAnular(Number($(this).attr("data-id")));
    });

    $(document).on("click", ".js-vm-imprimir", function() {
        vmImprimir(Number($(this).attr("data-id")));
    });


$("#vmModal").on("hide.bs.modal", function() {
    const activo = document.activeElement;

    if (activo && this.contains(activo) &&
        typeof activo.blur === "function") {
        activo.blur();
    }
});

}

function vmEscala(valor) {
    const t = String(valor ?? "").trim();

    if (!/^\d{1,10}(?:\.\d{1,4})?$/.test(t)) {
        return null;
    }

    const partes = t.split(".");
    const n = Number(partes[0]) * 10000 +
        Number((partes[1] || "").padEnd(4, "0"));

    return Number.isSafeInteger(n) ? n : null;
}

function vmFormato(n) {
    return (n / 10000).toLocaleString("es-MX", {
        minimumFractionDigits: 0,
        maximumFractionDigits: 4
    });
}

function vmError(xhr) {
    const r = xhr && (xhr.responseJSON || xhr);

    return r && r.answer
        ? r.answer
        : "No se pudo completar la operación. Intenta nuevamente.";
}

function abrirValesMaterial(ventaId) {
    vmEstado.version++;
    vmEstado.ventaId = ventaId;
    vmEstado.datos = null;
    vmEstado.clientes = [];
    vmEstado.edicion = null;
    vmEstado.operando = false;

    $("#vmNotaFolio").text("Consultando nota...");
    $("#vmResumenArticulos, #vmListaVales").empty();
    $("#vmFormularioPanel").addClass("d-none");
    $("#vmListadoPanel").removeClass("d-none");

    bootstrap.Modal.getOrCreateInstance(
        document.getElementById("vmModal")
    ).show();

    vmConsultar(vmEstado.version);
    vmConsultarClientes(vmEstado.version);
}

function vmConsultar(version) {
    $("#vmContenido, #vmErrorConsulta").addClass("d-none");
    $("#vmCargando").removeClass("d-none");

    $.ajax({
        url: "php/index.php",
        type: "POST",
        dataType: "json",
        data: {
            action: "getPreparacionValesMaterial",
            venta_id: vmEstado.ventaId
        }
    }).done(function(r) {
        if (version !== vmEstado.version) return;

        if (!r || r.status !== "ok" || !r.results) {
            vmMostrarError(vmError(r));
            return;
        }

        vmEstado.datos = r.results;

        $("#vmNotaFolio").text(
            r.results.venta.note_folio ||
            ("Nota #" + vmEstado.ventaId)
        );

        $("#vmClienteNota").text(
            r.results.venta.client_name || "Cliente sin nombre"
        );

        vmPintarResumen();
        vmPintarListado();
        vmVolverListado();

        $("#vmCargando, #vmErrorConsulta").addClass("d-none");
        $("#vmContenido").removeClass("d-none");

    }).fail(function(xhr) {
        if (version === vmEstado.version) {
            vmMostrarError(vmError(xhr));
        }
    });
}

function vmMostrarError(mensaje) {
    $("#vmCargando, #vmContenido").addClass("d-none");
    $("#vmErrorConsulta").removeClass("d-none");
    $("#vmErrorTexto").text(mensaje);
}

function vmConsultarClientes(version) {
    $.ajax({
        url: "php/index.php",
        type: "POST",
        dataType: "json",
        data: {
            action: "getClientes"
        }
    }).done(function(r) {
        if (version !== vmEstado.version) return;

        vmEstado.clientes = r &&
            r.status === "ok" &&
            Array.isArray(r.results)
            ? r.results.filter(function(c) {
                return Number(c.tipo) === 1;
            })
            : [];

        if (!$("#vmFormularioPanel").hasClass("d-none")) {
            vmRellenarClientes(true);
        }

    }).fail(function() {
        if (version !== vmEstado.version) return;
        vmEstado.clientes = [];
    });
}

function vmPintarResumen() {
    const datos = vmEstado.datos;
    const $contenedor = $("#vmResumenArticulos").empty();

    (datos.articulos || []).forEach(function(a) {
        const vendido = vmEscala(a.cantidad_vendida) || 0;
        const asignado = vmEscala(a.cantidad_asignada) || 0;
        const disponible = Math.max(0, vendido - asignado);

        const porcentaje = vendido > 0
            ? Math.max(0, Math.min(100, asignado / vendido * 100))
            : 0;

        const $card = $('<div class="vm-articulo"></div>');

        $card.append(
            $("<strong>").text(a.descripcion_producto || "Artículo")
        );

        $card.append(
            $("<small class='text-secondary d-block'></small>").text(
                "Vendido: " + vmFormato(vendido) + " " +
                (a.unidad || "") +
                " · En cargas: " + vmFormato(asignado) +
                " · Disponible: " + vmFormato(disponible)
            )
        );

        $card.append(
            $('<div class="vm-barra"><span></span></div>')
                .find("span")
                .css("width", porcentaje + "%")
                .end()
        );

        $contenedor.append($card);
    });

    if (!datos.articulos || !datos.articulos.length) {
        $contenedor.append(
            '<div class="text-secondary small">' +
            'Esta nota no contiene artículos.</div>'
        );
    }
}

function vmFolio(v) {
    return v.folio || (
        (v.tipo === "CARGA" ? "VC-" : "VD-") +
        String(v.id).padStart(6, "0")
    );
}




function vmPintarListado() {
    const datos = vmEstado.datos;
    const vales = datos.vales || [];

    const cargas = vales.filter(function(v) {
        return v.tipo === "CARGA" && v.estado !== "ANULADO";
    });

    const descargas = vales.filter(function(v) {
        return v.tipo === "DESCARGA" && v.estado !== "ANULADO";
    });

    const $lista = $("#vmListaVales").empty();

    $("#vmResumenVales").text(
        cargas.length + " carga(s) · " +
        descargas.length + " descarga(s)"
    );

    if (!vales.length) {
        $lista.append(
            '<div class="vm-vacio">' +
                '<i class="bi bi-clipboard2-check"></i>' +
                '<strong>Aún no hay vales</strong>' +
                '<span>Comienza creando una carga para asignar ' +
                'el material a un trabajador.</span>' +
            '</div>'
        );
    }

    ["CARGA", "DESCARGA"].forEach(function(tipo) {
        const grupo = vales.filter(function(v) {
            return v.tipo === tipo;
        });

        if (!grupo.length) return;

        $lista.append(
            $("<h4 class='h6 fw-bold mt-4 mb-3'></h4>").text(
                tipo === "CARGA"
                    ? "Cargas registradas"
                    : "Descargas registradas"
            )
        );

        grupo.forEach(function(v) {
            const $card = $('<div class="vm-vale"></div>');
            const $head = $('<div class="vm-vale-head"></div>');
            const $identidad = $('<div class="min-w-0"></div>');

            $identidad.append(
                $("<strong>").text(
                    vmFolio(v) + " · " +
                    (v.descripcion_producto || "Artículo")
                )
            );

            $identidad.append(
                $("<div class='text-secondary small'></div>").text(
                    vmFormato(vmEscala(v.cantidad) || 0) +
                    " " + (v.unidad || "") +
                    " · " +
                    (v.colaborador || "Colaborador no disponible")
                )
            );

            $head.append($identidad);

            const $estado = $('<span class="vm-estado"></span>')
                .addClass(
                    v.estado === "REALIZADO"
                        ? "realizado"
                        : v.estado === "ANULADO"
                            ? "anulado"
                            : "pendiente"
                )
                .text(
                    v.estado === "REALIZADO"
                        ? "Realizado"
                        : v.estado === "ANULADO"
                            ? "Anulado"
                            : "Pendiente"
                );

            $head.append($estado);
            $card.append($head);

            const detalle = tipo === "CARGA"
                ? "Vehículo: " + (v.vehiculo || "Sin vehículo") +
                    (v.codigo_embarque
                        ? " · Embarque: " + v.codigo_embarque
                        : "")
                : "Destinatario: " +
                    (v.destinatario || "Sin nombre") +
                    " · Procede de carga #" + v.carga_id;

            $card.append(
                $("<div class='vm-vale-detalle'></div>").text(detalle)
            );

            if (v.indicaciones) {
                $card.append(
                    $("<div class='vm-indicaciones'></div>")
                        .text(v.indicaciones)
                );
            }

            const $acciones = $('<div class="vm-vale-acciones"></div>');

            if (v.estado !== "ANULADO") {
                $acciones.append(
                    vmBotonVale(
                        "js-vm-imprimir", "printer",
                        "Imprimir", v.id, "btn-outline-secondary"
                    )
                );
            }

            if (v.estado === "PENDIENTE") {
                $acciones.append(
                    vmBotonVale(
                        "js-vm-editar", "pencil",
                        "Editar", v.id, "btn-outline-secondary"
                    )
                );

                const $confirmar = vmBotonVale(
                    "js-vm-confirmar",
                    "check2-circle",
                    "Confirmar " +
                        (tipo === "CARGA" ? "carga" : "descarga"),
                    v.id,
                    "btn-success"
                );

                const cargaOrigen = vales.find(function(c) {
                    return Number(c.id) === Number(v.carga_id);
                });

                if (tipo === "DESCARGA" &&
                    (!cargaOrigen ||
                     cargaOrigen.estado !== "REALIZADO")) {
                    $confirmar.prop("disabled", true).attr(
                        "title",
                        "Confirma primero la carga de origen"
                    );
                }

                $acciones.append($confirmar);

                $acciones.append(
                    vmBotonVale(
                        "js-vm-anular", "x-circle",
                        "Anular", v.id, "btn-outline-danger"
                    )
                );
            }

            $card.append($acciones);
            $lista.append($card);
        });
    });

    $("#vmNuevaCarga").prop(
        "disabled",
        !(datos.articulos || []).some(function(a) {
            return (vmEscala(a.cantidad_disponible) || 0) > 0;
        })
    );

    
const hayCargaDisponible = cargas.some(function(c) {
    return vmDisponibleDescarga(c, null) > 0;
});

const hayMaterialPorCargar = (datos.articulos || []).some(function(a) {
    return (vmEscala(a.cantidad_disponible) || 0) > 0;
});

$("#vmNuevaDescarga")
    .prop("disabled", false)
    .attr(
        "title",
        hayCargaDisponible
            ? "Asignar una nueva descarga"
            : "Consultar cómo habilitar otra descarga"
    );

const $aviso = $("#vmAvisoDescarga");

if (!cargas.length) {
    $aviso
        .removeClass("d-none")
        .empty()
        .append(
            $("<strong class='d-block mb-1'></strong>")
                .text("Primero debes crear una carga."),
            $("<span></span>").text(
                "La descarga necesita una carga de origen. " +
                "Selecciona Nueva carga para asignar el material."
            )
        );

} else if (!hayCargaDisponible) {
    let mensaje = "Todas las cantidades cargadas ya están " +
        "asignadas a descargas. ";

    if (hayMaterialPorCargar) {
        mensaje += "Puedes crear otra carga con el material " +
            "disponible de la nota, o editar una carga pendiente " +
            "para aumentar su cantidad. ";
    }

    mensaje += "También puedes editar o anular una descarga " +
        "pendiente para redistribuir su cantidad.";

    $aviso
        .removeClass("d-none")
        .empty()
        .append(
            $("<strong class='d-block mb-1'></strong>")
                .text("No queda cantidad disponible para otra descarga."),
            $("<span></span>").text(mensaje)
        );

} else {
    $aviso.addClass("d-none").empty();
}


    $("#vmSinColaboradores").toggleClass(
        "d-none",
        !!(datos.colaboradores || []).length
    );
}

function vmBotonVale(clase, icono, texto, id, estilo) {
    return $('<button type="button" class="btn btn-sm"></button>')
        .addClass(estilo + " " + clase)
        .attr("data-id", id)
        .append(
            '<i class="bi bi-' + icono + ' me-1"></i>',
            document.createTextNode(texto)
        );
}

function vmDisponibleDescarga(carga, edicion) {
    let usado = 0;

    (vmEstado.datos.vales || []).forEach(function(v) {
        if (v.tipo !== "DESCARGA" ||
            v.estado === "ANULADO") return;

        if (Number(v.carga_id) !== Number(carga.id)) return;

        if (edicion && Number(v.id) === Number(edicion.id)) {
            return;
        }

        usado += vmEscala(v.cantidad) || 0;
    });

    return Math.max(
        0,
        (vmEscala(carga.cantidad) || 0) - usado
    );
}

function vmVolverListado() {
    $("#vmFormularioPanel").addClass("d-none");
    $("#vmListadoPanel").removeClass("d-none");
    vmEstado.edicion = null;
}



function vmAbrirFormulario(tipo, id = null) {
    if (!vmEstado.datos || vmEstado.operando) return;

    const datos = vmEstado.datos;

    const edicion = id === null
        ? null
        : (datos.vales || []).find(function(v) {
            return Number(v.id) === id;
        });

    if (id !== null &&
        (!edicion || edicion.estado !== "PENDIENTE")) return;

    tipo = edicion ? edicion.tipo : tipo;

    if (!(datos.colaboradores || []).length) {
        Swal.fire(
            "Sin colaboradores",
            "Primero registra un trabajador en Configuración → Colaboradores.",
            "warning"
        );
        return;
    }

    vmEstado.tipo = tipo;
    vmEstado.edicion = edicion || null;
    vmEstado.solicitud = edicion
        ? null
        : generarIdSolicitudVenta();

    $("#vmFormulario")[0].reset();

    $("#vmFormTitulo").text(
        (edicion ? "Editar " : "Nueva ") +
        (tipo === "CARGA" ? "carga" : "descarga")
    );

    $("#vmFormDescripcion").text(
        tipo === "CARGA"
            ? "Indica quién prepara el material y, si aplica, el vehículo."
            : "Selecciona la carga de origen y asigna quién entregará el material."
    );

    $("#vmCampoArticulo, #vmCampoVehiculo, #vmCampoEmbarque")
        .toggleClass("d-none", tipo !== "CARGA");

    $("#vmCampoCarga, #vmCampoCliente")
        .toggleClass("d-none", tipo !== "DESCARGA");

    $("#vmCantidadLabel").text(
        tipo === "CARGA"
            ? "Cantidad a cargar *"
            : "Cantidad a descargar *"
    );

    const $trabajadores = $("#vmColaborador")
        .empty()
        .append(
            '<option value="">Selecciona un colaborador</option>'
        );

    datos.colaboradores.forEach(function(c) {
        $trabajadores.append(
            $("<option>")
                .val(c.id)
                .text((c.nombre + " " + c.apellidos).trim())
        );
    });

    if (edicion) {
        $trabajadores.val(String(edicion.colaborador_id));
    }

    const $vehiculos = $("#vmVehiculo")
        .empty()
        .append(
            '<option value="">Sin vehículo asignado</option>'
        );

    (datos.vehiculos || []).forEach(function(v) {
        $vehiculos.append(
            $("<option>")
                .val(v.id)
                .text(
                    v.nombre + " · " +
                    v.capacidad + " " + v.unidad_capacidad
                )
        );
    });

    if (edicion && edicion.vehiculo_id) {
        $vehiculos.val(String(edicion.vehiculo_id));
    }

    const $articulos = $("#vmArticulo").empty();

    (datos.articulos || []).forEach(function(a) {
        const permite =
            (vmEscala(a.cantidad_disponible) || 0) > 0 ||
            (edicion &&
             Number(edicion.venta_item_id) === Number(a.venta_item_id));

        if (permite) {
            $articulos.append(
                $("<option>")
                    .val(a.venta_item_id)
                    .text(
                        a.descripcion_producto + " · " + a.unidad
                    )
            );
        }
    });

    if (edicion && tipo === "CARGA") {
        $articulos.val(String(edicion.venta_item_id));
    }

    $articulos.prop("disabled", !!edicion);

    const $cargas = $("#vmCarga").empty();

    (datos.vales || []).filter(function(c) {
        return c.tipo === "CARGA" &&
            c.estado !== "ANULADO" &&
            (
                vmDisponibleDescarga(c, edicion) > 0 ||
                (edicion &&
                 Number(edicion.carga_id) === Number(c.id))
            );
    }).forEach(function(c) {
        $cargas.append(
            $("<option>")
                .val(c.id)
                .text(
                    vmFolio(c) + " · " +
                    c.descripcion_producto + " · " +
                    vmFormato(vmDisponibleDescarga(c, edicion)) +
                    " " + c.unidad + " disponibles"
                )
        );
    });

    if (edicion && tipo === "DESCARGA") {
        $cargas.val(String(edicion.carga_id));
    }

    $cargas.prop("disabled", !!edicion);

    $("#vmCantidad").val(
        edicion ? edicion.cantidad : ""
    );

    $("#vmEmbarque").val(
        edicion ? (edicion.codigo_embarque || "") : ""
    );

    $("#vmIndicaciones").val(
        edicion ? (edicion.indicaciones || "") : ""
    );

    vmRellenarClientes(false);
    vmActualizarDisponible();

    const hayOpciones = tipo === "CARGA"
        ? $articulos.children().length > 0
        : $cargas.children().length > 0;

    if (!hayOpciones) {
        Swal.fire(
            "Sin material disponible",
            "No hay cantidades disponibles para este tipo de vale.",
            "info"
        );
        return;
    }

    $("#vmListadoPanel").addClass("d-none");
    $("#vmFormularioPanel").removeClass("d-none");

    $("#vmFormularioPanel")[0].scrollIntoView({
        block: "start",
        behavior: "smooth"
    });
}

function vmRellenarClientes(preservar) {
    if (!vmEstado.datos) return;

    const $select = $("#vmCliente");
    const previo = String($select.val() || "");
    const nota = vmEstado.datos.venta;

    const preferido = vmEstado.edicion
        ? String(vmEstado.edicion.cliente_id || "")
        : String(nota.cliente_id || "");

    $select.empty();

    const vistos = new Set();

    if (nota.cliente_id) {
        $select.append(
            $("<option>")
                .val(nota.cliente_id)
                .text(
                    nota.client_name + " (cliente de la nota)"
                )
        );

        vistos.add(String(nota.cliente_id));
    }

    vmEstado.clientes.forEach(function(c) {
        if (vistos.has(String(c.id))) return;

        $select.append(
            $("<option>")
                .val(c.id)
                .text(
                    (c.nombre + " " + (c.apellido || "")).trim()
                )
        );

        vistos.add(String(c.id));
    });

    $select.val(
        preservar && vistos.has(previo)
            ? previo
            : preferido
    );

    $("#vmAvisoCliente").toggleClass(
        "d-none",
        vmEstado.clientes.length > 0
    );
}

function vmActualizarDisponible() {
    if (!vmEstado.datos) return;

    const edicion = vmEstado.edicion;

    let maximo = 0;
    let nombre = "";
    let unidad = "";

    if (vmEstado.tipo === "CARGA") {
        const id = Number($("#vmArticulo").val());

        const a = (vmEstado.datos.articulos || []).find(
            function(x) {
                return Number(x.venta_item_id) === id;
            }
        );

        if (a) {
            maximo = (vmEscala(a.cantidad_disponible) || 0) +
                (
                    edicion &&
                    Number(edicion.venta_item_id) === id
                        ? (vmEscala(edicion.cantidad) || 0)
                        : 0
                );

            nombre = a.descripcion_producto;
            unidad = a.unidad;
        }

    } else {
        const id = Number($("#vmCarga").val());

        const c = (vmEstado.datos.vales || []).find(
            function(x) {
                return Number(x.id) === id &&
                    x.tipo === "CARGA";
            }
        );

        if (c) {
            maximo = vmDisponibleDescarga(c, edicion);
            nombre = c.descripcion_producto;
            unidad = c.unidad;
        }
    }

    $("#vmProductoInfo").text(
        nombre
            ? nombre + " · " + unidad
            : "Selecciona el material"
    );

    $("#vmDisponibleInfo").text(
        "Disponible: " + vmFormato(maximo) + " " + unidad
    );

    $("#vmCantidad").attr(
        "max",
        (maximo / 10000).toFixed(4)
    );
}



function vmGuardar() {
    if (!vmEstado.datos || vmEstado.operando) return;

    const datos = vmEstado.datos;
    const edicion = vmEstado.edicion;
    const tipo = vmEstado.tipo;

    const articuloId = tipo === "CARGA"
        ? Number($("#vmArticulo").val())
        : null;

    const cargaId = tipo === "DESCARGA"
        ? Number($("#vmCarga").val())
        : null;

    const carga = tipo === "DESCARGA"
        ? (datos.vales || []).find(function(v) {
            return Number(v.id) === cargaId &&
                v.tipo === "CARGA";
        })
        : null;

    const itemId = tipo === "CARGA"
        ? articuloId
        : carga
            ? Number(carga.venta_item_id)
            : 0;

    const colaboradorId = Number($("#vmColaborador").val());
    const cantidad = vmEscala($("#vmCantidad").val());
    const maximo = vmEscala(
        $("#vmCantidad").attr("max")
    ) || 0;

    if (!Number.isInteger(itemId) ||
        itemId < 1 ||
        !Number.isInteger(colaboradorId) ||
        colaboradorId < 1 ||
        cantidad === null ||
        cantidad <= 0 ||
        cantidad > maximo ||
        (tipo === "DESCARGA" && !carga)) {

        Swal.fire(
            "Revisa la asignación",
            "Selecciona el material, el colaborador y una cantidad válida que no supere lo disponible.",
            "warning"
        );
        return;
    }

    const payload = {
        action: "guardarValeMaterial",
        id: edicion ? edicion.id : 0,
        solicitud_id: edicion
            ? ""
            : vmEstado.solicitud,

        tipo: tipo,
        venta_id: vmEstado.ventaId,
        venta_item_id: itemId,
        colaborador_id: colaboradorId,

        cliente_id: tipo === "DESCARGA"
            ? $("#vmCliente").val()
            : "",

        vehiculo_id: tipo === "CARGA"
            ? $("#vmVehiculo").val()
            : "",

        carga_id: tipo === "DESCARGA"
            ? cargaId
            : "",

        codigo_embarque: tipo === "CARGA"
            ? $("#vmEmbarque").val().trim()
            : "",

        cantidad: $("#vmCantidad").val().trim(),
        indicaciones: $("#vmIndicaciones").val().trim()
    };

    if (tipo === "DESCARGA" && !payload.cliente_id) {
        Swal.fire(
            "Selecciona al destinatario",
            "Indica qué cliente recibirá el material.",
            "warning"
        );
        return;
    }

    vmEstado.operando = true;

    $("#vmGuardar")
        .prop("disabled", true)
        .text("Guardando...");

    const version = vmEstado.version;

    $.ajax({
        url: "php/index.php",
        type: "POST",
        dataType: "json",
        data: payload
    }).done(function(r) {
        if (version !== vmEstado.version) return;

        if (!r || r.status !== "ok") {
            Swal.fire(
                "No se pudo guardar",
                vmError(r),
                "warning"
            );
            return;
        }

        vmEstado.solicitud = null;
        vmConsultar(version);

    }).fail(function(xhr) {
        if (version !== vmEstado.version) return;

        Swal.fire(
            "No se pudo guardar",
            vmError(xhr),
            "error"
        );

    }).always(function() {
        if (version !== vmEstado.version) return;

        vmEstado.operando = false;

        $("#vmGuardar")
            .prop("disabled", false)
            .html(
                '<i class="bi bi-check2-circle me-1"></i>' +
                'Guardar vale'
            );
    });
}



function vmBuscarVale(id) {
    return vmEstado.datos &&
        (vmEstado.datos.vales || []).find(function(v) {
            return Number(v.id) === id;
        });
}

function vmConfirmar(id) {
    const v = vmBuscarVale(id);

    if (!v || v.estado !== "PENDIENTE" ||
        vmEstado.operando) return;

    Swal.fire({
        title: "¿Confirmar " +
            (v.tipo === "CARGA" ? "la carga" : "la descarga") +
            "?",
        text: "Esta acción marcará " +
            vmFormato(vmEscala(v.cantidad) || 0) +
            " " + v.unidad +
            " como material físicamente " +
            (v.tipo === "CARGA" ? "cargado." : "entregado."),
        icon: "question",
        showCancelButton: true,
        confirmButtonText: "Sí, confirmar",
        cancelButtonText: "Cancelar",
        confirmButtonColor: "#087548"
    }).then(function(r) {
        if (!r.isConfirmed || vmEstado.operando) return;

        vmEstado.operando = true;
        const version = vmEstado.version;

        $.ajax({
            url: "php/index.php",
            type: "POST",
            dataType: "json",
            data: {
                action: "confirmarValeMaterial",
                id: id
            }
        }).done(function(res) {
            if (version !== vmEstado.version) return;

            if (res.status !== "ok") {
                return Swal.fire(
                    "Aviso",
                    vmError(res),
                    "warning"
                );
            }

            vmConsultar(version);

        }).fail(function(xhr) {
            if (version !== vmEstado.version) return;

            Swal.fire(
                "No se pudo confirmar",
                vmError(xhr),
                "error"
            );

        }).always(function() {
            if (version === vmEstado.version) {
                vmEstado.operando = false;
            }
        });
    });
}

function vmAnular(id) {
    const v = vmBuscarVale(id);

    if (!v || v.estado !== "PENDIENTE" ||
        vmEstado.operando) return;

    Swal.fire({
        title: "Anular " + vmFolio(v),
        text: "El vale seguirá en el historial, pero liberará su cantidad asignada.",
        input: "text",
        inputPlaceholder: "Motivo de la anulación",
        inputAttributes: {
            maxlength: 300
        },
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: "Anular vale",
        cancelButtonText: "Volver",
        confirmButtonColor: "#b42318",
        inputValidator: function(value) {
            return !value || value.trim().length < 5
                ? "Escribe un motivo de al menos 5 caracteres."
                : undefined;
        }
    }).then(function(r) {
        if (!r.isConfirmed || vmEstado.operando) return;

        vmEstado.operando = true;
        const version = vmEstado.version;

        $.ajax({
            url: "php/index.php",
            type: "POST",
            dataType: "json",
            data: {
                action: "anularValeMaterial",
                id: id,
                motivo: r.value.trim()
            }
        }).done(function(res) {
            if (version !== vmEstado.version) return;

            if (res.status !== "ok") {
                return Swal.fire(
                    "Aviso",
                    vmError(res),
                    "warning"
                );
            }

            vmConsultar(version);

        }).fail(function(xhr) {
            if (version !== vmEstado.version) return;

            Swal.fire(
                "No se pudo anular",
                vmError(xhr),
                "error"
            );

        }).always(function() {
            if (version === vmEstado.version) {
                vmEstado.operando = false;
            }
        });
    });
}



function vmEscapar(t) {
    return String(t ?? "").replace(/[&<>"']/g, function(c) {
        return {
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#39;"
        }[c];
    });
}

function vmImprimir(id) {
    const v = vmBuscarVale(id);

    if (!v || v.estado === "ANULADO") return;

    const folio = vmFolio(v);

    const carga = v.tipo === "DESCARGA"
        ? vmBuscarVale(Number(v.carga_id))
        : null;

    const vehiculo = v.vehiculo ||
        (carga ? carga.vehiculo : "") ||
        "Sin vehículo";

    const fecha = v.fechaAlta || "";

    const venta = vmEstado.datos.venta;

const domicilioAnterior = [
    v.domicilio,
    v.colonia,
    v.municipio,
    v.estado_cliente,
    v.codigo_postal_cliente
].filter(Boolean).join(", ");

const domicilio = Number(venta.destino_id) > 0
    ? venta.client_address || venta.destino_nombre || ""
    : venta.destino_nombre === "Patio"
        ? "Recoger en patio"
        : venta.client_address || domicilioAnterior;

    const campos = [
        ["Venta", vmEstado.datos.venta.note_folio || vmEstado.ventaId],
        ["Fecha de emisión", fecha],
        ["Operación", v.tipo],
        ["Material", v.descripcion_producto],
        ["Cantidad", vmFormato(vmEscala(v.cantidad) || 0) + " " + v.unidad],
        ["Colaborador", v.colaborador || "No disponible"],
        ["Vehículo", vehiculo],
        ["Destinatario", v.destinatario || vmEstado.datos.venta.client_name],
        ["Lugar de entrega", domicilio || "No registrado"],
        ["Indicaciones", v.indicaciones || "—"],
        ["Estado", v.estado]
    ];

    const filas = campos.map(function(c) {
        return '<div class="linea"><span>' +
            vmEscapar(c[0]) +
            '</span><b>' +
            vmEscapar(c[1]) +
            '</b></div>';
    }).join("");

    const ventana = window.open(
        "",
        "_blank",
        "width=460,height=740"
    );

    if (!ventana) {
        Swal.fire(
            "Ventana bloqueada",
            "Permite las ventanas emergentes para imprimir el vale.",
            "warning"
        );
        return;
    }

    ventana.document.open();

    ventana.document.write(`
        <!DOCTYPE html>
        <html lang="es">
        <head>
            <meta charset="utf-8">
            <title>${vmEscapar(folio)}</title>
            <style>
                @page {
                    margin: 3mm;
                }

                * {
                    box-sizing: border-box;
                }

                body {
                    font-family: Arial, sans-serif;
                    color: #111;
                    width: 72mm;
                    max-width: 100%;
                    margin: 0 auto;
                    padding: 3mm;
                    font-size: 11px;
                }

                .centro {
                    text-align: center;
                }

                .titulo {
                    font-size: 16px;
                    font-weight: bold;
                    margin: 8px 0;
                }

                .linea {
                    padding: 6px 0;
                    border-bottom: 1px dashed #bbb;
                    display: flex;
                    flex-direction: column;
                    gap: 3px;
                }

                .linea span {
                    font-size: 10px;
                    color: #555;
                }

                .linea b {
                    overflow-wrap: anywhere;
                }

                .firma {
                    margin-top: 30px;
                    border-top: 1px solid #222;
                    text-align: center;
                    padding-top: 6px;
                }

                button {
                    display: block;
                    width: 100%;
                    margin: 20px 0;
                    padding: 9px;
                    background: #087548;
                    color: white;
                    border: 0;
                    border-radius: 4px;
                    cursor: pointer;
                }

                @media print {
                    button {
                        display: none;
                    }
                }
            </style>
        </head>
        <body>
            <div class="centro">
                <b>VALE DE ${vmEscapar(v.tipo)}</b>
                <div class="titulo">${vmEscapar(folio)}</div>
                <small>Documento operativo · Sin precios</small>
            </div>

            ${filas}

            <div class="firma">
                Firma de quien recibe / entrega
            </div>

            <button onclick="window.print()">
                Imprimir vale
            </button>
        </body>
        </html>
    `);

    ventana.document.close();
}


function prepararSelectorColorNota($selector, predeterminado) {

    if (
        !$selector.length ||
        $selector.data("selectorColorNota")
    ) return;

    $selector.data("selectorColorNota", true);

    // GENERAR OPCIONES AGRUPADAS

    $selector.empty();

    ["Corporativos", "Neutros"].forEach(function(grupo) {

        const $grupo = $("<optgroup>", {
            label: grupo
        });

        Object.entries(COLORES_NOTA).forEach(function([valor, color]) {

            if (color.grupo !== grupo) return;

            $grupo.append(
                new Option(
                    color.nombre,
                    valor,
                    valor === predeterminado,
                    valor === predeterminado
                )
            );
        });

        $selector.append($grupo);
    });

    $selector.val(predeterminado);

    // MUESTRA VISUAL DEL COLOR SELECCIONADO

    const $muestra = $("<span>", {
        class: "input-group-text",
        "aria-hidden": "true"
    });

    const $cuadro = $("<span>").css({
        width: "18px",
        height: "18px",
        borderRadius: "4px",
        border: "1px solid rgba(0,0,0,.12)",
        display: "inline-block"
    });

    $muestra.append($cuadro);

    $selector.wrap('<div class="input-group"></div>');
    $selector.before($muestra);

    function actualizarColor() {

        const color = COLORES_NOTA[$selector.val()];

        $cuadro.css(
            "background-color",
            color ? color.hex : "transparent"
        );
    }

    $selector.on("change.colorNota", actualizarColor);

    actualizarColor();
}

// CONTROL DE ENTREGAS DE VENTAS

const entregasVentaUI = {

    id: null,
    pagina: 1,
    vista: null,

    datos: null,

    consulta: null,
    secuencia: 0,

    enviando: false,

    intento: null
};

function obtenerEstadoEntregaVenta(estado) {

    const estados = {

        PENDIENTE: {
            texto: "Pendiente de entrega",
            clase: "entrega-pendiente",
            icono: "bi-hourglass-split"
        },

        PARCIAL: {
            texto: "Entrega parcial",
            clase: "entrega-parcial",
            icono: "bi-box-arrow-right"
        },

        ENTREGADA: {
            texto: "Entregada",
            clase: "entrega-completa",
            icono: "bi-check-circle"
        },

        CANCELADA: {
            texto: "Cancelada",
            clase: "entrega-cancelada",
            icono: "bi-x-circle"
        },

        REVISION: {
            texto: "Requiere revisión",
            clase: "entrega-cancelada",
            icono: "bi-exclamation-circle"
        },

        NO_APLICA: {
            texto: "No requiere entrega",
            clase: "entrega-pendiente",
            icono: "bi-dash-circle"
        }
    };

    return estados[estado] || {
        texto: "Estado no disponible",
        clase: "entrega-pendiente",
        icono: "bi-question-circle"
    };
}

function escalarCantidadEntrega(valor, decimales = 4) {

    const texto = String(valor ?? "")
        .trim()
        .replace(",", ".");

    const maximo = decimales === 8 ? 12 : 10;

    const patron = new RegExp(
        "^\\d{1," + maximo +
        "}(?:\\.\\d{1," + decimales + "})?$"
    );

    if (!patron.test(texto)) {
        return null;
    }

    const partes = texto.split(".");

    return BigInt(partes[0]) *
        10n ** BigInt(decimales) +

        BigInt(
            (partes[1] || "").padEnd(decimales, "0")
        );
}

function formatearCantidadEntrega(valor) {

    const cantidad = typeof valor === "bigint"
        ? valor
        : escalarCantidadEntrega(valor);

    if (cantidad === null) {
        return "—";
    }

    const entero = cantidad / 10000n;

    const decimal = String(cantidad % 10000n)
        .padStart(4, "0")
        .replace(/0+$/, "");

    return String(entero) +
        (decimal ? "." + decimal : "");
}

function convertirCantidadEntrega(item, presentacion, cantidad) {

    if (!presentacion) {
        return cantidad;
    }

    const eq = item.equivalencia || {};

    const entero = valor => /^\d+$/.test(String(valor ?? ""))
        ? BigInt(valor)
        : 0n;

    const a = entero(presentacion.factor_numerador);
    const b = entero(presentacion.factor_denominador);

    const c = entero(eq.numerador);
    const d = entero(eq.denominador);

    if (a <= 0n || b <= 0n) {
        return null;
    }

    let numerador;
    let divisor;

    if (c > 0n && d > 0n) {

        numerador = cantidad * a * d;
        divisor = b * c;

    } else {

        // COMPATIBILIDAD CON VENTAS ANTERIORES

        const vendido = escalarCantidadEntrega(
            item.cantidad_vendida
        );

        const base = escalarCantidadEntrega(
            eq.cantidad_base,
            8
        );

        if (
            vendido === null ||
            base === null ||
            base <= 0n
        ) {
            return null;
        }

        numerador = cantidad * a * vendido * 10000n;

        divisor = b * base;
    }

    if (
        divisor <= 0n ||
        numerador % divisor !== 0n
    ) {
        return null;
    }

    const convertido = numerador / divisor;

    return convertido > 0n &&
        convertido <= 99999999999999n
        ? convertido
        : null;
}

function avisoEntregaVenta(mensaje, tipo = "info", actualizar = false) {

    $("#evAviso")

        .removeClass(
            "alert-info alert-success alert-warning alert-danger"
        )

        .addClass("alert-" + tipo)

        .toggleClass("d-none", !mensaje);

    $("#evMensaje").text(mensaje || "");

    $("#evActualizar").toggleClass(
        "d-none",
        !actualizar
    );
}

$(document).on("click", ".js-entregas-venta", function () {

    const id = Number($(this).attr("data-id"));

    if (
        !window.CSM_ES_ADMIN ||
        !Number.isSafeInteger(id) ||
        id <= 0 ||
        entregasVentaUI.enviando
    ) {
        return;
    }

    entregasVentaUI.id = id;

    entregasVentaUI.pagina =
        Number($(this).attr("data-pagina")) || 1;

    entregasVentaUI.vista = state.versionVista;

    entregasVentaUI.intento = null;

    $("#evReferencia").text("");

    bootstrap.Modal.getOrCreateInstance(
        document.getElementById("modalEntregaVenta")
    ).show();

    consultarEntregasVenta();
});

function consultarEntregasVenta(mensaje = "", tipo = "success") {

    const ui = entregasVentaUI;

    const secuencia = ++ui.secuencia;

    if (ui.consulta) {

        ui.consulta.abort();
    }

    ui.datos = null;

    $("#evContenido").addClass("d-none");

    $("#evGuardar").prop("disabled", true);

    avisoEntregaVenta(
        "Consultando información de la venta..."
    );

    ui.consulta = $.ajax({

        url: "php/index.php",

        type: "POST",

        dataType: "json",

        timeout: 20000,

        data: {

            action: "getEntregasVenta",

            venta_id: ui.id
        }

    }).done(function (json) {

        if (secuencia !== ui.secuencia) {
            return;
        }

        if (
            !json ||
            json.status !== "ok" ||
            !json.results ||
            !json.results.venta ||
            !json.results.entrega
        ) {

            avisoEntregaVenta(
                json?.answer || "No fue posible consultar las entregas.",
                "warning",
                true
            );

            return;
        }

        mostrarEntregasVenta(json.results);

        if (mensaje) {

            avisoEntregaVenta(mensaje, tipo);
        }

    }).fail(function (xhr, estado) {

        if (
            secuencia !== ui.secuencia ||
            estado === "abort"
        ) {
            return;
        }

        avisoEntregaVenta(
            xhr.responseJSON?.answer ||
            "No fue posible consultar la información.",
            "danger",
            true
        );

    }).always(function () {

        if (secuencia === ui.secuencia) {

            ui.consulta = null;
        }
    });
}

$(document).on("click", "#evActualizar", function () {

    if (!entregasVentaUI.enviando) {

        consultarEntregasVenta();
    }
});

function mostrarEntregasVenta(datos) {

    entregasVentaUI.datos = datos;

    entregasVentaUI.intento = null;

    const venta = datos.venta;

    const entrega = datos.entrega;

    const puedeEntregar = datos.puede_entregar === true;

    const estado = obtenerEstadoEntregaVenta(
        entrega.estado
    );

    const partidas = Number(entrega.partidas) || 0;

    const completas = Number(entrega.completas) || 0;

    const items = Array.isArray(entrega.items)
        ? entrega.items
        : [];

    avisoEntregaVenta("");

    $("#evReferencia").text(

        (venta.folio || "#" + venta.id) +
        " · " +
        (venta.client_name || "Mostrador")
    );

    $("#evEstado").text(estado.texto);

    $("#evContador").text(
        completas + " de " + partidas + " partidas completas"
    );

    $("#evProgreso").val(

        partidas
            ? Math.min(100, completas / partidas * 100)
            : 0
    );

    $("#formEntregaVenta")[0].reset();

    $("#evModalidades, #evObservacionesWrap").toggleClass(
        "d-none",
        !puedeEntregar
    );

    const $articulos = $("#evArticulos").empty();

    // MOSTRAR ARTÍCULOS

    items.forEach(function (item) {

        const pendiente = escalarCantidadEntrega(
            item.cantidad_pendiente
        );

        const informacion = obtenerEstadoEntregaVenta(
            item.estado
        );

        const $fila = $("<article>", {
            class: "entrega-articulo"
        }).data("item", item);

        const $encabezado = $("<div>", {
            class: "entrega-articulo-encabezado"
        }).append(

            $("<div>").append(

                $("<strong>").text(item.nombre),

                $("<small>", {
                    class: "d-block text-secondary"
                }).text(item.codigo || item.unidad || "")
            ),

            $("<span>", {
                class: "ventas-estado-entrega " +
                    informacion.clase
            }).text(informacion.texto)
        );

        const $cantidades = $("<div>", {
            class: "entrega-cantidades"
        });

        [

            ["Vendidos", item.cantidad_vendida, ""],

            ["Entregados", item.cantidad_entregada, "entrega-dato-completo"],

            ["Pendientes", item.cantidad_pendiente, "entrega-dato-pendiente"]

        ].forEach(function (dato) {

            $cantidades.append(

                $("<div>", {
                    class: "entrega-dato " + dato[2]
                }).append(

                    $("<small>").text(dato[0]),

                    $("<strong>").text(

                        formatearCantidadEntrega(dato[1]) +
                        " " + (item.unidad || "")
                    )
                )
            );
        });

        $fila.append(
            $encabezado,
            $cantidades
        );

        // CAPTURAR CANTIDADES

        if (
            puedeEntregar &&
            pendiente !== null &&
            pendiente > 0n
        ) {

            const identificador = "evCantidad-" + item.venta_item_id;

            const $unidad = $("<select>", {

                class: "form-select js-ev-presentacion",

                "aria-label": "Unidad de entrega de " + item.nombre

            }).append(

                $("<option>", {
                    value: "0",
                    text: item.unidad || "Unidad original"
                })
            );

            (item.presentaciones || []).forEach(function (p) {

                $unidad.append(

                    $("<option>", {
                        value: p.id,
                        text: p.nombre + " (" + p.codigo + ")"
                    })
                );
            });

            const $captura = $("<div>", {
                class: "entrega-captura"
            }).append(

                $("<div>").append(

                    $("<label>", {
                        class: "form-label small mb-1",
                        for: identificador
                    }).text("Cantidad a entregar"),

                    $("<input>", {
    type: "text",
    id: identificador,
    inputmode: "decimal",
    maxlength: 15,
    placeholder: "0",
    class: "form-control js-ev-cantidad"
}).attr("autocomplete", "off")
                ),

                $("<div>").append(

                    $("<label>", {
                        class: "form-label small mb-1"
                    }).text("Presentación"),

                    $unidad
                )
            );

            $fila.append(

                $("<div>", {
                    class: "entrega-control"
                }).append(

                    $captura,

                    $("<small>", {
                        class: "entrega-equivalencia"
                    })
                ),

                $("<p>", {
                    class: "entrega-total-info d-none"
                }).text(

                    "Se entregará todo lo pendiente: " +

                    formatearCantidadEntrega(pendiente) +
                    " " + item.unidad
                )
            );
        }

        $articulos.append($fila);
    });

    if (!items.length) {

        $articulos.append(

            $('<p class="text-secondary small mb-0"></p>')

                .text("Esta venta no contiene productos que requieran entrega.")
        );
    }

    // MOSTRAR HISTORIAL

    const $historial = $("#evHistorial").empty();

    const historial = Array.isArray(entrega.historial)
        ? entrega.historial.slice().reverse()
        : [];

    if (!historial.length) {

        $historial.append(

            $('<div class="entrega-historial-vacio"></div>')

                .append(

                    $('<i class="bi bi-clock-history"></i>'),

                    $("<span>").text("Sin entregas registradas.")
                )
        );
    }

    historial.forEach(function (registro) {

        const $registro = $("<article>", {
            class: "entrega-registro"
        });

        const $detalle = $("<ul>", {
            class: "entrega-registro-lista"
        });

        const partidasRegistro = registro.detalle?.items || [];

        partidasRegistro.forEach(function (item) {

            $detalle.append(

                $("<li>").append(

                    $("<span>").text(item.nombre || "Artículo"),

                    $("<strong>").text(

                        formatearCantidadEntrega(item.cantidad) +
                        " " + (item.unidad || "")
                    )
                )
            );
        });

        $registro.append(

            $('<div class="d-flex align-items-center gap-2 mb-2"></div>')

                .append(

                    $('<i class="bi bi-check-circle-fill text-success"></i>'),

                    $("<strong>").text(
                        registro.folio || "Entrega"
                    ),

                    $('<small class="ms-auto text-secondary"></small>')

                        .text(registro.fechaAlta || "")
                ),

            $detalle
        );

        if (registro.observaciones) {

            $registro.append(

                $('<p class="small text-secondary mb-0 mt-2"></p>')

                    .text(registro.observaciones)
            );
        }

        if (registro.usuario_id) {

            $registro.append(

                $('<small class="text-secondary"></small>')

                    .text("Registrada por usuario #" + registro.usuario_id)
            );
        }

        $historial.append($registro);
    });

    $("#evContenido").removeClass("d-none");

    if (!puedeEntregar && entrega.estado !== "ENTREGADA") {

        avisoEntregaVenta(
            "La venta no está habilitada para registrar nuevas entregas.",
            "warning"
        );
    }

    actualizarCapturaEntregaVenta();
}

function actualizarCapturaEntregaVenta() {

    const ui = entregasVentaUI;

    const datos = ui.datos;

    const permitido = datos?.puede_entregar === true;

    const ocupado = ui.enviando || !!ui.intento;

    const modo = $('input[name="evModo"]:checked').val();

    const total = modo === "TOTAL";

    const seleccion = [];

    let valido = true;

    $('input[name="evModo"], #evObservaciones')

        .prop("disabled", !permitido || ocupado);

    $("#evArticulos .entrega-articulo").each(function () {

        const $fila = $(this);

        const item = $fila.data("item");

        const $cantidad = $fila.find(".js-ev-cantidad");

        const $unidad = $fila.find(".js-ev-presentacion");

        const $mensaje = $fila.find(".entrega-equivalencia");

        if (!$cantidad.length) {
            return;
        }

        $fila.find(".entrega-control").toggleClass(
            "d-none",
            total
        );

        $fila.find(".entrega-total-info").toggleClass(
            "d-none",
            !total
        );

        $cantidad.add($unidad).prop(
            "disabled",
            total || ocupado || !permitido
        );

        $cantidad.removeClass("is-invalid");

        $mensaje.removeClass("text-danger")
            .text("");

        if (total) {
            return;
        }

        const texto = String($cantidad.val() || "").trim();

        if (!texto) {
            return;
        }

        const cantidad = escalarCantidadEntrega(texto);

        const pendiente = escalarCantidadEntrega(
            item.cantidad_pendiente
        );

        const presentacionId = Number($unidad.val());

        const presentacion = presentacionId === 0

            ? null

            : (item.presentaciones || []).find(
                p => Number(p.id) === presentacionId
            );

        const cantidadEntera = presentacion

            ? Number(presentacion.cantidad_entera) === 1

            : Number(item.cantidad_entera) === 1;

        let error = "";

        let equivalente = null;

        if (cantidad === null) {

            error = "Ingresa una cantidad válida de hasta cuatro decimales.";

        } else if (cantidad === 0n) {

            return;

        } else if (
            presentacionId !== 0 &&
            !presentacion
        ) {

            error = "Selecciona una presentación válida.";

        } else if (
            cantidadEntera &&
            cantidad % 10000n !== 0n
        ) {

            error = "Esta presentación requiere cantidades enteras.";

        } else {

            equivalente = convertirCantidadEntrega(
                item,
                presentacion,
                cantidad
            );

            if (equivalente === null) {

                error = "La equivalencia no puede representarse exactamente.";

            } else if (
                pendiente === null ||
                equivalente > pendiente
            ) {

                error = "La cantidad supera el material pendiente.";
            }
        }

        if (error) {

            valido = false;

            $cantidad.addClass("is-invalid");

            $mensaje.addClass("text-danger")
                .text(error);

            return;
        }

        seleccion.push({

            venta_item_id: Number(item.venta_item_id),

            cantidad: formatearCantidadEntrega(cantidad),

            presentacion_id: presentacionId
        });

        $mensaje.text(

            "Equivale a " +

            formatearCantidadEntrega(equivalente) +

            " " + item.unidad +

            " de la venta."
        );
    });

    const puedeGuardar = permitido && (

        !!ui.intento ||

        (valido && (total || seleccion.length > 0))
    );

    $("#evGuardar")

        .toggleClass("d-none", !!datos && !permitido)

        .prop("disabled", ui.enviando || !puedeGuardar);

    $("#evSpinner").toggleClass(
        "d-none",
        !ui.enviando
    );

    $("#evGuardarTexto").text(

        ui.enviando
            ? "Registrando..."

            : ui.intento
                ? "Reintentar registro"

                : total
                    ? "Confirmar entrega total"

                    : "Registrar entrega"
    );

    return {

        valido: puedeGuardar,

        modo: modo,

        items: total ? [] : seleccion
    };
}

$(document).on(

    "input change",

    "#formEntregaVenta input, #formEntregaVenta select",

    function () {

        actualizarCapturaEntregaVenta();
    }
);

$(document).on("submit", "#formEntregaVenta", function (e) {

    e.preventDefault();

    const ui = entregasVentaUI;

    if (
        ui.enviando ||
        !ui.datos ||
        !ui.datos.puede_entregar
    ) {
        return;
    }

    if (ui.intento) {

        registrarEntregaVenta();

        return;
    }

    const captura = actualizarCapturaEntregaVenta();

    if (!captura.valido) {

        return;
    }

    const solicitud = Array.from(

        crypto.getRandomValues(
            new Uint8Array(16)
        ),

        numero => numero.toString(16).padStart(2, "0")

    ).join("");

    ui.intento = {

        action: "registrarEntregaVenta",

        venta_id: ui.id,

        modo: captura.modo,

        items: JSON.stringify(captura.items),

        version: ui.datos.version,

        solicitud_id: solicitud,

        observaciones: String(
            $("#evObservaciones").val() || ""
        ).trim()
    };

    registrarEntregaVenta();
});

function registrarEntregaVenta() {

    const ui = entregasVentaUI;

    if (!ui.intento || ui.enviando) {
        return;
    }

    ui.enviando = true;

    avisoEntregaVenta("");

    actualizarCapturaEntregaVenta();

    $("#modalEntregaVenta [data-bs-dismiss='modal']")
        .prop("disabled", true);

    $.ajax({

        url: "php/index.php",

        type: "POST",

        dataType: "json",

        timeout: 25000,

        data: ui.intento

    }).done(function (json) {

        if (json && json.status === "ok") {

            ui.intento = null;

            finalizarRegistroEntregaVenta();

            // ACTUALIZAR LISTADO SIN PERDER LA PÁGINA

            if (
                ui.vista === state.versionVista &&
                $("#tablaListadoVentas").length
            ) {

                consultarListadoVentas(ui.pagina);
            }

            // RECUPERAR EL NUEVO ESTADO Y EL HISTORIAL

            consultarEntregasVenta(
                json.answer || "Entrega registrada correctamente.",
                "success"
            );

            return;
        }

        procesarErrorEntregaVenta(

            Number(json?.code) || 500,

            json?.answer ||
            "No fue posible confirmar el registro."
        );

    }).fail(function (xhr) {

        procesarErrorEntregaVenta(

            Number(xhr.responseJSON?.code) ||
                xhr.status ||
                500,

            xhr.responseJSON?.answer ||
            "No fue posible confirmar la operación."
        );
    });
}

function finalizarRegistroEntregaVenta() {

    entregasVentaUI.enviando = false;

    $("#modalEntregaVenta [data-bs-dismiss='modal']")
        .prop("disabled", false);

    actualizarCapturaEntregaVenta();
}

function procesarErrorEntregaVenta(codigo, mensaje) {

    const ui = entregasVentaUI;

    if ([400, 403, 404, 409, 422].includes(codigo)) {

        // SOLICITUD RECHAZADA POR EL SERVIDOR

        ui.intento = null;

        finalizarRegistroEntregaVenta();

        if ([403, 404, 409].includes(codigo)) {

            consultarEntregasVenta(mensaje, "warning");

        } else {

            avisoEntregaVenta(mensaje, "warning");
        }

    } else {

        // RESULTADO NO CONFIRMADO
        // CONSERVAR SOLICITUD PARA EVITAR DUPLICADOS

        finalizarRegistroEntregaVenta();

        avisoEntregaVenta(

            mensaje +
            " Puedes reintentar sin duplicar la entrega.",

            "warning"
        );
    }
}

$(document).on(

    "hide.bs.modal",

    "#modalEntregaVenta",

    function (e) {

        if (entregasVentaUI.enviando) {

            e.preventDefault();
        }
    }
);

$(document).on(

    "hidden.bs.modal",

    "#modalEntregaVenta",

    function () {

        const ui = entregasVentaUI;

        ++ui.secuencia;

        if (ui.consulta) {

            ui.consulta.abort();

            ui.consulta = null;
        }

        if (
            ui.intento &&
            ui.vista === state.versionVista &&
            $("#tablaListadoVentas").length
        ) {

            consultarListadoVentas(ui.pagina);
        }

        ui.id = null;

        ui.datos = null;

        ui.intento = null;

        ui.enviando = false;

        $("#evArticulos, #evHistorial").empty();

        $("#evContenido").addClass("d-none");

        $("#evGuardar").prop("disabled", true);
    }
);

// REPORTES FINANCIEROS

function renderReportesFinancieros() {

    const version = state.versionVista;
    const $contenido = $("#contenidoModulo");

    const activo = () => version === state.versionVista;

    if (!window.CSM_ES_ADMIN) {

        $contenido.html(`
            <div class="text-center py-5">
                <i class="bi bi-shield-lock fs-1 text-secondary"></i>
                <h4 class="h6 mt-3">Acceso restringido</h4>
                <p class="text-secondary mb-0">
                    Solicita acceso a un administrador.
                </p>
            </div>
        `);

        return;
    }

    $contenido.html(`
        <div class="text-center py-5">
            <div class="spinner-border text-success"></div>
            <p class="text-secondary mt-3">
                Cargando reportes...
            </p>
        </div>
    `);

    $.ajax({
        url: "php/index.php",
        type: "POST",
        dataType: "json",
        data: {
            action: "getContextoReportes"
        }
    }).done(function(respuesta) {

        if (!activo()) return;

        if (respuesta.status !== "ok") {

            $contenido.empty().append(
                $("<div>")
                    .addClass("alert alert-warning")
                    .text(respuesta.answer || "Consulta no disponible.")
            );

            return;
        }

        iniciarReportesFinancieros(respuesta.results, version);

    }).fail(function(xhr) {

        if (!activo()) return;

        $contenido.empty().append(
            $("<div>")
                .addClass("alert alert-danger")
                .text(
                    xhr.responseJSON?.answer ||
                    "No fue posible cargar los reportes."
                )
        );

    });
}


function iniciarReportesFinancieros(contexto, version) {

    let revision = 0;
    let filtrosConsultados = null;
    let descargando = false;
    let pagina = 1;
    let movimientos = [];

    const activo = () =>
        state.versionVista === version &&
        $("#rfFormulario").length > 0;

    $("#contenidoModulo").html(`
        <div class="sm-reportes">

            <form id="rfFormulario" class="rf-panel mb-4">

                <div class="d-flex align-items-center gap-3 mb-4">

                    <div class="rf-icono">
                        <i class="bi bi-bar-chart-line"></i>
                    </div>

                    <div>
                        <h3 class="h5 fw-bold mb-1">
                            Reporte financiero
                        </h3>

                        <div class="text-secondary small"
                             id="rfSucursal"></div>
                    </div>

                </div>

                <label class="form-label fw-semibold">
                    Periodo de consulta
                </label>

                <div class="rf-periodos mb-3">

                    <button type="button"
                            class="rf-periodo"
                            data-periodo="HOY">
                        Hoy
                    </button>

                    <button type="button"
                            class="rf-periodo"
                            data-periodo="SEMANA">
                        Semana
                    </button>

                    <button type="button"
                            class="rf-periodo active"
                            data-periodo="MES">
                        Mes
                    </button>

                    <button type="button"
                            class="rf-periodo"
                            data-periodo="ANIO">
                        Año
                    </button>

                    <button type="button"
                            class="rf-periodo"
                            data-periodo="PERSONALIZADO">
                        Personalizado
                    </button>

                </div>

                <div class="row g-3">

                    <div class="col-sm-6 col-xl-3">

                        <label class="form-label fw-semibold"
                               for="rfInicio">
                            Desde
                        </label>

                        <input id="rfInicio"
                               type="date"
                               class="form-control"
                               required>

                    </div>

                    <div class="col-sm-6 col-xl-3">

                        <label class="form-label fw-semibold"
                               for="rfFin">
                            Hasta
                        </label>

                        <input id="rfFin"
                               type="date"
                               class="form-control"
                               required>

                    </div>

                    <div class="col-sm-6 col-xl-3">

                        <label class="form-label fw-semibold"
                               for="rfCaja">
                            Caja o medio de cobro
                        </label>

                        <select id="rfCaja" class="form-select">

                            <option value="TODAS">
                                Todas las cajas y bancos
                            </option>

                            <option value="BANCO">
                                Banco
                            </option>

                        </select>

                    </div>

                    <div class="col-sm-6 col-xl-3">

                        <label class="form-label fw-semibold"
                               for="rfUsuario">
                            Usuario
                        </label>

                        <select id="rfUsuario" class="form-select">

                            <option value="0">
                                Todos los usuarios
                            </option>

                        </select>

                    </div>

                </div>

                <div class="mt-3">

    <label class="form-label fw-semibold"
           for="rfTipo">
        Tipo de reporte PDF
    </label>

    <select id="rfTipo" class="form-select">

        <option value="GENERAL">
            Reporte general
        </option>

        <option value="PRODUCTOS">
            Reporte detallado de productos
        </option>

        <option value="CLIENTES">
            Reporte detallado de clientes
        </option>

        <option value="MOVIMIENTOS">
            Estado detallado de movimientos
        </option>

    </select>

</div>

                <div class="d-flex flex-wrap gap-2 mt-4">

                    <button type="submit"
                            id="rfConsultar"
                            class="btn btn-success px-4">

                        <i class="bi bi-search me-2"></i>
                        Generar reporte

                    </button>

                    <button type="button"
                            id="rfPdf"
                            class="btn btn-outline-secondary px-4"
                            disabled>

                        <i class="bi bi-file-earmark-pdf me-2"></i>
                        Descargar PDF

                    </button>

                </div>

                <div id="rfMensaje"
                     class="small text-secondary mt-3"
                     role="status"
                     aria-live="polite"></div>

            </form>

            <div id="rfResultados" aria-live="polite"></div>

        </div>
    `);

    $("#rfSucursal").text(contexto.sucursal);

    $("#rfInicio, #rfFin").attr("max", contexto.hoy);

    contexto.cajas.forEach(function(caja) {

        const nombre = Number(caja.activo) === 1
            ? caja.nombre
            : caja.nombre + " (inactiva)";

        $("<option>")
            .val(caja.id)
            .text(nombre)
            .appendTo("#rfCaja");
    });

    contexto.usuarios.forEach(function(usuario) {

        $("<option>")
            .val(usuario.id)
            .text(usuario.nombre)
            .appendTo("#rfUsuario");
    });

    function seleccionarPeriodo(periodo) {

        const hoy = new Date(contexto.hoy + "T12:00:00Z");
        const inicio = new Date(hoy);

        if (periodo === "SEMANA") {

            const dia = (hoy.getUTCDay() + 6) % 7;

            inicio.setUTCDate(
                inicio.getUTCDate() - dia
            );

        } else if (periodo === "MES") {

            inicio.setUTCDate(1);

        } else if (periodo === "ANIO") {

            inicio.setUTCMonth(0, 1);
        }

        if (periodo !== "PERSONALIZADO") {

            $("#rfInicio").val(
                inicio.toISOString().slice(0, 10)
            );

            $("#rfFin").val(contexto.hoy);
        }

        $(".rf-periodo").each(function() {

            const seleccionado =
                $(this).data("periodo") === periodo;

            $(this)
                .toggleClass("active", seleccionado)
                .attr("aria-pressed", seleccionado);
        });
    }

    function invalidarReporte() {

        revision++;
        filtrosConsultados = null;

        $("#rfPdf").prop("disabled", true);

        $("#rfConsultar")
            .prop("disabled", false)
            .html(
                '<i class="bi bi-search me-2"></i>Generar reporte'
            );

        $("#rfResultados").empty();

        $("#rfMensaje").text(
            "Genera el reporte para actualizar los resultados."
        );
    }

    $(".rf-periodo").on("click", function() {

        seleccionarPeriodo($(this).data("periodo"));

        invalidarReporte();
    });

    $("#rfInicio, #rfFin").on("change", function() {

        seleccionarPeriodo("PERSONALIZADO");
        invalidarReporte();
    });

    $("#rfCaja, #rfUsuario, #rfTipo").on("change", function() {
        invalidarReporte();
    });

    function renderPagina() {

        const limite = 25;

        const totalPaginas = Math.max(
            1,
            Math.ceil(movimientos.length / limite)
        );

        pagina = Math.min(
            totalPaginas,
            Math.max(1, pagina)
        );

        const inicio = (pagina - 1) * limite;

        const $tbody = $("#rfDetalle tbody").empty();

        movimientos
            .slice(inicio, inicio + limite)
            .forEach(function(m) {

                const $fila = $("<tr>");

                [
    rfFechaMovimiento(m.fecha),
    m.cuenta,
    m.usuario,
    m.grupo,

    [...new Set([
        m.folio,
        m.referencia_externa,
        m.identificador
    ].filter(Boolean))].join(" / "),

    m.concepto || "—"
].forEach(function(valor) {

                    $("<td>")
                        .text(valor)
                        .appendTo($fila);
                });

                $("<td>")
                    .addClass("text-end text-success text-nowrap")
                    .text(m.entrada ? rfMoneda(m.entrada) : "")
                    .appendTo($fila);

                $("<td>")
                    .addClass("text-end text-danger text-nowrap")
                    .text(m.salida ? rfMoneda(m.salida) : "")
                    .appendTo($fila);

                $tbody.append($fila);
            });

        if (!movimientos.length) {

            $tbody.append(`
                <tr>
                    <td colspan="8"
                        class="text-center text-secondary py-4">

                        No hay movimientos para los filtros seleccionados.

                    </td>
                </tr>
            `);
        }

        $("#rfPaginacion").text(
            `Página ${pagina} de ${totalPaginas} · ` +
            `${movimientos.length} movimientos`
        );

        $("#rfAnterior").prop("disabled", pagina <= 1);

        $("#rfSiguiente").prop(
            "disabled",
            pagina >= totalPaginas
        );
    }

    $("#rfResultados")
        .on("click", "#rfAnterior", function() {

            pagina--;
            renderPagina();

        })
        .on("click", "#rfSiguiente", function() {

            pagina++;
            renderPagina();

        });

    $("#rfFormulario").on("submit", function(evento) {

        evento.preventDefault();

        if (!activo()) return;

        const inicio = $("#rfInicio").val();
        const fin = $("#rfFin").val();

        if (!inicio || !fin || inicio > fin) {

            Swal.fire(
                "Revisa las fechas",
                "La fecha inicial no puede superar la fecha final.",
                "warning"
            );

            return;
        }

        const actual = ++revision;

        filtrosConsultados = null;
        $("#rfPdf").prop("disabled", true);

        const filtros = {
    fecha_inicio: inicio,
    fecha_fin: fin,
    caja: $("#rfCaja").val(),
    usuario: $("#rfUsuario").val(),
    tipo_reporte: $("#rfTipo").val()
};

if (
    filtros.caja === "BANCO" &&
    ["PRODUCTOS", "CLIENTES"].includes(filtros.tipo_reporte)
) {

    Swal.fire(
        "Selecciona otro medio",
        "El ranking de ventas no está disponible con el filtro exclusivamente bancario.",
        "warning"
    );

    return;
}

        $("#rfConsultar")
            .prop("disabled", true)
            .html(`
                <span class="spinner-border spinner-border-sm me-2">
                </span>
                Consultando...
            `);

        $("#rfMensaje").text("Consultando movimientos...");

        $("#rfResultados").html(`
            <div class="rf-panel text-center py-5">
                <div class="spinner-border text-success"></div>
                <p class="text-secondary mt-3 mb-0">
                    Preparando el reporte...
                </p>
            </div>
        `);

        $.ajax({
            url: "php/index.php",
            type: "POST",
            dataType: "json",
            timeout: 120000,
            data: {
                action: "getReporteFinanciero",
                ...filtros
            }

        }).done(function(respuesta) {

            if (!activo() || actual !== revision) return;

            if (respuesta.status !== "ok") {

                $("#rfResultados").empty();

                $("#rfMensaje").text(
                    respuesta.answer || "No se generó el reporte."
                );

                return;
            }

            filtrosConsultados = { ...filtros };

            movimientos = respuesta.results.movimientos || [];
            pagina = 1;

            renderResultadoReporteFinanciero(respuesta.results);

            renderPagina();

            $("#rfPdf").prop("disabled", descargando);

            $("#rfMensaje").text(
                `${movimientos.length} movimientos consultados. ` +
                `Reporte generado: ${respuesta.results.generado}.`
            );

        }).fail(function(xhr, estado) {

            if (!activo() || actual !== revision) return;

            $("#rfResultados").empty();

            $("#rfMensaje").text(
                xhr.responseJSON?.answer ||
                (estado === "timeout"
                    ? "El reporte tardó demasiado. Reduce el periodo."
                    : "No fue posible consultar el reporte.")
            );

        }).always(function() {

            if (!activo() || actual !== revision) return;

            $("#rfConsultar")
                .prop("disabled", false)
                .html(
                    '<i class="bi bi-search me-2"></i>Generar reporte'
                );
        });
    });

    $("#rfPdf").on("click", async function() {

        if (!filtrosConsultados || descargando) return;

        descargando = true;

        const filtros = { ...filtrosConsultados };
        const actual = revision;

        $(this)
            .prop("disabled", true)
            .html(`
                <span class="spinner-border spinner-border-sm me-2">
                </span>
                Preparando PDF...
            `);

        Swal.fire({
            title: "Generando reporte financiero",

            text: "Estamos preparando las gráficas y el documento PDF. Espera un momento.",

            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,

            didOpen: function(popup) {

                if (Swal.getPopup() === popup) {
                    Swal.showLoading();
                }
            }
        });

        const popupCarga = Swal.getPopup();

        try {

            const blob = await descargarReporteFinanciero(filtros);

            if (!activo() || actual !== revision) return;

            const url = URL.createObjectURL(blob);
            const enlace = document.createElement("a");

            enlace.href = url;

            enlace.download =
                `SMCorp_Reporte_${filtros.fecha_inicio}_` +
                `${filtros.fecha_fin}.pdf`;

            document.body.appendChild(enlace);

            enlace.click();
            enlace.remove();

            setTimeout(function() {
                URL.revokeObjectURL(url);
            }, 30000);

            if (Swal.getPopup() === popupCarga) {

                Swal.fire({
                    icon: "success",

                    title: "Reporte generado",

                    text: "Se inició la descarga del PDF.",

                    timer: 2000,

                    showConfirmButton: false
                });
            }

        } catch (error) {

            if (activo() && actual === revision) {

                Swal.fire(
                    "No se pudo generar el PDF",
                    error.message,
                    "error"
                );
            }

        } finally {

             if (Swal.getPopup() === popupCarga) {

                Swal.close();
            }

            descargando = false;

            if (activo()) {

                $("#rfPdf")
                    .prop("disabled", !filtrosConsultados)
                    .html(`
                        <i class="bi bi-file-earmark-pdf me-2"></i>
                        Descargar PDF
                    `);
            }
        }
    });

    // CONSULTA AUTOMÁTICA DEL MES ACTUAL

    seleccionarPeriodo("MES");

    $("#rfFormulario").trigger("submit");
}

function rfMoneda(centavos) {

    if (centavos === null || centavos === undefined) {
        return "No aplica";
    }

    return monedaMXN(Number(centavos) / 100);
}


function rfTabla(titulos, filas, derecha = []) {

    const escapar = vmEscapar;

    const cabecera = titulos.map(function(titulo, i) {

        return `
            <th class="${derecha.includes(i) ? "text-end" : ""}">
                ${escapar(titulo)}
            </th>
        `;

    }).join("");

    const contenido = filas.length

        ? filas.map(function(fila) {

            return `
                <tr>
                    ${fila.map(function(valor, i) {

                        return `
                            <td class="${
                                derecha.includes(i)
                                    ? "text-end text-nowrap"
                                    : ""
                            }">
                                ${escapar(valor ?? "—")}
                            </td>
                        `;

                    }).join("")}
                </tr>
            `;

        }).join("")

        : `
            <tr>
                <td colspan="${titulos.length}"
                    class="text-center text-secondary py-4">
                    No hay registros en el periodo.
                </td>
            </tr>
        `;

    return `
        <div class="table-responsive">
            <table class="table align-middle table-hover rf-tabla">
                <thead>
                    <tr>${cabecera}</tr>
                </thead>
                <tbody>${contenido}</tbody>
            </table>
        </div>
    `;
}


function renderResultadoReporteFinanciero(d) {

    const r = d.resumen;
    const esc = vmEscapar;

    function tarjeta(titulo, importe, icono, color, detalle = "") {

        return `
            <div class="col-sm-6 col-xl-4">
                <div class="rf-kpi">

                    <div class="rf-icono ${color}">
                        <i class="bi ${icono}"></i>
                    </div>

                    <div class="small text-secondary mt-3">
                        ${esc(titulo)}
                    </div>

                    <div class="rf-importe ${color}">
                        ${esc(rfMoneda(importe))}
                    </div>

                    <div class="small text-secondary">
                        ${esc(detalle)}
                    </div>

                </div>
            </div>
        `;
    }

    function concentrado(datos) {
        return rfConcentradoVisual(datos);
    }

    function panel(titulo, contenido) {

        return `
            <section class="rf-panel mb-3">
                <h3 class="h6 fw-bold mb-3">${esc(titulo)}</h3>
                ${contenido}
            </section>
        `;
    }

    function barra(titulo, importe, maximo, color) {

        const porcentaje = Math.max(
            0,
            Math.min(100, Number(importe) / maximo * 100)
        );

        return `
            <div class="mb-3">

                <div class="d-flex justify-content-between gap-2 mb-2">
                    <span class="small text-secondary">
                        ${esc(titulo)}
                    </span>
                    <span class="fw-semibold">
                        ${esc(rfMoneda(importe))}
                    </span>
                </div>

                <div class="rf-barra">
                    <div class="${color}"
                         style="width:${porcentaje}%"></div>
                </div>

            </div>
        `;
    }

    const maxFlujo = Math.max(
        1,
        r.ingresos,
        r.egresos
    );

    let html = `
        <div class="mb-4">

            <h3 class="h5 fw-bold mb-1">
                Estado de movimientos
            </h3>

            <p class="small text-secondary mb-0">
                ${esc(rfFechaMovimiento(d.periodo.inicio))}
 al ${esc(rfFechaMovimiento(d.periodo.fin))}
                · ${esc(d.filtros.caja)}
                · ${esc(d.filtros.usuario)}
            </p>

        </div>


        <div class="row g-3 mb-4">

            ${tarjeta(
                "Saldo inicial de efectivo",
                r.saldo_inicial,
                "bi-wallet2",
                "text-secondary"
            )}

            ${tarjeta(
                "Ingresos recibidos",
                r.ingresos,
                "bi-arrow-down-left",
                "text-success"
            )}

            ${tarjeta(
                "Egresos pagados",
                r.egresos,
                "bi-arrow-up-right",
                "text-danger"
            )}

            ${tarjeta(
                "Flujo neto del periodo",
                r.flujo_neto,
                "bi-graph-up",
                r.flujo_neto >= 0
                    ? "text-success"
                    : "text-danger",
                "No representa utilidad contable"
            )}

            ${tarjeta(
                "Saldo de efectivo al corte",
                r.saldo_final,
                "bi-cash-stack",
                "text-success"
            )}

            ${tarjeta(
                "Ventas registradas",
                d.ventas?.importe ?? null,
                "bi-receipt",
                "text-secondary",
                d.ventas
                    ? d.ventas.cantidad + " ventas registradas"
                    : "No aplica al filtro bancario"
            )}

        </div>
    `;

    if (r.conciliado === false) {

        html += `
            <div class="alert alert-warning">
                Los movimientos no coinciden con el saldo reconstruido.
                Revisa las operaciones antes de utilizar el reporte.
            </div>
        `;
    }

    // GRÁFICAS AUTOMÁTICAS

        html += panel(
    "Comparativo del periodo",

    rfComparativoColumnas([
        {
            nombre: "Ingresos",
            importe: r.ingresos,
            color: "azul"
        },
        {
            nombre: "Egresos",
            importe: r.egresos,
            color: "rojo"
        }
    ])
);

    html += rfPanelFlujoAutomatico(
        d.analitica,
        "reporte"
    );

    html += panel(

        "Resumen por medio de pago",

        rfTabla(
            ["Concepto", "Importe"],
            [
                [
                    "Ingresos en efectivo",
                    rfMoneda(r.caja_ingresos)
                ],
                [
                    "Ingresos bancarios",
                    rfMoneda(r.banco_ingresos)
                ],
                [
                    "Egresos en efectivo",
                    rfMoneda(r.caja_egresos)
                ],
                [
                    "Egresos bancarios",
                    rfMoneda(r.banco_egresos)
                ],
                [
                    "Ajustes de apertura (+)",
                    rfMoneda(r.ajustes_entrada)
                ],
                [
                    "Ajustes de apertura (-)",
                    rfMoneda(r.ajustes_salida)
                ]
            ],
            [1]
        )
    );

    html += panel(
        "Concentrado de movimientos",
        concentrado(d.concentrado)
    );

    html += `
        <div class="row g-3 mb-3">

            <div class="col-xl-6">

                ${panel(
                    "Por caja y medio de cobro",
                    concentrado(d.por_cuenta)
                )}

            </div>

            <div class="col-xl-6">

                ${panel(
                    "Por usuario",
                    concentrado(d.por_usuario)
                )}

            </div>

        </div>
    `;

    if (d.ventas !== null) {

    html += `
        <div class="rf-rankings-grid mb-3">

            ${panel(
                "Productos más vendidos por importe",
                rfRankingVisual(d.productos, true)
            )}

            ${panel(
                "Clientes con mayores compras",
                rfRankingVisual(d.clientes, false)
            )}

        </div>
    `;
}

html += panel(
    "Cuentas por cobrar y pagar",
    rfCarteraVisual(d.cartera)
);

html += panel(
    "Estado de cuentas y cajas",
    rfEstadoCuentasVisual(d.estado_cuentas)
);

    html += `
        <section class="rf-panel mb-3">

            <h3 class="h6 fw-bold mb-3">
                Detalle de movimientos
            </h3>

            <div class="table-responsive">

                <table id="rfDetalle"
                       class="table align-middle table-hover rf-tabla">

                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Cuenta</th>
                            <th>Usuario</th>
                            <th>Tipo</th>
                            <th>Referencia</th>
                            <th>Concepto</th>
                            <th class="text-end">Entrada</th>
                            <th class="text-end">Salida</th>
                        </tr>
                    </thead>

                    <tbody></tbody>

                </table>

            </div>

            <div class="d-flex flex-wrap gap-3
                        justify-content-between align-items-center">

                <span id="rfPaginacion"
                      class="text-secondary small"></span>

                <div class="btn-group">

                    <button id="rfAnterior"
                            class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-chevron-left"></i>
                        Anterior
                    </button>

                    <button id="rfSiguiente"
                            class="btn btn-outline-secondary btn-sm">
                        Siguiente
                        <i class="bi bi-chevron-right"></i>
                    </button>

                </div>

            </div>

        </section>

        <p class="small text-secondary">

            Los saldos de efectivo se reconstruyen a partir del registro
            actual y sus movimientos históricos. Los ingresos bancarios
            no equivalen al saldo de una cuenta bancaria.
            Las ventas registradas incluyen operaciones a crédito.

        </p>

        <p class="small text-secondary">

            Los ajustes de apertura no forman parte del flujo neto.
            Los concentrados sí los incluyen, identificados por concepto.

        </p>
    `;

    $("#rfResultados").html(html);

    rfActivarGraficasFlujo(
        d.analitica,
        "reporte"
    );
}


function dibujarEquilibrioReporte(e) {

    const canvas = document.getElementById("rfGraficaEquilibrio");

    if (!canvas) return;

    const ctx = canvas.getContext("2d");

    if (!ctx) return;

    const w = canvas.width;
    const h = canvas.height;

    const margen = Number(e.margen) / 100;
    const fijos = Number(e.costos_fijos);

    const objetivo = Number(e.objetivo);

    const maxX = Math.max(
        100,
        objetivo,
        Number(e.ventas_netas || 0)
    ) * 1.25;

    const maxY = Math.max(
        maxX,
        fijos + (1 - margen) * maxX
    );

    const izquierda = 58;
    const derecha = w - 18;
    const superior = 18;
    const inferior = h - 35;

    const x = valor =>
        izquierda + valor / maxX * (derecha - izquierda);

    const y = valor =>
        inferior - valor / maxY * (inferior - superior);

    ctx.clearRect(0, 0, w, h);

    ctx.lineWidth = 1;

    for (let i = 0; i <= 4; i++) {

        const yy = y(maxY * i / 4);

        ctx.strokeStyle = "#e0e9e3";
        ctx.beginPath();
        ctx.moveTo(izquierda, yy);
        ctx.lineTo(derecha, yy);
        ctx.stroke();
    }

    ctx.strokeStyle = "#8ca295";

    ctx.beginPath();
    ctx.moveTo(izquierda, superior);
    ctx.lineTo(izquierda, inferior);
    ctx.lineTo(derecha, inferior);
    ctx.stroke();

    function linea(color, x1, y1, x2, y2) {

        ctx.strokeStyle = color;
        ctx.lineWidth = 3;

        ctx.beginPath();
        ctx.moveTo(x1, y1);
        ctx.lineTo(x2, y2);
        ctx.stroke();
    }

    // VENTAS

    linea(
        "#188457",
        x(0),
        y(0),
        x(maxX),
        y(maxX)
    );

    // COSTOS FIJOS + COSTOS VARIABLES

    linea(
        "#bd5546",
        x(0),
        y(fijos),
        x(maxX),
        y(fijos + (1 - margen) * maxX)
    );

    // INTERSECCIÓN

    ctx.strokeStyle = "#6a8475";
    ctx.setLineDash([5, 5]);

    ctx.beginPath();
    ctx.moveTo(x(objetivo), y(objetivo));
    ctx.lineTo(x(objetivo), inferior);
    ctx.stroke();

    ctx.setLineDash([]);

    ctx.fillStyle = "#096b49";

    ctx.beginPath();
    ctx.arc(
        x(objetivo),
        y(objetivo),
        6,
        0,
        Math.PI * 2
    );

    ctx.fill();

    ctx.font = "13px Arial";
    ctx.fillStyle = "#50665a";

    ctx.fillText(
        "Ventas netas",
        izquierda,
        h - 9
    );

    ctx.textAlign = "right";

    ctx.fillText(
        rfMoneda(maxX),
        derecha,
        h - 9
    );

    ctx.textAlign = "left";

    ctx.font = "bold 13px Arial";

    const etiqueta = "Equilibrio: " + rfMoneda(objetivo);

    const tx = Math.min(
        derecha - ctx.measureText(etiqueta).width,
        Math.max(izquierda, x(objetivo) + 12)
    );

    ctx.fillText(
        etiqueta,
        tx,
        Math.max(superior + 13, y(objetivo) - 12)
    );
}

async function descargarReporteFinanciero(filtros) {

    let xhrNativo = null;

    function obtenerError(cuerpo, mensaje) {

        try {

            if (cuerpo instanceof ArrayBuffer) {

                const texto = new TextDecoder().decode(cuerpo);

                const datos = JSON.parse(texto);

                if (datos.answer) {
                    return datos.answer;
                }
            }

        } catch (_) {
            // La respuesta no es un JSON de error.
        }

        return mensaje;
    }

    return new Promise(function(resolve, reject) {

        $.ajax({
            url: "php/index.php",
            type: "POST",
            dataType: "binary",
            timeout: 120000,

            data: {
                ...filtros,
                action: "generarPdfReporteFinanciero"
            },

            xhrFields: {
                responseType: "arraybuffer"
            },

            xhr: function() {

                xhrNativo = $.ajaxSettings.xhr();

                return xhrNativo;
            }

        }).done(function(cuerpo) {

            const buffer = xhrNativo?.response ?? cuerpo;

            if (
                !(buffer instanceof ArrayBuffer) ||
                new TextDecoder().decode(
                    buffer.slice(0, 5)
                ) !== "%PDF-"
            ) {

                reject(new Error(

                    obtenerError(
                        buffer,
                        "El servidor no devolvió un PDF válido."
                    )

                ));

                return;
            }

            if (
                !new TextDecoder()
                    .decode(buffer.slice(-1024))
                    .trimEnd()
                    .endsWith("%%EOF")
            ) {

                reject(new Error(
                    "El archivo PDF está incompleto."
                ));

                return;
            }

            resolve(new Blob(
                [buffer],
                { type: "application/pdf" }
            ));

        }).fail(function(xhr, estado) {

            reject(new Error(

                obtenerError(
                    xhrNativo?.response,
                    estado === "timeout"
                        ? "El reporte tardó demasiado en generarse."
                        : "No fue posible descargar el reporte."
                )

            ));
        });
    });
}

function rfPanelFlujoAutomatico(a, prefijo) {

    const esc = vmEscapar;

    const estados = {
        CUBIERTO: {
            titulo: "Egresos cubiertos",
            mensaje: "Los ingresos cubren los pagos del periodo.",
            clase: "rs-cobertura-ok"
        },

        DEFICIT: {
            titulo: "Egresos superiores a ingresos",
            mensaje: "Los cobros del periodo no cubren todos los pagos.",
            clase: "rs-cobertura-alerta"
        },

        SIN_EGRESOS: {
            titulo: "Sin egresos registrados",
            mensaje: "No se registraron pagos durante este periodo.",
            clase: "rs-cobertura-neutra"
        },

        SIN_MOVIMIENTOS: {
            titulo: "Sin movimientos",
            mensaje: "No hay ingresos ni egresos para estas fechas.",
            clase: "rs-cobertura-neutra"
        }
    };

    const estado = estados[a.estado] ||
        estados.SIN_MOVIMIENTOS;

    const porcentaje = a.cobertura === null
        ? "No aplica"
        : Number(a.cobertura).toLocaleString("es-MX", {
            maximumFractionDigits: 1
        }) + "%";

    return `
        <div class="rf-graficas mb-4">

            <section class="rf-panel">

                <h3 class="h6 fw-bold mb-1">
                    Comportamiento financiero
                </h3>

                <p class="small text-secondary mb-3">
                    ${a.agrupacion === "MES"
                        ? "Ingresos y egresos mensuales"
                        : "Ingresos y egresos diarios"}
                </p>

                <canvas id="${prefijo}GraficaFlujo"
                        class="rs-grafica"
                        role="img"
                        aria-label="Comparativo de ingresos y egresos">
                </canvas>

                <div class="rs-leyenda">

                    <span>
                        <i class="rs-punto-ingreso"></i>
                        Ingresos
                    </span>

                    <span>
                        <i class="rs-punto-egreso"></i>
                        Egresos
                    </span>

                </div>

            </section>

            <section class="rf-panel">

                <h3 class="h6 fw-bold mb-1">
                    Equilibrio de flujo
                </h3>

                <p class="small text-secondary mb-3">
                    Ingresos y egresos acumulados
                </p>

                <canvas id="${prefijo}GraficaAcumulada"
                        class="rs-grafica"
                        role="img"
                        aria-label="Evolución acumulada de cobros y pagos">
                </canvas>

                <div class="rs-leyenda">

                    <span>
                        <i class="rs-punto-ingreso"></i>
                        Ingresos acumulados
                    </span>

                    <span>
                        <i class="rs-punto-egreso"></i>
                        Egresos acumulados
                    </span>

                </div>

            </section>

        </div>

        <section class="rf-panel mb-4">

            <div class="rs-cobertura ${estado.clase}">

                <div>

                    <h3 class="h6 fw-bold mb-1">
                        ${esc(estado.titulo)}
                    </h3>

                    <div class="small">
                        ${esc(estado.mensaje)}
                    </div>

                </div>

                <div class="rs-cobertura-valor">

                    <span>Cobertura de egresos</span>
                    <strong>${esc(porcentaje)}</strong>

                </div>

            </div>

            <div class="rs-kpis mt-3">

                <div class="rs-indicador">

                    <div class="rs-indicador-titulo">
                        Ingresos recibidos
                    </div>

                    <div class="rs-indicador-valor text-success">
                        ${esc(rfMoneda(a.ingresos))}
                    </div>

                </div>

                <div class="rs-indicador">

                    <div class="rs-indicador-titulo">
                        Egresos pagados
                    </div>

                    <div class="rs-indicador-valor text-danger">
                        ${esc(rfMoneda(a.egresos))}
                    </div>

                </div>

                <div class="rs-indicador">

                    <div class="rs-indicador-titulo">
                        ${a.neto >= 0
                            ? "Excedente de flujo"
                            : "Faltante para cubrir egresos"}
                    </div>

                    <div class="rs-indicador-valor
                                ${a.neto >= 0
                                    ? "text-success"
                                    : "text-danger"}">

                        ${esc(rfMoneda(
                            a.neto >= 0
                                ? a.excedente
                                : a.faltante
                        ))}

                    </div>

                </div>

            </div>

            <details class="mt-3">

                <summary class="small fw-semibold text-success">
                    Ver importes por periodo
                </summary>

                <div class="pt-3">

                    ${rfTabla(
                        [
                            "Periodo",
                            "Ingresos",
                            "Egresos",
                            "Flujo acumulado"
                        ],

                        a.serie.map(function(t) {

                            return [
                                t.periodo,
                                rfMoneda(t.entradas),
                                rfMoneda(t.salidas),
                                rfMoneda(t.flujo_acumulado)
                            ];
                        }),

                        [1, 2, 3]
                    )}

                </div>

            </details>

            <p class="small text-secondary mt-3 mb-0">

                Calculado con los cobros y pagos registrados,
                sin ajustes de apertura. No representa la utilidad
                contable ni el punto de equilibrio económico.

            </p>

        </section>
    `;
}


function rfDibujarGraficaFlujo(canvasId, serie, acumulado) {

    const canvas = document.getElementById(canvasId);

    if (!canvas) return;

    const ancho = canvas.clientWidth;

    if (!ancho) return;

    const alto = 250;
    const dpr = Math.min(window.devicePixelRatio || 1, 2);

    canvas.width = ancho * dpr;
    canvas.height = alto * dpr;

    const ctx = canvas.getContext("2d");

    if (!ctx) return;

    ctx.scale(dpr, dpr);

    const w = ancho;
    const h = alto;

    const datos = acumulado

        ? [
            {periodo: "Inicio", valor1: 0, valor2: 0},

            ...serie.map(function(t) {

                return {
                    periodo: t.periodo,
                    valor1: Number(t.ingresos_acumulados),
                    valor2: Number(t.egresos_acumulados)
                };
            })
        ]

        : serie.map(function(t) {

            return {
                periodo: t.periodo,
                valor1: Number(t.entradas),
                valor2: Number(t.salidas)
            };
        });

    ctx.clearRect(0, 0, w, h);

    if (!datos.length) return;

    const maximo = Math.max(
        100,
        ...datos.flatMap(t => [t.valor1, t.valor2])
    );

    const izquierda = 70;
    const derecha = w - 20;
    const superior = 20;
    const inferior = h - 35;

    const anchoGrafica = Math.max(
        1, derecha - izquierda
    );

    const altoGrafica = inferior - superior;

    const y = valor =>
        inferior - (valor / maximo) * altoGrafica;

    const paso = anchoGrafica / datos.length;

    const x = indice => acumulado
        ? izquierda + indice * anchoGrafica /
            Math.max(1, datos.length - 1)
        : izquierda + paso * (indice + 0.5);

    const abreviar = new Intl.NumberFormat("es-MX", {
        notation: "compact",
        maximumFractionDigits: 1
    });

    ctx.font = "11px system-ui";
    ctx.fillStyle = "#748378";

    // EJES Y CUADRÍCULA

    for (let i = 0; i <= 4; i++) {

        const valor = maximo * i / 4;
        const yy = y(valor);

        ctx.strokeStyle = "#e3eae5";
        ctx.lineWidth = 1;

        ctx.beginPath();
        ctx.moveTo(izquierda, yy);
        ctx.lineTo(derecha, yy);
        ctx.stroke();

        ctx.textAlign = "right";

        ctx.fillText(
            "$" + abreviar.format(valor / 100),
            izquierda - 9,
            yy + 4
        );
    }

    const colores = [
    "#2d6fbe",
    "#c14343"
];

    if (!acumulado) {

        // GRÁFICA DE BARRAS AGRUPADAS

        const anchoBarra = Math.min(24, paso * 0.32);

        datos.forEach(function(t, i) {

            const xx = x(i);

            ctx.fillStyle = colores[0];

            ctx.fillRect(
                xx - anchoBarra - 1,
                y(t.valor1),
                anchoBarra,
                inferior - y(t.valor1)
            );

            ctx.fillStyle = colores[1];

            ctx.fillRect(
                xx + 1,
                y(t.valor2),
                anchoBarra,
                inferior - y(t.valor2)
            );
        });

    } else {

        // GRÁFICA ACUMULADA DE AMBAS SERIES

        ["valor1", "valor2"].forEach(function(campo, i) {

            ctx.strokeStyle = colores[i];
            ctx.lineWidth = 2.5;

            ctx.setLineDash(i === 1 ? [5, 4] : []);

            ctx.beginPath();

            datos.forEach(function(t, j) {

                if (j === 0) {
                    ctx.moveTo(x(j), y(t[campo]));
                } else {
                    ctx.lineTo(x(j), y(t[campo]));
                }
            });

            ctx.stroke();
            ctx.setLineDash([]);

            const ultimo = datos.length - 1;

            ctx.fillStyle = colores[i];

            ctx.beginPath();
            ctx.arc(
                x(ultimo),
                y(datos[ultimo][campo]),
                4,
                0,
                Math.PI * 2
            );
            ctx.fill();
        });
    }

    // ETIQUETAS DE FECHAS

    const maxEtiquetas = Math.max(
        2, Math.floor(anchoGrafica / 65)
    );

    const salto = Math.max(
        1, Math.ceil(datos.length / maxEtiquetas)
    );

    ctx.fillStyle = "#748378";
    ctx.textAlign = "center";

    datos.forEach(function(t, i) {

        if (
            i % salto !== 0 &&
            i !== datos.length - 1
        ) return;

        let etiqueta = t.periodo;

        if (etiqueta.length === 10) {

            etiqueta =
                etiqueta.slice(8, 10) + "/" +
                etiqueta.slice(5, 7);

        } else if (etiqueta.length === 7) {

            etiqueta =
                etiqueta.slice(5, 7) + "/" +
                etiqueta.slice(0, 4);
        }

        ctx.fillText(
            etiqueta,
            Math.min(w - 25, Math.max(25, x(i))),
            inferior + 20
        );
    });
}


function rfActivarGraficasFlujo(a, prefijo) {

    function dibujar() {

        rfDibujarGraficaFlujo(
            prefijo + "GraficaFlujo",
            a.serie,
            false
        );

        rfDibujarGraficaFlujo(
            prefijo + "GraficaAcumulada",
            a.serie,
            true
        );
    }

    requestAnimationFrame(dibujar);

    $(window)
        .off("resize.rfAnalitica")
        .on("resize.rfAnalitica", dibujar);
}

function rfPodio(datos, productos = true) {

    const esc = vmEscapar;

    if (!Array.isArray(datos) || !datos.length) {

        return `
            <div class="rf-ranking-vacio">
                <i class="bi bi-trophy"></i>
                <p>Sin registros en este periodo.</p>
            </div>
        `;
    }

    const principales = datos.slice(0, 3);

    const maximo = Math.max(
        1,
        ...principales.map(p => Number(p.importe))
    );

    const lugares = [
        { nombre: "Oro", clase: "oro" },
        { nombre: "Plata", clase: "plata" },
        { nombre: "Bronce", clase: "bronce" }
    ];

    return `
        <div class="rf-podio">

            ${[1, 0, 2].map(function(indice) {

                const p = principales[indice];

                if (!p) {

                    return `
                        <div class="rf-podio-ausente"
                             aria-hidden="true"></div>
                    `;
                }

                const lugar = lugares[indice];

                const altura = Math.max(
                    0,
                    Math.min(
                        100,
                        Number(p.importe) / maximo * 100
                    )
                );

                const cantidad = Number(
                    p.cantidad
                ).toLocaleString("es-MX", {
                    maximumFractionDigits: 4
                });

                const detalle = productos
                    ? cantidad + " " + esc(p.unidad)
                    : cantidad + (
                        Number(p.cantidad) === 1
                            ? " compra"
                            : " compras"
                    );

                return `
                    <article class="rf-podio-item rf-${lugar.clase}"
                             data-lugar="${indice + 1}"
                             style="
                                --altura:${altura}%;
                                --demora:${(2 - indice) * 100}ms
                             ">

                        <div class="rf-podio-visual">

                            <div class="rf-podio-premio">

                                <i class="bi bi-trophy-fill"
                                   aria-hidden="true"></i>

                                <strong>
                                    ${esc(rfMoneda(p.importe))}
                                </strong>

                            </div>

                            <div class="rf-podio-barra">

                                <span>${indice + 1}</span>

                            </div>

                        </div>

                        <div class="rf-podio-nombre">
                            ${esc(p.nombre)}
                        </div>

                        <div class="rf-podio-cantidad">
                            ${detalle}
                        </div>

                        <span class="rf-podio-lugar">
                            ${indice + 1}.º lugar
                        </span>

                    </article>
                `;

            }).join("")}

        </div>
    `;
}

function rfComparativoColumnas(datos) {

    const esc = vmEscapar;

    const maximo = Math.max(
        1,
        ...datos.map(d => Number(d.importe))
    );

    return `
        <div class="rf-comparativo">

            ${datos.map(function(d) {

                const altura = Math.max(
                    0,
                    Math.min(
                        100,
                        Number(d.importe) / maximo * 100
                    )
                );

                const color = d.color === "rojo"
                    ? "rojo" : "azul";

                return `
                    <div class="rf-comparativo-item">

                        <div class="rf-comparativo-zona">

                            <div class="rf-comparativo-grupo"
                                 style="--altura:${altura}%">

                                <strong>
                                    ${esc(rfMoneda(d.importe))}
                                </strong>

                                <div class="rf-comparativo-barra
                                            rf-barra-${color}">
                                </div>

                            </div>

                        </div>

                        <div class="rf-comparativo-etiqueta">
                            ${esc(d.nombre)}
                        </div>

                    </div>
                `;

            }).join("")}

        </div>
    `;
}

function rfPastelConcentrado(datos, campo, titulo) {

    const esc = vmEscapar;

    const colores = [
        "#2d6fbe",
        "#198b69",
        "#d9a33f",
        "#8470b5",
        "#8c99a2"
    ];

    let partes = datos

        .map(function(d) {

            return {
                nombre: d.nombre,
                importe: Number(d[campo]) || 0
            };
        })

        .filter(d => d.importe > 0)

        .sort((a, b) => b.importe - a.importe);

    if (partes.length > 4) {

        const otros = partes.slice(4).reduce(
            (total, d) => total + d.importe,
            0
        );

        partes = partes.slice(0, 4);

        partes.push({
            nombre: "Otros",
            importe: otros
        });
    }

    const total = partes.reduce(
        (suma, d) => suma + d.importe,
        0
    );

    if (!total) {

        return `
            <div class="rf-pastel-panel">
                <h4>${esc(titulo)}</h4>
                <p class="text-secondary small mb-0">
                    Sin movimientos.
                </p>
            </div>
        `;
    }

    let acumulado = 0;

    const segmentos = partes.map(function(p, i) {

        const inicio = acumulado;

        acumulado += p.importe / total * 100;

        const fin = i === partes.length - 1
            ? 100 : acumulado;

        return `${colores[i]} ${inicio}% ${fin}%`;
    });

    return `
        <div class="rf-pastel-panel">

            <h4>${esc(titulo)}</h4>

            <div class="rf-pastel-contenido">

                <div class="rf-pastel"
                     aria-hidden="true"
                     style="background:
                         conic-gradient(${segmentos.join(",")})">

                    <div class="rf-pastel-centro">

                        <span>Total</span>

                        <strong>
                            ${esc(rfMoneda(total))}
                        </strong>

                    </div>

                </div>

                <div class="rf-pastel-leyenda">

                    ${partes.map(function(p, i) {

                        const porcentaje = (
                            p.importe / total * 100
                        ).toFixed(1);

                        return `
                            <div class="rf-pastel-fila">

                                <span class="rf-pastel-punto"
                                      style="background:${colores[i]}">
                                </span>

                                <div class="rf-pastel-nombre">

                                    <strong>${esc(p.nombre)}</strong>

                                    <span>
                                        ${esc(rfMoneda(p.importe))}
                                    </span>

                                </div>

                                <strong>${porcentaje}%</strong>

                            </div>
                        `;

                    }).join("")}

                </div>

            </div>

        </div>
    `;
}

function rfConcentradoVisual(datos) {

    return `
        <div class="rf-pasteles-grid">

            ${rfPastelConcentrado(
                datos,
                "entradas",
                "Distribución de entradas"
            )}

            ${rfPastelConcentrado(
                datos,
                "salidas",
                "Distribución de salidas"
            )}

        </div>

        ${rfTabla(
            ["Concepto", "Movimientos", "Entradas", "Salidas"],

            datos.map(function(fila) {

                return [
                    fila.nombre,
                    fila.cantidad,
                    fila.entradas
                        ? rfMoneda(fila.entradas) : "",
                    fila.salidas
                        ? rfMoneda(fila.salidas) : ""
                ];
            }),

            [1, 2, 3]
        )}
    `;
}

function rfRankingVisual(datos, productos) {

    const esc = vmEscapar;

    const primeros = datos.slice(0, 10);

    const titulos = productos

        ? ["Lugar", "Producto", "Cantidad", "Unidad", "Importe"]

        : ["Lugar", "Cliente", "Compras", "Importe"];

    const filas = primeros.map(function(p, i) {

        return productos

            ? [
                i + 1,
                p.nombre,
                Number(p.cantidad).toLocaleString("es-MX", {
                    maximumFractionDigits: 4
                }),
                p.unidad,
                rfMoneda(p.importe)
            ]

            : [
                i + 1,
                p.nombre,
                p.cantidad,
                rfMoneda(p.importe)
            ];
    });

    return `
        ${rfPodio(datos, productos)}

        <details class="rf-ranking-detalle mt-4">

            <summary>
    <i class="bi bi-list-ol"></i>
    Ver clasificación de los primeros 10 lugares
</summary>

            <div class="mt-3">

                ${rfTabla(
                    titulos,
                    filas,
                    productos ? [0, 2, 4] : [0, 2, 3]
                )}

                ${datos.length > 10 ? `
                    <p class="small text-secondary">
                        Vista de los primeros 10 lugares.
                        El reporte PDF específico contiene
                        ${esc(datos.length)} registros.
                    </p>
                ` : ""}

            </div>

        </details>
    `;
}

function rfCarteraVisual(cartera) {

    if (!cartera) {

        return `
            <p class="small text-secondary mb-0">
                Selecciona todas las cajas y todos los usuarios
                para consultar la cartera pendiente de la sucursal.
            </p>
        `;
    }

    const filas = [
        [
            "Del periodo",
            cartera.cobrar.periodo.cantidad,
            rfMoneda(cartera.cobrar.periodo.saldo),
            cartera.pagar.periodo.cantidad,
            rfMoneda(cartera.pagar.periodo.saldo)
        ]
    ];

    if (
        cartera.cobrar.anteriores.cantidad ||
        cartera.pagar.anteriores.cantidad
    ) {

        filas.push([
            "Periodos anteriores",

            cartera.cobrar.anteriores.cantidad,
            rfMoneda(cartera.cobrar.anteriores.saldo),

            cartera.pagar.anteriores.cantidad,
            rfMoneda(cartera.pagar.anteriores.saldo)
        ]);
    }

    return `
        ${rfComparativoColumnas([
            {
                nombre: "Por cobrar",
                importe: cartera.cobrar.total,
                color: "azul"
            },
            {
                nombre: "Por pagar",
                importe: cartera.pagar.total,
                color: "rojo"
            }
        ])}

        ${rfTabla(
            [
                "Origen",
                "Cuentas",
                "Por cobrar",
                "Cuentas",
                "Por pagar"
            ],
            filas,
            [1, 2, 3, 4]
        )}

        <p class="small text-secondary mb-0">

            Saldos pendientes vigentes a la fecha de consulta,
            agrupados por fecha de origen.
            No representan saldos históricos.

        </p>
    `;
}

function rfEstadoCuentasVisual(cuentas) {

    const esc = vmEscapar;

    if (!cuentas.length) {

        return `
            <p class="text-secondary mb-0">
                Sin cuentas disponibles.
            </p>
        `;
    }

    return `
        <div class="rf-cuentas-grid">

            ${cuentas.map(function(c) {

                return `
                    <article class="rf-cuenta-card">

                        <div class="rf-cuenta-cabecera">

                            <div class="rf-cuenta-icono">

                                <i class="bi ${
                                    c.origen === "BANCO"
                                        ? "bi-bank2"
                                        : "bi-wallet2"
                                }"></i>

                            </div>

                            <div>

                                <h4>${esc(c.nombre)}</h4>

                                <span class="small text-secondary">
                                    ${c.origen === "BANCO"
                                        ? "Movimientos bancarios"
                                        : Number(c.activo) === 1
                                            ? "Caja activa"
                                            : "Caja inactiva"}
                                </span>

                            </div>

                        </div>

                        <div class="rf-cuenta-principal">

                            <span>Saldo al corte</span>

                            <strong>
                                ${esc(rfMoneda(c.saldo_final))}
                            </strong>

                        </div>

                        <div class="rf-cuenta-dato">

                            <span>Saldo inicial</span>

                            <strong>
                                ${esc(rfMoneda(c.saldo_inicial))}
                            </strong>

                        </div>

                        <div class="rf-cuenta-dato">

                            <span>
                                <i class="bi bi-arrow-down-left"></i>
                                Entradas
                            </span>

                            <strong class="rf-texto-azul">
                                ${esc(rfMoneda(c.entradas))}
                            </strong>

                        </div>

                        <div class="rf-cuenta-dato">

                            <span>
                                <i class="bi bi-arrow-up-right"></i>
                                Salidas
                            </span>

                            <strong class="text-danger">
                                ${esc(rfMoneda(c.salidas))}
                            </strong>

                        </div>

                    </article>
                `;

            }).join("")}

        </div>

        <p class="small text-secondary mt-3 mb-0">
            Los movimientos incluyen ajustes de apertura.
            Los saldos bancarios individuales requieren
            identificar la cuenta bancaria de cada operación.
        </p>
    `;
}

function rfFechaMovimiento(fecha) {

    const valor = String(fecha || "");

    const partes = valor.match(
        /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}))?/
    );

    if (!partes) {
        return valor;
    }

    return `${partes[3]}/${partes[2]}/${partes[1]}` +
        (partes[4] ? ` ${partes[4]}` : "");
}