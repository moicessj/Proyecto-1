<?php
require_once __DIR__ . '/config/sesion.php';

// Verificar que el usuario haya iniciado sesión
if (!isset($_SESSION['id_usuario'])) {
    header("Location: index.php");
    exit();
}

// Verificar que la petición venga del formulario por método POST
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["guardar_reporte"])) {

    // Verificar protección CSRF
    $csrfEnviado = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfEnviado) ||
        empty($_SESSION['csrf_reporte']) ||
        !hash_equals($_SESSION['csrf_reporte'], $csrfEnviado)
    ) {
        http_response_code(403);
        exit('La solicitud no es válida. Recarga la página.');
    }

    // Incluir la conexión a la base de datos 'proyecto'
    require_once __DIR__ . "/conexion.php";

    // Obtener los datos comprobando que sean cadenas de texto
$departamento = isset($_POST["departamento"]) && is_string($_POST["departamento"])
    ? trim($_POST["departamento"])
    : '';

$tipo_problema = isset($_POST["tipo_problema"]) && is_string($_POST["tipo_problema"])
    ? trim($_POST["tipo_problema"])
    : '';

$asunto = isset($_POST["asunto"]) && is_string($_POST["asunto"])
    ? trim($_POST["asunto"])
    : '';

$descripcion = isset($_POST["descripcion"]) && is_string($_POST["descripcion"])
    ? trim($_POST["descripcion"])
    : '';

$prioridad = isset($_POST["prioridad"]) && is_string($_POST["prioridad"])
    ? trim($_POST["prioridad"])
    : '';

    // Valores permitidos para departamento
$departamentosPermitidos = [
    'Sistemas',
    'Infraestructura',
    'Seguridad',
    'Telecomunicaciones'
];

// Valores permitidos para tipo de problema
$tiposProblemaPermitidos = [
    'Computadora',
    'Impresora',
    'Internet',
    'Software',
    'Otros'
];

// Valores permitidos para prioridad
$prioridadesPermitidas = [
    'Baja',
    'Media',
    'Alta'
];

    // Validar que los campos obligatorios no estén vacíos
    if (
    !in_array($departamento, $departamentosPermitidos, true) ||
    !in_array($tipo_problema, $tiposProblemaPermitidos, true) ||
    !in_array($prioridad, $prioridadesPermitidas, true) ||
    $asunto === '' ||
    !preg_match('/^.{1,150}$/us', $asunto) ||
    $descripcion === ''
) {
        $_SESSION['mensaje_reporte'] = "Por favor, completa todos los campos obligatorios.";
        $_SESSION['tipo_mensaje'] = "error";
        header("Location: pagina_principal.php");
        exit();
    }

    try {
        // 1. Obtener el id_usuario (y actualizar su departamento si es necesario) a partir de la sesión
        // Nota: Ajusta la columna del WHERE si $_SESSION['usuario'] guarda el correo o el nombre
        // Verificar el rol del usuario en PostgreSQL
$sqlRol = "SELECT
               rol,
               CASE
                   WHEN activo IS TRUE THEN 1
                   ELSE 0
               END AS activo
           FROM public.usuario
           WHERE id_usuario = :id_usuario
           LIMIT 1";

$stmtRol = $conexion->prepare($sqlRol);

$stmtRol->execute([
    ':id_usuario' => $_SESSION['id_usuario']
]);

$datosUsuario = $stmtRol->fetch(PDO::FETCH_ASSOC);

// Comprobar que la cuenta exista y siga activa
if (!$datosUsuario || (int)$datosUsuario['activo'] !== 1) {

    $_SESSION = [];
    session_destroy();

    header("Location: index.php?form=login");
    exit();
}

// Obtener el rol del usuario
$rolActual = $datosUsuario['rol'];

// Permitir a solicitantes y administradores registrar reportes
if (!in_array($rolActual, ['solicitante', 'administrador'], true)) {
    http_response_code(403);
    exit("No tienes permiso para registrar reportes.");
}

// Obtener el ID del solicitante autenticado
$usuario_id = $_SESSION['id_usuario'];

        // Opcional: Actualizar el departamento en el perfil del usuario si lo ingresó
        $conexion->beginTransaction();
        $sqlUpdateDepto = "UPDATE public.usuario SET departamento = :depto WHERE id_usuario = :id";
        $stmtDepto = $conexion->prepare($sqlUpdateDepto);
        $stmtDepto->execute([':depto' => $departamento, ':id' => $usuario_id]);

        // 2. Insertar el nuevo reporte en la tabla public.reportes
        $sqlInsert = "INSERT INTO public.reportes (usuario_id, tipo_problema, asunto, descripcion, prioridad) 
                      VALUES (:usuario_id, :tipo_problema, :asunto, :descripcion, :prioridad)";

        $stmtInsert = $conexion->prepare($sqlInsert);
        $stmtInsert->execute([
            ':usuario_id'    => $usuario_id,
            ':tipo_problema' => $tipo_problema,
            ':asunto'        => $asunto,
            ':descripcion'   => $descripcion,
            ':prioridad'     => $prioridad
        ]);
        $conexion->commit();

        // Guardar mensaje de éxito temporal en sesión (patrón PRG)
        $_SESSION['mensaje_reporte'] = "¡Reporte registrado exitosamente!";
        $_SESSION['tipo_mensaje'] = "exito";

    } catch (Throwable $e) {

    // Registrar el error técnico
    error_log(
        'Error al registrar reporte: ' . $e->getMessage()
    );

        // Revertir las operaciones si ocurre un error
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    // Mostrar un mensaje general al usuario
    $_SESSION['mensaje_reporte'] =
        "No se pudo guardar el reporte. Inténtalo nuevamente.";

    $_SESSION['tipo_mensaje'] = "error";
}

    // Redirigir de vuelta a la página principal
    header("Location: pagina_principal.php");
    exit();
} else {
    // Si intentan entrar directamente por URL sin enviar el formulario
    header("Location: pagina_principal.php");
    exit();
}