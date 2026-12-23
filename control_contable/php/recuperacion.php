<?php

use PHPMailer\PHPMailer\PHPMailer;

// IMPEDIR EL ACCESO WEB DIRECTO AL ARCHIVO.

$csmRecDirecto = realpath(
    $_SERVER['SCRIPT_FILENAME'] ?? ''
) === __FILE__;

if ($csmRecDirecto && PHP_SAPI !== 'cli') {

    http_response_code(404);
    exit;
}

require_once __DIR__ . '/sesion.php';

final class recuperacion {

    private ?array $config = null;

    // CONFIGURACIÓN DE SEGURIDAD Y SMTP

    private function config(): array {

        if ($this->config !== null) {

            return $this->config;
        }

        $datos = [
            'seguridad' => [
                'clave' => csmEnv('CSM_RECUPERACION_CLAVE')
            ],

            'smtp' => [
                'host' => 'smtp-relay.brevo.com',
                'port' => 2525,
                'seguridad' => 'tls',
                'usuario' => 'ca6cf2001@smtp-brevo.com',
                'password' => csmEnv('CSM_SMTP_PASSWORD'),
                'remitente' => 'jav.gpt456@gmail.com',
                'nombre' => 'SM Corp'
            ]
        ];
        // VALIDAR CLAVE DE SEGURIDAD.

        $clave = $datos['seguridad']['clave'];

        if (!preg_match('/\A[a-f0-9]{64}\z/', $clave)) {

            throw new RuntimeException(
                'Configuración de seguridad inválida.'
            );
        }

        // VALIDAR CONFIGURACIÓN SMTP.

        $smtp = $datos['smtp'];

        foreach ([
            'host',
            'usuario',
            'password',
            'remitente',
            'nombre'
        ] as $campo) {

            if (
                !is_string($smtp[$campo] ?? null) ||
                $smtp[$campo] === ''
            ) {
                throw new RuntimeException(
                    'Configuración SMTP incompleta.'
                );
            }
        }

        if (
            $smtp['host'] === 'TU_SERVIDOR_SMTP' ||
            $smtp['password'] === 'TU_CONTRASEÑA_SMTP' ||
            !in_array($smtp['seguridad'], ['tls', 'ssl'], true) ||
            !filter_var($smtp['remitente'], FILTER_VALIDATE_EMAIL) ||
            !filter_var(
                $smtp['port'],
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 1,
                        'max_range' => 65535
                    ]
                ]
            )
        ) {
            throw new RuntimeException(
                'Configuración SMTP inválida.'
            );
        }

        $this->config = $datos;

        return $this->config;
    }

    // GENERAR FIRMAS DE SEGURIDAD

    private function firma(string $valor): string {

        return hash_hmac(
            'sha256',
            $valor,
            hex2bin(
                $this->config()['seguridad']['clave']
            )
        );
    }

    // GENERAR CÓDIGO DE SEIS DÍGITOS

    private function codigo(string $id): string {

        for ($i = 0; ; $i++) {

            $valor = (int)hexdec(
                substr(
                    $this->firma(
                        'codigo:' . $id . ':' . $i
                    ),
                    0,
                    7
                )
            );

            if ($valor < 268000000) {

                return str_pad(
                    (string)($valor % 1000000),
                    6,
                    '0',
                    STR_PAD_LEFT
                );
            }
        }
    }

    // GENERAR HUELLA DE CREDENCIALES

    private function huella(
        int $usuarioId,
        string $passwordHash
    ): string {

        return $this->firma(
            'credencial:' .
            $usuarioId . ':' .
            $passwordHash
        );
    }

    // RECIBIR CAMPOS DE LA PETICIÓN

    private function campo(string $campo): string {

        return is_string($_POST[$campo] ?? null)
            ? $_POST[$campo]
            : '';
    }

    // VALIDAR IDENTIFICADORES

    private function idValido(string $valor): bool {

        return preg_match(
            '/\A[a-f0-9]{64}\z/',
            $valor
        ) === 1;
    }

    // VALIDAR PROTECCIÓN CSRF

    private function validarCsrf(): string {

        $csrf = csmLeerCookie('csmLoginCsrf');

        if (
            !$this->idValido($csrf) ||
            !csmCsrfCoincide($csrf)
        ) {
            csmResponder(
                403,
                'La solicitud ha expirado. Inténtalo nuevamente.'
            );
        }

        return $csrf;
    }

    // OBTENER IP Y DISPOSITIVO

    private function origen(): array {

        // DIRECCIÓN IP.

        $ip = filter_var(
            $_SERVER['REMOTE_ADDR'] ?? '',
            FILTER_VALIDATE_IP
        );

        $ip = $ip
            ? (inet_ntop(inet_pton($ip)) ?: null)
            : null;

        // INFORMACIÓN DEL DISPOSITIVO.

        $agente = is_string($_SERVER['HTTP_USER_AGENT'] ?? null)
            ? $_SERVER['HTTP_USER_AGENT']
            : '';

        $agente = trim(
            preg_replace(
                '/[^\x20-\x7E]/',
                '',
                substr($agente, 0, 4096)
            )
        );

        $dispositivo = $agente !== ''
            ? substr($agente, 0, 512)
            : null;

        return [
            'ip' => $ip,
            'dispositivo' => $dispositivo
        ];
    }

    // ADMINISTRAR TRANSACCIONES

    private function transaccion(
        callable $operacion
    ): mixed {

        $db = csmDb();

        if (!$db->begin_transaction()) {

            throw new RuntimeException(
                'No fue posible iniciar la operación.'
            );
        }

        try {

            $resultado = $operacion();

            if (!$db->commit()) {

                throw new RuntimeException(
                    'No fue posible confirmar la operación.'
                );
            }

            return $resultado;

        } catch (Throwable $e) {

            $db->rollback();

            throw $e;
        }
    }

    // CONTROLAR OPERACIONES CONCURRENTES

    private function conBloqueos(
        array $nombres,
        int $espera,
        callable $operacion
    ): mixed {

        $nombres = array_unique($nombres);

        sort($nombres, SORT_STRING);

        $adquiridos = [];

        try {

            foreach ($nombres as $nombre) {

                $fila = csmFilas(
                    "SELECT GET_LOCK(?, ?) AS adquirido",
                    [
                        $nombre,
                        $espera
                    ]
                )[0] ?? [];

                if ((int)($fila['adquirido'] ?? 0) !== 1) {

                    return false;
                }

                $adquiridos[] = $nombre;
            }

            return $operacion();

        } finally {

            foreach (array_reverse($adquiridos) as $nombre) {

                try {

                    csmFilas(
                        "SELECT RELEASE_LOCK(?)",
                        [$nombre]
                    );

                } catch (Throwable $e) {

                    error_log(
                        'SM Corp: error al liberar bloqueo de recuperación.'
                    );
                }
            }
        }
    }

    // RECUPERAR SOLICITUD

    private function solicitud(
        string $id,
        string $csrf
    ): ?array {

        $solicitud = csmFilas(
            "SELECT *,
                expira > UTC_TIMESTAMP() AS vigente
             FROM csm_password_resets
             WHERE id = ?
             FOR UPDATE",
            [$id]
        )[0] ?? null;

        if (
            !$solicitud ||
            !hash_equals(
                $solicitud['csrf_hash'],
                hash('sha256', $csrf)
            )
        ) {
            return null;
        }

        return $solicitud;
    }

    // COMPROBAR USUARIO Y CREDENCIALES

        private function usuarioVigente(
        array $solicitud,
        bool $bloquear = false,
        bool $verificarHuella = true
    ): bool {

        if (
            empty($solicitud['usuario_id']) ||
            empty($solicitud['corp_id'])
        ) {
            return false;
        }

        $sql = "SELECT
                    u.id,
                    u.corp_id,
                    u.email,
                    u.password_hash
                FROM users u
                WHERE u.id = ?
                  AND u.corp_id = ?
                  AND u.is_active = 1
                  AND EXISTS (
                      SELECT 1
                      FROM corporativos c
                      WHERE c.corp_id = u.corp_id
                        AND c.id = 1
                        AND c.activo = 1
                        AND c.eliminado = 0
                  )";

        if ($bloquear) {
            $sql .= " FOR UPDATE";
        }

        $usuario = csmFilas(
            $sql,
            [
                (int)$solicitud['usuario_id'],
                (string)$solicitud['corp_id']
            ]
        )[0] ?? null;

        if (
            !$usuario ||
            !hash_equals(
                (string)$solicitud['correo'],
                (string)$usuario['email']
            )
        ) {
            return false;
        }

        return !$verificarHuella || hash_equals(
            (string)$solicitud['huella_clave'],
            $this->huella(
                (int)$usuario['id'],
                (string)$usuario['password_hash']
            )
        );
    }

    // REGISTRAR SOLICITUD DE RECUPERACIÓN

    private function registrarSolicitud(
        string $id,
        string $csrf,
        ?array $usuario,
        string $correoClave,
        ?string $ip,
        ?string $dispositivo
    ): bool {

        // MÁXIMO 20 SOLICITUDES POR IP EN UNA HORA.

        $limiteIp = csmFilas(
            "SELECT COUNT(*) AS cantidad
             FROM csm_password_resets
             WHERE ip <=> ?
               AND creado > DATE_SUB(
                   UTC_TIMESTAMP(),
                   INTERVAL 1 HOUR
               )",
            [$ip]
        )[0];

        if ((int)$limiteIp['cantidad'] >= 20) {

            return false;
        }

        // MÁXIMO 3 SOLICITUDES POR CUENTA EN UNA HORA.
        // ESPERAR 60 SEGUNDOS ENTRE SOLICITUDES.

        $limiteCorreo = csmFilas(
            "SELECT
                COUNT(*) AS cantidad,
                COALESCE(
                    MAX(creado) > DATE_SUB(
                        UTC_TIMESTAMP(),
                        INTERVAL 60 SECOND
                    ),
                    0
                ) AS reciente
             FROM csm_password_resets
             WHERE correo_clave = ?
               AND creado > DATE_SUB(
                   UTC_TIMESTAMP(),
                   INTERVAL 1 HOUR
               )",
            [$correoClave]
        )[0];

        if (
            (int)$limiteCorreo['cantidad'] >= 3 ||
            (int)$limiteCorreo['reciente'] === 1
        ) {
            return false;
        }

        // PREPARAR INFORMACIÓN DEL USUARIO.

        $usuarioId = $usuario
            ? (int)$usuario['id']
            : null;

        $corpId = $usuario
            ? (string)$usuario['corp_id']
            : null;

        $correoDestino = $usuario
            ? (string)$usuario['email']
            : null;

        $huella = $usuario
            ? $this->huella(
                $usuarioId,
                (string)$usuario['password_hash']
            )
            : bin2hex(random_bytes(32));

        // REGISTRAR SOLICITUD DE RECUPERACIÓN.

        csmEjecutar(
            "INSERT INTO csm_password_resets (
                id,
                corp_id,
                usuario_id,
                correo,
                correo_clave,
                ip,
                dispositivo,
                huella_clave,
                csrf_hash,
                expira,
                correo_estado,
                correo_proximo,
                creado
             ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?,
                DATE_ADD(
                    UTC_TIMESTAMP(),
                    INTERVAL 10 MINUTE
                ),
                ?,
                UTC_TIMESTAMP(),
                UTC_TIMESTAMP()
             )",
            [
                $id,
                $corpId,
                $usuarioId,
                $correoDestino,
                $correoClave,
                $ip,
                $dispositivo,
                $huella,
                hash('sha256', $csrf),
                $usuario ? 0 : 1
            ]
        );

        return true;
    }

    // SOLICITAR RECUPERACIÓN DE CONTRASEÑA

    private function solicitarRecuperacion(): void {

        $csrf = $this->validarCsrf();

        $correo = strtolower(
            trim($this->campo('correo'))
        );

        if (
            strlen($correo) > 190 ||
            !filter_var($correo, FILTER_VALIDATE_EMAIL)
        ) {
            csmResponder(
                422,
                'Introduce un correo electrónico válido.'
            );
        }

        // LOCALIZAR USUARIO Y CORPORATIVO DE ORIGEN.

        $usuario = csmFilas(
            "SELECT
                u.id,
                u.corp_id,
                u.email,
                u.password_hash,
                u.is_active
             FROM users u
             INNER JOIN corporativos c
                 ON c.corp_id = u.corp_id
                AND c.id = 1
             WHERE u.email = ?
               AND c.activo = 1
               AND c.eliminado = 0
             LIMIT 1",
            [$correo]
        )[0] ?? null;

        // IDENTIFICADOR PARA CONTROL DE SOLICITUDES.

        $correoClave = $this->firma(
            $usuario
                ? 'cuenta:' . (int)$usuario['id']
                : 'correo:' . $correo
        );

        // NO ENVIAR CÓDIGOS A CUENTAS INACTIVAS.

        if (
            !$usuario ||
            (int)$usuario['is_active'] !== 1 ||
            !filter_var(
                $usuario['email'],
                FILTER_VALIDATE_EMAIL
            )
        ) {
            $usuario = null;
        }

        // OBTENER IP Y DISPOSITIVO.

        $origen = $this->origen();

        $ip = $origen['ip'];

        $dispositivo = $origen['dispositivo'];

        $ipClave = $this->firma(
            'ip:' . ($ip ?? 'desconocida')
        );

        $id = bin2hex(random_bytes(32));

        // CONTROLAR SOLICITUDES CONCURRENTES.

        $permitida = $this->conBloqueos(
            [
                'csmr:' . substr($correoClave, 0, 59),
                'csmr:' . substr($ipClave, 0, 59)
            ],
            3,
            function() use (
                $id,
                $csrf,
                $usuario,
                $correoClave,
                $ip,
                $dispositivo
            ) {

                return $this->transaccion(
                    function() use (
                        $id,
                        $csrf,
                        $usuario,
                        $correoClave,
                        $ip,
                        $dispositivo
                    ) {

                        return $this->registrarSolicitud(
                            $id,
                            $csrf,
                            $usuario,
                            $correoClave,
                            $ip,
                            $dispositivo
                        );
                    }
                );
            }
        );

        if (!$permitida) {

            csmResponder(
                429,
                'Has realizado varias solicitudes. Espera un momento e inténtalo nuevamente.'
            );
        }

        // EXTENDER LA VIGENCIA DEL CSRF.

        csmGuardarCookie(
            'csmLoginCsrf',
            $csrf,
            time() + 1800
        );

        // RESPUESTA UNIFORME PARA TODOS LOS CORREOS.

        csmResponder(
            200,
            'Si el correo está registrado, recibirás un código de seguridad.',
            [
                'solicitud' => $id,
                'reenviar_en' => 60,
                'vigencia' => 600
            ]
        );
    }

    // VERIFICAR CÓDIGO DE SEGURIDAD

    private function verificarCodigoRecuperacion(): void {

        $csrf = $this->validarCsrf();

        $id = $this->campo('solicitud');

        $codigo = $this->campo('codigo');

        if (
            !$this->idValido($id) ||
            !preg_match('/\A[0-9]{6}\z/', $codigo)
        ) {
            csmResponder(
                422,
                'Introduce un código de seis dígitos.'
            );
        }

        $ticket = $this->transaccion(
            function() use (
                $id,
                $codigo,
                $csrf
            ) {

                $solicitud = $this->solicitud(
                    $id,
                    $csrf
                );

                if (
                    !$solicitud ||
                    $solicitud['utilizado'] !== null ||
                    $solicitud['ticket_hash'] !== null ||
                    (int)$solicitud['intentos'] >= 5 ||
                    (int)$solicitud['vigente'] !== 1
                ) {
                    return null;
                }

                // VALIDAR CÓDIGO Y CREDENCIALES ACTUALES.

                if (
                    !hash_equals(
                        $this->codigo($id),
                        $codigo
                    ) ||
                    !$this->usuarioVigente($solicitud)
                ) {

                    csmEjecutar(
                        "UPDATE csm_password_resets
                         SET intentos = intentos + 1
                         WHERE id = ?",
                        [$id]
                    );

                    return null;
                }

                // GENERAR AUTORIZACIÓN TEMPORAL.

                $ticket = bin2hex(random_bytes(32));

                // REUTILIZAR EXPIRA PARA LA NUEVA ETAPA.

                csmEjecutar(
                    "UPDATE csm_password_resets
                     SET ticket_hash = ?,
                         expira = DATE_ADD(
                             UTC_TIMESTAMP(),
                             INTERVAL 5 MINUTE
                         ),
                         correo_estado = 1
                     WHERE id = ?",
                    [
                        hash('sha256', $ticket),
                        $id
                    ]
                );

                return $ticket;
            }
        );

        if ($ticket === null) {

            csmResponder(
                422,
                'El código no es válido o ha expirado. Verifícalo o solicita uno nuevo.'
            );
        }

        csmResponder(
            200,
            'Identidad verificada correctamente.',
            [
                'ticket' => $ticket,
                'vigencia' => 300
            ]
        );
    }

    // RESTABLECER CONTRASEÑA

    private function restablecerPassword(): void {

        $csrf = $this->validarCsrf();

        $id = $this->campo('solicitud');

        $ticket = $this->campo('ticket');

        $clave = $this->campo('clave');

        $confirmacion = $this->campo('confirmacion');

        if (
            !$this->idValido($id) ||
            !$this->idValido($ticket)
        ) {
            csmResponder(
                422,
                'La autorización no es válida.'
            );
        }

        // VALIDAR NUEVA CONTRASEÑA.

        if (
            strlen($clave) > 72 ||
            str_contains($clave, "\0") ||
            !preg_match('//u', $clave) ||
            preg_match_all('/./us', $clave) < 15
        ) {
            csmResponder(
                422,
                'Utiliza una contraseña de al menos 15 caracteres y máximo 72 bytes.'
            );
        }

        if ($clave !== $confirmacion) {

            csmResponder(
                422,
                'Las contraseñas no coinciden.'
            );
        }

        $actualizada = $this->transaccion(
            function() use (
                $id,
                $ticket,
                $clave,
                $csrf
            ) {

                $solicitud = $this->solicitud(
                    $id,
                    $csrf
                );

                // VALIDAR AUTORIZACIÓN Y BLOQUEAR USUARIO.

                if (
                    !$solicitud ||
                    $solicitud['utilizado'] !== null ||
                    $solicitud['ticket_hash'] === null ||
                    (int)$solicitud['vigente'] !== 1 ||
                    !hash_equals(
                        $solicitud['ticket_hash'],
                        hash('sha256', $ticket)
                    ) ||
                    !$this->usuarioVigente(
                        $solicitud,
                        true
                    )
                ) {
                    return false;
                }

                // GENERAR HASH BCRYPT.

                $passwordHash = password_hash(
                    $clave,
                    PASSWORD_BCRYPT,
                    ['cost' => 12]
                );

                // ACTUALIZAR CONTRASEÑA.

                csmEjecutar(
                    "UPDATE users
                     SET password_hash = ?,
                         failed_attempts = 0,
                         locked_until = NULL
                     WHERE id = ?
                       AND corp_id = ?",
                    [
                        $passwordHash,
                        (int)$solicitud['usuario_id'],
                        (string)$solicitud['corp_id']
                    ]
                );

                // CONSUMIR AUTORIZACIÓN.
                // PROGRAMAR AVISO DE SEGURIDAD.

                csmEjecutar(
                    "UPDATE csm_password_resets
                     SET utilizado = UTC_TIMESTAMP(),
                         ticket_hash = NULL,
                         correo_estado = 2,
                         correo_intentos = 0,
                         correo_error = NULL,
                         correo_proximo = UTC_TIMESTAMP()
                     WHERE id = ?",
                    [$id]
                );

                return true;
            }
        );

        if (!$actualizada) {

            csmResponder(
                410,
                'La autorización ha expirado. Solicita un nuevo código.'
            );
        }

        csmResponder(
            200,
            'Tu contraseña fue actualizada correctamente.'
        );
    }

    // ENVIAR CORREOS CON PHPMAILER

        // OBTENER IDENTIDAD DEL CORPORATIVO

    private function obtenerMarcaRecuperacion(
        array $solicitud
    ): array {

        $corp = csmFilas(
            "SELECT nombre, img_empresa, color_institucional
             FROM corporativos
             WHERE corp_id = ?
               AND id = 1
               AND activo = 1
               AND eliminado = 0
             LIMIT 1",
            [(string)$solicitud['corp_id']]
        )[0] ?? [];

        $nombre = trim((string)($corp['nombre'] ?? ''));
        $color = (string)($corp['color_institucional'] ?? '');

        return [
            'nombre' => $nombre !== '' ? $nombre : 'SM Corp',
            'imagen' => (string)($corp['img_empresa'] ?? ''),
            'color' => preg_match('/\A#[a-fA-F0-9]{6}\z/', $color)
                ? $color : '#086B47'
        ];
    }

    // INCORPORAR LOGOTIPO INSTITUCIONAL

    private function obtenerLogoCorreo(
        PHPMailer $mail,
        array $marca
    ): string {

        $base = realpath(__DIR__ . '/..');

        if ($base === false) {
            return '';
        }

        $rutas = [
            $marca['imagen'],
            'recursos/logo.png'
        ];

        foreach ($rutas as $ruta) {

            if (!preg_match('~\A(?:recursos|uploads)/~', $ruta)) {
                continue;
            }

            $archivo = realpath($base . '/' . $ruta);

            if (
                $archivo === false ||
                (
                    !str_starts_with($archivo, $base . '/recursos/') &&
                    !str_starts_with($archivo, $base . '/uploads/')
                ) ||
                !is_file($archivo) ||
                !is_readable($archivo)
            ) {
                continue;
            }

            $tamano = filesize($archivo);

            if ($tamano === false || $tamano > 2097152) {
                continue;
            }

            $info = @getimagesize($archivo);

            if (
                !$info ||
                !in_array(
                    $info['mime'] ?? '',
                    ['image/png', 'image/jpeg', 'image/gif'],
                    true
                )
            ) {
                continue;
            }

            try {

                if ($mail->addEmbeddedImage(
                    $archivo,
                    'logo-empresa',
                    basename($archivo),
                    'base64',
                    $info['mime']
                )) {

                    return '<img src="cid:logo-empresa"
                        alt="Logotipo empresarial"
                        width="80"
                        style="display:block;max-width:80px;
                        height:auto;margin:0 auto 16px;">';
                }

            } catch (Throwable $e) {

                continue;
            }
        }

        return '';
    }

    // ENVIAR CORREOS CON PHPMAILER

    private function enviarCorreoRecuperacion(
        array $solicitud
    ): void {

        $smtp = $this->config()['smtp'];
        $marca = $this->obtenerMarcaRecuperacion($solicitud);

        $empresa = preg_replace(
            '/[\x00-\x1f\x7f]/',
            ' ',
            $marca['nombre']
        );

        $nombre = htmlspecialchars(
            $empresa,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $color = $marca['color'];
        $aviso = (int)$solicitud['correo_estado'] === 2;

        $mail = new PHPMailer(true);

        $mail->isSMTP();
        $mail->Host = $smtp['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $smtp['usuario'];
        $mail->Password = $smtp['password'];
        $mail->Port = (int)$smtp['port'];

        $mail->SMTPSecure = $smtp['seguridad'] === 'ssl'
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;

        $mail->Timeout = 15;
        $mail->SMTPDebug = 0;
        $mail->CharSet = 'UTF-8';

        $mail->setFrom(
            $smtp['remitente'],
            $empresa === 'SM Corp'
                ? $empresa
                : 'SM Corp | ' . $empresa
        );

        $mail->addAddress($solicitud['correo']);
        $mail->isHTML(true);

        $logo = $this->obtenerLogoCorreo($mail, $marca);

        if ($aviso) {

            // AVISO DE CAMBIO DE CONTRASEÑA

            $titulo = 'Tu contraseña fue actualizada';

            $mail->Subject =
                'Aviso de seguridad | ' . $empresa;

            $contenido = '
                <p>Te informamos que la contraseña de tu cuenta
                en <strong>' . $nombre . '</strong> fue
                actualizada correctamente.</p>

                <div style="background:#f2f6f3;
                    border-left:4px solid ' . $color . ';
                    border-radius:8px;padding:20px;
                    margin:24px 0;text-align:center;">

                    <strong>Contraseña actualizada correctamente.</strong>
                </div>

                <p>Si realizaste este cambio, no necesitas
                realizar ninguna acción adicional.</p>

                <p>Si no reconoces esta operación, comunícate
                inmediatamente con el administrador de tu empresa.</p>
            ';

            $mail->AltBody =
                "Tu contraseña en {$empresa} fue actualizada.\n\n" .
                "Si no reconoces esta operación, contacta al administrador.";

        } else {

            // CÓDIGO DE RECUPERACIÓN

            $codigo = $this->codigo($solicitud['id']);

            $titulo = 'Restablece tu contraseña';

            $mail->Subject =
                'Código de seguridad | ' . $empresa;

            $contenido = '
                <p>Hemos recibido una solicitud para restablecer
                la contraseña de tu cuenta en
                <strong>' . $nombre . '</strong>.</p>

                <p>Introduce el siguiente código de seguridad
                para continuar:</p>

                <div style="background:#f2f6f3;
                    border:1px solid #dce5df;
                    border-top:4px solid ' . $color . ';
                    border-radius:12px;padding:26px 12px;
                    margin:24px 0;text-align:center;">

                    <div style="font-size:13px;font-weight:bold;">
                        CÓDIGO DE VERIFICACIÓN
                    </div>

                    <div style="font-size:36px;font-weight:bold;
                        letter-spacing:8px;color:#26382e;
                        margin:14px 0;">
                        ' . $codigo . '
                    </div>

                    <div style="font-size:13px;color:#68766d;">
                        Vigencia: 10 minutos desde su solicitud
                    </div>
                </div>

                <p>Si no solicitaste este cambio, puedes ignorar
                este mensaje. Tu contraseña permanecerá sin cambios.</p>

                <p><strong>Por tu seguridad, no compartas
                este código con nadie.</strong></p>
            ';

            $mail->AltBody =
                "Tu código de seguridad en {$empresa} es: {$codigo}\n\n" .
                "Vigencia: 10 minutos desde su solicitud.\n" .
                "No compartas este código con nadie.\n\n" .
                "Si no solicitaste el cambio, ignora este mensaje.";
        }

        // PLANTILLA INSTITUCIONAL

        $mail->Body = '
            <!doctype html>
            <html lang="es">

            <head>
                <meta charset="UTF-8">
                <meta name="viewport"
                    content="width=device-width, initial-scale=1">
            </head>

            <body style="margin:0;background:#f2f5f3;
                font-family:Arial,sans-serif;color:#34443b;">

                <table role="presentation" width="100%"
                    cellspacing="0" cellpadding="0">

                    <tr>
                        <td align="center" style="padding:24px 12px;">

                            <table role="presentation" width="100%"
                                cellspacing="0" cellpadding="0"
                                style="max-width:570px;background:#fff;
                                border:1px solid #dce5df;
                                border-top:5px solid ' . $color . ';
                                border-radius:14px;">

                                <tr>
                                    <td align="center" style="padding:30px;
                                        border-bottom:1px solid #e5ebe7;">

                                        ' . $logo . '

                                        <div style="font-size:24px;
                                            font-weight:bold;">
                                            ' . $nombre . '
                                        </div>

                                        <div style="font-size:13px;
                                            color:#68766d;margin-top:8px;">
                                            Seguridad de tu cuenta
                                        </div>

                                    </td>
                                </tr>

                                <tr>
                                    <td style="padding:30px;font-size:15px;
                                        line-height:1.7;">

                                        <h1 style="font-size:24px;
                                            margin:0 0 20px;">
                                            ' . $titulo . '
                                        </h1>

                                        ' . $contenido . '

                                    </td>
                                </tr>

                                <tr>
                                    <td align="center" style="padding:22px;
                                        border-top:1px solid #e5ebe7;
                                        color:#68766d;font-size:12px;
                                        line-height:1.8;">

                                        © ' . date('Y') . ' ' . $nombre . '
                                        <br>Plataforma SM Corp
                                        <br>Este mensaje se ha generado
                                        automáticamente.

                                    </td>
                                </tr>

                            </table>

                        </td>
                    </tr>

                </table>

            </body>
            </html>
        ';

        $mail->send();
    }

    // PROCESAR CORREOS PENDIENTES

    private function procesarCorreosRecuperacion(): void {

        if (PHP_SAPI !== 'cli') {

            throw new RuntimeException(
                'Operación no autorizada.'
            );
        }

        // COMPOSER COMPARTIDO DE SYSTEM_CSM.

        require_once '/var/www/system_csm/vendor/autoload.php';
        //require_once __DIR__ . '/../../vendor/autoload.php';

        $this->config();

        $bloqueo = 'csmr:' . substr(
            $this->firma('procesar-correos'),
            0,
            59
        );

        $this->conBloqueos(
            [$bloqueo],
            0,
            function() {

                // RECUPERAR CORREOS PENDIENTES.

                $pendientes = csmFilas(
                    "SELECT id, correo_estado
                     FROM csm_password_resets
                     WHERE correo_intentos < 3
                       AND correo_proximo <= UTC_TIMESTAMP()
                       AND (
                           correo_estado = 2
                           OR (
                               correo_estado = 0
                               AND expira > UTC_TIMESTAMP()
                               AND intentos < 5
                           )
                       )
                     ORDER BY creado ASC
                     LIMIT 20"
                );

                echo json_encode(
    [
        'status' => 'ok',
        'answer' => 'Consultando correos pendientes.',
        'pendientes' => count($pendientes),
        'fecha_utc' => gmdate('Y-m-d H:i:s')
    ],
    JSON_UNESCAPED_UNICODE
) . PHP_EOL;

                foreach ($pendientes as $pendiente) {

                    $estado = (int)$pendiente['correo_estado'];

                    try {

                        // COMPROBAR QUE EL ENVÍO
                        // CONTINÚE PENDIENTE.

                        $solicitud = csmFilas(
                            "SELECT *
                             FROM csm_password_resets
                             WHERE id = ?
                               AND correo_estado = ?
                               AND correo_intentos < 3
                               AND (
                                   correo_estado = 2
                                   OR (
                                       correo_estado = 0
                                       AND expira > UTC_TIMESTAMP()
                                       AND intentos < 5
                                   )
                               )",
                            [
                                $pendiente['id'],
                                $estado
                            ]
                        )[0] ?? null;

                        if (!$solicitud) {

                            continue;
                        }

                                                // OMITIR ENVÍOS QUE YA NO SEAN VÁLIDOS.

                        if (!$this->usuarioVigente(
                            $solicitud,
                            false,
                            $estado === 0
                        )) {

                            csmEjecutar(
                                "UPDATE csm_password_resets
                                 SET correo_estado = ?
                                 WHERE id = ?
                                   AND correo_estado = ?",
                                [
                                    $estado === 0 ? 1 : 3,
                                    $solicitud['id'],
                                    $estado
                                ]
                            );

                            continue;
                        }

                        // ENVIAR CORREO.

                        $this->enviarCorreoRecuperacion(
                            $solicitud
                        );

                        // REGISTRAR ENVÍO CORRECTO.

                        csmEjecutar(
                            "UPDATE csm_password_resets
                             SET correo_estado = ?,
                                 correo_error = NULL
                             WHERE id = ?
                               AND correo_estado = ?",
                            [
                                $estado === 0 ? 1 : 3,
                                $solicitud['id'],
                                $estado
                            ]
                        );

                        } catch (Throwable $e) {

                        $mensaje = $e->getMessage();

                        // OCULTAR INFORMACIÓN SENSIBLE.

                        $secretos = [
                            $this->config['smtp']['password'] ?? '',
                            $this->config['seguridad']['clave'] ?? ''
                        ];

                        foreach ($secretos as $secreto) {

                            if ($secreto !== '') {

                                $mensaje = str_replace(
                                    [$secreto, base64_encode($secreto)],
                                    '[OCULTO]',
                                    $mensaje
                                );
                            }
                        }

                        $mensaje = preg_replace(
                            '/\b[0-9]{6}\b/',
                            '[OCULTO]',
                            $mensaje
                        );

                        $mensaje = preg_replace(
                            '/\b[a-f0-9]{64}\b/i',
                            '[OCULTO]',
                            $mensaje
                        );

                        $mensaje = preg_replace(
                            '/[^\x20-\x7E]/',
                            ' ',
                            $mensaje
                        );

                        $mensaje = substr(
                            get_class($e) . ': ' . $mensaje,
                            0,
                            500
                        );

                        // REGISTRAR ERROR Y PROGRAMAR REINTENTO.

                        csmEjecutar(
                            "UPDATE csm_password_resets
                             SET correo_intentos = correo_intentos + 1,
                                 correo_error = ?,
                                 correo_proximo = DATE_ADD(
                                     UTC_TIMESTAMP(),
                                     INTERVAL 1 MINUTE
                                 )
                             WHERE id = ?
                               AND correo_estado = ?",
                            [
                                $mensaje,
                                $pendiente['id'],
                                $estado
                            ]
                        );

                        // DEVOLVER DIAGNÓSTICO AL EJECUTAR DESDE TERMINAL.

                        echo json_encode(
                            [
                                'status' => 'error',
                                'answer' => 'No fue posible enviar el correo.',
                                'error' => $mensaje
                            ],
                            JSON_UNESCAPED_UNICODE |
                            JSON_INVALID_UTF8_SUBSTITUTE
                        ) . PHP_EOL;
                    }
                }

                // ELIMINAR REGISTROS ANTIGUOS.

                csmEjecutar(
                    "DELETE FROM csm_password_resets
                     WHERE creado < DATE_SUB(
                         UTC_TIMESTAMP(),
                         INTERVAL 2 DAY
                     )"
                );

                return true;
            }
        );
    }

    // ADMINISTRAR ACCIONES DE RECUPERACIÓN

    public function procesarAccion(string $action): void {

        switch ($action) {

            case 'solicitarRecuperacion':

                $this->solicitarRecuperacion();

                break;

            case 'verificarCodigoRecuperacion':

                $this->verificarCodigoRecuperacion();

                break;

            case 'restablecerPassword':

                $this->restablecerPassword();

                break;

            case 'enviarPendientes':

                if (PHP_SAPI !== 'cli') {

                    csmResponder(
                        403,
                        'Operación no autorizada.'
                    );
                }

                $this->procesarCorreosRecuperacion();

                break;

            default:

                csmResponder(
                    400,
                    'Acción de recuperación no válida.'
                );

                break;
        }
    }
}

// EJECUCIÓN DIRECTA DESDE EL SERVIDOR

if ($csmRecDirecto) {

    date_default_timezone_set(
        'America/Mexico_City'
    );

    $action = $argv[1] ?? '';

    if ($action !== 'enviarPendientes') {

        fwrite(
            STDERR,
            "Acción no válida.\n"
        );

        exit(1);
    }

    try {

        $recuperacion = new Recuperacion();

        $recuperacion->procesarAccion($action);

       } catch (Throwable $e) {

        fwrite(
            STDERR,
            json_encode(
                [
                    'status' => 'error',
                    'answer' => 'No fue posible procesar los correos.',
                    'error' => $e->getMessage(),
                    'tipo' => get_class($e)
                ],
                JSON_UNESCAPED_UNICODE |
                JSON_INVALID_UTF8_SUBSTITUTE
            ) . PHP_EOL
        );

        exit(1);
    }
}
