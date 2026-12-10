<?php

require_once __DIR__ . '/config/sesion.php';

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate");
header("X-Content-Type-Options: nosniff");

// Responder siempre en formato JSON
function responderJson($estado, $mensaje, $codigo = 200)
{
    http_response_code($codigo);

    echo json_encode(
        [
            "ok" => $estado,
            "mensaje" => $mensaje
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}


// Solo permitir solicitudes POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    responderJson(false, "Método de solicitud no permitido.", 405);
}


// Verificar que exista una sesión iniciada
$correoSesion = $_SESSION["correo"] ?? "";

if (!is_string($correoSesion) || $correoSesion === "") {
    responderJson(false, "Debes iniciar sesión para continuar.", 401);
}


// Verificar el token CSRF
$tokenSesion = $_SESSION["csrf_crear_admin"] ?? "";
$tokenFormulario = $_POST["csrf_token"] ?? "";

if (
    !is_string($tokenSesion) ||
    !is_string($tokenFormulario) ||
    $tokenSesion === "" ||
    !hash_equals($tokenSesion, $tokenFormulario)
) {
    responderJson(false, "La solicitud no es válida. Actualiza la página e inténtalo nuevamente.", 403);
}


// Cargar la conexión a PostgreSQL
require_once __DIR__ . "/conexion.php";

try {

    // Verificar que la conexión exista
    if (!isset($conexion) || !($conexion instanceof PDO)) {
        responderJson(false, "No se pudo establecer la conexión con la base de datos.", 500);
    }


    // =====================================
    // VERIFICAR QUE QUIEN REALIZA LA ACCIÓN
    // SEA UN ADMINISTRADOR ACTIVO
    // =====================================

    $consultaAdmin = $conexion->prepare("
        SELECT id_usuario
        FROM public.usuario
        WHERE correo = :correo
          AND rol = 'administrador'
          AND activo IS TRUE
        LIMIT 1
        FOR UPDATE
    ");

    $consultaAdmin->execute([
        ":correo" => $correoSesion
    ]);

    $administradorActual = $consultaAdmin->fetch(PDO::FETCH_ASSOC);

    if (!$administradorActual) {
        responderJson(false, "No tienes permisos para registrar usuarios.", 403);
    }


    // =====================================
    // RECIBIR Y LIMPIAR LOS DATOS
    // =====================================

    $nombre = trim($_POST["nombre_completo"] ?? "");

    $correoLocal = strtolower(trim($_POST["correo_local"] ?? ""));

    $dominio = trim($_POST["dominio_correo"] ?? "");

    $rol = trim($_POST["rol"] ?? "");

    $contrasena = $_POST["contrasena"] ?? "";

    $confirmarContrasena = $_POST["confirmar_contrasena"] ?? "";

// =====================================
// VALIDAR TIPO DE USUARIO
// =====================================

$rolesPermitidos = [
    "administrador",
    "solicitante",
    "tecnico"
];

if (!in_array($rol, $rolesPermitidos, true)) {
    responderJson(false, "Selecciona un tipo de usuario válido.", 422);
}
    

    // =====================================
    // VALIDAR NOMBRE
    // =====================================

    if (
        $nombre === "" ||
        !preg_match("/^[\p{L}\p{M} .'-]{2,100}$/u", $nombre)
    ) {
        responderJson(false, "El nombre debe tener entre 2 y 100 caracteres y contener un nombre válido.", 422);
    }


    // =====================================
    // VALIDAR CORREO
    // =====================================

    if (!preg_match("/^[a-zA-Z0-9._%+-]{1,64}$/", $correoLocal)) {
        responderJson(false, "Escribe una dirección de correo válida.", 422);
    }

    if (!in_array($dominio, ["@gmail.com", "@hotmail.com"], true)) {
        responderJson(false, "Selecciona Gmail o Hotmail.", 422);
    }

    $correoCompleto = $correoLocal . $dominio;

    if (!filter_var($correoCompleto, FILTER_VALIDATE_EMAIL)) {
        responderJson(false, "La dirección de correo no es válida.", 422);
    }


    // =====================================
    // VALIDAR CONTRASEÑA
    // =====================================

    $patronContrasena = "/^(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s]).{8,}$/";

    if (!is_string($contrasena) || !preg_match($patronContrasena, $contrasena)) {
        responderJson(false, "La contraseña debe tener al menos 8 caracteres, una mayúscula, una minúscula, un número y un símbolo.", 422);
    }

    if (!is_string($confirmarContrasena) || $contrasena !== $confirmarContrasena) {
        responderJson(false, "Las contraseñas no coinciden.", 422);
    }


    // =====================================
    // VERIFICAR QUE EL CORREO NO EXISTA
    // =====================================

    $consultaCorreo = $conexion->prepare("
        SELECT id_usuario
        FROM public.usuario
        WHERE LOWER(correo) = LOWER(:correo)
        LIMIT 1
    ");

    $consultaCorreo->execute([
        ":correo" => $correoCompleto
    ]);

    if ($consultaCorreo->fetch(PDO::FETCH_ASSOC)) {
        responderJson(false, "Ya existe una cuenta registrada con ese correo electrónico.", 409);
    }


    // =====================================
    // REGISTRAR EL NUEVO ADMINISTRADOR
    // =====================================

    $contrasenaHash = password_hash($contrasena, PASSWORD_DEFAULT);

    if ($contrasenaHash === false) {
        responderJson(false, "No se pudo procesar la contraseña.", 500);
    }

    $conexion->beginTransaction();

    $insertar = $conexion->prepare("
        INSERT INTO public.usuario
        (
            \"nombre_Completo\",
            correo,
            contrasena,
            rol,
            activo
        )
        VALUES
        (
            :nombre,
            :correo,
            :contrasena,
            :rol,
            TRUE
        )
    ");

    $insertar->execute([
        ":nombre" => $nombre,
        ":correo" => $correoCompleto,
        ":contrasena" => $contrasenaHash,
        ":rol" => $rol
    ]);

    $conexion->commit();


    responderJson(
        true,
        "La cuenta del usuario fue creada correctamente."
    );


} catch (PDOException $error) {

    if (isset($conexion) && $conexion instanceof PDO && $conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log("Error al crear administrador: " . $error->getMessage());

    

    responderJson(false, "Ocurrió un error al registrar el usuario. Revisa los registros de PHP.", 500);


} catch (Throwable $error) {

    if (isset($conexion) && $conexion instanceof PDO && $conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log("Error inesperado al crear administrador: " . $error->getMessage());

    responderJson(false, "Ocurrió un error inesperado al registrar el usuario.", 500);

}