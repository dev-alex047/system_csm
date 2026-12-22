<?php

require_once '/etc/smcorp/config.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class jwtsl {

    private string $clave;

    private const ALGORITMO = 'HS256';
    private const EMISOR = 'smcorp';
    private const AUDIENCIA = 'smcorp-seleccion';
    private const VIGENCIA = 3600;

    public function __construct() {
        $clave = csmEnv('JWT_SECRET');

        if (!is_string($clave) || !preg_match('/\A[a-fA-F0-9]{64}\z/', $clave)) {
            throw new RuntimeException('Clave JWT no configurada correctamente.');
        }

        $this->clave = $clave;
    }

    public function encryptCorp(int $corp_id): string {
        if ($corp_id <= 0) {
            throw new InvalidArgumentException('Empresa no válida.');
        }

        return $this->generarToken('CORP', [
            'corp_id' => $corp_id
        ]);
    }

    public function decryptCorp(string $token): ?array {
        return $this->validarToken($token, 'CORP');
    }

    public function encryptColaborador(
        int $corp_id,
        int $colaborador_id,
        ?int $sucursal_id = null
    ): string {
        if (
            $corp_id <= 0 ||
            $colaborador_id <= 0 ||
            ($sucursal_id !== null && $sucursal_id <= 0)
        ) {
            throw new InvalidArgumentException('Colaborador o sucursal no válidos.');
        }

        return $this->generarToken('COLABORADOR', [
            'corp_id' => $corp_id,
            'colaborador_id' => $colaborador_id,
            'sucursal_id' => $sucursal_id
        ]);
    }

    public function decryptColaborador(string $token): ?array {
        $datos = $this->validarToken($token, 'COLABORADOR');

        if ($datos === null) {
            return null;
        }

        if (
            !is_int($datos['colaborador_id'] ?? null) ||
            $datos['colaborador_id'] <= 0 ||
            (
                isset($datos['sucursal_id']) &&
                (!is_int($datos['sucursal_id']) || $datos['sucursal_id'] <= 0)
            )
        ) {
            return null;
        }

        return $datos;
    }

    private function generarToken(string $tipo, array $datos): string {
        $ahora = time();

        $payload = array_merge($datos, [
            'iss' => self::EMISOR,
            'aud' => self::AUDIENCIA,
            'iat' => $ahora,
            'exp' => $ahora + self::VIGENCIA,
            'tipo' => $tipo
        ]);

        return JWT::encode($payload, $this->clave, self::ALGORITMO);
    }

    private function validarToken(string $token, string $tipo): ?array {
        try {
            $datos = (array) JWT::decode(
                $token,
                new Key($this->clave, self::ALGORITMO)
            );

            if (
                ($datos['iss'] ?? null) !== self::EMISOR ||
                ($datos['aud'] ?? null) !== self::AUDIENCIA ||
                ($datos['tipo'] ?? null) !== $tipo ||
                !is_int($datos['iat'] ?? null) ||
                !is_int($datos['exp'] ?? null) ||
                $datos['exp'] <= time() ||
                $datos['exp'] <= $datos['iat'] ||
                $datos['exp'] - $datos['iat'] > self::VIGENCIA ||
                !is_int($datos['corp_id'] ?? null) ||
                $datos['corp_id'] <= 0
            ) {
                return null;
            }

            return $datos;
        } catch (UnexpectedValueException $e) {
            return null;
        }
    }
}