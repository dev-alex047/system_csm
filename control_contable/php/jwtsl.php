<?php

require_once '/etc/smcorp/config.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class jwtsl {

    private string $clave;

    private const ALGORITMO = 'HS256';
    private const EMISOR = 'smcorp';
    private const AUDIENCIA_CORP = 'smcorp-corp';
    private const AUDIENCIA_COLABORADOR = 'smcorp-colaborador';
    private const PLATAFORMAS = ['web', 'android', 'ios'];

    public const DURACION_SESION = 2592000;
    public const DURACION_ACCESO = 300;

    public function __construct() {
        $clave = csmEnv('JWT_SECRET');

        if (!is_string($clave) || !preg_match('/\A[a-fA-F0-9]{64}\z/', $clave)) {
            throw new RuntimeException('Clave JWT no configurada correctamente.');
        }

        $this->clave = $clave;
    }

    public function encryptCorp(
        int $corp_id,
        ?int $sucursal_id = null,
        ?string $correo = null,
        ?int $suscripcion_id = null,
        string $plataforma = 'web'
    ): string {
        return $this->generarToken(self::AUDIENCIA_CORP, [
            'corp_id' => $corp_id,
            'sucursal_id' => $sucursal_id,
            'suscripcion_id' => $suscripcion_id,
            'correo' => $correo,
            'plataforma' => $plataforma
        ]);
    }

    public function decryptCorp(string $token): ?array {
        return $this->validarToken($token, self::AUDIENCIA_CORP);
    }

    public function encryptColaborador(
        string|int $corp_id,
        int $colaborador_id,
        string|int|null $sucursal_id = null,
        ?string $correo = null,
        ?int $suscripcion_id = null,
        string $plataforma = 'web',
        ?string $huella = null
    ): string {
        return $this->generarToken(self::AUDIENCIA_COLABORADOR, [
            'corp_id' => (string)$corp_id,
            'colaborador_id' => $colaborador_id,
            'sucursal_id' => $sucursal_id !== null
                ? (string)$sucursal_id : null,
            'suscripcion_id' => $suscripcion_id,
            'correo' => $correo,
            'plataforma' => $plataforma,
            'huella' => $huella
        ]);
    }

    public function decryptColaborador(string $token): ?array {
        return $this->validarToken($token, self::AUDIENCIA_COLABORADOR);
    }

    public function huellaUsuario(int $id, string $passwordHash): string {
        return hash_hmac(
            'sha256',
            'credencial:' . $id . ':' . $passwordHash,
            $this->clave
        );
    }

    public function csrfSesion(string $jti): string {
        return hash_hmac(
            'sha256',
            'csrf:' . $jti,
            $this->clave
        );
    }

    private function generarToken(string $audiencia, array $datos): string {
        $datos['plataforma'] = strtolower(trim($datos['plataforma']));

        if (isset($datos['correo'])) {
            $datos['correo'] = trim($datos['correo']);
        }

        if (!$this->validarDatos($datos, $audiencia)) {
            throw new InvalidArgumentException('Datos JWT no válidos.');
        }

        $payload = array_merge([
            'iss' => self::EMISOR,
            'aud' => $audiencia,
            'jti' => bin2hex(random_bytes(16))
        ], $datos);

        if ($audiencia === self::AUDIENCIA_COLABORADOR) {
            $ahora = time();

            $duracion = $datos['sucursal_id'] === null
                ? self::DURACION_ACCESO
                : self::DURACION_SESION;

            $payload['iat'] = $ahora;
            $payload['exp'] = $ahora + $duracion;
        }

        return JWT::encode($payload, $this->clave, self::ALGORITMO);
    }

    private function validarToken(string $token, string $audiencia): ?array {
        if ($token === '' || strlen($token) > 4096) {
            return null;
        }

        try {
            $datos = (array)JWT::decode(
                $token,
                new Key($this->clave, self::ALGORITMO)
            );

            if (
                ($datos['iss'] ?? null) !== self::EMISOR ||
                ($datos['aud'] ?? null) !== $audiencia ||
                !is_string($datos['jti'] ?? null) ||
                !preg_match('/\A[a-f0-9]{32}\z/', $datos['jti']) ||
                !$this->validarDatos($datos, $audiencia)
            ) {
                return null;
            }

            if ($audiencia === self::AUDIENCIA_COLABORADOR) {
                $duracion = $datos['sucursal_id'] === null
                    ? self::DURACION_ACCESO
                    : self::DURACION_SESION;

                if (
                    !is_int($datos['iat'] ?? null) ||
                    !is_int($datos['exp'] ?? null) ||
                    $datos['iat'] > time() ||
                    $datos['exp'] <= time() ||
                    $datos['exp'] <= $datos['iat'] ||
                    $datos['exp'] - $datos['iat'] > $duracion
                ) {
                    return null;
                }
            }

            return $datos;

        } catch (UnexpectedValueException | DomainException $e) {
            return null;
        }
    }

    private function validarDatos(array $datos, string $audiencia): bool {
        if (!in_array($datos['plataforma'] ?? null, self::PLATAFORMAS, true)) {
            return false;
        }

        if ($audiencia === self::AUDIENCIA_COLABORADOR) {
            if (
                !$this->identificadorValido($datos['corp_id'] ?? null) ||
                !is_int($datos['colaborador_id'] ?? null) ||
                $datos['colaborador_id'] <= 0 ||
                !array_key_exists('sucursal_id', $datos)
            ) {
                return false;
            }

            if (
                $datos['sucursal_id'] !== null &&
                !$this->identificadorValido($datos['sucursal_id'])
            ) {
                return false;
            }

            if (
                isset($datos['huella']) &&
                (
                    !is_string($datos['huella']) ||
                    !preg_match('/\A[a-f0-9]{64}\z/', $datos['huella'])
                )
            ) {
                return false;
            }

        } else {
            if (
                !is_int($datos['corp_id'] ?? null) ||
                $datos['corp_id'] <= 0 ||
                array_key_exists('colaborador_id', $datos)
            ) {
                return false;
            }

            if (
                isset($datos['sucursal_id']) &&
                (
                    !is_int($datos['sucursal_id']) ||
                    $datos['sucursal_id'] <= 0
                )
            ) {
                return false;
            }
        }

        if (
            isset($datos['suscripcion_id']) &&
            (
                !is_int($datos['suscripcion_id']) ||
                $datos['suscripcion_id'] <= 0
            )
        ) {
            return false;
        }

        if (
            isset($datos['correo']) &&
            (
                !is_string($datos['correo']) ||
                !filter_var($datos['correo'], FILTER_VALIDATE_EMAIL)
            )
        ) {
            return false;
        }

        return true;
    }

    private function identificadorValido($valor): bool {
        return is_string($valor) &&
            $valor !== '' &&
            strlen($valor) <= 80 &&
            trim($valor) === $valor &&
            !preg_match('/[\x00-\x1F\x7F]/', $valor);
    }
}