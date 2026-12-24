$(document).ready(function () {

    // MOSTRAR LOGOTIPO INSTITUCIONAL

    function mostrarLogo() {

        const logo = $("#logoSM")[0];

        if (logo && logo.naturalWidth > 0) {

            $("#logoSM").prop("hidden", false);
            $("#logoRespaldo").prop("hidden", true);
        }
    }

    $("#logoSM").on("load", mostrarLogo);

    mostrarLogo();

    // ACTUALIZAR AÑO

    $("#anioStatus").text(new Date().getFullYear());

    // CONSULTAR ESTADO DEL PORTAL

    consultarStatus();

});

function consultarStatus() {

    $.ajax({

        url: "php/status.php",
        type: "GET",
        dataType: "json",
        cache: false,

        success: function (json) {

            if (json.status === "ok" && json.results) {

                const datos = json.results;

                if (datos.estado === "construccion") {

                    if (datos.descripcion) {

                        $("#descripcionStatus").text(
                            datos.descripcion
                        );
                    }

                    if (datos.mensaje) {

                        $("#mensajeStatus").text(
                            datos.mensaje
                        );
                    }
                }
            }
        },

        error: function () {

            // Conservar la interfaz estática cuando
            // no sea posible consultar el servidor.

        }
    });
}