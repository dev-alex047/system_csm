// ELEMENTOS DEL MÓDULO

const listado = document.getElementById(
    "listadoProveedores"
);

const formulario = document.getElementById(
    "formBuscarProveedor"
);

const buscador = document.getElementById(
    "buscarProveedor"
);

const anterior = document.getElementById(
    "paginaAnterior"
);

const siguiente = document.getElementById(
    "paginaSiguiente"
);

const nuevo = document.getElementById(
    "btnNuevoProveedor"
);

const registros = new Map();

let pagina = 1;
let paginas = 1;
let peticion = 0;
let cargando = false;
let eliminando = false;
let temporizador = null;

// CONTROLAR SALIDA DEL MÓDULO

window.proveedoresEstadoSalida = function() {

    return eliminando
        ? "OPERANDO"
        : "LIBRE";
};

window.proveedoresConfirmarSalida = function() {

    clearTimeout(temporizador);
};

window.addEventListener("beforeunload", function(evento) {

    if (!eliminando) return;

    evento.preventDefault();

    evento.returnValue = "";
});

// ACTUALIZAR CONTROLES

function actualizarControles() {

    anterior.disabled =
        cargando || eliminando || pagina <= 1;

    siguiente.disabled =
        cargando || eliminando || pagina >= paginas;

    buscador.disabled = eliminando;

    formulario.querySelector(
        'button[type="submit"]'
    ).disabled = eliminando;

    nuevo.setAttribute(
        "aria-disabled",
        eliminando ? "true" : "false"
    );

    listado.querySelectorAll("button").forEach(
        function(boton) {

            boton.disabled = eliminando;
        }
    );
}

// MOSTRAR ESTADO

function mostrarEstado(mensaje) {

    const fila = document.createElement("tr");

    const celda = document.createElement("td");

    celda.colSpan = 6;

    celda.className = "estado";

    celda.textContent = mensaje;

    fila.appendChild(celda);

    listado.replaceChildren(fila);
}

// GENERAR CELDAS

function crearCelda(texto) {

    const celda = document.createElement("td");

    celda.textContent = texto || "—";

    return celda;
}

// GENERAR BOTONES

function crearBoton(accion, proveedor, clase, texto) {

    const boton = document.createElement("button");

    boton.type = "button";

    boton.className = "btn btn-compacto " + clase;

    boton.dataset.accion = accion;

    boton.dataset.id = String(proveedor.id);

    boton.textContent = texto;

    boton.setAttribute(
        "aria-label",
        texto + " " + proveedor.name
    );

    return boton;
}

// RENDERIZAR PROVEEDORES

function renderizarProveedores(proveedores) {

    registros.clear();

    listado.replaceChildren();

    if (!proveedores.length) {

        mostrarEstado(
            buscador.value.trim()
                ? "No se encontraron proveedores."
                : "Todavía no tienes proveedores registrados."
        );

        return;
    }

    const fragmento = document.createDocumentFragment();

    proveedores.forEach(function(proveedor) {

        registros.set(
            String(proveedor.id),
            proveedor
        );

        const fila = document.createElement("tr");

        const nombre = document.createElement("td");

        const principal = document.createElement("strong");

        principal.textContent = proveedor.name;

        nombre.appendChild(principal);

        const empresa =
            proveedor.legal_name ||
            proveedor.company ||
            "";

        if (empresa && empresa !== proveedor.name) {

            const detalle = document.createElement("small");

            detalle.className = "nombre-secundario";

            detalle.textContent = empresa;

            nombre.appendChild(detalle);
        }

        fila.appendChild(nombre);

        fila.appendChild(
            crearCelda(proveedor.rfc)
        );

        fila.appendChild(
            crearCelda(proveedor.contact_name)
        );

        fila.appendChild(
            crearCelda(
                proveedor.mobile_number ||
                proveedor.phone_number
            )
        );

        fila.appendChild(
            crearCelda(proveedor.email)
        );

        const acciones = document.createElement("td");

        const grupo = document.createElement("div");

        grupo.className = "acciones-tabla";

        grupo.appendChild(
            crearBoton(
                "editar",
                proveedor,
                "btn-secundario",
                "Editar"
            )
        );

        grupo.appendChild(
            crearBoton(
                "eliminar",
                proveedor,
                "btn-peligro",
                "Eliminar"
            )
        );

        acciones.appendChild(grupo);

        fila.appendChild(acciones);

        fragmento.appendChild(fila);
    });

    listado.appendChild(fragmento);
}

// CONSULTAR PROVEEDORES

async function getProveedores(
    nuevaPagina = 1,
    conservarMensaje = false
) {

    const solicitud = ++peticion;

    cargando = true;

    if (!conservarMensaje) {

        mostrarMensajeProveedor(
            "mensajeProveedores"
        );
    }

    mostrarEstado("Cargando proveedores...");

    listado.setAttribute("aria-busy", "true");

    actualizarControles();

    try {

        const resultado = await apiProveedor(
            "getProveedores",
            {
                buscar: buscador.value.trim(),
                pagina: nuevaPagina
            }
        );

        if (solicitud !== peticion) return;

        if (
            !resultado ||
            !Array.isArray(resultado.items)
        ) {

            throw new Error(
                "La información recibida no es válida."
            );
        }

        pagina = Number(resultado.pagina) || 1;

        paginas = Number(resultado.paginas) || 1;

        const total = Number(resultado.total) || 0;

        document.getElementById(
            "totalProveedores"
        ).textContent = total +
            (total === 1
                ? " proveedor"
                : " proveedores");

        document.getElementById(
            "numeroPagina"
        ).textContent = pagina + " / " + paginas;

        renderizarProveedores(
            resultado.items
        );

    } catch (error) {

        if (solicitud !== peticion) return;

        registros.clear();

        pagina = 1;

        paginas = 1;

        document.getElementById(
            "totalProveedores"
        ).textContent = "";

        document.getElementById(
            "numeroPagina"
        ).textContent = "1 / 1";

        mostrarEstado(
            "No fue posible consultar los proveedores."
        );

        mostrarMensajeProveedor(
            "mensajeProveedores",
            errorProveedor(error),
            "error"
        );

    } finally {

        if (solicitud === peticion) {

            cargando = false;

            listado.setAttribute(
                "aria-busy",
                "false"
            );

            actualizarControles();
        }
    }
}

// ELIMINAR PROVEEDOR

async function eliminarProveedor(proveedor) {

    if (eliminando || cargando) return;

    const confirmado = window.confirm(
        '¿Deseas eliminar a "' + proveedor.name + '"?\n\n' +
        "Sus registros históricos se conservarán."
    );

    if (!confirmado) return;

    clearTimeout(temporizador);

    eliminando = true;

    actualizarControles();

    mostrarMensajeProveedor(
        "mensajeProveedores",
        "Eliminando proveedor..."
    );

    try {

        await apiProveedor(
            "eliminarProveedor",
            {
                id: proveedor.id
            }
        );

        notificarCambioProveedor();

        mostrarMensajeProveedor(
            "mensajeProveedores",
            "Proveedor eliminado correctamente.",
            "exito"
        );

    } catch (error) {

        const incierto =
            proveedorResultadoIncierto(error);

        if (incierto) {

            notificarCambioProveedor();
        }

        mostrarMensajeProveedor(
            "mensajeProveedores",
            incierto
                ? "No se pudo confirmar la eliminación. " +
                  "Verifica el listado actualizado."
                : errorProveedor(error),
            "error"
        );

    } finally {

        eliminando = false;

        await getProveedores(pagina, true);
    }
}

// EVENTOS DE BÚSQUEDA

formulario.addEventListener(
    "submit",
    function(evento) {

        evento.preventDefault();

        if (eliminando) return;

        clearTimeout(temporizador);

        getProveedores(1);
    }
);

buscador.addEventListener(
    "input",
    function() {

        if (eliminando) return;

        clearTimeout(temporizador);

        temporizador = setTimeout(function() {

            getProveedores(1);

        }, 300);
    }
);

// PAGINACIÓN

anterior.addEventListener(
    "click",
    function() {

        if (cargando || eliminando || pagina <= 1) {
            return;
        }

        clearTimeout(temporizador);

        getProveedores(pagina - 1);
    }
);

siguiente.addEventListener(
    "click",
    function() {

        if (cargando || eliminando || pagina >= paginas) {
            return;
        }

        clearTimeout(temporizador);

        getProveedores(pagina + 1);
    }
);

nuevo.addEventListener(
    "click",
    function(evento) {

        if (eliminando) {

            evento.preventDefault();
        }
    }
);

// ACCIONES DEL LISTADO

listado.addEventListener(
    "click",
    function(evento) {

        if (cargando || eliminando) return;

        const boton = evento.target.closest(
            "button[data-accion][data-id]"
        );

        if (!boton) return;

        const proveedor = registros.get(
            boton.dataset.id
        );

        if (!proveedor) return;

        if (boton.dataset.accion === "editar") {

            window.location.href =
                "set.html?id=" +
                encodeURIComponent(proveedor.id);

            return;
        }

        if (boton.dataset.accion === "eliminar") {

            eliminarProveedor(proveedor);
        }
    }
);

// MOSTRAR CONFIRMACIÓN DESPUÉS DE GUARDAR

const guardado = new URLSearchParams(
    window.location.search
).get("guardado");

if (guardado === "1" || guardado === "2") {

    mostrarMensajeProveedor(
        "mensajeProveedores",
        guardado === "1"
            ? "Proveedor registrado correctamente."
            : "Proveedor actualizado correctamente.",
        "exito"
    );

    window.history.replaceState(
        null,
        "",
        "get.html"
    );
}

// CARGA INICIAL

getProveedores(1, true);