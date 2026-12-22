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
        int $corp_id,
        int $colaborador_id,
        ?int $sucursal_id = null,
        ?string $correo = null,
        ?int $suscripcion_id = null,
        string $plataforma = 'web'
    ): string {
        return $this->generarToken(self::AUDIENCIA_COLABORADOR, [
            'corp_id' => $corp_id,
            'colaborador_id' => $colaborador_id,
            'sucursal_id' => $sucursal_id,
            'suscripcion_id' => $suscripcion_id,
            'correo' => $correo,
            'plataforma' => $plataforma
        ]);
    }

    public function decryptColaborador(string $token): ?array {
        return $this->validarToken($token, self::AUDIENCIA_COLABORADOR);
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

        return JWT::encode($payload, $this->clave, self::ALGORITMO);
    }

    private function validarToken(string $token, string $audiencia): ?array {
        try {
            $datos = (array) JWT::decode(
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

            return $datos;
        } catch (UnexpectedValueException $e) {
            return null;
        }
    }

    private function validarDatos(array $datos, string $audiencia): bool {
        if (
            !is_int($datos['corp_id'] ?? null) ||
            $datos['corp_id'] <= 0 ||
            !in_array($datos['plataforma'] ?? null, self::PLATAFORMAS, true)
        ) {
            return false;
        }

        if ($audiencia === self::AUDIENCIA_COLABORADOR) {
            if (
                !is_int($datos['colaborador_id'] ?? null) ||
                $datos['colaborador_id'] <= 0
            ) {
                return false;
            }
        } elseif (array_key_exists('colaborador_id', $datos)) {
            return false;
        }

        foreach (['sucursal_id', 'suscripcion_id'] as $campo) {
            if (
                isset($datos[$campo]) &&
                (!is_int($datos[$campo]) || $datos[$campo] <= 0)
            ) {
                return false;
            }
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
}