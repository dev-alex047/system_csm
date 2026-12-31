<?php

class consultas {

    private $conn = null;

    private $corpId = '';
    private $corpOrigenId = '';
    private $usuarioOperador = 0;

    private const CAMPOS = [
        'name' => [100, 'Nombre del proveedor'],
        'contact_name' => [100, 'Nombre del contacto'],
        'phone_number' => [50, 'Teléfono'],
        'mobile_number' => [50, 'Teléfono móvil'],
        'email' => [100, 'Correo electrónico'],
        'address' => [255, 'Domicilio'],
        'company' => [100, 'Empresa'],
        'rfc' => [30, 'RFC'],
        'legal_name' => [100, 'Razón social'],
        'postal_code' => [20, 'Código postal'],
        'bank' => [50, 'Banco'],
        'interbank_key' => [50, 'CLABE interbancaria'],
        'branch' => [50, 'Sucursal bancaria'],
        'account_number' => [50, 'Número de cuenta'],
        'account_holder' => [100, 'Titular de la cuenta']
    ];

    public function __construct(
        ?string $tokenColaborador = null
    ) {

        // VALIDAR LA SESIÓN DEL USUARIO

        $contexto = csmExigirSesion($tokenColaborador);

        $this->corpId = (string)$contexto['csm_corp_id'];

        $this->corpOrigenId =
            (string)$contexto['csm_corp_origen_id'];

        $this->usuarioOperador =
            (int)$contexto['csm_user_id'];

        $this->connectToDatabase();
    }

    private function connectToDatabase(): void {

        $conexion = new conexion();

        $this->conn = $conexion->getConnection();

        if (!$this->conn || $this->conn->connect_error) {

            $this->conn = null;

            throw new RuntimeException(
                'No hay conexión con MySQL.'
            );
        }

        if (!$this->conn->set_charset('utf8mb4')) {

            throw new RuntimeException(
                'No fue posible configurar la conexión.'
            );
        }

        if (!$this->conn->query(
            "SET SESSION collation_connection = 'utf8mb4_general_ci'"
        )) {

            throw new RuntimeException(
                'No fue posible configurar el cotejamiento.'
            );
        }
    }

    // EJECUTAR CONSULTAS PREPARADAS

    private function ejecutarSql(
        string $sql,
        string $tipos = '',
        array $parametros = []
    ): mysqli_stmt {

        $stmt = $this->conn->prepare($sql);

        if (!$stmt) {

            throw new RuntimeException(
                'No fue posible preparar la consulta.',
                (int)$this->conn->errno
            );
        }

        try {

            if ($tipos !== '') {

                $argumentos = [$tipos];

                foreach ($parametros as &$valor) {

                    $argumentos[] = &$valor;
                }

                unset($valor);

                if (!call_user_func_array(
                    [$stmt, 'bind_param'],
                    $argumentos
                )) {

                    throw new RuntimeException(
                        'No fue posible vincular los parámetros.',
                        (int)$stmt->errno
                    );
                }
            }

            if (!$stmt->execute()) {

                throw new RuntimeException(
                    'No fue posible ejecutar la consulta.',
                    (int)$stmt->errno
                );
            }

        } catch (Throwable $e) {

            $stmt->close();

            throw $e;
        }

        return $stmt;
    }

    // CONSULTAR VARIOS REGISTROS

    private function filas(
        string $sql,
        string $tipos = '',
        array $parametros = []
    ): array {

        $stmt = $this->ejecutarSql(
            $sql,
            $tipos,
            $parametros
        );

        try {

            $resultado = $stmt->get_result();

            if (!$resultado) {

                throw new RuntimeException(
                    'No fue posible obtener los registros.'
                );
            }

            return $resultado->fetch_all(MYSQLI_ASSOC);

        } finally {

            $stmt->close();
        }
    }

    // CONSULTAR UN REGISTRO

    private function fila(
        string $sql,
        string $tipos = '',
        array $parametros = []
    ): ?array {

        $registros = $this->filas(
            $sql,
            $tipos,
            $parametros
        );

        return $registros[0] ?? null;
    }

    // VALIDAR PERMISOS Y CORPORATIVO

    private function exigirAdministrador(): string {

        if (
            $this->corpId === '' ||
            strlen($this->corpId) > 80 ||
            $this->corpOrigenId === '' ||
            $this->usuarioOperador <= 0
        ) {

            throw new DomainException(
                'No existe una sesión operativa válida.'
            );
        }

        $usuario = $this->fila(
            "SELECT role_id
             FROM users
             WHERE corp_id = ?
               AND id = ?
               AND is_active = 1
             LIMIT 1",
            'si',
            [
                $this->corpOrigenId,
                $this->usuarioOperador
            ]
        );

        if (!$usuario || (int)$usuario['role_id'] !== 1) {

            throw new DomainException(
                'Esta operación requiere permisos de administrador.'
            );
        }

        return $this->corpId;
    }

    // VALIDAR IDENTIFICADOR

    private function idProveedor(
        array $data,
        bool $permitirCero = false
    ): int {

        $valor = $data['id'] ?? null;

        if (!is_int($valor) && !is_string($valor)) {

            throw new InvalidArgumentException(
                'Identificador del proveedor inválido.'
            );
        }

        $id = filter_var(
            $valor,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => $permitirCero ? 0 : 1,
                    'max_range' => 2147483647
                ]
            ]
        );

        if ($id === false) {

            throw new InvalidArgumentException(
                'Identificador del proveedor inválido.'
            );
        }

        return $id;
    }

    // VALIDAR CAMPOS DE TEXTO

    private function texto(
        $valor,
        int $maximo,
        string $nombre
    ): string {

        if (!is_string($valor)) {

            throw new InvalidArgumentException(
                'El campo ' . $nombre . ' no es válido.'
            );
        }

        $valor = trim($valor);

        if (
            !mb_check_encoding($valor, 'UTF-8') ||
            mb_strlen($valor, 'UTF-8') > $maximo ||
            strpos($valor, "\0") !== false
        ) {

            throw new InvalidArgumentException(
                'Revisa el campo ' . $nombre .
                '. La longitud máxima es de ' .
                $maximo . ' caracteres.'
            );
        }

        return $valor;
    }

    // RESPUESTAS DE ERROR

    private function errorProveedor(
        Throwable $e,
        string $mensaje
    ): array {

        $json = [];

        if ($e instanceof DomainException) {

            $json = [
                'status' => 'warning',
                'answer' => $e->getMessage(),
                'code' => 403
            ];

        } elseif ($e instanceof InvalidArgumentException) {

            $json = [
                'status' => 'warning',
                'answer' => $e->getMessage(),
                'code' => 400
            ];

        } elseif ($e instanceof OutOfBoundsException) {

            $json = [
                'status' => 'warning',
                'answer' => $e->getMessage(),
                'code' => 404
            ];

        } elseif ($e instanceof UnexpectedValueException) {

            $json = [
                'status' => 'warning',
                'answer' => $e->getMessage(),
                'code' => 409
            ];

        } elseif ((int)$e->getCode() === 1062) {

            $json = [
                'status' => 'warning',
                'answer' => 'Ya existe un proveedor con esos datos.',
                'code' => 409
            ];

        } else {

            $json = [
                'status' => 'error',
                'answer' => $mensaje,
                'code' => 500
            ];
        }

        return $json;
    }

    // BLOQUEAR OPERACIONES SIMULTÁNEAS

    private function bloquear(string $corp): string {

        $clave = 'csm_proveedores_' . substr(
            hash('sha256', $corp),
            0,
            40
        );

        $registro = $this->fila(
            "SELECT GET_LOCK(?, 5) AS adquirido",
            's',
            [$clave]
        );

        if ((int)($registro['adquirido'] ?? 0) !== 1) {

            throw new UnexpectedValueException(
                'Hay otra operación en proceso. Intenta nuevamente.'
            );
        }

        return $clave;
    }

    private function liberar(?string $clave): void {

        if ($clave === null) return;

        try {

            $this->fila(
                "SELECT RELEASE_LOCK(?) AS liberado",
                's',
                [$clave]
            );

        } catch (Throwable $e) {

        }
    }

    // RECUPERAR INFORMACIÓN DE UN PROVEEDOR

    private function registroProveedor(
        string $corp,
        int $id
    ): array {

        $columnas = implode(
            '`, `',
            array_keys(self::CAMPOS)
        );

        $registro = $this->fila(
            "SELECT
                id,
                `{$columnas}`,
                registration_date,
                created_at,
                updated_at
             FROM suppliers
             WHERE corp_id = ?
               AND id = ?
               AND eliminado = 0
             LIMIT 1",
            'si',
            [$corp, $id]
        );

        if (!$registro) {

            throw new OutOfBoundsException(
                'El proveedor ya no está disponible.'
            );
        }

        return $registro;
    }

    // CONTROLAR EDICIONES SIMULTÁNEAS

    private function versionProveedor(
        array $registro
    ): string {

        return hash(
            'sha256',
            serialize($registro)
        );
    }

    // LISTADO DE PROVEEDORES

    public function getProveedores(
        array $data = []
    ): array {

        $json = [];

        try {

            $corp = $this->exigirAdministrador();

            $buscar = $this->texto(
                $data['buscar'] ?? '',
                100,
                'Búsqueda'
            );

            $pagina = filter_var(
                $data['pagina'] ?? 1,
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 1,
                        'max_range' => 100000
                    ]
                ]
            );

            if ($pagina === false) {

                throw new InvalidArgumentException(
                    'La página solicitada no es válida.'
                );
            }

            $limite = 25;

            $where = "
                WHERE corp_id = ?
                  AND eliminado = 0
                  AND (
                      ? = ''
                      OR LOCATE(
                          ?,
                          CONCAT_WS(
                              ' ',
                              name,
                              contact_name,
                              company,
                              legal_name,
                              rfc,
                              email,
                              phone_number,
                              mobile_number
                          )
                      ) > 0
                  )
            ";

            $parametros = [
                $corp,
                $buscar,
                $buscar
            ];

            // CONTAR REGISTROS

            $registro = $this->fila(
                "SELECT COUNT(*) AS total
                 FROM suppliers
                 {$where}",
                'sss',
                $parametros
            );

            $total = (int)($registro['total'] ?? 0);

            $paginas = max(
                1,
                (int)ceil($total / $limite)
            );

            $pagina = min($pagina, $paginas);

            $offset = ($pagina - 1) * $limite;

            // CONSULTAR INFORMACIÓN GENERAL

            $proveedores = $this->filas(
                "SELECT
                    id,
                    name,
                    contact_name,
                    company,
                    legal_name,
                    rfc,
                    phone_number,
                    mobile_number,
                    email,
                    registration_date
                 FROM suppliers
                 {$where}
                 ORDER BY name ASC, id ASC
                 LIMIT ? OFFSET ?",
                'sssii',
                array_merge(
                    $parametros,
                    [$limite, $offset]
                )
            );

            $json = [
                'status' => 'ok',
                'answer' => 'Proveedores consultados correctamente.',
                'code' => 200,
                'results' => [
                    'items' => $proveedores,
                    'total' => $total,
                    'pagina' => $pagina,
                    'paginas' => $paginas
                ]
            ];

        } catch (Throwable $e) {

            $json = $this->errorProveedor(
                $e,
                'No fue posible consultar los proveedores.'
            );
        }

        return $json;
    }

    // CONSULTAR PROVEEDOR PARA EDICIÓN

    public function getProveedor(
        array $data = []
    ): array {

        $json = [];

        try {

            $corp = $this->exigirAdministrador();

            $id = $this->idProveedor($data);

            $proveedor = $this->registroProveedor(
                $corp,
                $id
            );

            $proveedor['version'] =
                $this->versionProveedor($proveedor);

            $json = [
                'status' => 'ok',
                'answer' => 'Proveedor consultado correctamente.',
                'code' => 200,
                'results' => $proveedor
            ];

        } catch (Throwable $e) {

            $json = $this->errorProveedor(
                $e,
                'No fue posible consultar el proveedor.'
            );
        }

        return $json;
    }

    // GUARDAR O EDITAR PROVEEDOR

    public function guardarProveedor(
        array $data = []
    ): array {

        $json = [];
        $bloqueo = null;

        try {

            $corp = $this->exigirAdministrador();

            $id = $this->idProveedor(
                $data,
                true
            );

            $esNuevo = $id === 0;

            // NORMALIZAR CAMPOS

            $valores = [];

            foreach (self::CAMPOS as $campo => $config) {

                if (!array_key_exists($campo, $data)) {

                    throw new InvalidArgumentException(
                        'Falta el campo ' . $config[1] . '.'
                    );
                }

                $valor = $this->texto(
                    $data[$campo],
                    $config[0],
                    $config[1]
                );

                $valores[$campo] = $valor === ''
                    ? null
                    : $valor;
            }

            if ($valores['name'] === null) {

                throw new InvalidArgumentException(
                    'Escribe el nombre del proveedor.'
                );
            }

            $bloqueo = $this->bloquear($corp);

            $anterior = [];

            // VALIDAR REGISTRO EN EDICIÓN

            if (!$esNuevo) {

                $anterior = $this->registroProveedor(
                    $corp,
                    $id
                );

                $version = $data['version'] ?? '';

                if (
                    !is_string($version) ||
                    !hash_equals(
                        $this->versionProveedor($anterior),
                        $version
                    )
                ) {

                    throw new UnexpectedValueException(
                        'Otro usuario modificó este proveedor. ' .
                        'Vuelve a abrirlo antes de guardar.'
                    );
                }
            }

            // VALIDAR CORREO ELECTRÓNICO

            if (
                $valores['email'] !== null &&
                (
                    $esNuevo ||
                    $valores['email'] !== $anterior['email']
                ) &&
                !filter_var(
                    $valores['email'],
                    FILTER_VALIDATE_EMAIL
                )
            ) {

                throw new InvalidArgumentException(
                    'El correo electrónico no es válido.'
                );
            }

            // VALIDAR CLABE INTERBANCARIA

            if (
                $valores['interbank_key'] !== null &&
                (
                    $esNuevo ||
                    $valores['interbank_key'] !==
                        $anterior['interbank_key']
                ) &&
                !preg_match(
                    '/^[0-9]{18}$/D',
                    $valores['interbank_key']
                )
            ) {

                throw new InvalidArgumentException(
                    'La CLABE interbancaria debe contener 18 dígitos.'
                );
            }

            // VALIDAR DUPLICADOS

            if (
                $esNuevo ||
                $valores['name'] !== $anterior['name']
            ) {

                $duplicado = $this->fila(
                    "SELECT id
                     FROM suppliers
                     WHERE corp_id = ?
                       AND id <> ?
                       AND name = ?
                       AND eliminado = 0
                     LIMIT 1",
                    'sis',
                    [
                        $corp,
                        $id,
                        $valores['name']
                    ]
                );

                if ($duplicado) {

                    throw new UnexpectedValueException(
                        'Ya existe un proveedor activo con ese nombre.'
                    );
                }
            }

            $columnas = array_keys($valores);

            $parametros = array_values($valores);

            if ($esNuevo) {

                // INSERTAR NUEVO PROVEEDOR

                $campos = implode(
                    '`, `',
                    $columnas
                );

                $marcas = implode(
                    ', ',
                    array_fill(
                        0,
                        count($columnas),
                        '?'
                    )
                );

                $stmt = $this->ejecutarSql(
                    "INSERT INTO suppliers (
                        corp_id,
                        `{$campos}`,
                        eliminado
                     ) VALUES (
                        ?,
                        {$marcas},
                        0
                     )",
                    str_repeat(
                        's',
                        count($columnas) + 1
                    ),
                    array_merge(
                        [$corp],
                        $parametros
                    )
                );

                $id = (int)$stmt->insert_id;

                $afectadas = $stmt->affected_rows;

                $stmt->close();

                if ($id <= 0 || $afectadas !== 1) {

                    throw new RuntimeException(
                        'No fue posible registrar el proveedor.'
                    );
                }

            } else {

                // ACTUALIZAR PROVEEDOR

                $asignaciones = [];

                foreach ($columnas as $columna) {

                    $asignaciones[] =
                        '`' . $columna . '` = ?';
                }

                $asignaciones = implode(
                    ', ',
                    $asignaciones
                );

                $stmt = $this->ejecutarSql(
                    "UPDATE suppliers
                     SET {$asignaciones}
                     WHERE corp_id = ?
                       AND id = ?
                       AND eliminado = 0",
                    str_repeat(
                        's',
                        count($columnas)
                    ) . 'si',
                    array_merge(
                        $parametros,
                        [$corp, $id]
                    )
                );

                $afectadas = $stmt->affected_rows;

                $stmt->close();

                if ($afectadas === 0) {

                    // VERIFICAR QUE SIGA EXISTIENDO

                    $this->registroProveedor(
                        $corp,
                        $id
                    );
                }
            }

            $json = [
                'status' => 'ok',
                'answer' => $esNuevo
                    ? 'Proveedor registrado correctamente.'
                    : 'Proveedor actualizado correctamente.',
                'code' => 200,
                'results' => [
                    'id' => $id,
                    'name' => $valores['name']
                ]
            ];

        } catch (Throwable $e) {

            $json = $this->errorProveedor(
                $e,
                'No fue posible guardar el proveedor.'
            );

        } finally {

            $this->liberar($bloqueo);
        }

        return $json;
    }

    // ELIMINAR PROVEEDOR

    public function eliminarProveedor(
        array $data = []
    ): array {

        $json = [];
        $bloqueo = null;

        try {

            $corp = $this->exigirAdministrador();

            $id = $this->idProveedor($data);

            $bloqueo = $this->bloquear($corp);

            // ELIMINACIÓN LÓGICA

            $stmt = $this->ejecutarSql(
                "UPDATE suppliers
                 SET eliminado = 1
                 WHERE corp_id = ?
                   AND id = ?
                   AND eliminado = 0",
                'si',
                [
                    $corp,
                    $id
                ]
            );

            $afectadas = $stmt->affected_rows;

            $stmt->close();

            if ($afectadas !== 1) {

                throw new OutOfBoundsException(
                    'El proveedor ya no está disponible.'
                );
            }

            $json = [
                'status' => 'ok',
                'answer' => 'Proveedor eliminado correctamente.',
                'code' => 200
            ];

        } catch (Throwable $e) {

            $json = $this->errorProveedor(
                $e,
                'No fue posible eliminar el proveedor.'
            );

        } finally {

            $this->liberar($bloqueo);
        }

        return $json;
    }
}