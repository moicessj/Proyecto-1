<?php

require_once __DIR__ . '/config/sesion.php';

// Protección CSRF para registro e inicio de sesión
if (empty($_SESSION['csrf_autenticacion'])) {
    $_SESSION['csrf_autenticacion'] = bin2hex(
        random_bytes(32)
    );
}

// Protección CSRF para la verificación del registro
if (empty($_SESSION['csrf_verificar_registro'])) {
    $_SESSION['csrf_verificar_registro'] = bin2hex(random_bytes(32));
}
$mensajeContrasena = $_SESSION["mensaje_contrasena"] ?? "";

unset($_SESSION["mensaje_contrasena"]);
require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/servicios/CorreoService.php";

// Token CSRF para el formulario de recuperación
if (empty($_SESSION['csrf_recuperacion'])) {
    $_SESSION['csrf_recuperacion'] = bin2hex(random_bytes(32));
}

// Recuperar mensajes temporales
$mensajeRegistro = $_SESSION["mensaje_registro"] ?? "";
$tipoMensajeRegistro = $_SESSION["tipo_mensaje_registro"] ?? "";

unset($_SESSION["mensaje_registro"], $_SESSION["tipo_mensaje_registro"]);

// Errores individuales del registro
$erroresRegistroVacios = [
    "usuario" => "",
    "correo" => "",
    "contrasena" => "",
    "confirmar_contrasena" => ""
];
$erroresRegistro = $_SESSION["errores_registro"] ?? $erroresRegistroVacios;
unset($_SESSION["errores_registro"]);

// Errores individuales del inicio de sesión
$erroresLoginVacios = [
    "correo" => "",
    "contrasena" => ""
];
$erroresLogin = $_SESSION["errores_login"] ?? $erroresLoginVacios;
unset($_SESSION["errores_login"]);

$valoresRegistro = $_SESSION["valores_registro"] ?? [];
unset($_SESSION["valores_registro"]);
$valoresLogin = $_SESSION["valores_login"] ?? [];
unset($_SESSION["valores_login"]);

$nombreCompleto = $valoresRegistro["nombre_completo"] ?? "";
$correo = $valoresRegistro["correo"] ?? "";
$contrasena = "";
$mensajeLogin = "";

// Conservar los valores del inicio de sesión
$correoLogin = $valoresLogin["correo"]
    ?? ($_SESSION['login_bloqueo_correo'] ?? '');

$contrasenaLogin = "";

// Recuperar la fecha de vencimiento del bloqueo
$loginBloqueoHasta = (int)(
    $_SESSION['login_bloqueo_hasta'] ?? 0
);

// Eliminar el bloqueo visual cuando haya vencido
if ($loginBloqueoHasta <= time()) {

    unset(
        $_SESSION['login_bloqueo_hasta'],
        $_SESSION['login_bloqueo_correo']
    );

    $loginBloqueoHasta = 0;
}

// Detectar si existe un registro pendiente de verificación
$correoPendienteVerificacion =
    $_SESSION["registro_verificacion_correo"] ?? "";

$mostrarModalVerificacion = (
    is_string($correoPendienteVerificacion) &&
    $correoPendienteVerificacion !== ""
);

// Dominios permitidos
$dominiosCorreoPermitidos = [
    "@gmail.com",
    "@hotmail.com"
];

// Separar correo del registro
$correoRegistroLocal = $correo;
$dominioRegistro = "@gmail.com";

foreach ($dominiosCorreoPermitidos as $dominio) {

    if (
        $correo !== "" &&
        strtolower(substr($correo, -strlen($dominio))) === $dominio
    ) {

        $correoRegistroLocal = substr(
            $correo,
            0,
            -strlen($dominio)
        );

        $dominioRegistro = $dominio;
        break;
    }
}

// Separar correo del inicio de sesión
$correoLoginLocal = $correoLogin;
$dominioLogin = "@gmail.com";

foreach ($dominiosCorreoPermitidos as $dominio) {

    if (
        $correoLogin !== "" &&
        strtolower(substr($correoLogin, -strlen($dominio))) === $dominio
    ) {

        $correoLoginLocal = substr(
            $correoLogin,
            0,
            -strlen($dominio)
        );

        $dominioLogin = $dominio;
        break;
    }
}

// ==========================================
// PROCESAR REGISTRO
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["registrar"])) {

    // Verificar protección CSRF del registro
    $csrfEnviado = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfEnviado) ||
        empty($_SESSION['csrf_autenticacion']) ||
        !hash_equals($_SESSION['csrf_autenticacion'], $csrfEnviado)
    ) {
        http_response_code(403);
        exit('La solicitud no es válida. Recarga la página e inténtalo nuevamente.');
    }

    $erroresRegistro = $erroresRegistroVacios;

    $nombreCompleto = isset($_POST["nombre_completo"]) && is_string($_POST["nombre_completo"])
        ? trim($_POST["nombre_completo"])
        : "";

    // Obtener la parte escrita del correo
$correoLocal = isset($_POST["correo_local"]) && is_string($_POST["correo_local"])
    ? trim($_POST["correo_local"])
    : "";

// Obtener el dominio seleccionado
$dominioCorreo = isset($_POST["dominio_correo"]) && is_string($_POST["dominio_correo"])
    ? strtolower(trim($_POST["dominio_correo"]))
    : "";

// Comprobar que el dominio esté permitido
if (!in_array($dominioCorreo, $dominiosCorreoPermitidos, true)) {
    $dominioCorreo = "";
}

// Construir el correo completo
$correo = $correoLocal . $dominioCorreo;

    $contrasena = isset($_POST["contrasena"]) && is_string($_POST["contrasena"])
        ? $_POST["contrasena"]
        : "";

    $confirmarContrasena = isset($_POST["confirmar_contrasena"]) && is_string($_POST["confirmar_contrasena"])
        ? $_POST["confirmar_contrasena"]
        : "";

    // ==========================================
// VALIDAR CAMPOS DEL REGISTRO
// ==========================================

// Validar usuario
if ($nombreCompleto === "") {

    $erroresRegistro["usuario"] = "Escribe tu nombre completo.";

} elseif (!preg_match("/^[\p{L}\p{M} .'-]{2,100}$/u", $nombreCompleto)) {

    $erroresRegistro["usuario"] = "Introduce un nombre válido. Utiliza solamente letras, espacios y caracteres permitidos.";
}


// Validar correo
if ($correoLocal === "" || $dominioCorreo === "") {

    $erroresRegistro["correo"] = "Escribe tu correo electrónico.";

} elseif (strlen($correoLocal) > 64 || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {

    $erroresRegistro["correo"] = "El formato del correo no es válido.";

}


// Validar contraseña
$patron = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s]).{8,}$/';


// ==========================================
// VALIDAR CONTRASEÑA
// ==========================================

$requisitosFaltantes = [];

if ($contrasena === "") {

    $erroresRegistro["contrasena"] = "Escribe una contraseña.";

} else {

    // Comprobar longitud
    if (strlen($contrasena) < 8) {
        $requisitosFaltantes[] = "8 caracteres mínimo";
    }

    // Comprobar mayúscula
    if (!preg_match('/[A-Z]/', $contrasena)) {
        $requisitosFaltantes[] = "una mayúscula";
    }

    // Comprobar minúscula
    if (!preg_match('/[a-z]/', $contrasena)) {
        $requisitosFaltantes[] = "una minúscula";
    }

    // Comprobar número
    if (!preg_match('/[0-9]/', $contrasena)) {
        $requisitosFaltantes[] = "un número";
    }

    // Comprobar símbolo especial
    if (!preg_match('/[^A-Za-z0-9\s]/', $contrasena)) {
        $requisitosFaltantes[] = "un símbolo especial";
    }

    // Construir mensaje con los requisitos incumplidos
    if (!empty($requisitosFaltantes)) {

        $erroresRegistro["contrasena"] =
            "A la contraseña le falta: " .
            implode(" · ", $requisitosFaltantes) . ".";

    }

}

// Validar confirmación de contraseña

if ($confirmarContrasena === "") {

    $erroresRegistro["confirmar_contrasena"] = "Confirma tu contraseña.";

} elseif ($contrasena === "") {

    $erroresRegistro["confirmar_contrasena"] = "Escribe primero una contraseña.";

} elseif ($contrasena !== $confirmarContrasena) {

    $erroresRegistro["confirmar_contrasena"] = "Las contraseñas no coinciden.";

}
// ==========================================
// GUARDAR REGISTRO SI TODO ESTÁ CORRECTO
// ==========================================

if (
    $erroresRegistro["usuario"] === "" &&
    $erroresRegistro["correo"] === "" &&
    $erroresRegistro["contrasena"] === ""
    && $erroresRegistro["confirmar_contrasena"] === ""
) {

    try {

        // Comprobar si el correo ya existe
        $verificar = $conexion->prepare(
            "SELECT 1
             FROM public.usuario
             WHERE LOWER(BTRIM(correo)) = LOWER(:correo)
             LIMIT 1"
        );

        $verificar->execute([
            "correo" => $correo
        ]);

        
// Comprobar si el correo ya está registrado
if ($verificar->fetchColumn() !== false) {

    $erroresRegistro["correo"] = "Este correo ya está registrado.";

} else {

    // Generar código aleatorio de seis dígitos
    $codigo = (string) random_int(100000, 999999);

    // Proteger la contraseña y el código mediante hash
    $contrasenaHash = password_hash(
        $contrasena,
        PASSWORD_DEFAULT
    );

    $codigoHash = password_hash(
        $codigo,
        PASSWORD_DEFAULT
    );

    // Guardar temporalmente los datos del registro
    // El código tendrá una duración de 10 minutos
    $guardarPendiente = $conexion->prepare(
        "INSERT INTO public.registro_verificacion
            (
                nombre_completo,
                correo,
                contrasena_hash,
                codigo_hash,
                creado_en,
                vence_en,
                intentos,
                ultimo_envio
            )
         VALUES
            (
                :nombre,
                :correo,
                :contrasena_hash,
                :codigo_hash,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP + INTERVAL '10 minutes',
                0,
                CURRENT_TIMESTAMP
            )

         ON CONFLICT ((LOWER(BTRIM(correo))))
         DO UPDATE SET
            nombre_completo = EXCLUDED.nombre_completo,
            contrasena_hash = EXCLUDED.contrasena_hash,
            codigo_hash = EXCLUDED.codigo_hash,
            creado_en = CURRENT_TIMESTAMP,
            vence_en = CURRENT_TIMESTAMP + INTERVAL '10 minutes',
            intentos = 0,
            ultimo_envio = CURRENT_TIMESTAMP"
    );

    $guardarPendiente->execute([
        "nombre" => $nombreCompleto,
        "correo" => $correo,
        "contrasena_hash" => $contrasenaHash,
        "codigo_hash" => $codigoHash
    ]);

    // Preparar el correo
    $nombreSeguro = htmlspecialchars(
        $nombreCompleto,
        ENT_QUOTES | ENT_SUBSTITUTE,
        "UTF-8"
    );

    $asunto = "Verificación de correo - Sistema IVSS";

    $contenidoCorreo = '
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
    </head>

    <body style="margin:0;padding:25px;background:#f3f5f8;font-family:Arial,sans-serif;">

        <div style="max-width:580px;margin:auto;background:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #dddddd;">

            <div style="background:#123b68;color:#ffffff;padding:25px;text-align:center;">

                <h2 style="margin:0;">IVSS</h2>

                <p style="margin-bottom:0;">
                    Sistema de Mesa de Ayuda
                </p>

            </div>

            <div style="padding:30px;color:#333333;line-height:1.6;">

                <h2>Verificación de correo electrónico</h2>

                <p>Hola, ' . $nombreSeguro . '.</p>

                <p>
                    Hemos recibido una solicitud para crear una cuenta
                    en el Sistema IVSS.
                </p>

                <p>
                    Introduce el siguiente código para completar
                    tu registro:
                </p>

                <div style="text-align:center;margin:30px 0;">

                    <span style="display:inline-block;background:#f0f4f8;color:#123b68;padding:18px 30px;border-radius:8px;font-size:32px;font-weight:bold;letter-spacing:8px;">'
                        . $codigo .
                    '</span>

                </div>

                <p>
                    Este código tiene una duración de 10 minutos
                    y solamente puede utilizarse una vez.
                </p>

                <p>
                    Si no solicitaste crear esta cuenta,
                    puedes ignorar este mensaje.
                </p>

            </div>

            <div style="background:#f3f5f8;padding:18px;text-align:center;font-size:12px;color:#666666;">

                Sistema de Mesa de Ayuda IVSS.
                <br>
                Correo generado automáticamente.

            </div>

        </div>

    </body>
    </html>';

    // Enviar el código utilizando PHPMailer
    $correoEnviado = false;

    try {

        $correoEnviado = CorreoService::enviar(
            $correo,
            $nombreCompleto,
            $asunto,
            $contenidoCorreo
        );

    } catch (Throwable $e) {

        error_log(
            "Error al enviar código de registro: "
            . $e->getMessage()
        );

    }

    // Comprobar si el correo se envió correctamente
    if (!$correoEnviado) {

        // Eliminar el registro pendiente si falla el envío
        $eliminarPendiente = $conexion->prepare(
            "DELETE FROM public.registro_verificacion
             WHERE LOWER(BTRIM(correo)) = LOWER(:correo)"
        );

        $eliminarPendiente->execute([
            "correo" => $correo
        ]);

        unset($_SESSION["registro_verificacion_correo"]);

        $erroresRegistro["correo"] =
            "No se pudo enviar el código de verificación. Inténtalo nuevamente.";

    } else {

        // Guardar en sesión el correo que debe verificarse
        $_SESSION["registro_verificacion_correo"] = $correo;

    

}}}

            // Insertar nuevo usuario
        

     catch (PDOException $e) {

        error_log("Error al registrar usuario: " . $e->getMessage());

        // Error por correo duplicado en PostgreSQL
        if ($e->getCode() === "23505") {

            $erroresRegistro["correo"] = "Este correo ya está registrado.";

        } else {

            $mensajeRegistro = "No se pudo guardar el registro. Inténtalo nuevamente.";
            $tipoMensajeRegistro = "error";

        }

    }

}

}



// ==========================================
// PROCESAR INICIO DE SESIÓN
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["iniciar_sesion"])) {

    // Verificar protección CSRF del inicio de sesión
    $csrfEnviado = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfEnviado) ||
        empty($_SESSION['csrf_autenticacion']) ||
        !hash_equals($_SESSION['csrf_autenticacion'], $csrfEnviado)
    ) {
        http_response_code(403);
        exit('La solicitud no es válida. Recarga la página e inténtalo nuevamente.');
    }

    $erroresLogin = $erroresLoginVacios;
   $correoLocalLogin = isset($_POST["correo_local"]) && is_string($_POST["correo_local"])
    ? trim($_POST["correo_local"])
    : "";

$dominioCorreoLogin = isset($_POST["dominio_correo"]) && is_string($_POST["dominio_correo"])
    ? strtolower(trim($_POST["dominio_correo"]))
    : "";

if (!in_array($dominioCorreoLogin, $dominiosCorreoPermitidos, true)) {
    $dominioCorreoLogin = "";
}

// Construir el correo completo
$correoLogin = $correoLocalLogin . $dominioCorreoLogin;

    $contrasenaLogin = $_POST["contrasena"] ?? "";

    // Validar correo
    if ($correoLocalLogin === "" || $dominioCorreoLogin === "") {

    $erroresLogin["correo"] = "Escribe tu correo electrónico.";

} elseif (strlen($correoLocalLogin) > 64 || !filter_var($correoLogin, FILTER_VALIDATE_EMAIL)) {

    $erroresLogin["correo"] = "El formato del correo no es válido.";

}

    // Validar contraseña
    if ($contrasenaLogin === "") {

        $erroresLogin["contrasena"] = "Escribe tu contraseña.";

    }


    // Consultar solamente si los campos están completos
if (
    $erroresLogin["correo"] === "" &&
    $erroresLogin["contrasena"] === ""
) {

    // Obtener la clave privada del sistema
    $loginRateLimitKey = $_ENV['LOGIN_RATE_LIMIT_KEY'] ?? '';

    // Comprobar que la clave tenga el formato esperado
    if (
        !is_string($loginRateLimitKey) ||
        !preg_match('/^[a-f0-9]{64}$/i', $loginRateLimitKey)
    ) {

        error_log("No está configurada correctamente LOGIN_RATE_LIMIT_KEY.");

        $erroresLogin["contrasena"] =
            "No se pudo validar el acceso. Inténtalo nuevamente.";

    } else {

        // Obtener la IP de la conexión
        $ipCliente = $_SERVER['REMOTE_ADDR'] ?? 'desconocida';

        if (!is_string($ipCliente)) {
            $ipCliente = 'desconocida';
        }

        // Normalizar el correo
        $correoNormalizado = strtolower(trim($correoLogin));

        // Generar identificador protegido con HMAC
        $identificadorHash = hash_hmac(
            'sha256',
            $correoNormalizado . '|' . $ipCliente,
            $loginRateLimitKey
        );

        try {

            // 1. Comprobar si existe un bloqueo activo
            $consultaBloqueo = $conexion->prepare(
                "SELECT
                    CASE
                        WHEN bloqueado_hasta > CURRENT_TIMESTAMP
                        THEN 1
                        ELSE 0
                    END AS esta_bloqueado,

                    CASE
                        WHEN bloqueado_hasta > CURRENT_TIMESTAMP
                        THEN GREATEST(
                            1,
                            CEIL(
                                EXTRACT(
                                    EPOCH FROM (
                                        bloqueado_hasta - CURRENT_TIMESTAMP
                                    )
                                ) / 60
                            )::integer
                        )
                        ELSE 0
                    END AS minutos_restantes
                    ,
EXTRACT(EPOCH FROM bloqueado_hasta)::bigint
AS bloqueo_hasta_epoch

                 FROM public.intentos_inicio_sesion
                 WHERE identificador_hash = :identificador_hash"
            );

            $consultaBloqueo->execute([
                ':identificador_hash' => $identificadorHash
            ]);

            $estadoBloqueo = $consultaBloqueo->fetch(PDO::FETCH_ASSOC);

            // Conservar el vencimiento real del bloqueo
if (
    $estadoBloqueo &&
    (int)$estadoBloqueo['esta_bloqueado'] === 1
) {

    $_SESSION['login_bloqueo_hasta'] =
        (int)$estadoBloqueo['bloqueo_hasta_epoch'];

    $_SESSION['login_bloqueo_correo'] = $correoLogin;

} else {

    unset(
        $_SESSION['login_bloqueo_hasta'],
        $_SESSION['login_bloqueo_correo']
    );

}

            // Si existe un bloqueo, impedir el inicio de sesión
            if (
                $estadoBloqueo &&
                (int)$estadoBloqueo['esta_bloqueado'] === 1
            ) {

                $minutosRestantes = max(
                    1,
                    (int)$estadoBloqueo['minutos_restantes']
                );

                $erroresLogin["contrasena"] =
                    "Has superado los 5 intentos permitidos. "
                    . "Inténtalo nuevamente dentro de aproximadamente "
                    . $minutosRestantes
                    . " minutos.";

            } else {

                // 2. Buscar al usuario
                $consulta = $conexion->prepare(
                    "SELECT
                        id_usuario,
                        \"nombre_Completo\",
                        correo,
                        contrasena,
                        rol,

                        CASE
                            WHEN activo IS TRUE THEN 1
                            ELSE 0
                        END AS activo

                     FROM public.usuario
                     WHERE correo = :correo"
                );

                $consulta->execute([
                    "correo" => $correoLogin
                ]);

                $usuario = $consulta->fetch(PDO::FETCH_ASSOC);

                // 3. Comprobar si las credenciales son incorrectas
                if (
                    !$usuario ||
                    !password_verify(
                        $contrasenaLogin,
                        $usuario["contrasena"]
                    )
                ) {

                    // Registrar un intento fallido
                    $registrarIntento = $conexion->prepare(
                        "INSERT INTO public.intentos_inicio_sesion
                        (
                            identificador_hash,
                            intentos,
                            ventana_inicio,
                            bloqueado_hasta,
                            actualizado_en
                        )
                        VALUES
                        (
                            :identificador_hash,
                            1,
                            CURRENT_TIMESTAMP,
                            NULL,
                            CURRENT_TIMESTAMP
                        )

                        ON CONFLICT (identificador_hash)
                        DO UPDATE SET

                            intentos = CASE
                                WHEN
                                    public.intentos_inicio_sesion.ventana_inicio
                                    <= CURRENT_TIMESTAMP - INTERVAL '15 minutes'

                                    OR (
                                        public.intentos_inicio_sesion.bloqueado_hasta
                                        IS NOT NULL

                                        AND public.intentos_inicio_sesion.bloqueado_hasta
                                        <= CURRENT_TIMESTAMP
                                    )

                                THEN 1

                                ELSE LEAST(
                                    public.intentos_inicio_sesion.intentos + 1,
                                    5
                                )
                            END,

                            ventana_inicio = CASE
                                WHEN
                                    public.intentos_inicio_sesion.ventana_inicio
                                    <= CURRENT_TIMESTAMP - INTERVAL '15 minutes'

                                    OR (
                                        public.intentos_inicio_sesion.bloqueado_hasta
                                        IS NOT NULL

                                        AND public.intentos_inicio_sesion.bloqueado_hasta
                                        <= CURRENT_TIMESTAMP
                                    )

                                THEN CURRENT_TIMESTAMP

                                ELSE public.intentos_inicio_sesion.ventana_inicio
                            END,

                            bloqueado_hasta = CASE
                                WHEN
                                    public.intentos_inicio_sesion.ventana_inicio
                                    <= CURRENT_TIMESTAMP - INTERVAL '15 minutes'

                                    OR (
                                        public.intentos_inicio_sesion.bloqueado_hasta
                                        IS NOT NULL

                                        AND public.intentos_inicio_sesion.bloqueado_hasta
                                        <= CURRENT_TIMESTAMP
                                    )

                                THEN NULL

                                WHEN public.intentos_inicio_sesion.intentos >= 4

                                THEN CURRENT_TIMESTAMP + INTERVAL '15 minutes'

                                ELSE public.intentos_inicio_sesion.bloqueado_hasta
                            END,

                            actualizado_en = CURRENT_TIMESTAMP

                        RETURNING
                            intentos,

EXTRACT(EPOCH FROM bloqueado_hasta)::bigint
AS bloqueo_hasta_epoch,

                            CASE
                                WHEN bloqueado_hasta > CURRENT_TIMESTAMP
                                THEN 1
                                ELSE 0
                            END AS esta_bloqueado,

                            CASE
                                WHEN bloqueado_hasta > CURRENT_TIMESTAMP
                                THEN GREATEST(
                                    1,
                                    CEIL(
                                        EXTRACT(
                                            EPOCH FROM (
                                                bloqueado_hasta - CURRENT_TIMESTAMP
                                            )
                                        ) / 60
                                    )::integer
                                )
                                ELSE 0
                            END AS minutos_restantes"
                    );

                    $registrarIntento->execute([
                        ':identificador_hash' => $identificadorHash
                    ]);

                    $resultadoIntento = $registrarIntento->fetch(
                        PDO::FETCH_ASSOC
                    );

                    // Guardar el vencimiento cuando se active el bloqueo
if (
    $resultadoIntento &&
    (int)$resultadoIntento['esta_bloqueado'] === 1
) {

    $_SESSION['login_bloqueo_hasta'] =
        (int)$resultadoIntento['bloqueo_hasta_epoch'];

    $_SESSION['login_bloqueo_correo'] = $correoLogin;

} else {

    unset(
        $_SESSION['login_bloqueo_hasta'],
        $_SESSION['login_bloqueo_correo']
    );

}

                    // Comprobar si se alcanzó el límite
                    if (
                        $resultadoIntento &&
                        (int)$resultadoIntento['esta_bloqueado'] === 1
                    ) {

                        $minutosRestantes = max(
                            1,
                            (int)$resultadoIntento['minutos_restantes']
                        );

                        $erroresLogin["contrasena"] =
                            "Has superado los 5 intentos permitidos. "
                            . "Tu acceso está bloqueado durante aproximadamente "
                            . $minutosRestantes
                            . " minutos.";

                    } else {

    // Obtener la cantidad de intentos realizados
    $intentosRealizados = (int)(
        $resultadoIntento['intentos'] ?? 1
    );

    // Calcular los intentos restantes
    $intentosRestantes = max(
        0,
        5 - $intentosRealizados
    );

    // Mostrar un mensaje general para no revelar
    // si el correo está registrado o no
    $erroresLogin["contrasena"] =
        "El correo o la contraseña son incorrectos. "
        . "Te quedan "
        . $intentosRestantes
        . (
            $intentosRestantes === 1
                ? " intento."
                : " intentos."
        );

}

                } elseif ((int)$usuario["activo"] !== 1) {

                    $erroresLogin["correo"] =
                        "Esta cuenta está desactivada. Contacta con un administrador.";

                } elseif (
                    !in_array(
                        $usuario["rol"],
                        ["solicitante", "administrador", "tecnico"],
                        true
                    )
                ) {

                    $erroresLogin["correo"] =
                        "La cuenta no tiene un rol válido. Contacta al administrador.";

                } else {

                    // 4. Eliminar el contador cuando el acceso es correcto
                    $eliminarIntentos = $conexion->prepare(
                        "DELETE FROM public.intentos_inicio_sesion
                         WHERE identificador_hash = :identificador_hash"
                    );

                    $eliminarIntentos->execute([
                        ':identificador_hash' => $identificadorHash
                    ]);

// Eliminar los datos temporales del bloqueo
unset(
    $_SESSION['login_bloqueo_hasta'],
    $_SESSION['login_bloqueo_correo']
);

                    // Inicio de sesión exitoso:
                    // regenerar ID de sesión por seguridad
                    session_regenerate_id(true);

                    // Guardar las variables de sesión necesarias
                    $_SESSION["id_usuario"] = $usuario["id_usuario"];
                    $_SESSION["correo"] = $usuario["correo"];
                    $_SESSION["usuario"] = $usuario["nombre_Completo"];
                    $_SESSION["rol"] = $usuario["rol"];

                    // Redirigir a la página principal
                    header("Location: pagina_principal.php");
                    exit;
                }
            }

        } catch (Throwable $e) {

            // Registrar los detalles técnicos
            error_log(
                "Error en el control de intentos de inicio de sesión: "
                . $e->getMessage()
            );

            // No permitir acceso cuando falla el control de seguridad
            $erroresLogin["contrasena"] =
                "No se pudo validar el inicio de sesión. "
                . "Inténtalo nuevamente.";
        }
    }
}

    }


if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["registrar"])) {
    $_SESSION["errores_registro"] = $erroresRegistro;
    $_SESSION["valores_registro"] = [
        "nombre_completo" => $nombreCompleto,
        "correo" => $correo
    ];

    if ($mensajeRegistro !== "") {
        $_SESSION["mensaje_registro"] = $mensajeRegistro;
        $_SESSION["tipo_mensaje_registro"] = $tipoMensajeRegistro;
    }

    header("Location: index.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["iniciar_sesion"])) {
    $_SESSION["errores_login"] = $erroresLogin;
    $_SESSION["valores_login"] = [
        "correo" => $correoLogin
    ];

    header("Location: index.php?form=login");
    exit;
}

$mostrarFormularioLogin = (
    ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["iniciar_sesion"])) ||
    (isset($_GET["form"]) && $_GET["form"] === "login")
);

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="estilos/style.css">


<style>

/* ======================================
   MODAL DE VERIFICACIÓN DE CORREO
====================================== */


.modal-verificacion-registro {
    position: fixed;

    top: 50%;
    left: 50%;

    right: auto;
    bottom: auto;

    transform: translate(-50%, -50%);

    margin: 0;

    width: min(92vw, 460px);
    max-width: 460px;

    max-height: calc(100vh - 32px);
    overflow-y: auto;

    padding: 0;

    border: 1px solid #d8e1ec;
    border-radius: 14px;

    background: #ffffff;
    color: #243449;

    box-shadow: 0 15px 45px rgba(0, 0, 0, 0.20);

    box-sizing: border-box;
}


.modal-verificacion-registro::backdrop {
    background: rgba(10, 25, 45, 0.65);
    backdrop-filter: blur(3px);
}

.contenido-modal-verificacion {
    padding: 32px;
    font-family: 'Montserrat', sans-serif;
}

.encabezado-modal-verificacion {
    text-align: center;
    margin-bottom: 25px;
}

.encabezado-modal-verificacion h2 {
    color: #123b68;
    margin-bottom: 12px;
}

.encabezado-modal-verificacion p {
    color: #526174;
    font-size: 14px;
    line-height: 1.6;
}

.correo-modal-verificacion {
    color: #123b68;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.campo-codigo-verificacion {
    margin-bottom: 20px;
}

.campo-codigo-verificacion label {
    display: block;
    margin-bottom: 10px;
    font-size: 14px;
    font-weight: 600;
    color: #243449;
}

.campo-codigo-verificacion input {
    width: 100%;
    padding: 15px;
    border: 2px solid #315e8b;
    border-radius: 7px;
    font-family: inherit;
    font-size: 22px;
    letter-spacing: 8px;
    text-align: center;
    color: #123b68;
    background: #ffffff;
}

.campo-codigo-verificacion input:focus-visible {
    outline: 2px solid #123b68;
    outline-offset: 3px;
}

.ayuda-codigo-verificacion {
    display: block;
    margin-top: 10px;
    color: #687586;
    font-size: 12px;
    line-height: 1.5;
}

.boton-verificar-registro {
    width: 100%;
    padding: 14px;
    border: none;
    border-radius: 7px;
    background: #123b68;
    color: #ffffff;
    font-family: inherit;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
}

.boton-verificar-registro:hover {
    background: #0d2c50;
}

.mensaje-verificacion-registro {
    min-height: 20px;
    margin-top: 14px;
    font-size: 13px;
    color: #b42318;
    text-align: center;
}

@media (max-width: 480px) {

    .contenido-modal-verificacion {
        padding: 25px 20px;
    }

    .campo-codigo-verificacion input {
        font-size: 19px;
        letter-spacing: 6px;
    }

}


/* ======================================
   BOTÓN DE REENVÍO DE CÓDIGO
====================================== */

.boton-reenviar-registro {
    display: block;
    width: 100%;
    margin-top: 14px;
    padding: 10px;
    border: none;
    background: transparent;
    color: #244A73;
    font-family: 'Montserrat', sans-serif;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
}

.boton-reenviar-registro:hover:not(:disabled) {
    text-decoration: underline;
}

.boton-reenviar-registro:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.estado-reenvio-registro {
    min-height: 18px;
    margin-top: 5px;
    color: #526174;
    font-size: 12px;
    line-height: 1.5;
    text-align: center;
}


</style>


    <title>Reportes del IVSS</title>
     <link rel="icon" type="image/png" href="imagenes/logo.png">
<!-- Biblioteca SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>

<body>

    <!-- ==================================
         FORMULARIO DE REGISTRO
    =================================== -->

    <div class="container-form register <?= $mostrarFormularioLogin ? 'hide' : '' ?>">
        <div class="information">

            <div class="info-childs">

            <img
    src="imagenes/logo.png"
    alt="Logo del IVSS"
    class="logo-bienvenida"
>

                <h2>Bienvenidos</h2>

                <p>
                    <strong>
                        Para unirte a nuestra comunidad por favor inicia sesión con tus datos
                    </strong>
                </p>

                <input type="button" value="Iniciar sesión" id="show-login">

            </div>

        </div>

        <div class="form-information">

            <div class="form-information-childs">

                <h2>Crear una cuenta</h2>

                <div class="icons">
                </div>

                <p><strong>Usa tu email para registrarte</strong></p>

                <!-- Mensaje del registro -->
                <?php if ($mensajeLogin !== ""): ?>
        <p class="form-message error" role="alert">
            <?= htmlspecialchars($mensajeLogin, ENT_QUOTES, "UTF-8") ?>
        </p>
    <?php endif; ?>

                <form class="form" method="POST" action="index.php" novalidate id="formRegistro">

<input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars(
        $_SESSION['csrf_autenticacion'],
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
>

                    <div class="campo">

                        <h4>Usuario:</h4>

                        <label>
                            



                            <img src="imagenes/usuario.png" alt="" aria-hidden="true">

                            <input
                                type="text"
                                id="nombreCompleto"
                                name="nombre_completo"
                                placeholder="Ingrese su Nombre Completo"
                                maxlength="100"
                                required
                                minlength="2"
                                pattern="[\p{L}\p{M} .'-]{2,100}"
                                value="<?= htmlspecialchars($nombreCompleto, ENT_QUOTES, "UTF-8") ?>"
                            >

                        </label>
                        <small
                             id="errorNombre"
                             class="error-campo <?= $erroresRegistro["usuario"] !== "" ? "visible" : "" ?>"
                              role="status"
                                aria-live="polite">

                                <?= htmlspecialchars(
                                    $erroresRegistro["usuario"] !== ""
                                         ? $erroresRegistro["usuario"]
                                        : "Escribe tu nombre completo.",
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>

                            </small>

                    </div>

                    <div class="campo">

                        <h4>Correo:</h4>

                       

                            <div class="correo-control">

    <img src="imagenes/email.png" alt="" aria-hidden="true">

    <input
        type="text"
        id="correoRegistro"
        name="correo_local"
        class="correo-local"
        placeholder="Ingrese su correo"
        maxlength="64"
        pattern="[A-Za-z0-9.!#$%&'*+/=?^_`{|}~-]+"
        autocomplete="username"
        aria-label="Nombre del correo electrónico"
        required
        value="<?= htmlspecialchars($correoRegistroLocal, ENT_QUOTES, "UTF-8") ?>"
    >

    <select
        id="dominioCorreoRegistro"
        name="dominio_correo"
        class="dominio-correo"
        aria-label="Dominio del correo"
    >

        <option value="@gmail.com" <?= $dominioRegistro === "@gmail.com" ? "selected" : "" ?>>
            @gmail.com
        </option>

        <option value="@hotmail.com" <?= $dominioRegistro === "@hotmail.com" ? "selected" : "" ?>>
            @hotmail.com
        </option>

    </select>

</div>

                        

                        <!-- Aquí aparecerá el mensaje de validación -->
                        <span
                            id="mensajeCorreo"
                            class="mensaje-correo <?= $erroresRegistro["correo"] !== "" ? "visible error" : "" ?>"
                            role="status"
                            aria-live="polite">

                            <?= htmlspecialchars(
                                $erroresRegistro["correo"],
                                ENT_QUOTES,
                                "UTF-8"
                            ) ?>

                        </span>

                    </div>

                    <div class="campo">

                        <h4>Contraseña:</h4>
                            <div class="password-control">
                        <label>

                            <img src="imagenes/candado.png" alt="" aria-hidden="true">

                            <input
                                type="password"
                                name="contrasena"
                                placeholder="Ingrese su contraseña"
                                id="contrasenaRegistro"
                                minlength="8"
                                pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s]).{8,}"
                                required
                            >
                        </label>
                        

<button
    type="button"
    class="toggle-password"
    data-target="contrasenaRegistro"
    aria-label="Mostrar contraseña"
    aria-pressed="false"
>
    <svg class="icon-eye" viewBox="0 0 24 24"
         fill="none" stroke="currentColor"
         stroke-width="2"
         stroke-linecap="round"
         stroke-linejoin="round"
         aria-hidden="true">

        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
        <circle cx="12" cy="12" r="3"/>

    </svg>

    <svg class="icon-eye-off" viewBox="0 0 24 24"
         fill="none" stroke="currentColor"
         stroke-width="2"
         stroke-linecap="round"
         stroke-linejoin="round"
         aria-hidden="true">

        <path d="m3 3 18 18"/>
        <path d="M10.58 10.58a2 2 0 0 0 2.83 2.83"/>
        <path d="M9.88 5.2A10.8 10.8 0 0 1 12 5c6.2 0 9.5 7 9.5 7a16 16 0 0 1-4.1 4.8"/>
        <path d="M6.6 6.6A16 16 0 0 0 2.5 12s3.3 7 9.5 7a10.8 10.8 0 0 0 2.1-.2"/>

    </svg>
</button>
</div>

         <small id="errorContrasena" class="error-campo requisitos-contrasena">
             <span id="reqLongitud">8 caracteres mínimo</span>
            
            <span id="reqMayuscula">Una mayúscula</span>
            
            <span id="reqMinuscula">Una minúscula</span>
                   
            <span id="reqNumero">Un número</span>
           
             <span id="reqSimbolo">Un símbolo especial</span>
        </small>

        <small
    id="errorContrasenaServidor"
    class="error-campo <?= $erroresRegistro["contrasena"] !== "" ? "visible" : "" ?>"
    role="alert">

    <?= htmlspecialchars(
        $erroresRegistro["contrasena"],
        ENT_QUOTES,
        "UTF-8"
    ) ?>

</small>

                       

                    </div>

<div class="campo">

    <h4>Confirmar contraseña:</h4>

    <label>
        <img src="imagenes/candado.png" alt="" aria-hidden="true">

        <input
            type="password"
            id="confirmarContrasenaRegistro"
            name="confirmar_contrasena"
            placeholder="Repita su contraseña"
            autocomplete="new-password"
            required
        >
    </label>

   <small
    id="errorConfirmarContrasena"
    class="error-campo <?= $erroresRegistro["confirmar_contrasena"] !== "" ? "visible" : "" ?>"
    role="status"
    aria-live="polite">

    <?= htmlspecialchars(
        $erroresRegistro["confirmar_contrasena"] !== ""
            ? $erroresRegistro["confirmar_contrasena"]
            : "Las contraseñas no coinciden.",
        ENT_QUOTES,
        "UTF-8"
    ) ?>

</small>

</div>

                    <input type="submit" name="registrar" value="Registrar">

                </form>

            </div>

        </div>

    </div>


    <!-- ==================================
         FORMULARIO DE INICIO DE SESIÓN
    =================================== -->
    <div class="container-form login <?= $mostrarFormularioLogin ? '' : 'hide' ?>">

        <div class="information">

            <div class="info-childs">

                        <img
    src="imagenes/logo.png"
    alt="Logo del IVSS"
    class="logo-bienvenida"
>

                <h2>¡Bienvenido!</h2>

                <p>
                    <strong>
                        Si aun no tienes una cuenta por favor registrese aqui
                    </strong>
                </p>

                <input type="button" value="Registrarse" id="show-register">

            </div>

        </div>

        <div class="form-information">

            <div class="form-information-childs">

                <h2>Inicio de sesión</h2>

                <div class="icons">
                </div>

                <p><strong>Entra con tu cuenta</strong></p>

                <p
                    class="form-message <?= $tipoMensajeRegistro === "success" ? "visible success" : "" ?>"
                    role="status"
                    aria-live="polite">

                    <?= $tipoMensajeRegistro === "success"
                        ? htmlspecialchars($mensajeRegistro, ENT_QUOTES, "UTF-8")
                        : "" ?>

                </p>

                <?php if ($mensajeLogin !== ""): ?>

                    <p class="form-message error" role="alert">
                        <?= htmlspecialchars($mensajeLogin, ENT_QUOTES, "UTF-8") ?>
                    </p>

                <?php endif; ?>

                <form class="form" method="POST" action="index.php" novalidate>

                <input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars(
        $_SESSION['csrf_autenticacion'],
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
>

                    <div class="campo">

                        <h4>Correo:</h4>

                       

                            <div class="correo-control">

    <img src="imagenes/email.png" alt="" aria-hidden="true">

    <input
        type="text"
        id="correoLogin"
        name="correo_local"
        class="correo-local"
        placeholder="Ingrese su correo"
        maxlength="64"
        pattern="[A-Za-z0-9.!#$%&'*+/=?^_`{|}~-]+"
        autocomplete="username"
        aria-label="Nombre del correo electrónico"
        required
        value="<?= htmlspecialchars($correoLoginLocal, ENT_QUOTES, "UTF-8") ?>"
    >

    <select
        id="dominioCorreoLogin"
        name="dominio_correo"
        class="dominio-correo"
        aria-label="Dominio del correo"
    >

        <option value="@gmail.com" <?= $dominioLogin === "@gmail.com" ? "selected" : "" ?>>
            @gmail.com
        </option>

        <option value="@hotmail.com" <?= $dominioLogin === "@hotmail.com" ? "selected" : "" ?>>
            @hotmail.com
        </option>

    </select>

</div>

                        
         <small
    id="errorCorreoLogin"
    class="error-campo <?= $erroresLogin["correo"] !== "" ? "visible" : "" ?>"
    role="status"
    aria-live="polite">

    <?= htmlspecialchars(
        $erroresLogin["correo"] !== ""
            ? $erroresLogin["correo"]
            : "Escribe tu correo electrónico.",
        ENT_QUOTES,
        "UTF-8"
    ) ?>

</small>

                    </div>

                    <div class="campo">

                        <h4>Contraseña:</h4>
                        <div class="password-control">

                        <label>

                            <img src="imagenes/candado.png" alt="" aria-hidden="true">

                            <input
                            type="password"
                            name="contrasena"
                            id="contrasena"
                            minlength="8"
                            pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s]).{8,}"
                            title="La contraseña debe tener mínimo 8 caracteres, una mayúscula, una minúscula, un número y un símbolo."
                            placeholder="Ingrese una contraseña"
                            required>


                        </label>
                        

                        <button
    type="button"
    class="toggle-password"
    data-target="contrasena"
    aria-label="Mostrar contraseña"
    aria-pressed="false"
>
    <svg class="icon-eye" viewBox="0 0 24 24"
         fill="none" stroke="currentColor"
         stroke-width="2"
         stroke-linecap="round"
         stroke-linejoin="round"
         aria-hidden="true">

        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
        <circle cx="12" cy="12" r="3"/>

    </svg>

    <svg class="icon-eye-off" viewBox="0 0 24 24"
         fill="none" stroke="currentColor"
         stroke-width="2"
         stroke-linecap="round"
         stroke-linejoin="round"
         aria-hidden="true">

        <path d="m3 3 18 18"/>
        <path d="M10.58 10.58a2 2 0 0 0 2.83 2.83"/>
        <path d="M9.88 5.2A10.8 10.8 0 0 1 12 5c6.2 0 9.5 7 9.5 7a16 16 0 0 1-4.1 4.8"/>
        <path d="M6.6 6.6A16 16 0 0 0 2.5 12s3.3 7 9.5 7a10.8 10.8 0 0 0 2.1-.2"/>

    </svg>
</button>
</div>

    <small
    id="errorContrasenaLogin"
    class="error-campo <?= $erroresLogin["contrasena"] !== "" ? "visible" : "" ?>"
    role="status"
    aria-live="polite">

    <?= htmlspecialchars(
        $erroresLogin["contrasena"] !== ""
            ? $erroresLogin["contrasena"]
            : "Escribe tu contraseña.",
        ENT_QUOTES,
        "UTF-8"
    ) ?>

</small>

<div
    id="temporizador-bloqueo-login"
    hidden
    data-bloqueo-hasta="<?= (int)$loginBloqueoHasta ?>"
    data-correo-bloqueado="<?= htmlspecialchars(
    strtolower(trim($correoLogin)),
    ENT_QUOTES,
    'UTF-8'
) ?>"
    role="group"
    aria-label="Temporizador de bloqueo"
    style="
        margin-top: 12px;
        padding: 12px;
        border-radius: 8px;
        background: #fff1f0;
        color: #b42318;
        text-align: center;
        font-size: 13px;
    ">

    <span id="mensaje-bloqueo-login">
        Tiempo restante de bloqueo:
    </span>

    <strong
        id="tiempo-restante-login"
        style="
            display: block;
            font-size: 28px;
            margin-top: 5px;
            font-weight: 700;
        ">
        15:00
    </strong>

</div>

                    </div>


<button
    type="button"
    id="abrir-modal-recuperacion"
    class="enlace-recuperacion"
    aria-haspopup="dialog"
    aria-controls="modal-recuperacion"
    aria-expanded="false"
>
    ¿Olvidaste tu contraseña?
</button>


                    <input
                        type="submit"
                        name="iniciar_sesion"
                        value="Entrar"
                    >

                </form>

            </div>

        </div>

    </div>


<!-- =====================================
     MODAL DE VERIFICACIÓN DE REGISTRO
===================================== -->

<dialog
    id="modal-verificacion-registro"
    class="modal-verificacion-registro"
    aria-labelledby="titulo-verificacion-registro"
    aria-describedby="descripcion-verificacion-registro"
>

    <div class="contenido-modal-verificacion">

        <div class="encabezado-modal-verificacion">

            <h2 id="titulo-verificacion-registro">
                Verifica tu correo electrónico
            </h2>

            <p id="descripcion-verificacion-registro">

                Hemos enviado un código de seis dígitos a:

            </p>

            <p class="correo-modal-verificacion">

                <?= htmlspecialchars(
                    $correoPendienteVerificacion,
                    ENT_QUOTES,
                    "UTF-8"
                ) ?>

            </p>

            <p>
                Introduce el código para completar la creación de tu cuenta.
            </p>

        </div>

        <form
            id="form-verificacion-registro"
            action="verificar_registro.php"
            method="POST"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    $_SESSION['csrf_verificar_registro'],
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

            <div class="campo-codigo-verificacion">

                <label for="codigo-verificacion">

                    Código de verificación

                </label>

                <input
                    type="text"
                    id="codigo-verificacion"
                    name="codigo"
                    placeholder="000000"
                    maxlength="6"
                    minlength="6"
                    pattern="[0-9]{6}"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    required
                >

                <small class="ayuda-codigo-verificacion">

                    El código tiene una duración de 10 minutos.

                </small>

            </div>

            <p
                id="mensaje-verificacion-registro"
                class="mensaje-verificacion-registro"
                role="alert"
                aria-live="polite"
            ></p>

            <button
                type="submit"
                id="boton-verificar-registro"
                class="boton-verificar-registro"
            >

                Verificar y crear cuenta

            </button>

            <button
    type="button"
    id="reenviar-codigo-registro"
    class="boton-reenviar-registro"
>
    Reenviar código
</button>

<p
    id="estado-reenvio-registro"
    class="estado-reenvio-registro"
    role="status"
    aria-live="polite"
></p>

        </form>

    </div>

</dialog>


<!-- =====================================
     MODAL DE RECUPERACIÓN DE CONTRASEÑA
===================================== -->

<dialog
    id="modal-recuperacion"
    class="modal-recuperacion"
    aria-labelledby="titulo-modal-recuperacion"
>
    <div class="contenido-modal-recuperacion">

        <div class="encabezado-modal-recuperacion">

            <div>
                <h2 id="titulo-modal-recuperacion">
                    Recuperar contraseña
                </h2>

                <p>
                    Introduce el correo electrónico asociado a tu cuenta.
                    Te enviaremos un enlace para restablecer tu contraseña.
                </p>
            </div>

            <button
                type="button"
                id="cerrar-modal-recuperacion"
                class="cerrar-modal-recuperacion"
                aria-label="Cerrar ventana"
            >
                &times;
            </button>

        </div>

        <form
            id="form-recuperacion"
            action="recuperar_contrasena.php"
            method="POST"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_recuperacion'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <div class="campo-recuperacion">

                <label for="correo-local-recuperacion">
                    Correo electrónico
                </label>

                <div class="correo-control-recuperacion">

                    <input
                        type="text"
                        id="correo-local-recuperacion"
                        name="correo_local"
                        placeholder="Ingrese su correo"
                        maxlength="64"
                        pattern="[A-Za-z0-9.!#$%&'*+/=?^_`{|}~-]+"
                        autocomplete="email"
                        required
                    >

                    <select
                        id="dominio-correo-recuperacion"
                        name="dominio_correo"
                        aria-label="Dominio del correo"
                        required
                    >
                        <option value="@gmail.com">@gmail.com</option>
                        <option value="@hotmail.com">@hotmail.com</option>
                    </select>

                </div>

            </div>

            <p class="ayuda-modal-recuperacion">
                El enlace tendrá una validez de 30 minutos y solamente
                podrá utilizarse una vez.
            </p>

            <p
                id="mensaje-modal-recuperacion"
                class="mensaje-modal-recuperacion"
                role="status"
                aria-live="polite"
            ></p>

            <div class="acciones-modal-recuperacion">

                <button type="submit" id="enviar-recuperacion">
                    Enviar enlace de recuperación
                </button>

                <button
                    type="button"
                    id="cancelar-recuperacion"
                >
                    Cancelar
                </button>

            </div>

        </form>

    </div>
</dialog>


    <script src="js/script.js"></script>

    <script>

// Abrir automáticamente el modal cuando exista
// un registro pendiente de verificación.

document.addEventListener("DOMContentLoaded", function () {

    const modalVerificacion = document.getElementById(
        "modal-verificacion-registro"
    );

    const mostrarModal = <?= $mostrarModalVerificacion ? 'true' : 'false' ?>;

    if (modalVerificacion && mostrarModal) {

        modalVerificacion.showModal();

    }

    // Evitar que se cierre accidentalmente con la tecla Escape
    if (modalVerificacion) {

        modalVerificacion.addEventListener("cancel", function (evento) {

            evento.preventDefault();

        });

    }

});


// ============================================
// VERIFICACIÓN DEL REGISTRO MEDIANTE AJAX
// ============================================

document.addEventListener("DOMContentLoaded", function () {

    const formulario = document.getElementById(
        "form-verificacion-registro"
    );

    const campoCodigo = document.getElementById(
        "codigo-verificacion"
    );

    const botonVerificar = document.getElementById(
        "boton-verificar-registro"
    );

    const mensaje = document.getElementById(
        "mensaje-verificacion-registro"
    );

    // Comprobar que los elementos existan
    if (
        !formulario ||
        !campoCodigo ||
        !botonVerificar ||
        !mensaje
    ) {
        return;
    }

    // Permitir únicamente números y máximo seis dígitos
    campoCodigo.addEventListener("input", function () {

        campoCodigo.value = campoCodigo.value
            .replace(/\D/g, "")
            .slice(0, 6);

        mensaje.textContent = "";

    });

    // Procesar el formulario sin recargar la página
    formulario.addEventListener("submit", async function (evento) {

        evento.preventDefault();

        const codigo = campoCodigo.value.trim();

        // Validar el código antes de enviarlo
        if (!/^[0-9]{6}$/.test(codigo)) {

            mensaje.textContent =
                "Introduce los seis dígitos del código.";

            campoCodigo.focus();

            return;
        }

        // Preparar botón
        mensaje.textContent = "";

        botonVerificar.disabled = true;

        botonVerificar.textContent = "Verificando...";

        try {

            // Enviar los datos al servidor
            const respuesta = await fetch(
                formulario.action,
                {
                    method: "POST",

                    headers: {
                        "Accept": "application/json"
                    },

                    body: new FormData(formulario),

                    credentials: "same-origin"
                }
            );

            // Leer respuesta JSON
            const resultado = await respuesta.json();

            // Comprobar resultado del servidor
            if (!respuesta.ok || !resultado.ok) {

                mensaje.textContent =
                    resultado.mensaje ||
                    "No se pudo verificar el código.";

                // Mostrar los intentos restantes
                if (
                    Number.isInteger(resultado.intentos_restantes)
                ) {

                    mensaje.textContent +=
                        " Intentos restantes: " +
                        resultado.intentos_restantes + ".";

                }

                campoCodigo.value = "";

                campoCodigo.focus();

                return;
            }

            // Cerrar el modal de verificación antes de mostrar SweetAlert2

const modalVerificacion = document.getElementById(
    "modal-verificacion-registro"
);

if (modalVerificacion && modalVerificacion.open) {

    modalVerificacion.close();

}

            // Mostrar confirmación de registro exitoso
            if (typeof Swal !== "undefined") {

                await Swal.fire({

                    icon: "success",

                    title: "¡Cuenta creada!",

                    text: resultado.mensaje,

                    confirmButtonText: "Ir al inicio de sesión",

                    confirmButtonColor: "#123b68",

                    allowOutsideClick: false,

                    allowEscapeKey: false

                });

            } else {

                // Alternativa si SweetAlert2 no está disponible
                alert(resultado.mensaje);

            }

            // Redirigir al inicio de sesión
            window.location.href =
                resultado.redirect || "index.php?form=login";

        } catch (error) {

            console.error(
                "Error al verificar el registro:",
                error
            );

            mensaje.textContent =
                "No se pudo conectar con el servidor. Inténtalo nuevamente.";

        } finally {

            botonVerificar.disabled = false;

            botonVerificar.textContent =
                "Verificar y crear cuenta";

        }

    });

});


// ============================================
// REENVÍO DEL CÓDIGO DE VERIFICACIÓN
// ============================================

document.addEventListener("DOMContentLoaded", function () {

    const botonReenviar = document.getElementById(
        "reenviar-codigo-registro"
    );

    const formulario = document.getElementById(
        "form-verificacion-registro"
    );

    const estadoReenvio = document.getElementById(
        "estado-reenvio-registro"
    );

    const modal = document.getElementById(
        "modal-verificacion-registro"
    );

    if (
        !botonReenviar ||
        !formulario ||
        !estadoReenvio
    ) {
        return;
    }

    let temporizadorReenvio = null;

    // Controlar el tiempo de espera
    function iniciarTemporizador(segundos) {

        if (temporizadorReenvio !== null) {

            clearInterval(temporizadorReenvio);

        }

        let restantes = Math.max(
            0,
            Number(segundos) || 0
        );

        botonReenviar.disabled = restantes > 0;

        function actualizarTiempo() {

            if (restantes <= 0) {

                clearInterval(temporizadorReenvio);

                temporizadorReenvio = null;

                botonReenviar.disabled = false;

                estadoReenvio.textContent =
                    "Ya puedes solicitar otro código.";

                return;
            }

            botonReenviar.disabled = true;

            estadoReenvio.textContent =
                "Podrás solicitar otro código en " +
                restantes +
                " segundos.";

            restantes--;

        }

        actualizarTiempo();

        if (restantes >= 0 && botonReenviar.disabled) {

            temporizadorReenvio = setInterval(
                actualizarTiempo,
                1000
            );

        }

    }

    // Aplicar espera inicial cuando se abre el modal
    if (modal && modal.open) {

        iniciarTemporizador(60);

    }

    // Solicitar un código nuevo
    botonReenviar.addEventListener("click", async function () {

        const csrf = formulario.querySelector(
            'input[name="csrf_token"]'
        );

        if (!csrf || !csrf.value) {

            estadoReenvio.textContent =
                "No se pudo validar la solicitud. Recarga la página.";

            return;

        }

        botonReenviar.disabled = true;

        estadoReenvio.textContent =
            "Enviando nuevo código...";

        try {

            const datos = new FormData();

            datos.append(
                "csrf_token",
                csrf.value
            );

            const respuesta = await fetch(
                "reenviar_codigo_registro.php",
                {
                    method: "POST",

                    headers: {
                        "Accept": "application/json"
                    },

                    body: datos,

                    credentials: "same-origin"
                }
            );

            const resultado = await respuesta.json();

            if (!respuesta.ok || !resultado.ok) {

                estadoReenvio.textContent =
                    resultado.mensaje ||
                    "No se pudo reenviar el código.";

                // Aplicar espera si el servidor la indica
                if (
                    Number.isInteger(resultado.segundos_espera) &&
                    resultado.segundos_espera > 0
                ) {

                    iniciarTemporizador(
                        resultado.segundos_espera
                    );

                } else {

                    botonReenviar.disabled = false;

                }

                return;

            }

            // Vaciar el campo para introducir el nuevo código
            const campoCodigo = document.getElementById(
                "codigo-verificacion"
            );

            if (campoCodigo) {

                campoCodigo.value = "";

            }

            // Confirmar envío
            estadoReenvio.textContent =
                resultado.mensaje;

            // Esperar 60 segundos antes de otro reenvío
            iniciarTemporizador(60);

        } catch (error) {

            console.error(
                "Error al reenviar código:",
                error
            );

            estadoReenvio.textContent =
                "No se pudo conectar con el servidor. Inténtalo nuevamente.";

            botonReenviar.disabled = false;

        }

    });

});


</script>

<script>

// ============================================
// TEMPORIZADOR PERSISTENTE DE BLOQUEO DE LOGIN
// ============================================

document.addEventListener("DOMContentLoaded", function () {

    const temporizador = document.getElementById(
        "temporizador-bloqueo-login"
    );

    const campoCorreo = document.getElementById(
        "correoLogin"
    );

    const dominioCorreo = document.getElementById(
        "dominioCorreoLogin"
    );

    const textoTiempo = document.getElementById(
        "tiempo-restante-login"
    );

    const mensajeTiempo = document.getElementById(
        "mensaje-bloqueo-login"
    );

    if (
        !temporizador ||
        !campoCorreo ||
        !dominioCorreo ||
        !textoTiempo ||
        !mensajeTiempo
    ) {
        return;
    }

    let bloqueoHasta = 0;
    let intervalo = null;
    let claveActual = null;
    let solicitudes = 0;

    const prefijoAlmacenamiento = "ivss_login_bloqueo_";


    // Generar una clave local protegida a partir del correo
    async function obtenerClaveCorreo() {

        const correoCompleto = (
            campoCorreo.value.trim() +
            dominioCorreo.value.trim()
        ).toLowerCase();

        if (
            !correoCompleto ||
            !window.crypto ||
            !window.crypto.subtle
        ) {
            return null;
        }

        const datos = new TextEncoder().encode(
            correoCompleto
        );

        const resultado = await crypto.subtle.digest(
            "SHA-256",
            datos
        );

        const hash = Array.from(
            new Uint8Array(resultado)
        )
        .map(byte => byte.toString(16).padStart(2, "0"))
        .join("");

        return prefijoAlmacenamiento + hash;
    }


    // Actualizar la cuenta regresiva
    function actualizarTemporizador() {

        const ahora = Math.floor(Date.now() / 1000);

        const segundosRestantes = Math.max(
            0,
            bloqueoHasta - ahora
        );

        if (segundosRestantes <= 0) {

            textoTiempo.textContent = "00:00";

            mensajeTiempo.textContent =
                "El bloqueo terminó. Ya puedes intentar iniciar sesión.";

            if (claveActual) {

                try {
                    localStorage.removeItem(claveActual);
                } catch (error) {
                    // El temporizador seguirá funcionando.
                }

            }

            if (intervalo !== null) {

                clearInterval(intervalo);

                intervalo = null;

            }

            bloqueoHasta = 0;

            return;
        }

        const minutos = Math.floor(
            segundosRestantes / 60
        );

        const segundos = segundosRestantes % 60;

        textoTiempo.textContent =
            String(minutos).padStart(2, "0") +
            ":" +
            String(segundos).padStart(2, "0");

        mensajeTiempo.textContent =
            "Tiempo restante de bloqueo:";
    }


    // Recuperar el vencimiento del servidor o del navegador
    async function sincronizarTemporizador() {

        const solicitudActual = ++solicitudes;

        try {

            const clave = await obtenerClaveCorreo();

            // Evitar resultados de búsquedas anteriores
            if (solicitudActual !== solicitudes) {
                return;
            }

            claveActual = clave;

            const ahora = Math.floor(Date.now() / 1000);

            const correoActual = (
                campoCorreo.value.trim() +
                dominioCorreo.value.trim()
            ).toLowerCase();

            const correoBloqueado = (
                temporizador.dataset.correoBloqueado || ""
            ).trim().toLowerCase();

            const fechaServidor = (
                correoActual === correoBloqueado
            )
                ? Number(temporizador.dataset.bloqueoHasta || 0)
                : 0;

            let fechaGuardada = 0;

            // Recuperar la fecha almacenada localmente
            if (clave) {

                try {

                    fechaGuardada = Number(
                        localStorage.getItem(clave) || 0
                    );

                } catch (error) {

                    fechaGuardada = 0;

                }

            }


            // Priorizar siempre la fecha proporcionada por PHP
            if (fechaServidor > ahora) {

                bloqueoHasta = fechaServidor;

                if (clave) {

                    try {

                        localStorage.setItem(
                            clave,
                            String(bloqueoHasta)
                        );

                    } catch (error) {
                        // PostgreSQL mantiene el bloqueo.
                    }

                }

            } else if (fechaGuardada > ahora) {

                // Recuperar el tiempo restante después de cerrar
                // o recargar la página
                bloqueoHasta = fechaGuardada;

            } else {

                bloqueoHasta = 0;

                temporizador.hidden = true;

                if (intervalo !== null) {

                    clearInterval(intervalo);

                    intervalo = null;

                }

                return;
            }


            // Mostrar el temporizador
            temporizador.hidden = false;

            actualizarTemporizador();

            if (intervalo === null) {

                intervalo = setInterval(
                    actualizarTemporizador,
                    1000
                );

            }

        } catch (error) {

            console.error(
                "Error al sincronizar el temporizador:",
                error
            );

        }

    }


    // Detectar cambios en el correo
    campoCorreo.addEventListener(
        "input",
        sincronizarTemporizador
    );

    dominioCorreo.addEventListener(
        "change",
        sincronizarTemporizador
    );


    // Recuperar el temporizador al abrir la página
    sincronizarTemporizador();

});

</script>

</body>

</html>
