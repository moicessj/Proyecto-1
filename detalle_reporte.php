<?php
require_once __DIR__ . '/config/sesion.php';

if (!isset($_SESSION['id_usuario'])) {
    header("Location: index.php");
    exit();
}

require_once __DIR__ . "/conexion.php";

$reporte_id = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT
);

if (
    $reporte_id === false ||
    $reporte_id === null ||
    $reporte_id <= 0
) {
    header("Location: pagina_principal.php");
    exit;
}

// Obtener el rol del usuario autenticado
$sqlUser = "SELECT
                rol,
                CASE
                    WHEN activo IS TRUE THEN 1
                    ELSE 0
                END AS activo
            FROM public.usuario
            WHERE id_usuario = :id_usuario
            LIMIT 1";

$stmtUser = $conexion->prepare($sqlUser);

$stmtUser->execute([
    ':id_usuario' => $_SESSION['id_usuario']
]);

$datosUsuario = $stmtUser->fetch(PDO::FETCH_ASSOC);

// Comprobar que el usuario exista y su cuenta siga activa
if (!$datosUsuario || (int)$datosUsuario['activo'] !== 1) {

    $_SESSION = [];
    session_destroy();

    header("Location: index.php?form=login");
    exit();
}

// Obtener el rol del usuario
$rolActual = $datosUsuario['rol'];

// Consultar quién es el propietario del reporte
$sqlPropietario = "SELECT usuario_id
                   FROM public.reportes
                   WHERE id = :id
                   LIMIT 1";

$stmtPropietario = $conexion->prepare($sqlPropietario);

$stmtPropietario->execute([
    ':id' => $reporte_id
]);

$idPropietario = $stmtPropietario->fetchColumn();

// Comprobar que el reporte exista
if ($idPropietario === false) {
    http_response_code(404);
    exit("El reporte no existe.");
}

// Comprobar los permisos del usuario
$puedeGestionarReportes = in_array(
    $rolActual,
    ['administrador', 'tecnico'],
    true
);

$esPropietario = (
    $rolActual === 'solicitante' &&
    (int)$idPropietario === (int)$_SESSION['id_usuario']
);

// Bloquear usuarios sin permisos
if (!$puedeGestionarReportes && !$esPropietario) {
    http_response_code(403);
    exit("No tienes permiso para consultar este reporte.");
}

// Obtener el ID del administrador
$tecnico_id = $_SESSION['id_usuario'];
$mensaje = '';
$tipo_mensaje = '';

// Protección CSRF para modificar reportes
if (empty($_SESSION['csrf_detalle_reporte'])) {
    $_SESSION['csrf_detalle_reporte'] = bin2hex(
        random_bytes(32)
    );
}

// Procesar formulario de actualización de estado / asignación / observación

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Verificar protección CSRF
    $csrfEnviado = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfEnviado) ||
        empty($_SESSION['csrf_detalle_reporte']) ||
        !hash_equals($_SESSION['csrf_detalle_reporte'], $csrfEnviado)
    ) {
        http_response_code(403);
        exit('La solicitud no es válida. Recarga la página.');
    }

    $nuevo_estado = isset($_POST['estado']) && is_string($_POST['estado'])
    ? trim($_POST['estado'])
    : '';

$asignarse = isset($_POST['asignarse']);

$comentario = isset($_POST['comentario']) && is_string($_POST['comentario'])
    ? trim($_POST['comentario'])
    : '';


    // Solo el administrador puede modificar reportes

    if (!$puedeGestionarReportes) {

        http_response_code(403);

        exit("No tienes permiso para modificar este reporte.");

    }


    try {

        // 1. Consultar el estado actual del reporte

        $sqlActual = "SELECT estado, tecnico_id
                      FROM public.reportes
                      WHERE id = :id";

        $stmtActual = $conexion->prepare($sqlActual);

        $stmtActual->execute([
            ':id' => $reporte_id
        ]);

        $reporteActual = $stmtActual->fetch(PDO::FETCH_ASSOC);


        if (!$reporteActual) {

            throw new Exception("No se encontró el reporte.");

        }


        // 2. Comprobar si realmente existe algún cambio

        $estadosPermitidos = [
            'Pendiente',
            'En proceso',
            'Resuelto'
        ];

        if (!in_array($nuevo_estado, $estadosPermitidos, true)) {

            throw new Exception("El estado seleccionado no es válido.");

        }


        // Comprobar si el estado es diferente al actual

        $cambioEstado = (
            $nuevo_estado !== $reporteActual['estado']
        );


        // Comprobar si se puede realizar una asignación

        $cambioAsignacion = (
            $asignarse &&
            empty($reporteActual['tecnico_id'])
        );


        // Comprobar si se escribió una observación

        $nuevaObservacion = ($comentario !== '');


        // 3. Si no existe ningún cambio, no guardar nada

        if (
            !$cambioEstado &&
            !$cambioAsignacion &&
            !$nuevaObservacion
        ) {

            $mensaje = "No has realizado ningún cambio. Modifica algún campo antes de guardar.";

            $tipo_mensaje = "info";

        } else {


            // 4. Guardar únicamente los cambios realizados

            $conexion->beginTransaction();


            // ASIGNAR TÉCNICO

            if ($cambioAsignacion) {

                $sqlAsignar = "UPDATE public.reportes
                               SET tecnico_id = :tecnico_id
                               WHERE id = :id
                               AND tecnico_id IS NULL";

                $stmtAsignar = $conexion->prepare($sqlAsignar);

                $stmtAsignar->execute([
                    ':tecnico_id' => $tecnico_id,
                    ':id' => $reporte_id
                ]);

            }


            // ACTUALIZAR ESTADO

            if ($cambioEstado) {

                $fecha_res = ($nuevo_estado === 'Resuelto')
                    ? date('Y-m-d H:i:s')
                    : null;

                $sqlEstado = "UPDATE public.reportes
                              SET estado = :estado,
                                  fecha_resolucion = :fecha_res
                              WHERE id = :id";

                $stmtEstado = $conexion->prepare($sqlEstado);

                $stmtEstado->execute([
                    ':estado' => $nuevo_estado,
                    ':fecha_res' => $fecha_res,
                    ':id' => $reporte_id
                ]);

            }


            // REGISTRAR OBSERVACIÓN

            if ($nuevaObservacion) {

                $sqlObs = "INSERT INTO public.observaciones
                           (reporte_id, tecnico_id, comentario)
                           VALUES (:reporte_id, :tecnico_id, :comentario)";

                $stmtObs = $conexion->prepare($sqlObs);

                $stmtObs->execute([

                    ':reporte_id' => $reporte_id,

                    ':tecnico_id' => $tecnico_id,

                    ':comentario' => $comentario

                ]);

            }


            // 5. Confirmar los cambios

            $conexion->commit();

            $mensaje = "¡Solicitud actualizada exitosamente!";

            $tipo_mensaje = "exito";

        }

    } catch (Exception $e) {

        if ($conexion->inTransaction()) {

            $conexion->rollBack();

        }

        error_log(
    'Error al actualizar reporte: ' . $e->getMessage()
);

$mensaje = "No se pudieron guardar los cambios. Inténtalo nuevamente.";

        $tipo_mensaje = "error";

    }

}


// Consultar detalles del reporte
$sqlDetalle = "SELECT r.*, u.\"nombre_Completo\" AS solicitante, u.departamento, t.\"nombre_Completo\" AS tecnico_nombre
               FROM public.reportes r
               INNER JOIN public.usuario u ON r.usuario_id = u.id_usuario
               LEFT JOIN public.usuario t ON r.tecnico_id = t.id_usuario
               WHERE r.id = :id LIMIT 1";
$stmtDetalle = $conexion->prepare($sqlDetalle);
$stmtDetalle->execute([':id' => $reporte_id]);
$reporte = $stmtDetalle->fetch(PDO::FETCH_ASSOC);

if (!$reporte) {
    header("Location: pagina_principal.php");
    exit();
}

// Consultar observaciones asociadas al reporte
$sqlObsList = "SELECT o.*, u.\"nombre_Completo\" AS tecnico 
               FROM public.observaciones o
               INNER JOIN public.usuario u ON o.tecnico_id = u.id_usuario
               WHERE o.reporte_id = :id
               ORDER BY o.fecha DESC";
$stmtObsList = $conexion->prepare($sqlObsList);
$stmtObsList->execute([':id' => $reporte_id]);
$observaciones = $stmtObsList->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detalle de Reporte #<?= (int)$reporte['id'] ?></title>

<!-- Recuperar el tema antes de cargar los estilos -->
<script>
(function () {
    try {
        const temaGuardado = localStorage.getItem("ivss-tema");

        if (temaGuardado === "oscuro") {
            document.documentElement.setAttribute("data-tema", "oscuro");
        }
    } catch (error) {
        // Si el almacenamiento no está disponible,
        // se utilizará el modo claro predeterminado.
    }
})();
</script>

    <link rel="stylesheet" href="pagina_principal.css/Estilos2.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <header class="barra-superior barra-detalle">

    <div class="barra-contenido">

        <!-- LOGO Y NOMBRE DEL SISTEMA -->

        <a href="pagina_principal.php" class="marca-institucional">

            <img src="imagenes/logo.png"
                 alt="Logo del IVSS"
                 class="marca-logo">

            <div class="marca-texto">
                <strong>IVSS</strong>
                <span>Sistema de Mesa de Ayuda</span>
            </div>

        </a>

        <!-- NAVEGACIÓN -->

        <div class="acciones-nav">

            <a href="pagina_principal.php"
   class="cerrar-sesion"
   aria-label="Volver al panel"
   title="Volver al panel">

    <span aria-hidden="true">←</span>

</a>

            
<details class="menu-usuario">

    <!-- BOTÓN DE PERFIL -->

    <summary class="boton-usuario"
             aria-label="Abrir menú de usuario"
             title="Mi cuenta">

        <span class="icono-usuario">

            <svg viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="2"
                 stroke-linecap="round"
                 stroke-linejoin="round">

                <circle cx="12" cy="8" r="4"></circle>

                <path d="M4.5 21a7.5 7.5 0 0 1 15 0"></path>

            </svg>

        </span>

    </summary>


    <!-- CONTENIDO DEL MENÚ -->

    <div class="contenido-menu-usuario">

        <div class="informacion-cuenta">

            <span class="etiqueta-cuenta">
                INFORMACIÓN DEL USUARIO
            </span>

            <strong class="nombre-cuenta">
                <?= htmlspecialchars($_SESSION['usuario'] ?? 'Usuario', ENT_QUOTES, 'UTF-8') ?>
            </strong>

            <span class="correo-cuenta">
                <?= htmlspecialchars($_SESSION['correo'] ?? 'Correo no disponible', ENT_QUOTES, 'UTF-8') ?>
            </span>

            <span class="rol-cuenta">
                <?= htmlspecialchars(ucfirst($rolActual ?? 'solicitante'), ENT_QUOTES, 'UTF-8') ?>
            </span>

        </div>

        <div class="separador-menu"></div>

        <button
    type="button"
    class="opcion-menu"
    data-theme-toggle
    title="Cambiar a modo oscuro">

    <span class="icono-opcion" aria-hidden="true">☾</span>

    <span class="texto-tema">Modo oscuro</span>

</button>

        

        <button type="button" class="opcion-menu">
            <span class="icono-opcion">⚿</span>
            <span>Cambiar contraseña</span>
        </button>

        <div class="separador-menu"></div>

        <a href="cerrar_sesion.php"
           class="opcion-menu opcion-cerrar">

            <span class="icono-opcion">↪</span>
            <span>Cerrar sesión</span>

        </a>

    </div>

</details>


        </div>

    </div>

</header>

    <main>
       

<?php if (!empty($mensaje)): ?>

<script>

    Swal.fire({

        
icon: <?php

    echo json_encode(
        $tipo_mensaje === 'exito'
            ? 'success'
            : ($tipo_mensaje === 'info' ? 'info' : 'error')
    );

?>,

title: <?php

    echo json_encode(
        $tipo_mensaje === 'exito'
            ? '¡Cambios guardados!'
            : ($tipo_mensaje === 'info'
                ? 'Sin cambios'
                : 'No se pudieron guardar los cambios')
    );

?>,

        text: <?php echo json_encode($mensaje, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,

       confirmButtonText: 'Aceptar',

        buttonsStyling: false,

        customClass: {
         popup: 'alerta-ivss',
        title: 'alerta-ivss-titulo',
        htmlContainer: 'alerta-ivss-texto',
        confirmButton: 'alerta-ivss-boton'
}

    });

</script>

<?php endif; ?>


        <section class="detalle-reporte" aria-labelledby="titulo-detalle">

    <!-- ENCABEZADO DEL REPORTE -->

    <div class="detalle-reporte-encabezado">

        <div>
            <span class="detalle-etiqueta">
                DETALLE DE SOLICITUD
            </span>

            <h2 id="titulo-detalle">
                Reporte #<?php echo htmlspecialchars($reporte['id']); ?>:
                <?php echo htmlspecialchars(
    $reporte['asunto'],
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
); ?>
            </h2>
        </div>

        <!-- ESTADO DEL REPORTE -->

        <span class="etiqueta-estado <?php
            echo ($reporte['estado'] === 'En proceso')
                ? 'estado-proceso'
                : (($reporte['estado'] === 'Resuelto')
                    ? 'estado-resuelto'
                    : 'estado-pendiente');
        ?>">
            <?php echo htmlspecialchars(
    $reporte['estado'],
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
); ?>
        </span>

    </div>


    <!-- INFORMACIÓN GENERAL -->

    <div class="detalle-reporte-grid">

        <div class="detalle-dato">
            <span>Fecha de registro</span>
            <strong>
                <?php echo htmlspecialchars(
    $reporte['fecha_creacion'] ?? '',
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
); ?>
            </strong>
        </div>

        <div class="detalle-dato">
            <span>Solicitante</span>
            <strong>
                <?php echo htmlspecialchars(
    $reporte['solicitante'],
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
); ?>
            </strong>
        </div>

        <div class="detalle-dato">
            <span>Departamento</span>
            <strong>
                <?php echo htmlspecialchars(
    $reporte['departamento'],
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
); ?>
            </strong>
        </div>

        <div class="detalle-dato">
            <span>Tipo de problema</span>
            <strong>
                <?php echo htmlspecialchars(
    $reporte['tipo_problema'],
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
); ?>
            </strong>
        </div>

        <div class="detalle-dato">
    <span>Prioridad</span>
    <strong>
        <?php
        $prioridadGuardada = $reporte['prioridad'] ?? '';

        $textosPrioridad = [
    'Baja' => 'Baja (de 10 a 15 días)',
    'Media' => 'Media (de 6 a 10 días)',
    'Alta' => 'Alta (de 1 a 5 días)'
];

        echo htmlspecialchars(
            $textosPrioridad[$prioridadGuardada] ?? $prioridadGuardada,
            ENT_QUOTES,
            'UTF-8'
        );
        ?>
    </strong>
</div>

        <div class="detalle-dato">
            <span>Técnico asignado</span>
            <strong>
                <?php echo htmlspecialchars(
    $reporte['tecnico_nombre'] ?? 'Ninguno',
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
); ?>
            </strong>
        </div>

    </div>


    <!-- DESCRIPCIÓN DEL PROBLEMA -->

    <div class="detalle-descripcion">

        <h3>Descripción detallada</h3>

        <p>
            <?php echo nl2br(
    htmlspecialchars(
        $reporte['descripcion'],
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    )
); ?>
        </p>

    </div>

</section>
        <?php if ($puedeGestionarReportes): ?>

<section class="panel-actualizacion">

    <!-- ENCABEZADO -->

    <div class="encabezado-actualizacion">

        <span class="detalle-etiqueta">
            ADMINISTRACIÓN
        </span>

        <h3>Gestionar reporte</h3>

        <p>
            Actualiza el estado de la solicitud y registra
            los avances de atención técnica.
        </p>

    </div>


    <!-- FORMULARIO -->

    <form method="POST"
          action="detalle_reporte.php?id=<?php echo (int)$reporte['id']; ?>"
          class="formulario-actualizacion">

          <input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars(
        $_SESSION['csrf_detalle_reporte'],
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
>

        <!-- ASIGNACIÓN DE TÉCNICO -->

        <?php if (empty($reporte['tecnico_id'])): ?>

            <div class="asignacion-tecnico">

                <input type="checkbox"
                       id="asignarse"
                       name="asignarse"
                       value="1">

                <label for="asignarse">
                    Asignarme este reporte como técnico responsable
                </label>

            </div>

        <?php endif; ?>


        <!-- CAMBIAR ESTADO -->

        <div class="campo-actualizacion">

            <label for="estado">
                Estado de la solicitud
            </label>

            <select id="estado" name="estado">

                <option value="Pendiente"
                    <?php echo ($reporte['estado'] === 'Pendiente') ? 'selected' : ''; ?>>
                    Pendiente
                </option>

                <option value="En proceso"
                    <?php echo ($reporte['estado'] === 'En proceso') ? 'selected' : ''; ?>>
                    En proceso
                </option>

                <option value="Resuelto"
                    <?php echo ($reporte['estado'] === 'Resuelto') ? 'selected' : ''; ?>>
                    Resuelto
                </option>

            </select>

        </div>


        <!-- OBSERVACIÓN TÉCNICA -->

        <div class="campo-actualizacion">

            <label for="comentario">
                Observación técnica
            </label>

            <textarea
                id="comentario"
                name="comentario"
                rows="4"
                placeholder="Escribe los avances, detalles de la solución o acciones realizadas..."></textarea>

        </div>


        <!-- BOTÓN -->

        <button type="submit" class="boton-guardar-cambios">
            Guardar cambios
        </button>


    </form>

</section>

<?php else: ?>

    <section
    class="aviso-consulta"
    aria-labelledby="titulo-consulta">
       <h3 id="titulo-consulta">Consulta de solicitud</h3>

        <p>
            Estás visualizando tu reporte.
            Solo el personal administrador puede modificar
            el estado o registrar observaciones.
        </p>

    </section>

<?php endif; ?>
        
        <!-- HISTORIAL DE OBSERVACIONES -->

<section class="panel-historial" aria-labelledby="titulo-historial">

    <!-- ENCABEZADO -->

    <div class="encabezado-historial">

        <span class="detalle-etiqueta">
            SEGUIMIENTO
        </span>

        <h3 id="titulo-historial">
            Historial de observaciones
        </h3>

        <p>
            Consulta los avances y las acciones realizadas
            durante la atención de esta solicitud.
        </p>

    </div>


    <!-- COMPROBAR SI EXISTEN OBSERVACIONES -->

    <?php if (empty($observaciones)): ?>

        <div class="historial-vacio">

            <p>
                Todavía no hay observaciones registradas
                para este reporte.
            </p>

        </div>

    <?php else: ?>


        <!-- LISTADO DE OBSERVACIONES -->

        <div class="lista-historial">

            <?php foreach ($observaciones as $obs): ?>

                <article class="item-historial">

                    <!-- INFORMACIÓN DEL TÉCNICO Y FECHA -->

                    <div class="meta-historial">

                        <strong>
                            <?php echo htmlspecialchars($obs['tecnico'], ENT_QUOTES, 'UTF-8'); ?>
                        </strong>

                        <time>
                            <?php echo htmlspecialchars($obs['fecha'], ENT_QUOTES, 'UTF-8'); ?>
                        </time>

                    </div>


                    <!-- CONTENIDO DE LA OBSERVACIÓN -->

                    <div class="contenido-observacion">

                        <p>
                            <?php echo nl2br(htmlspecialchars($obs['comentario'], ENT_QUOTES, 'UTF-8')); ?>
                        </p>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>
    </main>
    <script src="script_pagina/script2.js" defer></script>
</body>
</html>
