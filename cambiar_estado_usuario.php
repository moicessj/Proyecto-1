<?php
require_once __DIR__ . '/config/sesion.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

function responderJson($codigo, $datos)
{
    http_response_code($codigo);

    echo json_encode(
        $datos,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

// Solo se permite recibir solicitudes POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderJson(405, [
        'ok' => false,
        'mensaje' => 'Método de solicitud no permitido.'
    ]);
}

// Verificar que exista una sesión iniciada.
if (!isset($_SESSION['id_usuario'])) {
    responderJson(401, [
        'ok' => false,
        'mensaje' => 'Tu sesión ha expirado. Inicia sesión nuevamente.'
    ]);
}

// Verificar el token CSRF.
$tokenRecibido = $_POST['csrf_token'] ?? '';
$tokenSesion = $_SESSION['csrf_gestion_usuarios'] ?? '';

if (
    !is_string($tokenRecibido) ||
    !is_string($tokenSesion) ||
    $tokenSesion === '' ||
    !hash_equals($tokenSesion, $tokenRecibido)
) {
    responderJson(403, [
        'ok' => false,
        'mensaje' => 'La solicitud no es válida. Actualiza la página e inténtalo nuevamente.'
    ]);
}

// Validar el ID del usuario que se desea desactivar.
$idUsuario = filter_var(
    $_POST['id_usuario'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($idUsuario === false || $idUsuario === null) {
    responderJson(400, [
        'ok' => false,
        'mensaje' => 'El usuario seleccionado no es válido.'
    ]);
}

$idAdministrador = (int) $_SESSION['id_usuario'];

require_once __DIR__ . '/conexion.php';

try {

    $conexion->beginTransaction();

    /*
     * Bloquear los registros de todos los administradores activos.
     * Esto permite proteger al último administrador ante solicitudes
     * simultáneas de desactivación.
     */
    $consultaAdministradores = $conexion->prepare("
        SELECT id_usuario
        FROM public.usuario
        WHERE rol = 'administrador'
          AND activo IS TRUE
        ORDER BY id_usuario
        FOR UPDATE
    ");

    $consultaAdministradores->execute();

    $administradoresActivos = $consultaAdministradores->fetchAll(
        PDO::FETCH_COLUMN
    );

    // Verificar nuevamente la cuenta del administrador que realiza la acción.
    $consultaActor = $conexion->prepare("
        SELECT
            rol,
            CASE WHEN activo IS TRUE THEN 1 ELSE 0 END AS activo
        FROM public.usuario
        WHERE id_usuario = :id_usuario
        FOR UPDATE
    ");

    $consultaActor->execute([
        ':id_usuario' => $idAdministrador
    ]);

    $actor = $consultaActor->fetch(PDO::FETCH_ASSOC);

    if (!$actor || (int) $actor['activo'] !== 1) {
        $conexion->rollBack();

        $_SESSION = [];
        session_destroy();

        responderJson(401, [
            'ok' => false,
            'mensaje' => 'Tu cuenta no está activa. Inicia sesión nuevamente.'
        ]);
    }

    if ($actor['rol'] !== 'administrador') {
        $conexion->rollBack();

        responderJson(403, [
            'ok' => false,
            'mensaje' => 'No tienes permisos para realizar esta acción.'
        ]);
    }

    // Consultar la cuenta que se desea desactivar.
    $consultaUsuario = $conexion->prepare("
        SELECT
            id_usuario,
            rol,
            CASE WHEN activo IS TRUE THEN 1 ELSE 0 END AS activo
        FROM public.usuario
        WHERE id_usuario = :id_usuario
        FOR UPDATE
    ");

    $consultaUsuario->execute([
        ':id_usuario' => $idUsuario
    ]);

    $usuarioObjetivo = $consultaUsuario->fetch(PDO::FETCH_ASSOC);

    if (!$usuarioObjetivo) {
        $conexion->rollBack();

        responderJson(404, [
            'ok' => false,
            'mensaje' => 'El usuario seleccionado no existe.'
        ]);
    }

    // Impedir que el administrador desactive su propia cuenta.
    if ((int) $idUsuario === $idAdministrador) {
        $conexion->rollBack();

        responderJson(409, [
            'ok' => false,
            'mensaje' => 'No puedes desactivar tu propia cuenta.'
        ]);
    }

    // Comprobar que la cuenta todavía esté activa.
    if ((int) $usuarioObjetivo['activo'] !== 1) {
        $conexion->rollBack();

        responderJson(409, [
            'ok' => false,
            'mensaje' => 'Esta cuenta ya se encuentra desactivada.'
        ]);
    }

    /*
     * Impedir que se desactive el último administrador activo.
     */
    if ($usuarioObjetivo['rol'] === 'administrador') {

        if (count($administradoresActivos) <= 1) {
            $conexion->rollBack();

            responderJson(409, [
                'ok' => false,
                'mensaje' => 'No puedes desactivar al último administrador activo del sistema.'
            ]);
        }
    }

    // Desactivar la cuenta sin eliminar el registro de la base de datos.
    $actualizarEstado = $conexion->prepare("
        UPDATE public.usuario
        SET activo = FALSE
        WHERE id_usuario = :id_usuario
          AND activo IS TRUE
    ");

    $actualizarEstado->execute([
        ':id_usuario' => $idUsuario
    ]);

    if ($actualizarEstado->rowCount() !== 1) {
        $conexion->rollBack();

        responderJson(409, [
            'ok' => false,
            'mensaje' => 'No se pudo desactivar la cuenta. Actualiza la tabla e inténtalo nuevamente.'
        ]);
    }

    $conexion->commit();

    responderJson(200, [
        'ok' => true,
        'mensaje' => 'La cuenta del usuario fue desactivada correctamente.'
    ]);

} catch (Throwable $error) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log(
        'Error al desactivar usuario: ' . $error->getMessage()
    );

    responderJson(500, [
        'ok' => false,
        'mensaje' => 'Ocurrió un error interno al intentar desactivar la cuenta.'
    ]);
}
