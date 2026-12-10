<?php
require_once __DIR__ . '/config/sesion.php';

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

    $sqlUser = "SELECT
                id_usuario,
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

$datosUser = $stmtUser->fetch(PDO::FETCH_ASSOC);
// Comprobar que la cuenta siga activa
if (!$datosUser || (int)$datosUser['activo'] !== 1) {

    // Eliminar los datos de la sesión
    $_SESSION = [];

    // Destruir la sesión
    session_destroy();

    // Regresar al inicio de sesión
    header("Location: index.php?form=login");
    exit();
}
    if ($datosUser) {
       $usuario_id = $datosUser['id_usuario'];
$rol_usuario = $datosUser['rol'];

if (!in_array($rol_usuario, ['solicitante', 'administrador', 'tecnico'], true)) {
        http_response_code(403);
        exit("No tienes un rol autorizado para acceder al sistema.");
    }

    // Guardar el rol en la sesión correctamente
    $_SESSION['rol'] = $rol_usuario;

    // Crear protección CSRF para cambiar contraseña
if (empty($_SESSION['csrf_cambiar_contrasena'])) {
    $_SESSION['csrf_cambiar_contrasena'] = bin2hex(random_bytes(32));
}

// Protección CSRF para cerrar sesión
if (empty($_SESSION['csrf_cerrar_sesion'])) {
    $_SESSION['csrf_cerrar_sesion'] = bin2hex(
        random_bytes(32)
    );
}

// Protección CSRF para registrar reportes
if (empty($_SESSION['csrf_reporte'])) {
    $_SESSION['csrf_reporte'] = bin2hex(random_bytes(32));
}

    // A partir de aquí continúa el código normal para listar reportes y estadísticas...



$_SESSION['rol'] = $rol_usuario;

        

        // Construir condiciones dinámicas de forma segura
        $condiciones = [];
        $parametros = [];

        // Si es solicitante, restringir solo a sus reportes
        if ($rol_usuario === 'solicitante') {
    $condiciones[] = "r.usuario_id = :usuario_id";
    $parametros[':usuario_id'] = $usuario_id;
}

        

        $whereSQL = "";
        if (!empty($condiciones)) {
            $whereSQL = "WHERE " . implode(" AND ", $condiciones);
        }

        // Preparar la columna del técnico según el rol
$columnaTecnico = "";
$joinTecnico = "";

if ($rol_usuario !== 'solicitante') {

    $columnaTecnico = ', t."nombre_Completo" AS tecnico';

    $joinTecnico = '
        LEFT JOIN public.usuario t
        ON r.tecnico_id = t.id_usuario
    ';

}

// Consultar los reportes
$sqlRep = "SELECT
                r.id,
                r.fecha_creacion,
                u.departamento,
                u.\"nombre_Completo\" AS solicitante,
                r.tipo_problema,
                r.asunto,
                r.prioridad,
                r.estado
                $columnaTecnico

           FROM public.reportes r

           INNER JOIN public.usuario u
           ON r.usuario_id = u.id_usuario

           $joinTecnico

           $whereSQL

           ORDER BY r.fecha_creacion DESC";

        $stmtRep = $conexion->prepare($sqlRep);
        $stmtRep->execute($parametros);
        $lista_reportes = $stmtRep->fetchAll(PDO::FETCH_ASSOC);

        
// 3. Calcular las estadísticas del administrador

$stats = [
    'total' => 0,
    'pendientes' => 0,
    'en_proceso' => 0,
    'resueltos' => 0
];

if (in_array($rol_usuario, ['administrador', 'tecnico'], true)) {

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

        


    } // Cierra el if ($datosUser)

 } catch (PDOException $e) {

    $error_consulta = "No se pudieron cargar los reportes.";

    error_log($e->getMessage());

}
?>


<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportes del IVSS</title>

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

    <link rel="stylesheet"
      href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="pagina_principal.css/Estilos2.css">
    <link rel="icon" type="image/png" href="imagenes/logo.png">
</head>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<body class="pagina-principal">
       <!-- BARRA DE NAVEGACIÓN INSTITUCIONAL -->

<header class="barra-superior">

    <div class="barra-contenido">

        <!-- LOGO Y NOMBRE DEL SISTEMA -->

        <div class="marca-institucional">

    <img src="imagenes/logo.png"
         alt="Logo del IVSS"
         class="marca-logo">

    <div class="marca-texto">
        <strong>IVSS</strong>
        <span>Sistema de Mesa de Ayuda</span>
    </div>

</div>

        <button
            type="button"
            class="boton-menu-movil"
            aria-label="Abrir menú de navegación"
            aria-controls="navegacion-principal"
            aria-expanded="false">
            <span aria-hidden="true"></span>
            <span aria-hidden="true"></span>
            <span aria-hidden="true"></span>
        </button>

        <!-- MENÚ PRINCIPAL -->

        
<nav class="navegacion-principal"
     id="navegacion-principal"
     aria-label="Menú principal">

    <ul>

        

        <?php if ($rol_usuario === 'administrador'): ?>

    <li>

        <button
            type="button"
            id="abrir-modal-usuarios"
            class="boton-nav-reporte"
            aria-haspopup="dialog"
            aria-controls="modal-usuarios"
            aria-expanded="false">

            Usuarios

        </button>

    </li>

    <li>
    <button
        type="button"
        id="abrir-modal-crear-admin"
        class="boton-nav-reporte"
        aria-haspopup="dialog"
        aria-controls="modal-crear-admin"
        aria-expanded="false">

        Crear usuario

    </button>
</li>

<?php endif; ?>

        <!-- NUEVO REPORTE -->

        <?php if (in_array($rol_usuario, ['solicitante', 'administrador'], true)): ?>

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

            
<!-- CAMBIAR TEMA -->
<button
    type="button"
    class="opcion-menu"
    data-theme-toggle
    title="Cambiar a modo oscuro">

    <span class="icono-opcion" aria-hidden="true">☾</span>

    <span class="texto-tema">Modo oscuro</span>

</button>


            

            
<!-- CAMBIAR CONTRASEÑA -->

<button
    type="button"
    id="abrir-modal-cambiar-contrasena"
    class="opcion-menu"
    aria-haspopup="dialog"
    aria-controls="modal-cambiar-contrasena"
    aria-expanded="false">

    <span class="icono-opcion">⚿</span>

    <span>Cambiar contraseña</span>

</button>

  




            <!-- CERRAR SESIÓN -->

            <form
    action="cerrar_sesion.php"
    method="POST"
    class="form-cerrar-sesion">

    <input
        type="hidden"
        name="csrf_token"
        value="<?= htmlspecialchars(
            $_SESSION['csrf_cerrar_sesion'],
            ENT_QUOTES,
            'UTF-8'
        ) ?>"
    >

    <button
        type="submit"
        class="opcion-menu opcion-cerrar">

        <span class="icono-opcion">↪</span>
        <span>Cerrar sesión</span>

    </button>

</form>

            </div>

        </details>

    </div>

</div>

       

    </header>


<?php if (in_array($rol_usuario, ['solicitante', 'administrador'], true)): ?>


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


        <div class="mensaje-error-reporte" role="alert"
        
        >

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

<input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars(
        $_SESSION['csrf_reporte'],
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
>
            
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

        <option value="Telecomunicaciones">Telecomunicaciones</option>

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
                    maxlength="150"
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

    <option value="Baja">Baja (de 10 a 15 días)</option>

    <option value="Media" selected>
        Media (de 6 a 10 días)
    </option>

    <option value="Alta">Alta (de 1 a 5 días)</option>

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

<?php if ($rol_usuario === 'administrador'): ?>

    <?php
// Crear protección CSRF para la gestión de usuarios
if (empty($_SESSION['csrf_gestion_usuarios'])) {
    $_SESSION['csrf_gestion_usuarios'] = bin2hex(random_bytes(32));
}
?>
<!-- =====================================
     MODAL DE GESTIÓN DE USUARIOS
===================================== -->

<dialog
    id="modal-usuarios"
    class="modal-reporte modal-usuarios"
    aria-labelledby="titulo-modal-usuarios">

    <div class="contenido-modal-reporte contenido-modal-usuarios">

        <!-- ENCABEZADO -->

        <div class="encabezado-modal-reporte">

            <div class="encabezado-formulario">

                <h3 id="titulo-modal-usuarios">
                    Gestión de usuarios
                </h3>

                <p>
                    Consulta y administra las cuentas registradas
                    en el Sistema de Mesa de Ayuda IVSS.
                </p>

            </div>

            <!-- BOTÓN CERRAR -->

            <button
                type="button"
                id="cerrar-modal-usuarios"
                class="boton-cerrar-modal"
                aria-label="Cerrar gestión de usuarios">

                <span aria-hidden="true">&times;</span>

            </button>

        </div>


        <!-- TABLA DE USUARIOS -->

        <div class="tabla-usuarios-contenedor">

<!-- INDICADOR DE CARGA DE USUARIOS -->
<div
    id="cargando-usuarios"
    class="cargando-usuarios"
    role="status"
    aria-live="polite">

    <span
        class="spinner-usuarios"
        aria-hidden="true">
    </span>

    <span>Cargando usuarios...</span>

</div>

            <table
                id="tabla-usuarios"
                class="display nowrap"
                style="width:100%">

                <thead>

                    <tr>

                        <th>ID</th>

                        <th>Nombre completo</th>

                        <th>Correo</th>

                        <th>Departamento</th>

                        <th>Rol</th>

                        <th>Estado</th>

                        <th>Acciones</th>

                    </tr>

                </thead>

                <tbody>
                </tbody>

            </table>

            <p class="ayuda-desplazamiento-tabla">
                Desliza horizontalmente para ver todas las columnas.
            </p>

        </div>

    </div>

</dialog>

<!-- =====================================
     MODAL DE EDICIÓN DE USUARIOS
===================================== -->

<dialog
    id="modal-editar-usuario"
    class="modal-reporte modal-editar-usuario"
    aria-labelledby="titulo-editar-usuario">

    <div class="contenido-modal-reporte">

        <div class="encabezado-modal-reporte">

            <div class="encabezado-formulario">

                <h3 id="titulo-editar-usuario">
                    Editar usuario
                </h3>

                <p>
                    Modifica los datos de la cuenta seleccionada.
                </p>

            </div>

            <button
                type="button"
                id="cerrar-edicion-usuario"
                class="boton-cerrar-modal"
                aria-label="Cerrar formulario">

                <span aria-hidden="true">&times;</span>

            </button>

        </div>


        <form
            id="form-editar-usuario"
            action="actualizar_usuario.php"
            method="POST"
            class="formulario-reporte">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    $_SESSION['csrf_gestion_usuarios'],
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>">

            <input
                type="hidden"
                id="editar-id-usuario"
                name="id_usuario">


            <div class="grupo-campo">

                <label for="editar-nombre-usuario">
                    Nombre completo
                </label>

                <input
                    type="text"
                    id="editar-nombre-usuario"
                    name="nombre_completo"
                    minlength="2"
                    maxlength="100"
                    required>

            </div>


            <div class="grupo-campo">

                <label for="editar-correo-usuario">
                    Correo electrónico
                </label>

                <input
                    type="email"
                    id="editar-correo-usuario"
                    name="correo"
                    maxlength="254"
                    required>

                <small>
                    Se permiten cuentas Gmail y Hotmail.
                </small>

            </div>


            <div class="grupo-campo">

                <label for="editar-departamento-usuario">
                    Departamento
                </label>

                <select
    id="editar-departamento-usuario"
    name="departamento"
    required
>
    <option value="" disabled selected>Seleccionar una opción</option>
    <option value="Sistemas">Sistemas</option>
    <option value="Infraestructura">Infraestructura</option>
    <option value="Seguridad">Seguridad</option>
    <option value="Telecomunicaciones">Telecomunicaciones</option>
</select>
            </div>


            <div class="grupo-campo">

                <label for="editar-rol-usuario">
                    Rol del usuario
                </label>

                <select
                    id="editar-rol-usuario"
                    name="rol"
                    required>

                    <option value="solicitante">
                        Solicitante
                    </option>

                    <option value="administrador">
                        Administrador
                    </option>

                    <option value="tecnico">
                        Técnico
                    </option>

                </select>

            </div>


            <div class="acciones-formulario-usuario">

                <button
                    type="button"
                    id="cancelar-edicion-usuario"
                    class="boton-cancelar-usuario">

                    Cancelar

                </button>

                <button
                    type="submit"
                    class="boton-enviar-reporte">

                    Guardar cambios

                </button>

            </div>

        </form>

    </div>

</dialog>


<?php
// Crear un token de seguridad para el registro de administradores
if (empty($_SESSION['csrf_crear_admin'])) {
    $_SESSION['csrf_crear_admin'] = bin2hex(random_bytes(32));
}
?>

<!-- =========================================
     MODAL PARA CREAR ADMINISTRADORES
========================================= -->

<dialog
    id="modal-crear-admin"
    class="modal-reporte modal-crear-admin"
    aria-labelledby="titulo-modal-crear-admin">

    <div class="contenido-modal-reporte">

        <!-- ENCABEZADO -->

        <div class="encabezado-modal-reporte">

            <div class="encabezado-formulario">

                <h3 id="titulo-modal-crear-admin">
                    Crear usuario
                </h3>

                          <p>
                     Completa los siguientes campos para registrar una nueva cuenta de usuario.
                        </p>

            </div>

            <button
                type="button"
                id="cerrar-modal-crear-admin"
                class="boton-cerrar-modal"
                aria-label="Cerrar formulario">

                <span aria-hidden="true">&times;</span>

            </button>

        </div>


        <!-- FORMULARIO -->

        <form
            id="form-crear-admin"
            action="crear_administrador.php"
            method="POST"
            class="formulario-reporte">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    $_SESSION['csrf_crear_admin'],
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>">


            <!-- NOMBRE COMPLETO -->

            <div class="grupo-campo">

                <label for="nombre-admin">
                    Nombre completo
                </label>

                <input
                    type="text"
                    id="nombre-admin"
                    name="nombre_completo"
                    placeholder="Ingrese el nombre completo"
                    minlength="2"
                    maxlength="100"
                    autocomplete="name"
                    required>

            </div>

<!-- TIPO DE USUARIO -->

<div class="grupo-campo">

    <label for="rol-admin">
        Tipo de usuario
    </label>

    <select
        id="rol-admin"
        name="rol"
        required>

        <option value="" disabled selected>
            Seleccione el tipo de usuario
        </option>

        <option value="solicitante">
            Solicitante
        </option>

        <option value="tecnico">
            Técnico
        </option>

        <option value="administrador">
            Administrador
        </option>

    </select>

</div>

            <!-- CORREO ELECTRÓNICO -->

            <div class="grupo-campo">

                <label for="correo-admin-local">
                    Correo electrónico
                </label>

                <div class="correo-control">

                    <input
                        type="text"
                        id="correo-admin-local"
                        name="correo_local"
                        class="correo-local"
                        placeholder="Ingrese su correo"
                        maxlength="64"
                        pattern="[A-Za-z0-9.!#$%&'*+/=?^_`{|}~-]+"
                        autocomplete="off"
                        required>

                    <select
                        id="dominio-correo-admin"
                        name="dominio_correo"
                        class="dominio-correo"
                        aria-label="Dominio del correo"
                        required>

                        <option value="@gmail.com">
                            @gmail.com
                        </option>

                        <option value="@hotmail.com">
                            @hotmail.com
                        </option>

                    </select>

                </div>

            </div>


            <!-- CONTRASEÑA -->

            <div class="grupo-campo">

                <label for="contrasena-admin">
                    Contraseña
                </label>

                
<div class="campo-contrasena-admin">

    <input
        type="password"
        id="contrasena-admin"
        name="contrasena"
        placeholder="Ingrese una contraseña"
        minlength="8"
        pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s]).{8,}"
        autocomplete="new-password"
        required>

    <button
        type="button"
        id="ver-contrasena-admin"
        class="boton-ver-contrasena-admin"
        aria-label="Mostrar contraseña"
        aria-pressed="false">

        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true">

            <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/>
            <circle cx="12" cy="12" r="3"/>

        </svg>

    </button>

</div>


                <small class="ayuda-contrasena-admin">
                    Mínimo 8 caracteres, una mayúscula, una minúscula,
                    un número y un símbolo especial.
                </small>

            </div>


            <!-- CONFIRMAR CONTRASEÑA -->

            <div class="grupo-campo">

                <label for="confirmar-contrasena-admin">
                    Confirmar contraseña
                </label>

                <input
                    type="password"
                    id="confirmar-contrasena-admin"
                    name="confirmar_contrasena"
                    placeholder="Repita la contraseña"
                    minlength="8"
                    autocomplete="new-password"
                    required>

            </div>


            <!-- BOTÓN DE REGISTRO -->

            <button
                type="submit"
                id="guardar-admin"
                class="boton-enviar-reporte">

                Registrar usuario

            </button>

        </form>

    </div>

</dialog>


<?php endif; ?>
<!-- =========================================
     MODAL CAMBIAR CONTRASEÑA
========================================= -->

<dialog
    id="modal-cambiar-contrasena"
    class="modal-reporte"
    aria-labelledby="titulo-cambiar-contrasena">

    <div class="contenido-modal-reporte">

        <!-- ENCABEZADO -->

        <div class="encabezado-modal-reporte">

            <div class="encabezado-formulario">

                <h3 id="titulo-cambiar-contrasena">
                    Cambiar contraseña
                </h3>

                <p>
                    Introduce tu contraseña actual y establece una nueva.
                </p>

            </div>

            <button
                type="button"
                id="cerrar-modal-cambiar-contrasena"
                class="boton-cerrar-modal"
                aria-label="Cerrar ventana">

                <span aria-hidden="true">&times;</span>

            </button>

        </div>

        <!-- MENSAJES -->

        <div
            id="mensaje-cambiar-contrasena"
            role="alert"
            aria-live="polite"
            hidden>
        </div>

        <!-- FORMULARIO -->

        <form
            id="form-cambiar-contrasena"
            action="cambiar_contrasena.php"
            method="POST"
            class="formulario-reporte">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                    $_SESSION['csrf_cambiar_contrasena'],
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>">

            <div class="grupo-campo">

                <label for="modal-contrasena-actual">
                    Contraseña actual
                </label>

                <input
                    type="password"
                    id="modal-contrasena-actual"
                    name="contrasena_actual"
                    autocomplete="current-password"
                    placeholder="Introduce tu contraseña actual"
                    required>

            </div>

            <div class="grupo-campo">

                <label for="modal-nueva-contrasena">
                    Nueva contraseña
                </label>

                <input
                    type="password"
                    id="modal-nueva-contrasena"
                    name="nueva_contrasena"
                    minlength="8"
                    pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s]).{8,}"
                    autocomplete="new-password"
                    placeholder="Escribe tu nueva contraseña"
                    required>

                <small class="ayuda-contrasena-admin">
                    Mínimo 8 caracteres, una mayúscula,
                    una minúscula, un número y un símbolo especial.
                </small>

            </div>

            <div class="grupo-campo">

                <label for="modal-confirmar-contrasena">
                    Confirmar nueva contraseña
                </label>

                <input
                    type="password"
                    id="modal-confirmar-contrasena"
                    name="confirmar_contrasena"
                    minlength="8"
                    autocomplete="new-password"
                    placeholder="Repite tu nueva contraseña"
                    required>

            </div>

            <button
                type="submit"
                class="boton-enviar-reporte">

                Guardar nueva contraseña

            </button>

        </form>

    </div>

</dialog>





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





            <?php if (in_array($rol_usuario, ['administrador', 'tecnico'], true)): ?>

    <section class="panel-estadisticas" aria-labelledby="titulo-panel">

        <h3 id="titulo-panel">Resumen de reportes</h3>

        <div class="rejilla-estadisticas">

            <article class="tarjeta-estadistica tarjeta-total">
                <span class="etiqueta-estadistica">Total de Reportes</span>
                <strong class="valor-estadistica">
                    <?php echo (int)$stats['total']; ?>
                </strong>
            </article>

            <article class="tarjeta-estadistica tarjeta-pendientes">
                <span class="etiqueta-estadistica">Pendientes</span>
                <strong class="valor-estadistica">
                    <?php echo (int)$stats['pendientes']; ?>
                </strong>
            </article>

            <article class="tarjeta-estadistica tarjeta-proceso">
                <span class="etiqueta-estadistica">En Proceso</span>
                <strong class="valor-estadistica">
                    <?php echo (int)$stats['en_proceso']; ?>
                </strong>
            </article>

            <article class="tarjeta-estadistica tarjeta-resueltos">
                <span class="etiqueta-estadistica">Resueltos</span>
                <strong class="valor-estadistica">
                    <?php echo (int)$stats['resueltos']; ?>
                </strong>
            </article>

        </div>

    </section>

<?php endif; ?>

  


    <section id="listado-reportes" class="seccion-reportes" aria-labelledby="titulo-reportes">
    <div class="encabezado-reportes">
        <div>
            <span class="etiqueta-reportes">SEGUIMIENTO</span>
            <h3 id="titulo-reportes">
                <?= ($rol_usuario === 'solicitante') ? 'Mis reportes' : 'Reportes recientes' ?>
            </h3>
        </div>
        <p>
            <?= ($rol_usuario === 'solicitante')
                ? 'Consulta el estado y los detalles de tus solicitudes de soporte.'
                : 'Consulta el estado y los detalles de las solicitudes de soporte.' ?>
        </p>
    </div>

<!-- =====================================
     FILTROS DEL LISTADO DE REPORTES
===================================== -->

<div class="filtros-reportes">

    <!-- FILTRO POR ESTADO -->

    <div class="campo-filtro">

        <label for="estado">
            Estado:
        </label>

        <select id="estado" name="estado">

    <option value="" selected>
        Todos
    </option>

    <option value="Pendiente">
        Pendiente
    </option>

    <option value="En proceso">
        En proceso
    </option>

    <option value="Resuelto">
        Resuelto
    </option>

</select>

    </div>

<div class="acciones-filtro">

    <a href="pagina_principal.php#listado-reportes"
       id="limpiar-filtro-reportes"
       class="boton-limpiar">

        Limpiar

    </a>

</div>
    

</div>

    <?php if (!empty($error_consulta)): ?>
        <p style="color: #b71c1c; font-weight: bold;">
    <?= htmlspecialchars(
        $error_consulta,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    ) ?>
</p>
    <?php elseif (empty($lista_reportes)): ?>
        <p>No hay reportes registrados en este momento.</p>
    <?php else: ?>
        
<!-- =====================================
     TABLA DATATABLES - REPORTES
===================================== -->

<div class="tabla-reportes-contenedor">

    <table id="tabla-reportes"
           class="display"
           style="width:100%">

        <thead>
            <tr>
                <th>Fecha</th>
                <th>Departamento</th>
                <th>Solicitante</th>
                <th>Problema</th>
                <th>Asunto</th>
                <th>Prioridad</th>
                <th>Estado</th>
                <?php if ($rol_usuario !== 'solicitante'): ?>
    <th>Técnico</th>
<?php endif; ?>
<th>Acciones</th>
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


                    <!-- FECHA -->
                    <td data-label="Fecha">
                        <?= htmlspecialchars(
    substr($rep['fecha_creacion'], 11, 5) . ' ' .
    substr($rep['fecha_creacion'], 8, 2) . '-' .
    substr($rep['fecha_creacion'], 5, 2) . '-' .
    substr($rep['fecha_creacion'], 0, 4),
    ENT_QUOTES,
    'UTF-8'
) ?>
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

                    <?php if ($rol_usuario !== 'solicitante'): ?>

    <!-- TÉCNICO -->
    <td data-label="Técnico">
        <?= htmlspecialchars($rep['tecnico'] ?? 'Sin asignar', ENT_QUOTES, 'UTF-8') ?>
    </td>

<?php endif; ?>

<!-- ACCIONES -->
<td data-label="Acciones">

    <div class="acciones-reporte">

        <a
            href="detalle_reporte.php?id=<?= (int)$rep['id'] ?>"
            class="boton-detalles-reporte"
            title="Ver detalles"
            aria-label="Ver detalles del reporte #<?= (int)$rep['id'] ?>">

            <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.7"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true">

                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>

                <path d="M14 2v6h6"/>

                <path d="M8 12h8"/>

                <path d="M8 16h8"/>

            </svg>

        </a>

    </div>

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
    const instanciaTablaReportes = tablaReportes.DataTable({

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

// DESACTIVAR ORDENAMIENTO EN COLUMNAS NO NECESARIAS
columnDefs: [

    {
        targets: [2, 4],
        orderable: false
    },

    // La última columna siempre será Acciones
    {
        targets: -1,
        orderable: false
    }

    <?php if ($rol_usuario !== 'solicitante'): ?>

    ,{
        targets: [7],
        orderable: false
    }

    <?php endif; ?>

],

        // CONSERVAR EL ORDEN ORIGINAL DE PHP AL INICIAR
        order: [],


        // ACTIVAR BUSCADOR
        searching: true,


        // ACTIVAR PAGINACIÓN
        paging: true,


        // MOSTRAR INFORMACIÓN DE REGISTROS
        info: true,


        // El desplazamiento móvil lo gestiona el contenedor para conservar una sola tabla.
        scrollX: false,


        // AJUSTE AUTOMÁTICO DE COLUMNAS
        autoWidth: false
    });

// =========================================
// FILTRO AUTOMÁTICO POR ESTADO
// =========================================

const filtroEstadoReportes = document.getElementById("estado");

if (filtroEstadoReportes) {

    filtroEstadoReportes.addEventListener("change", function () {

        const estadoSeleccionado = this.value;

        // Aplicar búsqueda normal sobre la columna Estado
        instanciaTablaReportes
            .column(6)
            .search(estadoSeleccionado, false, true, true)
            .draw();

    });

}

// =========================================
// BOTÓN LIMPIAR FILTROS
// =========================================

const botonLimpiarFiltro = document.getElementById(
    "limpiar-filtro-reportes"
);

if (botonLimpiarFiltro && filtroEstadoReportes) {

    botonLimpiarFiltro.addEventListener("click", function(evento) {

        // Evitar que se recargue la página
        evento.preventDefault();

        // Restablecer el selector
        filtroEstadoReportes.value = "";

        // Limpiar búsqueda general y búsquedas por columna
        instanciaTablaReportes
            .search("")
            .columns()
            .search("")
            .draw();

        // Vaciar visualmente el buscador general
        tablaReportes
            .closest(".dataTables_wrapper")
            .find(".dataTables_filter input")
            .val("");

    });

}

// =========================================
// NAVEGACIÓN AL HACER CLIC EN UNA FILA
// =========================================

tablaReportes.on(
    "click",
    "tbody tr.fila-reporte-clicable",
    function (evento) {

        // Evitar navegar si se pulsa un elemento interactivo
        if (
            $(evento.target).closest(
                "a, button, input, select, textarea"
            ).length
        ) {
            return;
        }

        window.location.href = this.dataset.url;
    }
);


// =========================================
// NAVEGACIÓN MEDIANTE TECLADO
// =========================================

tablaReportes.on(
    "keydown",
    "tbody tr.fila-reporte-clicable",
    function (evento) {

        if (
            evento.key !== "Enter" &&
            evento.key !== " "
        ) {
            return;
        }

        evento.preventDefault();

        window.location.href = this.dataset.url;
    }
);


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


</body>
</html>