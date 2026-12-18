<?php

require_once __DIR__ . "/libs/fpdf/fpdf.php";

class cotizacionItem extends FPDF {

    private $margen = 16;

    public function __construct() {
        parent::__construct("P", "mm", "Letter");

        $this->SetMargins(16, 16, 16);
        $this->SetAutoPageBreak(true, 29);
        $this->SetDisplayMode("fullpage");
        $this->AliasNbPages();
    }

    private function texto($valor): string {
        $valor = (string)($valor ?? "");
        $valor = str_replace(["\r\n", "\r"], "\n", $valor);

        $texto = @iconv("UTF-8", "Windows-1252//TRANSLIT//IGNORE", $valor);

        return $texto !== false ? $texto : "";
    }

    private function moneda($valor, string $moneda): string {
        $importe = number_format((float)$valor, 2, ".", ",");

        return ($moneda === "MXN" ? "$" : "") . $importe;
    }

    // ENCABEZADO CORPORATIVO

    public function Header() {

        $ancho = $this->GetPageWidth();

        $this->SetFillColor(16, 93, 67);
        $this->Rect(0, 0, $ancho, 36, "F");

        $logo = __DIR__ . "/../recursos/logo.png";

        $tieneLogo = $this->imagenAjustada(
            $logo, $this->margen, 6, 24, 24
        );

        $x = $tieneLogo ? 46 : $this->margen;

        $this->SetXY($x, 9);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont("Arial", "B", 22);
        $this->Cell(0, 10, "SM Corp", 0, 1);

        $this->SetX($x);
        $this->SetFont("Arial", "", 11);
        $this->Cell(
            0, 7,
            $this->texto("Corporativo San Martín"),
            0, 1
        );

        $this->SetY(44);
    }

    // PIE DE PÁGINA

    public function Footer() {

        $this->SetY(-23);

        $this->SetDrawColor(210, 224, 215);

        $this->Line(
            $this->margen,
            $this->GetY(),
            $this->GetPageWidth() - $this->margen,
            $this->GetY()
        );

        $this->Ln(3);
        $this->SetFont("Arial", "", 8);
        $this->SetTextColor(100, 115, 106);

        $this->Cell(
            0, 4,
            $this->texto("Precios sujetos a actualización y disponibilidad."),
            0, 1, "C"
        );

        $this->Cell(
            0, 4,
            $this->texto("Documento informativo. No válido como comprobante de pago."),
            0, 1, "C"
        );

        $this->Cell(
            0, 5,
            $this->texto("Corporativo San Martín | Página ") .
                $this->PageNo() . " de {nb}",
            0, 1, "C"
        );
    }

    // LOCALIZAR LA IMAGEN DEL CATÁLOGO

    private function rutaImagenProducto(string $ruta): string {

        if (!preg_match(
            '~^uploads/(products|productos)/([a-zA-Z0-9_-]+\.(?:jpg|jpeg|png|webp))$~iD',
            $ruta,
            $partes
        )) {
            return "";
        }

        $directorio = strtolower($partes[1]) === "products"
            ? dirname(__DIR__, 2) . "/backend/uploads/products"
            : dirname(__DIR__) . "/uploads/productos";

        $base = realpath($directorio);

        if ($base === false) return "";

        $archivo = realpath($base . DIRECTORY_SEPARATOR . $partes[2]);

        if (
            $archivo === false ||
            strpos($archivo, $base . DIRECTORY_SEPARATOR) !== 0 ||
            !is_file($archivo) ||
            !is_readable($archivo)
        ) {
            return "";
        }

        return $archivo;
    }

    // INSERTAR IMÁGENES CONSERVANDO SUS PROPORCIONES

    private function imagenAjustada(
        string $ruta,
        float $x,
        float $y,
        float $maxW,
        float $maxH
    ): bool {

        if ($ruta === "" || !is_file($ruta)) return false;

        $tamano = @filesize($ruta);

        if (!$tamano || $tamano > 6000000) return false;

        $info = @getimagesize($ruta);

        if (
            !$info ||
            !$info[0] ||
            !$info[1] ||
            $info[0] * $info[1] > 12000000
        ) {
            return false;
        }

        $temporal = null;
        $original = null;
        $lienzo = null;

        try {

            $tipo = match ($info[2]) {
                IMAGETYPE_JPEG => "JPG",
                IMAGETYPE_PNG => "PNG",
                IMAGETYPE_WEBP => "WEBP",
                default => ""
            };

            if ($tipo === "") return false;

            // COMPATIBILIDAD WEBP CON VERSIONES ANTERIORES DE FPDF

            if ($tipo === "WEBP") {

                if (!function_exists("imagecreatefromwebp")) {
                    return false;
                }

                $original = @imagecreatefromwebp($ruta);

                if (!$original) return false;

                $lienzo = imagecreatetruecolor($info[0], $info[1]);

                if (!$lienzo) return false;

                imagefill(
                    $lienzo, 0, 0,
                    imagecolorallocate($lienzo, 255, 255, 255)
                );

                imagealphablending($lienzo, true);

                imagecopy(
                    $lienzo, $original,
                    0, 0, 0, 0,
                    $info[0], $info[1]
                );

                $temporal = tempnam(sys_get_temp_dir(), "csm_foto_");

                if (!$temporal || !imagejpeg($lienzo, $temporal, 90)) {
                    return false;
                }

                $ruta = $temporal;
                $tipo = "JPG";
            }

            $factor = min($maxW / $info[0], $maxH / $info[1]);

            $w = $info[0] * $factor;
            $h = $info[1] * $factor;

            $this->Image(
                $ruta,
                $x + ($maxW - $w) / 2,
                $y + ($maxH - $h) / 2,
                $w,
                $h,
                $tipo
            );

            return true;

        } catch (Throwable $e) {

            error_log("Imagen de cotización: " . $e->getMessage());

            return false;

        } finally {

            if ($original) imagedestroy($original);
            if ($lienzo) imagedestroy($lienzo);

            if ($temporal && is_file($temporal)) {
                @unlink($temporal);
            }
        }
    }

    // RESERVAR ESPACIO ANTES DE IMPRIMIR UN BLOQUE

    private function espacio(float $alto): void {

        if ($this->GetY() + $alto > $this->GetPageHeight() - 29) {
            $this->AddPage();
        }
    }

    // GENERAR DOCUMENTO

    public function generarDocumento(array $producto): string {

        $ancho = $this->GetPageWidth() - $this->margen * 2;

        $this->SetTitle($this->texto("Cotización informativa | SM Corp"));
        $this->SetAuthor("Corporativo San Martin");

        $this->AddPage();

        // TÍTULO

        $this->SetTextColor(16, 93, 67);
        $this->SetFont("Arial", "B", 19);

        $this->Cell(
            0, 10,
            $this->texto("COTIZACIÓN INFORMATIVA"),
            0, 1
        );

        $this->SetTextColor(100, 115, 106);
        $this->SetFont("Arial", "", 10);

        $this->Cell(
            0, 6,
            $this->texto("Fecha de consulta: " . $producto["fecha_consulta"]),
            0, 1
        );

        $this->Ln(4);

        $this->SetDrawColor(220, 230, 224);

        $this->Line(
            $this->margen,
            $this->GetY(),
            $this->GetPageWidth() - $this->margen,
            $this->GetY()
        );

        $this->Ln(7);

        // NOMBRE DEL PRODUCTO

        $this->SetTextColor(35, 53, 44);
        $this->SetFont("Arial", "B", 16);

        $this->MultiCell(
            $ancho, 7,
            $this->texto($producto["nombre"]),
            0, "L"
        );

        $this->Ln(5);

        // FOTOGRAFÍA Y DATOS

        $this->espacio(60);

        $y = $this->GetY();

        $ruta = $this->rutaImagenProducto(
            $producto["image_path"] ?? ""
        );

        $tieneImagen = $this->imagenAjustada(
            $ruta, $this->margen, $y, 46, 46
        );

        $xDatos = $tieneImagen
            ? $this->margen + 54
            : $this->margen;

        $anchoDatos = $this->GetPageWidth() - $this->margen - $xDatos;

        $campos = [
            "Código" => $producto["codigo"] ?: "No registrado",
            "Código de barras" => $producto["barcode"] ?: "No registrado",
            "Marca" => $producto["marca"] ?: "No especificada",
            "Unidad" => $producto["unidad"],
            "Disponibilidad" => $producto["disponibilidad"]
        ];

        $this->SetXY($xDatos, $y);

        foreach ($campos as $etiqueta => $valor) {

            $this->SetX($xDatos);
            $this->SetFont("Arial", "", 9);
            $this->SetTextColor(105, 115, 110);

            $this->Cell(
                $anchoDatos, 4.5,
                $this->texto($etiqueta),
                0, 1
            );

            $this->SetX($xDatos);
            $this->SetTextColor(35, 53, 44);
            $this->SetFont("Arial", "B", 10);

            $this->MultiCell(
                $anchoDatos, 5,
                $this->texto($valor),
                0, "L"
            );

            $this->Ln(2);
        }

        if ($tieneImagen) {
            $this->SetY(max($this->GetY(), $y + 46));
        }

        $this->Ln(7);

        // PRECIO PÚBLICO

        $this->espacio(48);

        $y = $this->GetY();

        $this->SetFillColor(235, 245, 239);
        $this->Rect($this->margen, $y, $ancho, 32, "F");

        $this->SetXY($this->margen + 6, $y + 4);
        $this->SetTextColor(16, 93, 67);
        $this->SetFont("Arial", "B", 11);

        $this->Cell(60, 7, "PRECIO UNITARIO", 0, 0);

        $this->SetXY($this->margen + 65, $y + 3);
        $this->SetFont("Arial", "B", 26);

        $this->Cell(
            $ancho - 71, 16,
            $this->moneda($producto["precio"], $producto["moneda"]),
            0, 0, "R"
        );

        $this->SetXY($this->margen + 6, $y + 19);
        $this->SetFont("Arial", "", 10);

        $this->Cell(
            $ancho - 12, 7,
            $this->texto(
                "Cantidad de referencia: 1 " . $producto["unidad"]
            ),
            0, 0, "L"
        );

        $this->SetXY($this->margen + 65, $y + 19);

        $this->Cell(
            $ancho - 71, 7,
            $producto["moneda"],
            0, 0, "R"
        );

        $this->SetY($y + 40);

        // DESCRIPCIÓN

        $this->espacio(20);

        $this->SetTextColor(16, 93, 67);
        $this->SetFont("Arial", "B", 12);

        $this->Cell(
            0, 8,
            $this->texto("Descripción del producto"),
            0, 1
        );

        $this->SetTextColor(55, 70, 61);
        $this->SetFont("Arial", "", 10);

        $this->MultiCell(
            $ancho, 5.5,
            $this->texto(
                $producto["descripcion"] ?: "Sin descripción registrada."
            ),
            0, "L"
        );

        return $this->Output("S");
    }

}