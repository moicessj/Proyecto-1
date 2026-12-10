<?php

require_once __DIR__ . '/config/sesion.php';

// Responder siempre en formato JSON
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

// Función para responder y finalizar
function responderJson($codigo, $datos)
{
    http_response_code($codigo);

    echo json_encode(
        $datos,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}


// Comprobar que exista una sesión
if (!isset($_SESSION['id_usuario'])) {

    responderJson(401, [
        'ok' => false,
        'mensaje' => 'Debes iniciar sesión.'
    ]);

}


// Conectar con PostgreSQL
require_once __DIR__ . '/conexion.php';


try {

    // Comprobar el rol y el estado real de la cuenta
    $consultaAcceso = $conexion->prepare(
        "SELECT
            rol,
            CASE
                WHEN activo IS TRUE THEN 1
                ELSE 0
            END AS activo
         FROM public.usuario
         WHERE id_usuario = :id_usuario
         LIMIT 1"
    );

    $consultaAcceso->execute([
        'id_usuario' => $_SESSION['id_usuario']
    ]);

    $usuarioActual = $consultaAcceso->fetch(PDO::FETCH_ASSOC);


    // Comprobar que la cuenta exista y siga activa
    if (!$usuarioActual || (int)$usuarioActual['activo'] !== 1) {

        $_SESSION = [];
        session_destroy();

        responderJson(401, [
            'ok' => false,
            'mensaje' => 'La cuenta no está disponible.'
        ]);

    }


    // Permitir solamente a administradores
    if ($usuarioActual['rol'] !== 'administrador') {

        responderJson(403, [
            'ok' => false,
            'mensaje' => 'No tienes permiso para consultar los usuarios.'
        ]);

    }


    // Consultar los usuarios sin incluir sus contraseñas
    $consultaUsuarios = $conexion->prepare(
        "SELECT
            id_usuario,
            \"nombre_Completo\" AS nombre_completo,
            correo,
            departamento,
            rol,
            CASE
                WHEN activo IS TRUE THEN 1
                ELSE 0
            END AS activo
         FROM public.usuario
         ORDER BY id_usuario ASC"
    );

    $consultaUsuarios->execute();

    $usuarios = $consultaUsuarios->fetchAll(PDO::FETCH_ASSOC);


    // Devolver los resultados
    responderJson(200, [
        'ok' => true,
        'usuarios' => $usuarios
    ]);


} catch (Throwable $e) {

    error_log(
        'Error al consultar usuarios: ' . $e->getMessage()
    );

    responderJson(500, [
        'ok' => false,
        'mensaje' => 'No se pudieron consultar los usuarios.'
    ]);

}