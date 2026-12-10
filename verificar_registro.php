<?php

require_once __DIR__ . '/config/sesion.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/conexion.php';

// Función para responder a JavaScript
function responderVerificacion($ok, $mensaje, $estado = 200, $extras = [])
{
    http_response_code($estado);

    echo json_encode(
        array_merge([
            'ok' => $ok,
            'mensaje' => $mensaje
        ], $extras),
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

// Aceptar únicamente solicitudes POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    responderVerificacion(
        false,
        'Solicitud no permitida.',
        405
    );

}

// Comprobar protección CSRF
$csrfEnviado = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfEnviado) ||
    empty($_SESSION['csrf_verificar_registro']) ||
    !hash_equals(
        $_SESSION['csrf_verificar_registro'],
        $csrfEnviado
    )
) {

    responderVerificacion(
        false,
        'La solicitud no es válida. Recarga la página.',
        403
    );

}

// Obtener código enviado
$codigo = isset($_POST['codigo'])
    && is_string($_POST['codigo'])
        ? trim($_POST['codigo'])
        : '';

// Comprobar que tenga seis dígitos
if (!preg_match('/^[0-9]{6}$/', $codigo)) {

    responderVerificacion(
        false,
        'Introduce un código válido de seis dígitos.',
        400
    );

}

// Comprobar correo pendiente en la sesión
$correoPendiente = $_SESSION['registro_verificacion_correo'] ?? '';

if (!is_string($correoPendiente) || $correoPendiente === '') {

    responderVerificacion(
        false,
        'No existe un registro pendiente de verificación.',
        400
    );

}

try {

    // Iniciar transacción
    $conexion->beginTransaction();

    // Buscar y bloquear el registro pendiente
    $consulta = $conexion->prepare(
        "SELECT
            id_verificacion,
            nombre_completo,
            correo,
            contrasena_hash,
            codigo_hash,
            intentos,
            CASE
                WHEN vence_en > CURRENT_TIMESTAMP THEN 1
                ELSE 0
            END AS vigente

         FROM public.registro_verificacion

         WHERE LOWER(BTRIM(correo)) = LOWER(:correo)

         LIMIT 1

         FOR UPDATE"
    );

    $consulta->execute([
        'correo' => $correoPendiente
    ]);

    $pendiente = $consulta->fetch(PDO::FETCH_ASSOC);

    // Comprobar que exista el registro pendiente
    if (!$pendiente) {

        $conexion->rollBack();

        unset($_SESSION['registro_verificacion_correo']);

        responderVerificacion(
            false,
            'No encontramos un registro pendiente. Inicia nuevamente el registro.',
            404
        );

    }

     // Comprobar vencimiento del código
if ((int)$pendiente['vigente'] !== 1) {

    // Conservar el registro pendiente para permitir
    // solicitar un nuevo código
    $conexion->commit();

    responderVerificacion(
        false,
        'El código ha vencido. Puedes solicitar uno nuevo utilizando el botón Reenviar código.',
        410
    );

}

    // Comprobar límite de intentos
    if ((int)$pendiente['intentos'] >= 5) {

        $eliminar = $conexion->prepare(
            "DELETE FROM public.registro_verificacion
             WHERE id_verificacion = :id"
        );

        $eliminar->execute([
            'id' => $pendiente['id_verificacion']
        ]);

        $conexion->commit();

        unset($_SESSION['registro_verificacion_correo']);

        responderVerificacion(
            false,
            'Has superado el máximo de intentos. Debes iniciar nuevamente el registro.',
            429
        );

    }

    // Comparar el código introducido con el hash guardado
    if (!password_verify($codigo, $pendiente['codigo_hash'])) {

        $intentos = (int)$pendiente['intentos'] + 1;

        // Si alcanza cinco intentos, eliminar el registro pendiente
        if ($intentos >= 5) {

            $eliminar = $conexion->prepare(
                "DELETE FROM public.registro_verificacion
                 WHERE id_verificacion = :id"
            );

            $eliminar->execute([
                'id' => $pendiente['id_verificacion']
            ]);

            $conexion->commit();

            unset($_SESSION['registro_verificacion_correo']);

            responderVerificacion(
                false,
                'Código incorrecto. Has alcanzado el máximo de cinco intentos. Inicia nuevamente el registro.',
                429
            );

        }

        // Actualizar intentos utilizados
        $actualizarIntentos = $conexion->prepare(
            "UPDATE public.registro_verificacion
             SET intentos = :intentos
             WHERE id_verificacion = :id"
        );

        $actualizarIntentos->execute([
            'intentos' => $intentos,
            'id' => $pendiente['id_verificacion']
        ]);

        $conexion->commit();

        responderVerificacion(
            false,
            'El código introducido es incorrecto.',
            400,
            [
                'intentos_restantes' => 5 - $intentos
            ]
        );

    }

    // Comprobar nuevamente que el correo no esté registrado
    $verificarUsuario = $conexion->prepare(
        "SELECT 1
         FROM public.usuario
         WHERE LOWER(BTRIM(correo)) = LOWER(:correo)
         LIMIT 1"
    );

    $verificarUsuario->execute([
        'correo' => $pendiente['correo']
    ]);

    if ($verificarUsuario->fetchColumn() !== false) {

        $eliminar = $conexion->prepare(
            "DELETE FROM public.registro_verificacion
             WHERE id_verificacion = :id"
        );

        $eliminar->execute([
            'id' => $pendiente['id_verificacion']
        ]);

        $conexion->commit();

        unset($_SESSION['registro_verificacion_correo']);

        responderVerificacion(
            false,
            'Este correo ya está registrado.',
            409
        );

    }

    // Crear definitivamente la cuenta
    $insertarUsuario = $conexion->prepare(
        "INSERT INTO public.usuario
            (
                \"nombre_Completo\",
                correo,
                contrasena,
                rol
            )

         VALUES
            (
                :nombre,
                :correo,
                :contrasena,
                'solicitante'
            )"
    );

    $insertarUsuario->execute([
        'nombre' => $pendiente['nombre_completo'],
        'correo' => $pendiente['correo'],
        'contrasena' => $pendiente['contrasena_hash']
    ]);

    // Eliminar el registro pendiente
    $eliminarPendiente = $conexion->prepare(
        "DELETE FROM public.registro_verificacion
         WHERE id_verificacion = :id"
    );

    $eliminarPendiente->execute([
        'id' => $pendiente['id_verificacion']
    ]);

    // Confirmar todas las operaciones
    $conexion->commit();

    // Eliminar el correo pendiente de la sesión
    unset($_SESSION['registro_verificacion_correo']);

    // Renovar protección CSRF
    $_SESSION['csrf_verificar_registro'] = bin2hex(random_bytes(32));

    // Responder a JavaScript
    responderVerificacion(
        true,
        '¡Tu cuenta del Sistema IVSS se ha creado correctamente!',
        200,
        [
            'redirect' => 'index.php?form=login'
        ]
    );

} catch (Throwable $e) {

    // Revertir operaciones si ocurrió algún error
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log(
        'Error al verificar registro: ' . $e->getMessage()
    );

    responderVerificacion(
        false,
        'No se pudo completar la verificación. Inténtalo nuevamente.',
        500
    );

}

?>
