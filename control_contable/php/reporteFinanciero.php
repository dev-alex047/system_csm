<?php

require_once __DIR__ . "/libs/fpdf/fpdf.php";

class reporteFinanciero extends FPDF {

    private array $datos = [];
    private string $folioReporte = "";
private string $seccionActual = "Resumen ejecutivo";

private const AZUL = [45, 111, 190];
private const ROJO = [193, 67, 67];
private const VERDE = [10, 105, 73];

    public static function generar(array $datos): string {

        $pdf = new self("P", "mm", "Letter");

        $pdf->datos = $datos;
        $pdf->folioReporte = "RF-" . date("Ymd") . "-" . strtoupper(bin2hex(random_bytes(6)));

        $pdf->SetMargins(15, 12, 15);
        $pdf->SetAutoPageBreak(false);
        $pdf->AliasNbPages();

        $pdf->SetTitle("Reporte financiero SM Corp");
        $pdf->SetAuthor("SM Corp");

        $pdf->AddPage();
        $pdf->contenido();

        return $pdf->Output("S");
    }

    private function texto($valor): string {

        $texto = (string)($valor ?? "");

        $convertido = iconv(
            "UTF-8",
            "Windows-1252//TRANSLIT//IGNORE",
            $texto
        );

        return $convertido === false
            ? ""
            : $convertido;
    }

    private function dinero($valor): string {

        return $valor === null
            ? "No aplica"
            : "$" . number_format($valor / 100, 2, ".", ",");
    }

    private function fecha(string $fecha): string {

        $time = strtotime($fecha);

        return $time
            ? date("d/m/Y", $time)
            : $fecha;
    }

    private function recortar(string $texto, float $ancho): string {

        if ($this->GetStringWidth($texto) <= $ancho) {
            return $texto;
        }

        while (
            strlen($texto) > 0 &&
            $this->GetStringWidth($texto . "...") > $ancho
        ) {
            $texto = substr($texto, 0, -1);
        }

        return $texto . "...";
    }

        public function Header() {

        $empresa = $this->datos["empresa"];

        $logo = __DIR__ . "/../recursos/logo.png";

        $ruta = (string)($empresa["img_empresa"] ?? "");

        if (
            preg_match(
                '/^uploads\/empresas\/[a-f0-9]{32}\.jpg$/D',
                $ruta
            ) &&
            is_file(__DIR__ . "/../" . $ruta)
        ) {
            $logo = __DIR__ . "/../" . $ruta;
        }

        $info = is_file($logo)
            ? @getimagesize($logo)
            : false;

        if ($info && $info[0] > 0 && $info[1] > 0) {

            $escala = min(
                16 / $info[0],
                16 / $info[1]
            );

            $this->Image(
                $logo,
                15,
                9,
                $info[0] * $escala,
                $info[1] * $escala
            );
        }

        // DATOS DE LA EMPRESA

        $this->SetXY(35, 10);
        $this->SetFont("Arial", "B", 13);
        $this->SetTextColor(10, 105, 73);

        $this->Cell(
            110,
            7,
            $this->recortar(
                $this->texto(
                    $empresa["razon_social"]
                    ?: $empresa["nombre"]
                ),
                106
            )
        );

        $this->SetXY(35, 17);
        $this->SetFont("Arial", "", 9);
        $this->SetTextColor(85, 98, 91);

        $this->Cell(
            110,
            5,
            $this->recortar(
                $this->texto(
                    "Sucursal: " . $this->datos["sucursal"]
                ),
                106
            )
        );

        // PERIODO ALINEADO A LA DERECHA

        $this->SetXY(150, 10);
        $this->SetFont("Arial", "B", 8);

        $this->Cell(
            50,
            5,
            $this->texto("Periodo del reporte"),
            0,
            0,
            "R"
        );

        $this->SetXY(150, 16);
        $this->SetFont("Arial", "", 8);

        $this->Cell(
            50,
            5,
            $this->texto(
                $this->fecha($this->datos["periodo"]["inicio"]) .
                " al " .
                $this->fecha($this->datos["periodo"]["fin"])
            ),
            0,
            0,
            "R"
        );

        // SEPARADOR CORPORATIVO

        $this->SetDrawColor(10, 105, 73);
        $this->SetLineWidth(0.5);

        $this->Line(15, 27, 200, 27);

        $this->SetLineWidth(0.2);

        // TÍTULO DE LA SECCIÓN

        $this->SetXY(15, 30);
        $this->SetFont("Arial", "B", 12);
        $this->SetTextColor(10, 105, 73);

        $this->Cell(
            185,
            7,
            $this->texto($this->seccionActual),
            0,
            1
        );
    }

    public function Footer() {

        $this->SetY(-14);
        $this->SetFont("Arial", "", 8);
        $this->SetTextColor(100, 110, 105);

        $this->Cell(
            0,
            5,
            $this->texto(
                "SM Corp | Control Contable | Página "
                . $this->PageNo() . " de {nb}"
            ),
            0,
            0,
            "C"
        );
    }

    private function espacio(float $alto): void {

        if ($this->GetY() + $alto > 259) {
            $this->AddPage();
        }
    }

    private function nuevaSeccion(
        string $titulo,
        float $altoMinimo = 30
    ): void {

        $requierePagina =
            $this->GetY() + 12 + $altoMinimo > 259;

        $this->seccionActual = $titulo;

        if ($requierePagina) {

            $this->AddPage();

            return;
        }

        $this->Ln(5);

        $this->SetX(15);
        $this->SetFont("Arial", "B", 12);
        $this->SetTextColor(10, 105, 73);

        $this->Cell(
            185,
            7,
            $this->texto($titulo),
            0,
            1
        );
    }

        private function reservaTabla(
        array $anchos,
        array $filas,
        float $antes = 0,
        float $despues = 0
    ): float {

        $this->SetFont("Arial", "", 8);

        $capacidad = 222;

        if (!$filas) {

            return min(
                $capacidad,
                $antes + 13 + $despues
            );
        }

        $total = $antes + 6 + $despues;
        $primeraFila = null;

        foreach ($filas as $fila) {

            $maxLineas = 1;

            foreach ($fila as $i => $valor) {

                $lineas = $this->envolver(
                    $this->texto($valor),
                    $anchos[$i] - 4
                );

                $maxLineas = max(
                    $maxLineas,
                    count($lineas)
                );
            }

            $alto = max(
                5.5,
                $maxLineas * 3.6 + 2
            );

            if ($primeraFila === null) {

                $primeraFila = $alto;
            }

            $total += $alto;

            if ($total > $capacidad) {

                return min(
                    $capacidad,
                    $antes + 6 + $primeraFila
                );
            }
        }

        return $total;
    }

    private function seccion(string $titulo): void {

        $this->espacio(21);

        $this->Ln(5);

        $this->SetFont("Arial", "B", 11);
        $this->SetTextColor(10, 105, 73);

        $this->Cell(
            0,
            7,
            $this->texto($titulo),
            0,
            1
        );
    }

    private function parrafo(string $texto): void {

        $this->SetFont("Arial", "", 9);
        $this->SetTextColor(65, 75, 69);

        $lineas = $this->envolver(
            $this->texto($texto),
            183
        );

        foreach ($lineas as $linea) {

            $this->espacio(5);
            $this->SetX(15);
            $this->Cell(185, 5, $linea, 0, 1);
        }
    }

    private function envolver(
        string $texto,
        float $ancho
    ): array {

        $palabras = preg_split('/\s+/', trim($texto));

        $lineas = [];
        $linea = "";

        foreach ($palabras as $palabra) {

            $prueba = $linea === ""
                ? $palabra
                : $linea . " " . $palabra;

            if (
                $this->GetStringWidth($prueba) <= $ancho
            ) {

                $linea = $prueba;
                continue;
            }

            if ($linea !== "") {

                $lineas[] = $linea;
                $linea = "";
            }

            // DIVIDIR PALABRAS MUY LARGAS

            foreach (str_split($palabra) as $caracter) {

                if (
                    $this->GetStringWidth(
                        $linea . $caracter
                    ) > $ancho &&
                    $linea !== ""
                ) {

                    $lineas[] = $linea;
                    $linea = "";
                }

                $linea .= $caracter;
            }
        }

        $lineas[] = $linea;

        return $lineas;
    }

    private function cabeceraTabla(
    array $titulos,
    array $anchos,
    array $derecha = []
): void {

    $x = 15;
    $y = $this->GetY();

    $this->SetFillColor(16, 105, 75);
    $this->SetTextColor(255, 255, 255);
    $this->SetFont("Arial", "B", 8);

    $this->Rect(
        $x,
        $y,
        array_sum($anchos),
        6,
        "F"
    );

    foreach ($titulos as $i => $titulo) {

        $this->SetXY($x + 1, $y);

        $this->Cell(
            $anchos[$i] - 2,
            6,
            $this->recortar(
                $this->texto($titulo),
                $anchos[$i] - 4
            ),
            0,
            0,
            in_array($i, $derecha, true) ? "R" : "L"
        );

        $x += $anchos[$i];
    }

    $this->SetXY(15, $y + 6);
}


private function tabla(
    array $titulos,
    array $anchos,
    array $filas,
    array $derecha = []
): void {


    if (!$filas) {
        $this->espacio(13);

        $this->cabeceraTabla(
            $titulos,
            $anchos,
            $derecha
        );

        $this->SetFont("Arial", "", 8);
        $this->SetTextColor(100, 110, 105);

        $this->Cell(
            array_sum($anchos),
            7,
            $this->texto("Sin registros."),
            0,
            1
        );

        return;
    }

    $primeraFila = true;

    foreach ($filas as $indice => $fila) {

        $this->SetFont("Arial", "", 8);

        $celdas = [];
        $maxLineas = 1;

        foreach ($fila as $i => $valor) {

            $lineas = $this->envolver(
                $this->texto($valor),
                $anchos[$i] - 4
            );

            $celdas[$i] = $lineas;

            $maxLineas = max(
                $maxLineas,
                count($lineas)
            );
        }

        $alto = max(5.5, $maxLineas * 3.6 + 2);

        if ($alto > 198) {

            throw new RuntimeException(
                "Un registro excede el espacio disponible."
            );
        }

        if (
            $primeraFila ||
            $this->GetY() + $alto > 259
        ) {

            $this->espacio(6 + $alto);

            $this->cabeceraTabla(
                $titulos,
                $anchos,
                $derecha
            );

            $primeraFila = false;
        }

        $x = 15;
        $y = $this->GetY();

        $this->SetFont("Arial", "", 8);
        $this->SetTextColor(35, 50, 42);

        if ($indice % 2 === 0) {

            $this->SetFillColor(244, 248, 246);

            $this->Rect(
                $x,
                $y,
                array_sum($anchos),
                $alto,
                "F"
            );
        }

        foreach ($celdas as $i => $lineas) {

            foreach ($lineas as $j => $linea) {

                $this->SetXY(
                    $x + 1,
                    $y + 1 + $j * 3.6
                );

                $this->Cell(
                    $anchos[$i] - 2,
                    3.6,
                    $linea,
                    0,
                    0,
                    in_array($i, $derecha, true)
                        ? "R" : "L"
                );
            }

            $x += $anchos[$i];
        }

        $this->SetDrawColor(225, 233, 228);

        $this->Line(
            15,
            $y + $alto,
            15 + array_sum($anchos),
            $y + $alto
        );

        $this->SetXY(15, $y + $alto);
    }
}

private function dineroMovimiento($valor): string {

    return (int)$valor === 0
        ? ""
        : $this->dinero($valor);
}

    private function filasConcentrado(array $datos): array {

        $filas = [];

        foreach ($datos as $r) {

            $filas[] = [
                $r["nombre"],
                $r["cantidad"],
                $this->dineroMovimiento($r["entradas"]),
                $this->dineroMovimiento($r["salidas"])
            ];
        }

        return $filas;
    }

    private function graficaColumnas(
    float $x,
    float $y,
    float $w,
    float $h,
    array $datos
): void {

    if (!$datos) {
        return;
    }

    $maximo = max(
        1,
        ...array_column($datos, "importe")
    );

    $base = $y + $h - 9;
    $altoGrafica = max(1, $h - 20);
    $paso = $w / count($datos);
    $anchoBarra = min(27, $paso * 0.55);

    $this->SetLineWidth(0.15);
    $this->SetDrawColor(220, 229, 224);

    for ($i = 0; $i <= 4; $i++) {

        $yy = $base - $altoGrafica * $i / 4;

        $this->Line($x, $yy, $x + $w, $yy);
    }

    foreach ($datos as $i => $barra) {

        $centro = $x + $paso * ($i + 0.5);

        $alto = $altoGrafica *
            max(0, $barra["importe"]) / $maximo;

        $this->SetFillColor(...$barra["color"]);

        if ($alto > 0) {

            $this->Rect(
                $centro - $anchoBarra / 2,
                $base - $alto,
                $anchoBarra,
                $alto,
                "F"
            );
        }

        $importe = $this->dinero($barra["importe"]);

        $tamano = 8;

        $this->SetFont("Arial", "B", $tamano);

        while (
            $this->GetStringWidth($importe) > $paso - 2 &&
            $tamano > 5
        ) {

            $tamano--;

            $this->SetFont("Arial", "B", $tamano);
        }

        $this->SetTextColor(35, 50, 42);

        $this->SetXY(
            $x + $paso * $i,
            $base - $alto - 5
        );

        $this->Cell(
            $paso,
            4,
            $importe,
            0,
            0,
            "C"
        );

        $this->SetFont("Arial", "", 8);

        $this->SetXY(
            $x + $paso * $i,
            $base + 2
        );

        $this->Cell(
            $paso,
            5,
            $this->texto($barra["nombre"]),
            0,
            0,
            "C"
        );
    }

    $this->SetXY(15, $y + $h);
}

    private function graficaEquilibrio(array $e): void {

        $this->espacio(65);

        $maxX = max(
            100,
            $e["objetivo"],
            $e["ventas_netas"] ?? 0
        ) * 1.25;

        $margen = $e["margen"] / 100;

        $maxY = max(
            $maxX,
            $e["costos_fijos"] + (1 - $margen) * $maxX
        );

        $x = 20;
        $y = $this->GetY() + 3;
        $w = 170;
        $h = 40;

        $this->SetDrawColor(175, 190, 180);

        $this->Line($x, $y, $x, $y + $h);
        $this->Line($x, $y + $h, $x + $w, $y + $h);

        $this->SetDrawColor(24, 132, 87);

        $this->Line(
            $x,
            $y + $h,
            $x + $w,
            $y + $h - $h * $maxX / $maxY
        );

        $this->SetDrawColor(184, 83, 69);

        $this->Line(
            $x,
            $y + $h - $h * $e["costos_fijos"] / $maxY,
            $x + $w,
            $y + $h - $h * (
                $e["costos_fijos"] + (1 - $margen) * $maxX
            ) / $maxY
        );

        $puntoX = $x + $w * $e["objetivo"] / $maxX;
        $puntoY = $y + $h - $h * $e["objetivo"] / $maxY;

        $this->SetFillColor(10, 105, 73);

        $this->Rect(
            $puntoX - 1,
            $puntoY - 1,
            2,
            2,
            "F"
        );

        $this->SetY($y + $h + 3);

        $this->parrafo(
            "Verde: ventas netas. Rojo: costos totales estimados."
        );

        $this->parrafo(
            "Intersección: " . $this->dinero($e["objetivo"])
        );
    }

    private function fichaReporte(
    float $x,
    float $y,
    float $w,
    string $titulo,
    array $datos
): float {

    $this->SetFont("Arial", "", 8);

    $lineas = [];

    foreach ($datos as $etiqueta => $valor) {

        foreach ($this->envolver(
            $this->texto($etiqueta . ": " . $valor),
            $w - 8
        ) as $linea) {

            $lineas[] = $linea;
        }
    }

    $alto = 13 + count($lineas) * 4;

    $this->SetFillColor(245, 248, 247);
    $this->SetDrawColor(218, 229, 223);

    $this->Rect($x, $y, $w, $alto, "DF");

    $this->SetXY($x + 3, $y + 2);
    $this->SetFont("Arial", "B", 9);
    $this->SetTextColor(10, 105, 73);

    $this->Cell(
        $w - 6,
        6,
        $this->texto($titulo)
    );

    $this->SetFont("Arial", "", 8);
    $this->SetTextColor(35, 50, 42);

    foreach ($lineas as $i => $linea) {

        $this->SetXY(
            $x + 3,
            $y + 9 + $i * 4
        );

        $this->Cell(
            $w - 6,
            4,
            $linea
        );
    }

    return $y + $alto;
}


private function datosDocumento(): void {

    $d = $this->datos;
    $e = $d["empresa"];

    $direccion = implode(", ", array_filter([
        $e["direccion"] ?? "",
        $e["colonia"] ?? "",
        $e["municipio"] ?? "",
        $e["estado"] ?? "",
        $e["codigo_postal"] ?? ""
    ]));

    $tipos = [
        "GENERAL" => "General",
        "PRODUCTOS" => "Productos",
        "CLIENTES" => "Clientes",
        "MOVIMIENTOS" => "Movimientos"
    ];

    $y = $this->GetY() + 3;

    $izquierda = $this->fichaReporte(
        15,
        $y,
        90,
        "Datos del reporte",
        [
            "Folio" => $this->folioReporte,
            "Tipo" => $tipos[$d["tipo_reporte"]],
            "Sucursal" => $d["sucursal"],
            "Expedido por" => $d["operador"],
            "Emisión" => date(
                "d/m/Y H:i",
                strtotime($d["generado"])
            ),
            "Caja" => $d["filtros"]["caja"],
            "Usuario" => $d["filtros"]["usuario"]
        ]
    );

    $derecha = $this->fichaReporte(
        110,
        $y,
        90,
        "Datos de la empresa",
        [
            "Razón social" => $e["razon_social"]
                ?: $e["nombre"],

            "RFC" => $e["rfc"] ?: "No registrado",

            "Domicilio registrado" => $direccion
                ?: "No registrado",

            "Periodo" => $this->fecha(
                $d["periodo"]["inicio"]
            ) . " al " . $this->fecha(
                $d["periodo"]["fin"]
            ),

            "Moneda" => "MXN"
        ]
    );

    $this->SetXY(
        15,
        max($izquierda, $derecha) + 3
    );
}

private function graficaAcumuladaReporte(array $a): void {

    $this->espacio(80);

    $serie = array_merge([
        [
            "periodo" => "Inicio",
            "ingresos_acumulados" => 0,
            "egresos_acumulados" => 0
        ]
    ], $a["serie"]);

    $x = 48;
    $y = $this->GetY() + 5;
    $w = 149;
    $h = 48;

    $maximo = max(
        100,
        $a["ingresos"],
        $a["egresos"]
    );

    $paso = $w / max(1, count($serie) - 1);

    $this->SetFont("Arial", "", 7);
    $this->SetTextColor(100, 110, 105);

    for ($i = 0; $i <= 4; $i++) {

        $valor = $maximo * $i / 4;
        $yy = $y + $h - $h * $i / 4;

        $this->SetDrawColor(222, 230, 225);
        $this->SetLineWidth(0.15);

        $this->Line($x, $yy, $x + $w, $yy);

        $this->SetXY(15, $yy - 2);

        $this->Cell(
            31,
            4,
            $this->dinero($valor),
            0,
            0,
            "R"
        );
    }

    foreach ([
        ["ingresos_acumulados", self::AZUL],
        ["egresos_acumulados", self::ROJO]
    ] as $config) {

        $campo = $config[0];

        $this->SetDrawColor(...$config[1]);
        $this->SetLineWidth(0.65);

        for ($i = 1; $i < count($serie); $i++) {

            $this->Line(
                $x + ($i - 1) * $paso,

                $y + $h -
                    $h * $serie[$i - 1][$campo] / $maximo,

                $x + $i * $paso,

                $y + $h -
                    $h * $serie[$i][$campo] / $maximo
            );
        }
    }

    $salto = max(
        1,
        (int)ceil((count($serie) - 1) / 5)
    );

    foreach ($serie as $i => $fila) {

        $ultimo = count($serie) - 1;

        if ($i !== $ultimo && (
            $i % $salto !== 0 ||
            $ultimo - $i < $salto
        )) {

            continue;
        }

        $etiqueta = $fila["periodo"];

        if (strlen($etiqueta) === 10) {

            $etiqueta = $this->fecha($etiqueta);

        } elseif (strlen($etiqueta) === 7) {

            $etiqueta = substr($etiqueta, 5, 2)
                . "/" . substr($etiqueta, 0, 4);
        }

        $this->SetXY(
            min(178, max(15, $x + $i * $paso - 11)),
            $y + $h + 2
        );

        $this->Cell(
            22,
            4,
            $this->texto($etiqueta),
            0,
            0,
            "C"
        );
    }

    $this->SetLineWidth(0.2);
    $this->SetXY(15, $y + $h + 10);

    foreach ([
        ["Ingresos acumulados", self::AZUL],
        ["Egresos acumulados", self::ROJO]
    ] as $i => $item) {

        $xx = 15 + $i * 95;
        $yy = $this->GetY();

        $this->SetFillColor(...$item[1]);

        $this->Rect($xx, $yy + 1, 4, 3, "F");

        $this->SetXY($xx + 6, $yy);
        $this->SetFont("Arial", "", 8);
        $this->SetTextColor(35, 50, 42);

        $this->Cell(
            85,
            5,
            $this->texto($item[0])
        );
    }

    $this->Ln(8);
    $this->SetX(15);
}


private function datosPastel(
    array $datos,
    string $campo
): array {

    $partes = [];

    foreach ($datos as $fila) {

        $importe = (int)$fila[$campo];

        if ($importe > 0) {

            $partes[] = [
                "nombre" => $fila["nombre"],
                "importe" => $importe
            ];
        }
    }

    usort($partes, function ($a, $b) {

        return $b["importe"] <=> $a["importe"];
    });

    if (count($partes) > 4) {

        $otros = array_sum(
            array_column(
                array_slice($partes, 4),
                "importe"
            )
        );

        $partes = array_slice($partes, 0, 4);

        $partes[] = [
            "nombre" => "Otros",
            "importe" => $otros
        ];
    }

    return $partes;
}


private function pastelReporte(
    float $x,
    float $y,
    string $titulo,
    array $partes
): void {

    $this->SetXY($x, $y);
    $this->SetFont("Arial", "B", 9);
    $this->SetTextColor(35, 50, 42);

    $this->Cell(
        90,
        6,
        $this->texto($titulo),
        0,
        0,
        "C"
    );

    $total = array_sum(
        array_column($partes, "importe")
    );

    if ($total <= 0) {

        $this->SetXY($x, $y + 16);

        $this->Cell(
            90,
            6,
            $this->texto("Sin movimientos"),
            0,
            0,
            "C"
        );

        return;
    }

    $colores = [
        [45, 111, 190],
        [26, 139, 105],
        [217, 163, 63],
        [132, 112, 181],
        [140, 153, 162]
    ];

    $cx = $x + 18;
    $cy = $y + 20;
    $radio = 12;
    $grados = -90;

    foreach ($partes as $i => $parte) {

        $angulo = 360 * $parte["importe"] / $total;
        $fin = $grados + $angulo;

        $color = $colores[$i];

        $this->SetDrawColor(...$color);
        $this->SetLineWidth(0.35);

        // Dibujar el sector circular en el PDF.

        $pasos = max(1, (int)ceil($angulo / 0.5));

        for ($j = 0; $j <= $pasos; $j++) {

            $rad = deg2rad(
                $grados + $angulo * $j / $pasos
            );

            $this->Line(
                $cx,
                $cy,
                $cx + cos($rad) * $radio,
                $cy + sin($rad) * $radio
            );
        }

        $grados = $fin;

        $this->SetFillColor(...$color);

        $this->Rect(
            $x + 37,
            $y + 9 + $i * 5.5,
            3,
            3,
            "F"
        );

        $this->SetXY(
            $x + 42,
            $y + 8 + $i * 5.5
        );

        $this->SetFont("Arial", "", 7);

        $this->Cell(
            35,
            5,
            $this->recortar(
                $this->texto($parte["nombre"]),
                34
            )
        );

        $this->Cell(
            13,
            5,
            number_format(
                $parte["importe"] / $total * 100,
                1
            ) . "%",
            0,
            0,
            "R"
        );
    }

    $this->SetLineWidth(0.2);
}

    private function seccionConcentrado(
        string $titulo,
        string $columna,
        array $datos
    ): void {

        $anchos = [97, 20, 34, 34];

        $filas = $this->filasConcentrado($datos);

        $this->nuevaSeccion(
            $titulo,
            $this->reservaTabla(
                $anchos,
                $filas,
                41,
                12
            )
        );

        $y = $this->GetY() + 3;

        $this->pastelReporte(
            15,
            $y,
            "Distribución de entradas",
            $this->datosPastel(
                $datos,
                "entradas"
            )
        );

        $this->pastelReporte(
            110,
            $y,
            "Distribución de salidas",
            $this->datosPastel(
                $datos,
                "salidas"
            )
        );

        $this->SetXY(15, $y + 38);

        $this->tabla(
            [$columna, "Movs.", "Entradas", "Salidas"],
            $anchos,
            $filas,
            [1, 2, 3]
        );

        $this->parrafo(
            "Los concentrados incluyen ajustes de apertura. " .
            "Cada gráfica representa únicamente su propio total."
        );
    }

private function trofeoReporte(
    float $x,
    float $y,
    array $color
): void {

    $this->SetFillColor(...$color);
    $this->SetDrawColor(...$color);
    $this->SetLineWidth(0.9);

    $this->Rect($x + 2, $y, 8, 5, "F");

    $this->Line($x + 2, $y + 4, $x + 6, $y + 8);
    $this->Line($x + 10, $y + 4, $x + 6, $y + 8);

    $this->Line($x, $y + 1, $x + 2, $y + 1);
    $this->Line($x, $y + 1, $x + 1, $y + 4);
    $this->Line($x + 1, $y + 4, $x + 3, $y + 5);

    $this->Line($x + 10, $y + 1, $x + 12, $y + 1);
    $this->Line($x + 12, $y + 1, $x + 11, $y + 4);
    $this->Line($x + 11, $y + 4, $x + 9, $y + 5);

    $this->Rect($x + 5, $y + 7, 2, 3, "F");
    $this->Rect($x + 2, $y + 10, 8, 2, "F");

    $this->SetLineWidth(0.2);
}


private function podioReporte(
    array $datos,
    bool $productos
): void {

    if (!$datos) {
        return;
    }

    $this->espacio(82);

    $datos = array_slice($datos, 0, 3);

    $maximo = max(
        1,
        ...array_column($datos, "importe")
    );

    $colores = [
        [211, 161, 49],
        [143, 158, 174],
        [184, 118, 74]
    ];

    $y = $this->GetY() + 3;
    $base = $y + 60;
    $w = 185 / 3;

    foreach ([1, 0, 2] as $posicion => $indice) {

        if (!isset($datos[$indice])) {
            continue;
        }

        $item = $datos[$indice];

        $x = 15 + $posicion * $w;
        $centro = $x + $w / 2;

        $alto = 35 * max(
            0, $item["importe"]
        ) / $maximo;

        $color = $colores[$indice];

        $this->trofeoReporte(
            $centro - 6,
            $base - $alto - 21,
            $color
        );

        $this->SetXY(
            $x,
            $base - $alto - 8
        );

        $this->SetFont("Arial", "B", 9);
        $this->SetTextColor(35, 50, 42);

        $this->Cell(
            $w,
            6,
            $this->dinero($item["importe"]),
            0,
            0,
            "C"
        );

        if ($alto > 0) {

            $this->SetFillColor(...$color);

            $this->Rect(
                $centro - 23,
                $base - $alto,
                46,
                $alto,
                "F"
            );
        }

        if ($alto >= 10) {

            $this->SetXY(
                $x,
                $base - $alto / 2 - 4
            );

            $this->SetFont("Arial", "B", 17);
            $this->SetTextColor(255, 255, 255);

            $this->Cell(
                $w,
                8,
                (string)($indice + 1),
                0,
                0,
                "C"
            );
        }

        $this->SetXY($x, $base + 2);
        $this->SetFont("Arial", "B", 8);
        $this->SetTextColor(35, 50, 42);

        $this->Cell(
            $w,
            5,
            $this->recortar(
                $this->texto(
                    ($indice + 1) . ". " . $item["nombre"]
                ),
                $w - 4
            ),
            0,
            0,
            "C"
        );

        $cantidad = $productos

            ? rtrim(rtrim(
                number_format(
                    (float)$item["cantidad"],
                    4,
                    ".",
                    ","
                ),
                "0"
            ), ".") . " " . $item["unidad"]

                : $item["cantidad"] . (
        (int)$item["cantidad"] === 1
            ? " compra"
            : " compras"
    );

        $this->SetXY($x, $base + 8);
        $this->SetFont("Arial", "", 8);

        $this->Cell(
            $w,
            5,
            $this->texto($cantidad),
            0,
            0,
            "C"
        );
    }

    $this->SetXY(15, $base + 17);
}

    private function seccionRanking(
        string $titulo,
        array $datos,
        bool $productos
    ): void {

        $filas = [];

        foreach ($datos as $i => $item) {

            if ($productos) {

                $filas[] = [
                    $i + 1,
                    $item["nombre"],
                    $item["cantidad"],
                    $item["unidad"],
                    $this->dinero($item["importe"])
                ];

            } else {

                $filas[] = [
                    $i + 1,
                    $item["nombre"],
                    $item["cantidad"],
                    $this->dinero($item["importe"])
                ];
            }
        }

        $anchos = $productos

            ? [13, 84, 28, 20, 40]

            : [13, 107, 25, 40];

        $this->nuevaSeccion(
            $titulo,
            $this->reservaTabla(
                $anchos,
                $filas,
                $datos ? 82 : 0,
                12
            )
        );

        $this->podioReporte(
            $datos,
            $productos
        );

        if ($productos) {

            $this->tabla(
                [
                    "Lugar",
                    "Producto",
                    "Cantidad",
                    "Unidad",
                    "Importe"
                ],
                $anchos,
                $filas,
                [0, 2, 4]
            );

            $this->parrafo(
                "Clasificación por importe de artículos. " .
                "Excluye fletes y ventas canceladas."
            );

        } else {

            $this->tabla(
                [
                    "Lugar",
                    "Cliente",
                    "Compras",
                    "Importe"
                ],
                $anchos,
                $filas,
                [0, 2, 3]
            );

            $this->parrafo(
                "Clasificación por importe de ventas registradas " .
                "a clientes identificados. Excluye ventas anónimas " .
                "de mostrador y ventas canceladas."
            );
        }
    }

private function seccionCarteraReporte(
    array $cartera
): void {

    $this->nuevaSeccion(
        "Cuentas por cobrar y pagar",
        110
    );

    $this->graficaColumnas(
        35,
        $this->GetY() + 3,
        145,
        63,
        [
            [
                "nombre" => "Por cobrar",
                "importe" => $cartera["cobrar"]["total"],
                "color" => self::AZUL
            ],
            [
                "nombre" => "Por pagar",
                "importe" => $cartera["pagar"]["total"],
                "color" => self::ROJO
            ]
        ]
    );

    $filas = [];

    foreach ([
        "periodo" => "Del periodo",
        "anteriores" => "Periodos anteriores"
    ] as $clave => $titulo) {

        $cobrar = $cartera["cobrar"][$clave];
        $pagar = $cartera["pagar"][$clave];

        if (
            $clave === "anteriores" &&
            $cobrar["cantidad"] === 0 &&
            $pagar["cantidad"] === 0
        ) {

            continue;
        }

        $filas[] = [
            $titulo,
            $cobrar["cantidad"],
            $this->dinero($cobrar["saldo"]),
            $pagar["cantidad"],
            $this->dinero($pagar["saldo"])
        ];
    }

    $this->tabla(
        ["Origen", "Ctas.", "Por cobrar", "Ctas.", "Por pagar"],
        [65, 15, 45, 15, 45],
        $filas,
        [1, 2, 3, 4]
    );

    $this->parrafo(
        "Saldos pendientes vigentes al " .
        date(
            "d/m/Y H:i",
            strtotime($cartera["consultado"])
        ) .
        ", correspondientes a documentos originados dentro " .
        "del periodo seleccionado o antes de éste."
    );

    $this->parrafo(
        "No representa una reconstrucción histórica de la cartera. " .
        "Las cuentas canceladas y liquidadas se excluyen."
    );
}

private function seccionEstadoCuentas(
    array $cuentas
): void {

    $this->nuevaSeccion(
        "Estado de cuentas y cajas",
        65
    );

    $filas = [];

    foreach ($cuentas as $cuenta) {

        $nombre = $cuenta["nombre"];

        if ($cuenta["activo"] === 0) {

            $nombre .= " (inactiva)";
        }

        $filas[] = [
            $nombre,
            $this->dinero($cuenta["saldo_inicial"]),
            $this->dinero($cuenta["entradas"]),
            $this->dinero($cuenta["salidas"]),
            $this->dinero($cuenta["saldo_final"])
        ];
    }

    $this->tabla(
        ["Cuenta", "Inicial", "Entradas", "Salidas", "Al corte"],
        [49, 34, 34, 34, 34],
        $filas,
        [1, 2, 3, 4]
    );

    $this->parrafo(
        "Los saldos de caja se reconstruyen con el saldo registrado " .
        "y su historial de movimientos."
    );

    $this->parrafo(
        "Las entradas y salidas incluyen ajustes de apertura. " .
        "Los saldos bancarios individuales y traspasos entre " .
        "cuentas no están disponibles en el registro actual."
    );

    $this->parrafo(
        "Los folios y referencias disponibles se incluyen " .
        "en el detalle de movimientos."
    );
}

private function seccionDetalleReporte(
    array $movimientos
): void {

    $this->nuevaSeccion(
        "Detalle de movimientos",
        60
    );

    $filas = [];

    foreach ($movimientos as $m) {

        $referencias = array_unique(array_filter([
            $m["folio"] ?? "",
            $m["referencia_externa"] ?? "",
            $m["identificador"] ?? ""
        ]));

        $filas[] = [
            date(
                "d/m/Y H:i",
                strtotime($m["fecha"])
            ),

            $m["cuenta"],

            $m["usuario"],

            implode(" / ", $referencias),

            $m["grupo"] . " - " . $m["concepto"],

            $this->dineroMovimiento($m["entrada"]),

            $this->dineroMovimiento($m["salida"])
        ];
    }

    $this->tabla(
        [
            "Fecha",
            "Cuenta",
            "Usuario",
            "Referencias",
            "Concepto",
            "Ingreso",
            "Egreso"
        ],
        [23, 22, 24, 29, 37, 25, 25],
        $filas,
        [5, 6]
    );

    $this->parrafo(
        "CF identifica el registro interno de caja. " .
        "AM identifica el movimiento contable bancario. " .
        "Los folios y referencias adicionales corresponden " .
        "a los datos registrados en el sistema."
    );

    $this->parrafo(
        "Documento de control interno. " .
        "No sustituye un estado bancario ni un estado de resultados."
    );
}

    private function contenido(): void {

    $d = $this->datos;
    $r = $d["resumen"];
    $a = $d["analitica"];

    $this->datosDocumento();

    $this->espacio(82);
    $this->seccion("Resumen de movimientos");

    $y = $this->GetY();

    $this->tabla(
        ["Concepto", "Importe"],
        [70, 42],
        [
            [
                "Saldo inicial de efectivo",
                $this->dinero($r["saldo_inicial"])
            ],
            [
                "Ingresos en efectivo",
                $this->dinero($r["caja_ingresos"])
            ],
            [
                "Ingresos bancarios",
                $this->dinero($r["banco_ingresos"])
            ],
            [
                "Egresos en efectivo",
                $this->dinero($r["caja_egresos"])
            ],
            [
                "Egresos bancarios",
                $this->dinero($r["banco_egresos"])
            ],
            [
                "Flujo neto",
                $this->dinero($r["flujo_neto"])
            ],
            [
                "Ajustes de apertura (+)",
                $this->dinero($r["ajustes_entrada"])
            ],
            [
                "Ajustes de apertura (-)",
                $this->dinero($r["ajustes_salida"])
            ],
            [
                "Saldo de efectivo al corte",
                $this->dinero($r["saldo_final"])
            ]
        ],
        [1]
    );

        $finTabla = $this->GetY();

    // DIMENSIONES DEL PANEL

    $panelX = 132;
    $panelY = $y;
    $panelW = 68;
    $panelH = max(56, $finTabla - $y);

    // FONDO SOMBREADO

    $this->SetFillColor(240, 245, 249);

    $this->Rect(
        $panelX,
        $panelY,
        $panelW,
        $panelH,
        "F"
    );

    // FONDO DEL ENCABEZADO

    $this->SetFillColor(220, 233, 239);

    $this->Rect(
        $panelX,
        $panelY,
        $panelW,
        7,
        "F"
    );

    // BORDE DEL PANEL

    $this->SetDrawColor(209, 223, 231);
    $this->SetLineWidth(0.2);

    $this->Rect(
        $panelX,
        $panelY,
        $panelW,
        $panelH,
        "D"
    );

    // TÍTULO DE LA GRÁFICA

    $this->SetXY($panelX, $panelY);

    $this->SetFont("Arial", "B", 9);
    $this->SetTextColor(10, 105, 73);

    $this->Cell(
        $panelW,
        7,
        $this->texto("Comportamiento"),
        0,
        0,
        "C"
    );

    // GRÁFICA CON MÁRGENES INTERNOS

    $this->graficaColumnas(
        $panelX + 4,
        $panelY + 8,
        $panelW - 8,
        $panelH - 10,
        [
            [
                "nombre" => "Ingresos",
                "importe" => $r["ingresos"],
                "color" => self::AZUL
            ],
            [
                "nombre" => "Egresos",
                "importe" => $r["egresos"],
                "color" => self::ROJO
            ]
        ]
    );

    // CONTINUAR DEBAJO DEL RESUMEN

    $this->SetXY(
        15,
        max($finTabla, $panelY + $panelH) + 3
    );

    $this->parrafo(
        "Saldos de efectivo reconstruidos, sin incluir " .
        "saldos bancarios. El flujo neto no representa " .
        "utilidad contable."
    );

    if ($r["conciliado"] === false) {

        $this->parrafo(
            "Advertencia: el saldo no concilia " .
            "con los movimientos registrados."
        );
    }

    if ($d["ventas"] !== null) {

        $this->seccion("Actividad comercial");

        $this->tabla(
            ["Indicador", "Resultado"],
            [125, 60],
            [
                [
                    "Ventas registradas",
                    $this->dinero($d["ventas"]["importe"])
                ],
                [
                    "Número de ventas",
                    $d["ventas"]["cantidad"]
                ]
            ],
            [1]
        );

        $this->parrafo(
            "Las ventas incluyen operaciones a crédito. " .
            "No equivalen necesariamente a cobros recibidos."
        );
    }

    // REPORTES ESPECÍFICOS

    if ($d["tipo_reporte"] === "PRODUCTOS") {

        $this->seccionRanking(
            "Ranking de productos",
            $d["productos"],
            true
        );

        return;
    }

    if ($d["tipo_reporte"] === "CLIENTES") {

        $this->seccionRanking(
            "Ranking de clientes",
            $d["clientes"],
            false
        );

        return;
    }

    if ($d["tipo_reporte"] === "MOVIMIENTOS") {

        $this->seccionDetalleReporte(
            $d["movimientos"]
        );

        return;
    }

    // REPORTE GENERAL

    $this->nuevaSeccion(
        "Comportamiento financiero",
        135
    );

    $this->graficaAcumuladaReporte($a);

    $this->seccion("Equilibrio de flujo");

    $cobertura = $a["cobertura"] === null

        ? "No aplica"

        : number_format(
            $a["cobertura"],
            1,
            ".",
            ","
        ) . "%";

    $this->tabla(
        ["Indicador", "Resultado"],
        [130, 55],
        [
            [
                "Ingresos recibidos",
                $this->dinero($a["ingresos"])
            ],
            [
                "Egresos pagados",
                $this->dinero($a["egresos"])
            ],
            [
                "Cobertura de egresos",
                $cobertura
            ],
            [
                "Excedente",
                $this->dinero($a["excedente"])
            ],
            [
                "Faltante",
                $this->dinero($a["faltante"])
            ]
        ],
        [1]
    );

    $this->parrafo(
        "La gráfica compara cobros y pagos acumulados, " .
        "excluyendo ajustes de apertura. No es un cálculo " .
        "del punto de equilibrio económico."
    );

    $this->seccionConcentrado(
        "Concentrado por concepto",
        "Concepto",
        $d["concentrado"]
    );

    $this->seccionConcentrado(
        "Concentrado por caja y medio",
        "Cuenta",
        $d["por_cuenta"]
    );

    $this->seccionConcentrado(
        "Concentrado por usuario",
        "Usuario",
        $d["por_usuario"]
    );

    if ($d["ventas"] !== null) {

        $this->seccionRanking(
            "Productos más vendidos",
            $d["productos"],
            true
        );

        $this->seccionRanking(
            "Clientes con mayores compras",
            $d["clientes"],
            false
        );
    }

    if ($d["cartera"] !== null) {

        $this->seccionCarteraReporte(
            $d["cartera"]
        );
    }

    $this->seccionEstadoCuentas(
        $d["estado_cuentas"]
    );

    $this->seccionDetalleReporte(
        $d["movimientos"]
    );
}
}