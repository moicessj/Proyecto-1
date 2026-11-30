<?php
session_start();

// Comprueba si el usuario ha iniciado sesión; si no, lo redirige al index (login)
if (!isset($_SESSION['id_usuario'])) {
    header("Location: index.php");
    exit();
}

require_once __DIR__ . "/conexion.php";

$usuario_id = null;
$rol_usuario = null;
$lista_reportes = [];
$error_consulta = '';

try {
    // 1. Obtener id_usuario y rol del usuario autenticado
    $sqlUser = "SELECT id_usuario, rol
            FROM public.usuario
            WHERE id_usuario = :id_usuario
            LIMIT 1";

$stmtUser = $conexion->prepare($sqlUser);

$stmtUser->execute([
    ':id_usuario' => $_SESSION['id_usuario']
]);

$datosUser = $stmtUser->fetch(PDO::FETCH_ASSOC);
    if ($datosUser) {
       $usuario_id = $datosUser['id_usuario'];
$rol_usuario = $datosUser['rol'];

if (!in_array($rol_usuario, ['solicitante', 'administrador'], true)) {
        http_response_code(403);
        exit("No tienes un rol autorizado para acceder al sistema.");
    }

    // Guardar el rol en la sesión correctamente
    $_SESSION['rol'] = $rol_usuario;

    // A partir de aquí continúa el código normal para listar reportes y estadísticas...



$_SESSION['rol'] = $rol_usuario;

        // Capturar el filtro de estado seleccionado
        $filtro_estado = trim($_GET['estado'] ?? '');

        // Construir condiciones dinámicas de forma segura
        $condiciones = [];
        $parametros = [];

        // Si es solicitante, restringir solo a sus reportes
        if ($rol_usuario === 'solicitante') {
    $condiciones[] = "r.usuario_id = :usuario_id";
    $parametros[':usuario_id'] = $usuario_id;
}

        // Filtro por estado
        if (!empty($filtro_estado)) {
            $condiciones[] = "r.estado = :estado";
            $parametros[':estado'] = $filtro_estado;
        }


        $whereSQL = "";
        if (!empty($condiciones)) {
            $whereSQL = "WHERE " . implode(" AND ", $condiciones);
        }

        $sqlRep = "SELECT r.id, r.fecha_creacion, u.departamento, u.\"nombre_Completo\" AS solicitante, 
                          r.tipo_problema, r.asunto, r.prioridad, r.estado, t.\"nombre_Completo\" AS tecnico
                   FROM public.reportes r
                   INNER JOIN public.usuario u ON r.usuario_id = u.id_usuario
                   LEFT JOIN public.usuario t ON r.tecnico_id = t.id_usuario
                   $whereSQL
                   ORDER BY r.fecha_creacion DESC";

        $stmtRep = $conexion->prepare($sqlRep);
        $stmtRep->execute($parametros);
        $lista_reportes = $stmtRep->fetchAll(PDO::FETCH_ASSOC);

        // 3. Si es administrador o técnico, calcular las estadísticas del panel de control
        $stats = [
            'total' => 0,
            'pendientes' => 0,
            'en_proceso' => 0,
            'resueltos' => 0
        ];

        if ($rol_usuario === 'administrador') {
            $sqlStats = "SELECT 
                            COUNT(*) AS total,
                            COUNT(*) FILTER (WHERE estado = 'Pendiente') AS pendientes,
                            COUNT(*) FILTER (WHERE estado = 'En proceso') AS en_proceso,
                            COUNT(*) FILTER (WHERE estado = 'Resuelto') AS resueltos
                         FROM public.reportes";
            $stmtStats = $conexion->prepare($sqlStats);
            $stmtStats->execute();
            $resultadoStats = $stmtStats->fetch(PDO::FETCH_ASSOC);

            if ($resultadoStats) {
                $stats = $resultadoStats;
            }
        }
    }
} catch (Exception $e) {
    $error_consulta = "No se pudieron cargar los reportes: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportes del IVSS</title>
    <link rel="stylesheet"
      href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="pagina_principal.css/Estilos2.css">
    <link rel="icon" type="image/png" href="imagenes/logo.png">
</head>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<body>
       <!-- BARRA DE NAVEGACIÓN INSTITUCIONAL -->

<header class="barra-superior">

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


        <!-- MENÚ PRINCIPAL -->

        
<nav class="navegacion-principal"
     aria-label="Menú principal">

    <ul>

        <!-- INICIO -->

        <li>
            <a href="pagina_principal.php"
               class="enlace-activo"
               aria-current="page">

                Inicio

            </a>
        </li>


        <!-- MIS REPORTES -->

        <li>
            <a href="#listado-reportes">

                <?= ($rol_usuario === 'solicitante')
                    ? 'Mis reportes'
                    : 'Reportes' ?>

            </a>
        </li>


        <!-- NUEVO REPORTE -->

        <?php if ($rol_usuario === 'solicitante'): ?>

            <li>

                <button
                    type="button"
                    id="abrir-modal-reporte"
                    class="boton-nav-reporte"
                    aria-haspopup="dialog"
                    aria-controls="modal-reporte"
                    aria-expanded="false">

                    Nuevo reporte

                </button>

            </li>

        <?php endif; ?>

    </ul>

</nav>



        <!-- USUARIO Y CIERRE DE SESIÓN -->

        
<!-- USUARIO Y MENÚ DESPLEGABLE -->


<div class="acciones-nav">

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

            <!-- INFORMACIÓN DEL USUARIO -->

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
                    <?= htmlspecialchars(ucfirst($rol_usuario ?? 'solicitante'), ENT_QUOTES, 'UTF-8') ?>
                </span>

            </div>

            <div class="separador-menu"></div>

            <!-- MODO OSCURO -->

            <button type="button" class="opcion-menu">
                <span class="icono-opcion">☾</span>
                <span>Modo oscuro</span>
                <span class="estado-proximamente">Próximamente</span>
            </button>

            <!-- AUTENTICADOR -->

            <button type="button" class="opcion-menu">
                <span class="icono-opcion">♧</span>
                <span>Configurar autenticador</span>
            </button>

            <!-- CAMBIAR CONTRASEÑA -->

            <button type="button" class="opcion-menu">
                <span class="icono-opcion">⚿</span>
                <span>Cambiar contraseña</span>
            </button>

            <div class="separador-menu"></div>

            <!-- CERRAR SESIÓN -->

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


<?php if ($rol_usuario === 'solicitante'): ?>


<?php

    // Comprobar si existe un mensaje
    $hayMensajeReporte = isset($_SESSION['mensaje_reporte']);

    // Guardar el contenido del mensaje
    $mensajeReporte = $_SESSION['mensaje_reporte'] ?? '';

    // Obtener el tipo de mensaje
    $tipoMensajeReporte = $_SESSION['tipo_mensaje'] ?? '';

    // Comprobar si ocurrió un error
    $esErrorReporte = $hayMensajeReporte && $tipoMensajeReporte !== 'exito';

    // Limpiar los mensajes de sesión
    unset(
        $_SESSION['mensaje_reporte'],
        $_SESSION['tipo_mensaje']
    );

?>


<!-- =====================================
     MODAL DE REGISTRO DE REPORTES
===================================== -->

<dialog
    id="modal-reporte"
    class="modal-reporte"
    aria-labelledby="titulo-modal-reporte"
    data-auto-open="<?php echo $esErrorReporte ? 'true' : 'false'; ?>">

    <div class="contenido-modal-reporte">

        <!-- ENCABEZADO -->

        <div class="encabezado-modal-reporte">

            <div class="encabezado-formulario">

                <h3 id="titulo-modal-reporte">
                    Registrar Nuevo Reporte
                </h3>

                <p>
                    Completa los siguientes campos para enviar tu solicitud de soporte técnico.
                </p>

            </div>

            <!-- BOTÓN PARA CERRAR -->

            <button
                type="button"
                id="cerrar-modal-reporte"
                class="boton-cerrar-modal"
                aria-label="Cerrar formulario">

                <span aria-hidden="true">&times;</span>

            </button>

        </div>


        <!-- MENSAJE DE RESPUESTA -->

       
<?php if ($esErrorReporte): ?>

    <?php

        $colorBordeMensaje = '#c62828';

        $colorTextoMensaje = '#b71c1c';

    ?>

    <div
        role="alert"
        style="
            padding: 0.8rem;
            margin-bottom: 1rem;
            border-left: 4px solid <?php echo $colorBordeMensaje; ?>;
            font-weight: bold;
            color: <?php echo $colorTextoMensaje; ?>;
        ">

        <?php
            echo htmlspecialchars(
                $mensajeReporte,
                ENT_QUOTES,
                'UTF-8'
            );
        ?>

    </div>

<?php endif; ?>


        <!-- FORMULARIO -->

        <form
            action="registrar_reporte.php"
            method="POST"
            class="formulario-reporte">


            
<div class="grupo-campo">

    <label for="departamento">
        Departamento
    </label>

    <select id="departamento" name="departamento" required>

        <option value="" disabled selected>
            Seleccione una opción
        </option>

        <option value="Sistemas">Sistemas</option>

        <option value="Infraestructura">Infraestructura</option>

        <option value="Seguridad">Seguridad</option>

    </select>

</div>



            <div class="grupo-campo">

                <label for="tipo_problema">
                    Tipo de problema
                </label>

                <select
                    id="tipo_problema"
                    name="tipo_problema"
                    required>

                    <option value="" disabled selected>
                        Seleccione una opción
                    </option>

                    <option value="Computadora">Computadora</option>
                    <option value="Impresora">Impresora</option>
                    <option value="Internet">Internet</option>
                    <option value="Software">Software</option>
                    <option value="Otros">Otros</option>

                </select>

            </div>


            <div class="grupo-campo">

                <label for="asunto">
                    Asunto
                </label>

                <input
                    type="text"
                    id="asunto"
                    name="asunto"
                    required>

            </div>


            <div class="grupo-campo">

                <label for="descripcion">
                    Descripción detallada
                </label>

                <textarea
                    id="descripcion"
                    name="descripcion"
                    rows="4"
                    required></textarea>

            </div>


            <div class="grupo-campo">

                <label for="prioridad">
                    Prioridad
                </label>

                <select
                    id="prioridad"
                    name="prioridad"
                    required>

                    <option value="Baja">Baja</option>
                    <option value="Media" selected>Media</option>
                    <option value="Alta">Alta</option>

                </select>

            </div>


            <button
                type="submit"
                name="guardar_reporte"
                class="boton-enviar-reporte">

                Enviar Reporte

            </button>

        </form>

    </div>

</dialog>

<?php endif; ?>


    <main>
        <section class="seccion-bienvenida">
            <!-- Esto mostrará dinámicamente el nombre de la persona que haya iniciado sesión -->
            <h2>Bienvenido, <?= htmlspecialchars($_SESSION['usuario'] ?? 'Usuario', ENT_QUOTES, 'UTF-8') ?></h2>
<div class="bienvenida-descripcion">
    <p>
        Gestiona tus solicitudes de soporte técnico desde un solo lugar.
    </p>

    <div class="bienvenida-distintivo">
        <span aria-hidden="true">✓</span>
        Plataforma de atención institucional
    </div>
</div>
</section>





            <?php if ($rol_usuario === 'administrador'): ?>
        <section style="margin-top: 2rem; margin-bottom: 2rem;">
            <h3>Panel de Control (Resumen de Reportes)</h3>
            <div style="display: flex; gap: 1.5rem; flex-wrap: wrap; margin-top: 1rem;">
                <div style="border: 1px solid #ccc; padding: 1rem 1.5rem; min-width: 10rem;">
                    <span style="display: block; font-size: 0.9rem; color: #555;">Total de Reportes</span>
                    <strong style="font-size: 1.8rem; color: #243b55;"><?php echo (int)$stats['total']; ?></strong>
                </div>

                <div style="border: 1px solid #ccc; padding: 1rem 1.5rem; min-width: 10rem;">
                    <span style="display: block; font-size: 0.9rem; color: #555;">Pendientes</span>
                    <strong style="font-size: 1.8rem; color: #b71c1c;"><?php echo (int)$stats['pendientes']; ?></strong>
                </div>

                <div style="border: 1px solid #ccc; padding: 1rem 1.5rem; min-width: 10rem;">
                    <span style="display: block; font-size: 0.9rem; color: #555;">En Proceso</span>
                    <strong style="font-size: 1.8rem; color: #e65100;"><?php echo (int)$stats['en_proceso']; ?></strong>
                </div>

                <div style="border: 1px solid #ccc; padding: 1rem 1.5rem; min-width: 10rem;">
                    <span style="display: block; font-size: 0.9rem; color: #555;">Resueltos</span>
                    <strong style="font-size: 1.8rem; color: #1b5e20;"><?php echo (int)$stats['resueltos']; ?></strong>
                </div>
            </div>
        </section>
    <?php endif; ?>


  


    <section id="listado-reportes" style="margin-top: 3rem;">
    <h3>Listado de Reportes</h3>

<!-- =====================================
     FILTROS DEL LISTADO DE REPORTES
===================================== -->

<form method="GET"
      action="pagina_principal.php"
      class="filtros-reportes">

    <!-- FILTRO POR ESTADO -->

    <div class="campo-filtro">

        <label for="estado">
            Estado:
        </label>

        <select id="estado" name="estado">

            <option value="">
                Todos
            </option>

            <option value="Pendiente"
                <?= (($_GET['estado'] ?? '') === 'Pendiente') ? 'selected' : '' ?>>

                Pendiente

            </option>

            <option value="En proceso"
                <?= (($_GET['estado'] ?? '') === 'En proceso') ? 'selected' : '' ?>>

                En proceso

            </option>

            <option value="Resuelto"
                <?= (($_GET['estado'] ?? '') === 'Resuelto') ? 'selected' : '' ?>>

                Resuelto

            </option>

        </select>

    </div>


    <!-- BOTONES DEL FILTRO -->

    <div class="acciones-filtro">

        <button type="submit" class="boton-filtrar">
            Filtrar
        </button>

        <a href="pagina_principal.php#listado-reportes"
           class="boton-limpiar">

            Limpiar

        </a>

    </div>

</form>

    <?php if (!empty($error_consulta)): ?>
        <p style="color: #b71c1c; font-weight: bold;"><?php echo htmlspecialchars($error_consulta); ?></p>
    <?php elseif (empty($lista_reportes)): ?>
        <p>No hay reportes registrados en este momento.</p>
    <?php else: ?>
        
<!-- =====================================
     TABLA DATATABLES - REPORTES
===================================== -->

<div class="tabla-reportes-contenedor">

    <table id="tabla-reportes"
           class="display nowrap"
           style="width:100%">

        <thead>
            <tr>
                <th>Código</th>
                <th>Fecha</th>
                <th>Departamento</th>
                <th>Solicitante</th>
                <th>Problema</th>
                <th>Asunto</th>
                <th>Prioridad</th>
                <th>Estado</th>
                <th>Técnico</th>
            </tr>
        </thead>

        <tbody>

            <?php foreach ($lista_reportes as $rep): ?>

                <?php

                // Determinar la clase visual del estado

                $claseEstado = 'estado-pendiente';

                if ($rep['estado'] === 'Resuelto') {

                    $claseEstado = 'estado-resuelto';

                } elseif ($rep['estado'] === 'En proceso') {

                    $claseEstado = 'estado-proceso';

                }


                // Determinar la clase visual de prioridad

                $clasePrioridad = 'prioridad-media';

                if ($rep['prioridad'] === 'Alta') {

                    $clasePrioridad = 'prioridad-alta';

                } elseif ($rep['prioridad'] === 'Baja') {

                    $clasePrioridad = 'prioridad-baja';

                }

                ?>

                <tr>

                    <!-- CÓDIGO -->
                    <td data-label="Código">
                        <a class="enlace-codigo-reporte"
                           href="detalle_reporte.php?id=<?= (int)$rep['id'] ?>">

                            #<?= htmlspecialchars($rep['id'], ENT_QUOTES, 'UTF-8') ?>

                        </a>
                    </td>

                    <!-- FECHA -->
                    <td data-label="Fecha">
                        <?= htmlspecialchars($rep['fecha_creacion'], ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <!-- DEPARTAMENTO -->
                    <td data-label="Departamento">
                        <?= htmlspecialchars($rep['departamento'], ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <!-- SOLICITANTE -->
                    <td data-label="Solicitante">
                        <?= htmlspecialchars($rep['solicitante'], ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <!-- PROBLEMA -->
                    <td data-label="Problema">
                        <?= htmlspecialchars($rep['tipo_problema'], ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <!-- ASUNTO -->
                    <td data-label="Asunto">
                        <?= htmlspecialchars($rep['asunto'], ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <!-- PRIORIDAD -->
                    <td data-label="Prioridad">
                        <span class="etiqueta-prioridad <?= $clasePrioridad ?>">

                            <?= htmlspecialchars($rep['prioridad'], ENT_QUOTES, 'UTF-8') ?>

                        </span>
                    </td>

                    <!-- ESTADO -->
                    <td data-label="Estado">
                        <span class="etiqueta-estado-tabla <?= $claseEstado ?>">

                            <?= htmlspecialchars($rep['estado'], ENT_QUOTES, 'UTF-8') ?>

                        </span>
                    </td>

                    <!-- TÉCNICO -->
                    <td data-label="Técnico">
                        <?= htmlspecialchars($rep['tecnico'] ?? 'Sin asignar', ENT_QUOTES, 'UTF-8') ?>
                    </td>

                </tr>

            <?php endforeach; ?>

        </tbody>

    </table>

</div>

    <?php endif; ?>
</section>

    </main>
    <!-- =====================================
     BIBLIOTECA JQUERY
===================================== -->

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>


<!-- =====================================
     BIBLIOTECA JAVASCRIPT DATATABLES
===================================== -->

<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>

<!-- =====================================
     CONFIGURACIÓN DE DATATABLES
===================================== -->

<script>

$(document).ready(function () {

    // Identificar la tabla de reportes
    const tablaReportes = $('#tabla-reportes');

    // Comprobar que la tabla exista antes de inicializarla
    if (tablaReportes.length === 0) {
        return;
    }

    // Inicializar DataTables
    tablaReportes.DataTable({

        // CONFIGURACIÓN DEL IDIOMA
        language: {

            decimal: ",",

            emptyTable: "No hay reportes disponibles",

            info: "Mostrando _START_ a _END_ de _TOTAL_ reportes",

            infoEmpty: "Mostrando 0 a 0 de 0 reportes",

            infoFiltered: "(filtrado de _MAX_ reportes en total)",

            lengthMenu: "Mostrar _MENU_ reportes",

            loadingRecords: "Cargando...",

            processing: "Procesando...",

            search: "Buscar:",

            zeroRecords: "No se encontraron reportes coincidentes",

            paginate: {

                first: "Primero",

                last: "Último",

                next: "Siguiente",

                previous: "Anterior"

            }

        },


        // CANTIDAD INICIAL DE REGISTROS
        pageLength: 10,


        // OPCIONES DE CANTIDAD DE REGISTROS
        lengthMenu: [

            [10, 25, 50, 100],

            [10, 25, 50, 100]

        ],


        // PERMITIR ORDENAR LAS COLUMNAS
        ordering: true,


        // CONSERVAR EL ORDEN ORIGINAL DE PHP AL INICIAR
        order: [],


        // ACTIVAR BUSCADOR
        searching: true,


        // ACTIVAR PAGINACIÓN
        paging: true,


        // MOSTRAR INFORMACIÓN DE REGISTROS
        info: true,


        // PERMITIR DESPLAZAMIENTO HORIZONTAL
        scrollX: true,


        // AJUSTE AUTOMÁTICO DE COLUMNAS
        autoWidth: false

    });

});

</script>


<script src="script_pagina/script2.js" defer></script>


<?php if (
    isset($hayMensajeReporte, $tipoMensajeReporte, $mensajeReporte) &&
    $hayMensajeReporte &&
    $tipoMensajeReporte === 'exito'
): ?>

<script>

    Swal.fire({

        icon: 'success',

        title: '¡Reporte registrado!',

        text: <?php echo json_encode($mensajeReporte, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,

        confirmButtonText: 'Aceptar',

        confirmButtonColor: '#244A73'

    });

</script>

<?php endif; ?>


</body>
</html>