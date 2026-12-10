<?php

require_once __DIR__ . '/config/sesion.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');


// Respuesta JSON
function responderJson($codigo, $datos)
{
    http_response_code($codigo);

    echo json_encode(
        $datos,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}


// Permitir únicamente solicitudes POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    responderJson(405, [
        'ok' => false,
        'mensaje' => 'Método de solicitud no permitido.'
    ]);

}


// Comprobar que exista una sesión
if (!isset($_SESSION['id_usuario'])) {

    responderJson(401, [
        'ok' => false,
        'mensaje' => 'Debes iniciar sesión.'
    ]);

}


// Comprobar el token CSRF
$csrfEnviado = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfEnviado) ||
    empty($_SESSION['csrf_gestion_usuarios']) ||
    !hash_equals($_SESSION['csrf_gestion_usuarios'], $csrfEnviado)
) {

    responderJson(403, [
        'ok' => false,
        'mensaje' => 'La solicitud no es válida. Recarga la página.'
    ]);

}


// Obtener los datos enviados
$idUsuario = filter_var(
    $_POST['id_usuario'] ?? null,
    FILTER_VALIDATE_INT
);

$nombre = isset($_POST['nombre_completo']) && is_string($_POST['nombre_completo'])
    ? trim($_POST['nombre_completo'])
    : '';

$correo = isset($_POST['correo']) && is_string($_POST['correo'])
    ? strtolower(trim($_POST['correo']))
    : '';

$departamento = isset($_POST['departamento']) && is_string($_POST['departamento'])
    ? trim($_POST['departamento'])
    : '';

$rol = isset($_POST['rol']) && is_string($_POST['rol'])
    ? trim($_POST['rol'])
    : '';


// Validar ID
if ($idUsuario === false || $idUsuario <= 0) {

    responderJson(422, [
        'ok' => false,
        'mensaje' => 'El usuario seleccionado no es válido.'
    ]);

}


// Validar nombre
if (
    $nombre === '' ||
    !preg_match("/^[\p{L}\p{M} .'-]{2,100}$/u", $nombre)
) {

    responderJson(422, [
        'ok' => false,
        'mensaje' => 'Introduce un nombre completo válido.'
    ]);

}


// Validar correo
$posicionArroba = strrpos($correo, '@');

if ($posicionArroba === false) {

    responderJson(422, [
        'ok' => false,
        'mensaje' => 'Introduce un correo válido.'
    ]);

}

$parteLocal = substr($correo, 0, $posicionArroba);

$dominio = substr($correo, $posicionArroba);

$dominiosPermitidos = [
    '@gmail.com',
    '@hotmail.com'
];

if (
    $parteLocal === '' ||
    strlen($parteLocal) > 64 ||
    !in_array($dominio, $dominiosPermitidos, true) ||
    !filter_var($correo, FILTER_VALIDATE_EMAIL)
) {

    responderJson(422, [
        'ok' => false,
        'mensaje' => 'Utiliza una dirección Gmail o Hotmail válida.'
    ]);

}


// Validar departamento
$departamentosPermitidos = [
    'Sistemas',
    'Infraestructura',
    'Seguridad',
    'Telecomunicaciones'
];

if (!in_array($departamento, $departamentosPermitidos, true)) {
    responderJson(400, [
        'ok' => false,
        'mensaje' => 'Debes seleccionar un departamento válido.'
    ]);
}


// Validar rol
if (!in_array($rol, ['solicitante', 'administrador', 'tecnico'], true)) {

    responderJson(422, [
        'ok' => false,
        'mensaje' => 'El rol seleccionado no es válido.'
    ]);

}


// Conectar con PostgreSQL
require_once __DIR__ . '/conexion.php';


try {

    $conexion->beginTransaction();


    // Bloquear las cuentas administradoras activas
    // para proteger la última cuenta administradora.
    $consultaAdministradores = $conexion->query(
        "SELECT id_usuario
         FROM public.usuario
         WHERE rol = 'administrador'
           AND activo IS TRUE
         ORDER BY id_usuario
         FOR UPDATE"
    );

    $administradoresActivos = $consultaAdministradores->fetchAll(
        PDO::FETCH_COLUMN
    );


    // Verificar la cuenta del administrador que realiza la operación
    $consultaActor = $conexion->prepare(
        "SELECT
            rol,
            CASE WHEN activo IS TRUE THEN 1 ELSE 0 END AS activo
         FROM public.usuario
         WHERE id_usuario = :id_usuario
         LIMIT 1
         FOR UPDATE"
    );

    $consultaActor->execute([
        'id_usuario' => $_SESSION['id_usuario']
    ]);

    $actor = $consultaActor->fetch(PDO::FETCH_ASSOC);


    if (!$actor || (int)$actor['activo'] !== 1) {

        $conexion->rollBack();

        $_SESSION = [];
        session_destroy();

        responderJson(401, [
            'ok' => false,
            'mensaje' => 'Tu cuenta ya no está activa.'
        ]);

    }


    if ($actor['rol'] !== 'administrador') {

        $conexion->rollBack();

        responderJson(403, [
            'ok' => false,
            'mensaje' => 'No tienes permiso para modificar usuarios.'
        ]);

    }


    // Consultar y bloquear el usuario seleccionado
    $consultaUsuario = $conexion->prepare(
        "SELECT
            rol,
            CASE WHEN activo IS TRUE THEN 1 ELSE 0 END AS activo
         FROM public.usuario
         WHERE id_usuario = :id_usuario
         LIMIT 1
         FOR UPDATE"
    );

    $consultaUsuario->execute([
        'id_usuario' => $idUsuario
    ]);

    $usuarioAnterior = $consultaUsuario->fetch(PDO::FETCH_ASSOC);


    if (!$usuarioAnterior) {

        $conexion->rollBack();

        responderJson(404, [
            'ok' => false,
            'mensaje' => 'El usuario seleccionado no existe.'
        ]);

    }


    // Impedir que el administrador cambie su propio rol
    if (
        (int)$idUsuario === (int)$_SESSION['id_usuario'] &&
        $rol !== $actor['rol']
    ) {

        $conexion->rollBack();

        responderJson(403, [
            'ok' => false,
            'mensaje' => 'No puedes cambiar tu propio rol.'
        ]);

    }


    // Impedir quitar el rol al último administrador activo
    if (
        (int)$usuarioAnterior['activo'] === 1 &&
        $usuarioAnterior['rol'] === 'administrador' &&
        $rol !== 'administrador' &&
        count($administradoresActivos) <= 1
    ) {

        $conexion->rollBack();

        responderJson(409, [
            'ok' => false,
            'mensaje' => 'No puedes cambiar el rol del último administrador activo.'
        ]);

    }


    // Comprobar que el correo no pertenezca a otra cuenta
    $verificarCorreo = $conexion->prepare(
        "SELECT 1
         FROM public.usuario
         WHERE LOWER(BTRIM(correo)) = LOWER(:correo)
           AND id_usuario <> :id_usuario
         LIMIT 1"
    );

    $verificarCorreo->execute([
        'correo' => $correo,
        'id_usuario' => $idUsuario
    ]);


    if ($verificarCorreo->fetchColumn() !== false) {

        $conexion->rollBack();

        responderJson(409, [
            'ok' => false,
            'mensaje' => 'Ese correo ya pertenece a otro usuario.'
        ]);

    }


    // Actualizar los datos permitidos
    $actualizar = $conexion->prepare(
        "UPDATE public.usuario
         SET
            \"nombre_Completo\" = :nombre,
            correo = :correo,
            departamento = :departamento,
            rol = :rol
         WHERE id_usuario = :id_usuario"
    );

    $actualizar->execute([
        'nombre' => $nombre,
        'correo' => $correo,
        'departamento' => $departamento,
        'rol' => $rol,
        'id_usuario' => $idUsuario
    ]);


    // Confirmar la operación
    $conexion->commit();


    responderJson(200, [
        'ok' => true,
        'mensaje' => 'Los datos del usuario se actualizaron correctamente.'
    ]);


} catch (Throwable $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log(
        'Error al actualizar usuario: ' . $e->getMessage()
    );

    responderJson(500, [
        'ok' => false,
        'mensaje' => 'No se pudieron actualizar los datos del usuario.'
    ]);

}
