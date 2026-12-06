/* ==========================================
   IMPRESIÓN TÉRMICA BLUETOOTH
========================================== */

const CSM_PLUGIN_IMPRESION = "http://localhost:8000";

async function peticionPluginImpresion(ruta, datos = null) {

    const opciones = {
        method: datos === null ? "GET" : "POST",
        credentials: "omit",
        cache: "no-store",
        targetAddressSpace: "loopback",
        signal: AbortSignal.timeout(15000)
    };

    if (datos !== null) {
        opciones.body = JSON.stringify(datos);
    }

    let respuesta;

    try {

        respuesta = await fetch(
            CSM_PLUGIN_IMPRESION + ruta,
            opciones
        );

    } catch (error) {

        throw new Error(
            "No se pudo confirmar la comunicación con el plugin. " +
            "Comprueba que esté abierto y que Chrome tenga permiso " +
            "para acceder a la red local."
        );

    }

    if (!respuesta.ok) {
        throw new Error("Error HTTP del plugin: " + respuesta.status);
    }

    return await respuesta.json();

}

async function getImpresorasBluetooth() {

    const impresoras = await peticionPluginImpresion("/impresoras");

    if (!Array.isArray(impresoras)) {
        throw new Error("El plugin devolvió una respuesta inválida.");
    }

    return impresoras.filter(i =>
        i && typeof i.mac === "string" &&
        /^([A-F0-9]{2}:){5}[A-F0-9]{2}$/i.test(i.mac)
    );

}

async function enviarTicketBluetooth(mac, operaciones) {

    const respuesta = await peticionPluginImpresion("/imprimir", {
        serial: "",
        nombreImpresora: mac,
        operaciones: operaciones
    });

    if (respuesta.ok !== true) {
        throw new Error(
            respuesta.message || "No fue posible enviar el ticket."
        );
    }

    return respuesta;

}

function generarOperacionesTicketBluetooth(
    venta, articulos, ancho = 58
) {

    const columnas = Number(ancho) === 80 ? 48 : 32;
    const separador = "-".repeat(columnas);

    const operaciones = [];

    const agregar = (nombre, ...argumentos) => {
        operaciones.push({nombre, argumentos});
    };

    const texto = valor => String(valor ?? "")
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .replace(/[^\x20-\x7E]/g, " ");

    const dinero = valor => {
        if (
            valor === null || valor === undefined ||
            valor === "" || !Number.isFinite(Number(valor))
        ) return "N/D";

        return "$" + Number(valor).toLocaleString("es-MX", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    };

    const escribir = valor => {
        agregar("EscribirTexto", valor + "\n");
    };

    const linea = (izquierda, derecha) => {

        izquierda = texto(izquierda);
        derecha = texto(derecha);

        const espacios = columnas -
            izquierda.length - derecha.length;

        escribir(
            espacios >= 1
                ? izquierda + " ".repeat(espacios) + derecha
                : izquierda + "\n" + derecha.padStart(columnas)
        );

    };

    const pagos = {
        EFECTIVO: "Efectivo",
        TRANSFERENCIA: "Transferencia",
        CREDITO: "Credito",
        PARCIALIDADES: "Parcialidades"
    };

    // ENCABEZADO

    agregar("Iniciar");
    agregar("EstablecerAlineacion", 1);
    agregar("EstablecerEnfatizado", true);

    escribir("CORPORATIVO SAN MARTIN");

    agregar("EstablecerEnfatizado", false);

    escribir("Materiales para construccion");
    escribir(separador);
    escribir("TICKET DE VENTA");

    agregar("EstablecerAlineacion", 0);

    escribir("Folio: " + texto(
        venta.note_folio ||
        venta.ticket_barcode ||
        "#" + venta.id
    ));

    escribir("Fecha: " + texto(venta.created_at));
    escribir("Cliente: " + texto(venta.client_name || "Mostrador"));
    escribir("Atendio: " + texto(venta.seller_name || "Mostrador"));

    escribir(separador);

    // ARTÍCULOS DE LA VENTA

    articulos.forEach(function(a) {

        agregar("EstablecerEnfatizado", true);

        escribir(texto(a.descripcion));

        agregar("EstablecerEnfatizado", false);

        linea(
            texto(a.quantity) + " " +
            texto(a.unidad) + " x " +
            dinero(a.price),
            dinero(a.total)
        );

    });

    escribir(separador);

    // IMPORTES Y FORMA DE PAGO

    agregar("EstablecerEnfatizado", true);

    linea("TOTAL", dinero(venta.total_amount));

    agregar("EstablecerEnfatizado", false);

    linea(
        "Forma de pago",
        pagos[venta.payment_method] || venta.payment_method || ""
    );

    linea("Pago inicial", dinero(venta.initial_paid));
    linea("Saldo pendiente", dinero(venta.saldo_ticket));

    if (venta.client_address) {
        escribir(separador);
        escribir("Entrega:");
        escribir(texto(venta.client_address));
    }

    // PIE DEL TICKET

    escribir(separador);

    agregar("EstablecerAlineacion", 1);

    escribir("Gracias por su compra!");

    agregar("Feed", 3);

    return operaciones;

}

async function imprimirTicketBluetooth(idVenta) {

    idVenta = Number(idVenta);

    if (!Number.isSafeInteger(idVenta) || idVenta <= 0) {
        return false;
    }

    if (state.imprimiendoTicket) return false;

    state.imprimiendoTicket = true;

    let enviado = false;

    try {

        // CONSULTAR IMPRESORAS DISPONIBLES

        const impresoras = await getImpresorasBluetooth();

        if (!impresoras.length) {
            throw new Error(
                "No se encontraron impresoras Bluetooth. " +
                "Abre el plugin y consulta sus dispositivos disponibles."
            );
        }

        const opciones = Object.fromEntries(
            impresoras.map(i => [
                i.mac,
                (i.name || "Dispositivo Bluetooth") + " - " + i.mac
            ])
        );

        // SELECCIONAR IMPRESORA

        const seleccion = await Swal.fire({
            title: "Impresión Bluetooth",
            input: "select",
            inputOptions: opciones,
            inputPlaceholder: "Selecciona tu impresora",
            showCancelButton: true,
            confirmButtonText: "Imprimir",
            cancelButtonText: "Cancelar",
            confirmButtonColor: "#086b47",
            inputValidator: valor => !valor
                ? "Selecciona una impresora."
                : undefined
        });

        if (!seleccion.isConfirmed) return false;

        const mac = seleccion.value;
        const ancho = 58;

        Swal.fire({
            title: "Enviando ticket",
            text: "Comunicando con la impresora Bluetooth.",
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => Swal.showLoading()
        });

        // CONSULTAR LA VENTA REAL, SIN GENERAR PDF

        const r = await $.ajax({
            url: "php/index.php",
            type: "POST",
            dataType: "json",
            timeout: 15000,
            data: {
                action: "generarTicketVenta",
                id: idVenta,
                ancho: ancho,
                formato: "DATOS"
            }
        });

        if (
            r.status !== "ok" ||
            !r.results?.venta ||
            !Array.isArray(r.results?.articulos)
        ) {
            throw new Error(
                r.answer || "No se pudo consultar la venta."
            );
        }

        // CONSTRUIR Y ENVIAR TICKET

        const operaciones = generarOperacionesTicketBluetooth(
            r.results.venta,
            r.results.articulos,
            ancho
        );

        enviado = true;

        const resultado = await enviarTicketBluetooth(
            mac, operaciones
        );

        console.log("Respuesta del plugin:", resultado);

        Swal.close();

        Swal.fire({
            toast: true,
            position: "top-end",
            icon: "success",
            title: "Ticket enviado a la impresora",
            showConfirmButton: false,
            timer: 2500
        });

        return true;

    } catch (error) {

        console.error("Error de impresión Bluetooth:", error);

        await Swal.fire({
            icon: "warning",
            title: "Impresión no confirmada",
            text: (
                error.responseJSON?.answer ||
                error.message ||
                "Error de comunicación."
            ) + (
                enviado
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