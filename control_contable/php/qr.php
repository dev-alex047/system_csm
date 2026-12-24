<?php

declare(strict_types=1);

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Logo\Logo;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

class QR {

    private PngWriter $writer;

    private const TAMANO_MINIMO = 240;
    private const TAMANO_MAXIMO = 1000;
    private const LIMITE_CONTENIDO = 512;

    // CONSTRUCTOR

    public function __construct() {

        $this->writer = new PngWriter();
    }

    // OBTENER LOGOTIPO CORPORATIVO PARA EL QR

    private function obtenerLogo(int $tamano): ?Logo {

        $ruta = __DIR__ . '/../recursos/logo_blanco.png';

        if (!is_file($ruta) || !is_readable($ruta)) {

            error_log(
                'No se encontró el logotipo corporativo para el QR.'
            );

            return null;
        }

        $info = @getimagesize($ruta);

        if (!$info || ($info['mime'] ?? '') !== 'image/png') {

            error_log(
                'El logotipo corporativo del QR no es un PNG válido.'
            );

            return null;
        }

        return new Logo(
            path: $ruta,
            resizeToWidth: (int) round($tamano * 0.15),
            punchoutBackground: true
        );
    }

    // GENERAR CÓDIGO QR EN FORMATO PNG

    public function generarPNG(
        string $contenido,
        int $tamano = 400,
        bool $conLogo = false
    ): string {

        if (trim($contenido) === '') {

            throw new InvalidArgumentException(
                'El contenido del código QR está vacío.'
            );
        }

        if (strlen($contenido) > self::LIMITE_CONTENIDO) {

            throw new InvalidArgumentException(
                'El contenido del código QR excede el límite permitido.'
            );
        }

        if (preg_match('//u', $contenido) !== 1) {

            throw new InvalidArgumentException(
                'El contenido debe utilizar una codificación UTF-8 válida.'
            );
        }

        if (
            $tamano < self::TAMANO_MINIMO ||
            $tamano > self::TAMANO_MAXIMO
        ) {

            throw new InvalidArgumentException(
                'El tamaño del código QR no es válido.'
            );
        }

        if (!extension_loaded('gd')) {

            throw new RuntimeException(
                'La extensión GD de PHP no está disponible.'
            );
        }

        // PREPARAR LOGOTIPO CORPORATIVO

        $logo = $conLogo ? $this->obtenerLogo($tamano) : null;

        $qr = new QrCode(
            data: $contenido,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: $logo !== null ? ErrorCorrectionLevel::High : ErrorCorrectionLevel::Medium,
            size: $tamano,
            margin: (int) ceil($tamano * 0.20),
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: new Color(0, 0, 0),
            backgroundColor: new Color(255, 255, 255)
        );

        //return $this->writer->write($qr)->getString();
        return $this->writer->write($qr, $logo)->getString();
    }

    // GENERAR CÓDIGO QR COMO DATA URI

    public function generarDataUri_old(
        string $contenido,
        int $tamano = 400
    ): string {

        return 'data:image/png;base64,' . base64_encode(
            $this->generarPNG($contenido, $tamano)
        );
    }

    // GENERAR CÓDIGO QR COMO DATA URI

    public function generarDataUri(
        string $contenido,
        int $tamano = 400,
        bool $conLogo = false
    ): string {

        return 'data:image/png;base64,' . base64_encode(
            $this->generarPNG(
                $contenido,
                $tamano,
                $conLogo
            )
        );
    }

    // GENERAR ARCHIVO TEMPORAL PARA DOCUMENTOS PDF

    public function generarArchivoTemporal(
        string $contenido,
        int $tamano = 600,
        bool $conLogo = false
    ): string {

        $imagen = $this->generarPNG(
            $contenido,
            $tamano,
            $conLogo
        );

        $archivo = @tempnam(
            sys_get_temp_dir(),
            'csm_qr_'
        );

        if ($archivo === false) {

            throw new RuntimeException(
                'No fue posible preparar la imagen del código QR.'
            );
        }

        $escritos = @file_put_contents(
            $archivo,
            $imagen
        );

        if ($escritos !== strlen($imagen)) {

            @unlink($archivo);

            throw new RuntimeException(
                'No fue posible escribir la imagen del código QR.'
            );
        }

        return $archivo;
    }
}