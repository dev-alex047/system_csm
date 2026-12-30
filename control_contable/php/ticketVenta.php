
<?php
require_once __DIR__ . "/libs/fpdf/fpdf.php";
require_once __DIR__ . "/qr.php";

class ticketVentaTermico extends FPDF {
    private $venta;
    private $items;
    private $anchoPapel;
    private $anchoPagina;
    private $margen;
    private $util;
    private $yTicket = 0;
    private $medir = true;

    public function __construct($venta, $items, $ancho) {

    $this->anchoPapel = (int)$ancho;

    if (!in_array($this->anchoPapel, [58, 80], true)) {

        throw new InvalidArgumentException(
            "El ancho del papel no es válido."
        );

    }

    // ANCHO FÍSICO DEL PAPEL

    $this->anchoPagina = $this->anchoPapel;

    // MÁRGENES SEGÚN EL ÁREA IMPRIMIBLE

    $this->margen = $this->anchoPapel === 58
    ? 5
    : 4; 

    $this->util = $this->anchoPagina -
        (2 * $this->margen);

    parent::__construct(
        "P",
        "mm",
        [$this->anchoPagina, 200]
    );

    $this->venta = $venta;
    $this->items = $items;

    $this->cMargin = 0.5;

    $this->SetMargins(
        $this->margen,
        3,
        $this->margen
    );

    $this->SetAutoPageBreak(false);

} 

    private function texto($valor) {
        $valor = (string)($valor === null ? "" : $valor);
        $salida = @iconv("UTF-8", "Windows-1252//TRANSLIT", $valor);
        return $salida === false ? utf8_decode($valor) : $salida;
    }

    private function dinero($valor) {

        if (
            !is_numeric($valor) ||
            !is_finite((float)$valor)
        ) {

            return "N/D";

        }

        return "$" . number_format(
            (float)$valor,
            2,
            ".",
            ","
        );

    }

    private function partir($texto, $ancho) {
        $lineas = [];

        foreach (explode("\n", str_replace("\r", "", $texto)) as $parrafo) {
            $actual = "";

            foreach (preg_split('/\s+/', trim($parrafo), -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
                $prueba = $actual === "" ? $palabra : $actual . " " . $palabra;

                if ($this->GetStringWidth($prueba) <= $ancho) {
                    $actual = $prueba;
                    continue;
                }

                if ($actual !== "") $lineas[] = $actual;
                $actual = "";

                while ($palabra !== "" && $this->GetStringWidth($palabra) > $ancho) {
                    $parte = "";

                    while ($palabra !== "" && $this->GetStringWidth($parte . $palabra[0]) <= $ancho) {
                        $parte .= $palabra[0];
                        $palabra = substr($palabra, 1);
                    }

                    if ($parte === "") {
                        $parte = $palabra[0];
                        $palabra = substr($palabra, 1);
                    }

                    $lineas[] = $parte;
                }

                $actual = $palabra;
            }

            $lineas[] = $actual;
        }

        return $lineas;
    }

    private function bloque($texto, $tam, $alto, $estilo = "", $alinear = "L") {
        $this->SetFont("Arial", $estilo, $tam);
        $lineas = $this->partir($this->texto($texto), $this->util - 1);

        foreach ($lineas as $linea) {
            if (!$this->medir) {
                $this->SetXY($this->margen, $this->yTicket);
                $this->Cell($this->util, $alto, $linea, 0, 0, $alinear);
            }

            $this->yTicket += $alto;
        }
    }

    private function columnas_old($izquierda, $derecha, $tam, $alto, $estilo = "") {
        $this->SetFont("Arial", $estilo, $tam);

        $w1 = $this->util * 0.64;
        $w2 = $this->util - $w1;

        $l1 = $this->partir($this->texto($izquierda), $w1 - 1);
        $l2 = $this->partir($this->texto($derecha), $w2 - 1);

        $lineas = max(count($l1), count($l2));

        for ($i = 0; $i < $lineas; $i++) {
            if (!$this->medir) {
                $this->SetXY($this->margen, $this->yTicket);
                $this->Cell($w1, $alto, $l1[$i] ?? "", 0, 0, "L");
                $this->Cell($w2, $alto, $l2[$i] ?? "", 0, 0, "R");
            }

            $this->yTicket += $alto;
        }
    }


private function columnas($izquierda, $derecha, $tam, $alto, $estilo = "") {
    $this->SetFont("Arial", $estilo, $tam);

    $w1 = $this->util * 0.54;
    $w2 = $this->util - $w1;

    $l1 = $this->partir($this->texto($izquierda), $w1 - 1);
    $importe = $this->texto($derecha);

    // El importe derecho no se divide en varias líneas.
    $tamImporte = $tam;
    $this->SetFont("Arial", $estilo, $tamImporte);

    while ($tamImporte > 6 &&
           $this->GetStringWidth($importe) > $w2 - 1.5) {
        $tamImporte -= 0.25;
        $this->SetFont("Arial", $estilo, $tamImporte);
    }

    $lineas = max(1, count($l1));

    for ($i = 0; $i < $lineas; $i++) {
        if (!$this->medir) {
            $this->SetXY($this->margen, $this->yTicket);

            $this->SetFont("Arial", $estilo, $tam);
            $this->Cell(
                $w1, $alto, $l1[$i] ?? "",
                0, 0, "L"
            );

            if ($i === 0) {
                $this->SetFont("Arial", $estilo, $tamImporte);
                $this->Cell(
                    $w2, $alto, $importe,
                    0, 0, "R"
                );
            }
        }

        $this->yTicket += $alto;
    }
}

    private function separador() {

        if (!$this->medir) {

            $this->SetDrawColor(0, 0, 0);
            $this->SetLineWidth(0.2);

            $limite = $this->anchoPagina - $this->margen;

            for (
                $x = $this->margen;
                $x < $limite;
                $x += 2
            ) {

                $this->Line(
                    $x,
                    $this->yTicket + 1,
                    min($x + 1.2, $limite),
                    $this->yTicket + 1
                );
            }
        }

        $this->yTicket += 3;
    }

    // DIBUJAR CÓDIGO QR DEL TICKET

    private function dibujarQR() {

        $url = $this->venta["qr_url"] ?? "";

        if (!is_string($url) || $url === "") {

            throw new RuntimeException(
                "El ticket no tiene un enlace de consulta válido."
            );
        }

        $pequeno = $this->anchoPapel === 58;

        $tamano = $pequeno ? 25 : 28;

        // DIBUJAR IMAGEN ÚNICAMENTE EN LA SEGUNDA PASADA

        if (!$this->medir) {

            $qr = new QR();

            //$archivo = $qr->generarArchivoTemporal($url);
            $archivo = $qr->generarArchivoTemporal($url, 600, true);

            try {

                $this->Image(
                    $archivo,
                    ($this->anchoPagina - $tamano) / 2,
                    $this->yTicket,
                    $tamano,
                    $tamano,
                    "PNG"
                );

            } finally {

                @unlink($archivo);
            }
        }

        // RESERVAR ESPACIO PARA EL CÓDIGO QR

        $this->yTicket += $tamano + 1;

        $this->bloque(
            "Consulta tu compra",
            $pequeno ? 7.4 : 8.4,
            4,
            "B",
            "C"
        );

        $this->yTicket += 2;
    }

    private function dibujar($soloMedir) {

    $this->medir = $soloMedir;
    $this->yTicket = 3;

    $pequeno = $this->anchoPapel === 58;

    $cuerpo = $pequeno ? 7.4 : 9;

    $linea = $pequeno ? 3.6 : 4.2;

        $logo = __DIR__ . "/../recursos/logo.png";

        if (is_file($logo)) {
            if (!$soloMedir) {
                $this->Image(
                    $logo,
                    ($this->anchoPagina - 14) / 2,
                    $this->yTicket,
                    14,
                    14,
                    "PNG"
                );
            }
            $this->yTicket += 15.5;
        }

        // ENCABEZADO
        $this->bloque("CORPORATIVO SAN MARTÍN", $pequeno ? 10 : 11, 4.8, "B", "C");
        $this->bloque("Renta de maquinaria y materiales para construcción", $pequeno ? 6.8 : 7.6, 3.4, "", "C");
        $this->bloque("RFC: PEBH790202CP5", 7.4, 3.8, "", "C");
        $this->bloque("Tel. 220 286 2755 / 951 287 04 99", $pequeno ? 6.6 : 7.7, 3.5, "", "C");
        $this->bloque("jpebernabe@hotmail.com", 7, 3.6, "", "C");
        $this->separador();

        // INFORMACIÓN DE VENTA
        
$folioBase = trim((string)($this->venta["note_folio"] ?? ""));

if ($folioBase === "") {
    $folioBase = trim((string)($this->venta["ticket_barcode"] ?? ""));
}

if ($folioBase === "") {
    $folioBase = "V-" . (int)$this->venta["id"];
}

$folio = strpos($folioBase, "DIG-") === 0 ? $folioBase : "DIG-" . $folioBase;


        $titulo = $this->venta["sale_kind"] === "RAPIDA" ? "TICKET" : "NOTA DE VENTA";

        $this->bloque($titulo . " " . $folio, $pequeno ? 8.5 : 9, 4.5, "B", "C");

        //$fecha = strtotime((string)$this->venta["created_at"]);
        //$this->bloque("Fecha: " . ($fecha ? date("d/m/Y H:i", $fecha) : "No disponible"), $cuerpo, $linea);
        $fecha = strtotime((string)$this->venta["created_at"]);
        $this->bloque("FECHA DE VENTA: " . ($fecha ? date("d/m/Y H:i", $fecha) : "No disponible"), $cuerpo, $linea);
        $this->bloque("CONSULTADO: " . date("d/m/Y H:i"), $pequeno ? 6.5 : 7.3, $linea);

        $this->bloque("CLIENTE: " . ($this->venta["client_name"] ?: "Mostrador"), $cuerpo, $linea);

        if (!empty($this->venta["client_address"])) {
            $this->bloque("DIRECCIÓN: " . $this->venta["client_address"], $cuerpo, $linea);
        }

        if (!empty($this->venta["client_phone"])) {
            $this->bloque("TELÉFONO: " . $this->venta["client_phone"], $cuerpo, $linea);
        }

        if (!empty($this->venta["seller_name"])) {
            $this->bloque("ATENDIÓ: " . $this->venta["seller_name"], $cuerpo, $linea);
        }

        //$this->bloque("TIPO DE PAGO: " . $this->venta["payment_method"], $cuerpo, $linea);

        // INFORMACIÓN DEL PAGO

$this->bloque(
    "CONDICIÓN: " .
    ($this->venta["pago_condicion"] ?? "No registrada"),
    $cuerpo,
    $linea
);

$this->bloque(
    "FORMA DE PAGO: " .
    ($this->venta["pago_forma"] ?? "No registrada"),
    $cuerpo,
    $linea
);

$this->bloque(
    "MÉTODO DE PAGO: " .
    ($this->venta["pago_tipo"] ?? "No registrado"),
    $cuerpo,
    $linea
);

        if (!empty($this->venta["bank_reference"])) {
            $this->bloque("REFERENCIA: " . $this->venta["bank_reference"], $cuerpo, $linea);
        }

        $this->separador();

        // ARTÍCULOS
        $this->bloque("ARTÍCULOS", $pequeno ? 7.5 : 8.4, 4.2, "B", "C");

        foreach ($this->items as $item) {
            $nombre = trim((string)$item["descripcion"]);

            if (!empty($item["manual_code"])) {
                $nombre .= " [" . $item["manual_code"] . "]";
            }

            $this->bloque(
    $nombre,
    $pequeno ? 7.5 : 9,
    $linea,
    "B"
);

            //$cant = rtrim(rtrim(number_format((float)$item["quantity"], 2, ".", ""), "0"), ".");
            $cant = rtrim(
                rtrim(
                    number_format(
                        (float)$item["quantity"],
                        4,
                        ".",
                        ""
                    ),
                    "0"
                ),
                "."
            );
            $unidad = trim((string)$item["unidad"]);

            $detalle = $cant .
                ($unidad !== "" && $unidad !== "-" ? " " . $unidad : "") .
                " x " . $this->dinero($item["price"]);

            $this->columnas(
                $detalle,
                $this->dinero($item["total"]),
                $pequeno ? 7.1 : 8.1,
                $linea
            );

            $this->yTicket += 1;
        }

        $this->separador();

        // TOTALES
        $this->columnas(
            "TOTAL",
            $this->dinero($this->venta["total_amount"]),
            $pequeno ? 10 : 12,
            5.5,
            "B"
        );

        $saldo = $this->venta["saldo_ticket"] ?? null;

        $saldoValido = is_numeric($saldo) &&
            is_finite((float)$saldo);

        $pagadoTotal = $this->venta["pagado_total"] ?? null;

$this->columnas(
    $pagadoTotal !== null
        ? "Total abonado"
        : "Pago inicial",

    $this->dinero(
        $pagadoTotal ?? $this->venta["initial_paid"]
    ),

    $cuerpo,
    $linea
);

        $this->columnas(
            "Saldo pendiente",
            $this->dinero($saldo),
            $cuerpo,
            $linea,
            "B"
        );

        $this->yTicket += 1;

        $this->bloque(
            !$saldoValido
                ? "SALDO NO DISPONIBLE"
                : (
                    (float)$saldo <= 0
                        ? "PAGADO"
                        : "PENDIENTE DE PAGO"
                ),
            $pequeno ? 8.5 : 9.5,
            4.5,
            "B",
            "C"
        );

        $this->separador();

        $this->yTicket += 1;
        // CÓDIGO QR DE CONSULTA

        $this->dibujarQR();

        // PIE DE TICKET

        $this->bloque(
            "Gracias por su preferencia",
            $cuerpo,
            4.1,
            "I",
            "C"
        );
        $this->bloque(
            "Carretera a Yucudaa km 34.5, San Martín Huamelúlpam, Tlaxiaco, Oaxaca",
            $pequeno ? 6.3 : 7.1,
            3.4,
            "",
            "C"
        );
        $this->bloque("Este documento no es una factura.", $pequeno ? 6.3 : 7.1, 3.5, "", "C");
        $this->yTicket += 5;
    }

    public function generarArchivo() {
        // Primera pasada: medir la altura real.
        $this->dibujar(true);
        $alto = max(65, (int)ceil($this->yTicket + 2));

        if ($alto > 1200) {
            throw new RuntimeException("El ticket es demasiado largo para este formato de prueba.");
        }

        // Segunda pasada: crear el ticket con la altura calculada.
        $this->AddPage(
            "P",
            [$this->anchoPagina, $alto]
        );
        $this->dibujar(false);

        $carpeta = __DIR__ . "/../pdf_generados/tickets/";

        if (!is_dir($carpeta) && !mkdir($carpeta, 0750, true) && !is_dir($carpeta)) {
            throw new RuntimeException("No se pudo crear la carpeta de tickets.");
        }

        if (!is_writable($carpeta)) {
            throw new RuntimeException("La carpeta de tickets no permite escribir.");
        }

        $nombre = "ticket_" . (int)$this->venta["id"] . "_" .
            $this->anchoPapel . "mm_" . bin2hex(random_bytes(6)) . ".pdf";

        $this->Output("F", $carpeta . $nombre);

        return [
    "nombre" => $nombre,
    "ruta_web" => "pdf_generados/tickets/" . $nombre,
    "ancho_mm" => $this->anchoPagina,
    "alto_mm" => $alto
];
    }
}
