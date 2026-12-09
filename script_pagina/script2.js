
/* =========================================
   SISTEMA DE MODO CLARO Y OSCURO
   IVSS - PREFERENCIA PERSISTENTE
========================================= */

// Clave utilizada para guardar la preferencia
const CLAVE_TEMA = "ivss-tema";

// Obtener el botón de cambio de tema
const botonTema = document.querySelector("[data-theme-toggle]");


// =========================================
// RECUPERAR LA PREFERENCIA GUARDADA
// =========================================

function obtenerTemaGuardado() {

    try {

        return localStorage.getItem(CLAVE_TEMA) === "oscuro"
            ? "oscuro"
            : "claro";

    } catch (error) {

        return document.documentElement.dataset.tema === "oscuro"
            ? "oscuro"
            : "claro";

    }

}


// =========================================
// APLICAR EL TEMA SELECCIONADO
// =========================================

function aplicarTema(tema, guardar = false) {

    const modoOscuro = tema === "oscuro";

    const temaActual = modoOscuro ? "oscuro" : "claro";

    // Aplicar el atributo que controla los colores CSS
    document.documentElement.dataset.tema = temaActual;


    // Actualizar el botón de tema
    if (botonTema) {

        const icono = botonTema.querySelector(".icono-opcion");

        const texto = botonTema.querySelector(".texto-tema");

        if (icono) {
            icono.textContent = modoOscuro ? "☀" : "☾";
        }

        if (texto) {
            texto.textContent = modoOscuro
                ? "Modo claro"
                : "Modo oscuro";
        }

        botonTema.title = modoOscuro
            ? "Cambiar a modo claro"
            : "Cambiar a modo oscuro";

    }


    // Guardar únicamente cuando el usuario cambia el tema
    if (guardar) {

        try {

            localStorage.setItem(CLAVE_TEMA, temaActual);

        } catch (error) {

            console.warn("No se pudo guardar la preferencia de tema.");

        }

    }

}


// =========================================
// INICIALIZAR EL TEMA
// =========================================

aplicarTema(obtenerTemaGuardado());


// =========================================
// EVENTO DEL BOTÓN
// =========================================

if (botonTema) {

    botonTema.addEventListener("click", function() {

        const temaActual = document.documentElement.dataset.tema;

        const nuevoTema = temaActual === "oscuro"
            ? "claro"
            : "oscuro";

        aplicarTema(nuevoTema, true);

    });

}


// =========================================
// SINCRONIZAR OTRAS PESTAÑAS
// =========================================

window.addEventListener("storage", function(event) {

    if (event.key === CLAVE_TEMA) {

        aplicarTema(
            event.newValue === "oscuro" ? "oscuro" : "claro"
        );

    }

});


// ========================================
// MENÚ DESPLEGABLE DE USUARIO
// ========================================

// Obtener el menú de usuario
const menuUsuario = document.querySelector(".menu-usuario");

// Comprobar que existe el menú
if (menuUsuario) {

    // 1. CERRAR AL HACER CLIC FUERA DEL MENÚ

    document.addEventListener("click", function(event) {

        // Si el menú está abierto y el clic fue fuera
        if (
            menuUsuario.open &&
            !menuUsuario.contains(event.target)
        ) {

            menuUsuario.open = false;

        }

    });


    // 2. CERRAR AL PRESIONAR ESCAPE

    document.addEventListener("keydown", function(event) {

        if (event.key === "Escape" && menuUsuario.open) {

            menuUsuario.open = false;

            // Devolver el enfoque al botón de perfil
            const botonUsuario = menuUsuario.querySelector(
                ".boton-usuario"
            );

            if (botonUsuario) {
                botonUsuario.focus();
            }

        }

    });

}


// ========================================
// NAVEGACIÓN MÓVIL
// ========================================

const botonMenuMovil = document.querySelector(".boton-menu-movil");
const navegacionPrincipal = document.querySelector("#navegacion-principal");

if (botonMenuMovil && navegacionPrincipal) {

    function cerrarMenuMovil(devolverEnfoque = false) {
        navegacionPrincipal.classList.remove("abierto");
        botonMenuMovil.setAttribute("aria-expanded", "false");
        botonMenuMovil.setAttribute("aria-label", "Abrir menú de navegación");

        if (devolverEnfoque) {
            botonMenuMovil.focus();
        }
    }

    botonMenuMovil.addEventListener("click", function() {
        const estaAbierto = botonMenuMovil.getAttribute("aria-expanded") === "true";

        navegacionPrincipal.classList.toggle("abierto", !estaAbierto);
        botonMenuMovil.setAttribute("aria-expanded", String(!estaAbierto));
        botonMenuMovil.setAttribute(
            "aria-label",
            estaAbierto ? "Abrir menú de navegación" : "Cerrar menú de navegación"
        );
    });

    navegacionPrincipal.addEventListener("click", function(evento) {
        if (evento.target.closest("a, button")) {
            cerrarMenuMovil();
        }
    });

    document.addEventListener("click", function(evento) {
        if (
            botonMenuMovil.getAttribute("aria-expanded") === "true" &&
            !navegacionPrincipal.contains(evento.target) &&
            !botonMenuMovil.contains(evento.target)
        ) {
            cerrarMenuMovil();
        }
    });

    document.addEventListener("keydown", function(evento) {
        if (
            evento.key === "Escape" &&
            botonMenuMovil.getAttribute("aria-expanded") === "true"
        ) {
            cerrarMenuMovil(true);
        }
    });

    const consultaMovil = window.matchMedia("(max-width: 48rem)");
    const cerrarEnEscritorio = function(evento) {
        if (!evento.matches) {
            cerrarMenuMovil();
        }
    };

    if (consultaMovil.addEventListener) {
        consultaMovil.addEventListener("change", cerrarEnEscritorio);
    } else {
        consultaMovil.addListener(cerrarEnEscritorio);
    }

}

/* =========================================
   MODAL DE REGISTRO DE REPORTES
========================================= */

// 1. OBTENER LOS ELEMENTOS DEL MODAL

const modalReporte = document.querySelector("#modal-reporte");

const botonAbrirModalReporte = document.querySelector("#abrir-modal-reporte");

const botonCerrarModalReporte = document.querySelector("#cerrar-modal-reporte");


// 2. COMPROBAR QUE EXISTAN LOS ELEMENTOS

if (modalReporte && botonAbrirModalReporte) {


    // =====================================
    // ABRIR EL MODAL
    // =====================================

    botonAbrirModalReporte.addEventListener("click", function() {

        modalReporte.showModal();

        botonAbrirModalReporte.setAttribute("aria-expanded", "true");

    });


    // =====================================
    // CERRAR CON LA X
    // =====================================

    if (botonCerrarModalReporte) {

        botonCerrarModalReporte.addEventListener("click", function() {

            modalReporte.close();

        });

    }


    // =====================================
    // CERRAR AL HACER CLIC FUERA
    // =====================================

    modalReporte.addEventListener("click", function(event) {

        if (event.target === modalReporte) {

            modalReporte.close();

        }

    });


    // =====================================
    // RESTABLECER EL ESTADO AL CERRAR
    // =====================================

    modalReporte.addEventListener("close", function() {

        botonAbrirModalReporte.setAttribute("aria-expanded", "false");

        botonAbrirModalReporte.focus();

    });


    // =====================================
    // ABRIR AUTOMÁTICAMENTE SI HAY MENSAJE
    // =====================================

    if (modalReporte.dataset.autoOpen === "true") {

        modalReporte.showModal();

        botonAbrirModalReporte.setAttribute("aria-expanded", "true");

    }

}

/* =========================================
   GESTIÓN DE USUARIOS
========================================= */

// Obtener los elementos del modal
const modalUsuarios = document.querySelector("#modal-usuarios");

const botonAbrirUsuarios = document.querySelector("#abrir-modal-usuarios");

const botonCerrarUsuarios = document.querySelector("#cerrar-modal-usuarios");

// Elementos del indicador de carga
const contenedorTablaUsuarios = document.querySelector(
    "#modal-usuarios .tabla-usuarios-contenedor"
);

const indicadorCargaUsuarios = document.getElementById(
    "cargando-usuarios"
);

// Guardar la instancia de DataTables
let tablaUsuariosInstancia = null;


// =========================================
// CARGAR LOS USUARIOS DESDE PHP
// =========================================

async function cargarUsuarios() {

    // Mostrar indicador y ocultar temporalmente la tabla
    if (contenedorTablaUsuarios && indicadorCargaUsuarios) {

        contenedorTablaUsuarios.classList.add("cargando");

        indicadorCargaUsuarios.classList.add("visible");

    }

    try {

        const respuesta = await fetch("obtener_usuarios.php", {
            method: "GET",
            headers: {
                "Accept": "application/json"
            },
            credentials: "same-origin"
        });

        const resultado = await respuesta.json();

        if (!respuesta.ok || !resultado.ok) {
            throw new Error(
                resultado.mensaje || "No se pudieron consultar los usuarios."
            );
        }

        const usuarios = resultado.usuarios;

        // Comprobar que exista la tabla
        const elementoTabla = $("#tabla-usuarios");

        if (!elementoTabla.length) {
            return;
        }


        // Si DataTables ya existe, actualizar sus registros
        if ($.fn.DataTable.isDataTable("#tabla-usuarios")) {

            tablaUsuariosInstancia
                .clear()
                .rows.add(usuarios)
                .draw();

            return;
        }


        // Inicializar DataTables por primera vez
        tablaUsuariosInstancia = elementoTabla.DataTable({

            data: usuarios,

            columns: [

                {
                    data: "id_usuario"
                },

                {
                    data: "nombre_completo",
                    defaultContent: "",
                    render: $.fn.dataTable.render.text()
                },

                {
                    data: "correo",
                    defaultContent: "",
                    render: $.fn.dataTable.render.text()
                },

                {
                    data: "departamento",
                    defaultContent: "",
                    render: $.fn.dataTable.render.text()
                },

                {
                    data: "rol",
                    defaultContent: "",
                    render: $.fn.dataTable.render.text()
                },

                {
                    data: "activo",

                    render: function (dato, tipo) {

                        const activo = Number(dato) === 1;

                        if (tipo !== "display") {
                            return activo ? "Activa" : "Desactivada";
                        }

                        return activo
                            ? '<span class="estado-cuenta activa">Activa</span>'
                            : '<span class="estado-cuenta desactivada">Desactivada</span>';
                    }
                },

                {
                    data: null,

                    orderable: false,

                    searchable: false,

                    
render: function (dato, tipo, fila) {

    if (tipo !== "display") return "";

    const idUsuario = Number(fila.id_usuario);

    // Botón de editar para cuentas activas
    const botonEditar = `
        <button
            type="button"
            class="boton-tabla-usuario boton-editar-usuario"
            data-id="${idUsuario}"
            title="Editar"
            aria-label="Editar usuario"
        >
            <span class="icono-accion-usuario icono-editar-usuario" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.7"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                    <path d="M14 2v6h6"/>
                    <path d="M8 12h5"/>
                    <path d="M8 16h3"/>
                    <path d="m14.5 15.5 3-3a1.4 1.4 0 0 1 2 2l-3 3-3 1z"/>
                </svg>
            </span>
        </button>
    `;

    // Si la cuenta está activa: editar y desactivar
    if (Number(fila.activo) === 1) {

        return `
            <div class="acciones-usuario">
                ${botonEditar}

                <button
                    type="button"
                    class="boton-tabla-usuario boton-desactivar-usuario"
                    data-id="${idUsuario}"
                    title="Desactivar"
                    aria-label="Desactivar usuario"
                >
                    <span class="icono-accion-usuario icono-desactivar-usuario" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.7"
                             stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"/>
                            <path d="m9 9 6 6"/>
                            <path d="m15 9-6 6"/>
                        </svg>
                    </span>
                </button>
            </div>
        `;
    }

    // Si la cuenta está desactivada: solamente reactivar
    return `
        <div class="acciones-usuario">
            <button
                type="button"
                class="boton-tabla-usuario boton-reactivar-usuario"
                data-id="${idUsuario}"
                title="Reactivar"
                aria-label="Reactivar usuario"
            >
                <span class="icono-accion-usuario icono-reactivar-usuario" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.7"
                         stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 12a9 9 0 1 0 2.64-6.36"/>
                        <path d="M3 3v5h5"/>
                    </svg>
                </span>
            </button>
        </div>
    `;

}
                }

            ],


            // CONFIGURACIÓN DEL IDIOMA
            language: {

                decimal: ",",

                emptyTable: "No hay usuarios registrados",

                info: "Mostrando _START_ a _END_ de _TOTAL_ usuarios",

                infoEmpty: "Mostrando 0 a 0 usuarios",

                infoFiltered: "(filtrado de _MAX_ usuarios en total)",

                lengthMenu: "Mostrar _MENU_ usuarios",

                loadingRecords: "Cargando...",

                processing: "Procesando...",

                search: "Buscar:",

                zeroRecords: "No se encontraron usuarios",

                paginate: {

                    first: "Primero",

                    last: "Último",

                    next: "Siguiente",

                    previous: "Anterior"

                }

            },

            pageLength: 10,

            lengthMenu: [10, 25, 50, 100],

            // PERMITIR ORDENAR LAS COLUMNAS
ordering: true,

// DESACTIVAR ORDENAMIENTO EN COLUMNAS INNECESARIAS
columnDefs: [
    {
        targets: [1, 2, 4],
        orderable: false
    }
],

order: [],

            searching: true,

            paging: true,

            info: true,

            scrollX: false,

            autoWidth: false

        });


    
    } catch (error) {

        console.error("Error al cargar usuarios:", error);

        alertaGestionUsuarios({

            icon: "error",

            title: "Error al consultar usuarios",

            text: error.message || "No se pudieron cargar los usuarios.",

            confirmButtonText: "Aceptar",

            buttonsStyling: false,

            customClass: {
                popup: "alerta-ivss",
                title: "alerta-ivss-titulo",
                htmlContainer: "alerta-ivss-texto",
                confirmButton: "alerta-ivss-boton"
            }

        });

    } finally {

        // Ocultar el indicador de carga
        if (contenedorTablaUsuarios && indicadorCargaUsuarios) {

            contenedorTablaUsuarios.classList.remove("cargando");

            indicadorCargaUsuarios.classList.remove("visible");

        }

    }

}


// =========================================
// ABRIR EL MODAL
// =========================================

if (modalUsuarios && botonAbrirUsuarios) {

    botonAbrirUsuarios.addEventListener("click", async function () {

        modalUsuarios.showModal();

        botonAbrirUsuarios.setAttribute("aria-expanded", "true");

        await cargarUsuarios();

    });


    // CERRAR CON EL BOTÓN X
    if (botonCerrarUsuarios) {

        botonCerrarUsuarios.addEventListener("click", function () {

            modalUsuarios.close();

        });

    }


    // CERRAR AL HACER CLIC FUERA
    modalUsuarios.addEventListener("click", function (event) {

        if (event.target === modalUsuarios) {

            modalUsuarios.close();

        }

    });


    // RESTABLECER EL ESTADO AL CERRAR
    modalUsuarios.addEventListener("close", function () {

        botonAbrirUsuarios.setAttribute("aria-expanded", "false");

        botonAbrirUsuarios.focus();

    });

}

/* =========================================
   ABRIR Y CERRAR EDICIÓN DE USUARIOS
========================================= */

const modalEditarUsuario = document.querySelector(
    "#modal-editar-usuario"
);

const formularioEditarUsuario = document.querySelector(
    "#form-editar-usuario"
);

const botonCerrarEdicion = document.querySelector(
    "#cerrar-edicion-usuario"
);

const botonCancelarEdicion = document.querySelector(
    "#cancelar-edicion-usuario"
);

// =========================================
// ALERTAS DE GESTIÓN DE USUARIOS
// =========================================


function alertaGestionUsuarios(opciones) {

    // Detectar qué ventana modal está abierta
    const modalCambiarContrasena = document.getElementById(
        "modal-cambiar-contrasena"
    );

    const modalDestino =
        modalCambiarContrasena && modalCambiarContrasena.open
            ? modalCambiarContrasena
            : modalCrearAdmin && modalCrearAdmin.open
                ? modalCrearAdmin
                : modalEditarUsuario && modalEditarUsuario.open
                    ? modalEditarUsuario
                    : modalUsuarios && modalUsuarios.open
                        ? modalUsuarios
                        : document.body;

    return Swal.fire({

        ...opciones,

        // Colocar la alerta dentro del modal correspondiente
        target: modalDestino,
        heightAuto: false,
        backdrop: false,
scrollbarPadding: false,
        

        // Utilizar nuestros estilos institucionales
        buttonsStyling: false,

        customClass: {
            popup: "swal-usuarios-popup",
            title: "swal-usuarios-titulo",
            htmlContainer: "swal-usuarios-texto",
            confirmButton: "swal-usuarios-confirmar",
            cancelButton: "swal-usuarios-cancelar"
        }

    });
}


// Comprobar que existan los elementos
if (modalEditarUsuario && formularioEditarUsuario) {

    // =========================================
    // ABRIR EL FORMULARIO DE EDICIÓN
    // =========================================

    $("#tabla-usuarios tbody").on(
        "click",
        ".boton-editar-usuario",
        function () {

            if (!tablaUsuariosInstancia) return;

            const fila = tablaUsuariosInstancia
                .row($(this).closest("tr"))
                .data();

            if (!fila) return;

            document.getElementById("editar-id-usuario").value =
                fila.id_usuario;

            document.getElementById("editar-nombre-usuario").value =
                fila.nombre_completo ?? "";

            document.getElementById("editar-correo-usuario").value =
                fila.correo ?? "";

            document.getElementById("editar-departamento-usuario").value =
                fila.departamento ?? "";

            document.getElementById("editar-rol-usuario").value =
                fila.rol;

            modalEditarUsuario.showModal();
        }
    );


    // =========================================
    // GUARDAR LOS CAMBIOS DEL USUARIO
    // =========================================

    formularioEditarUsuario.addEventListener(
        "submit",
        async function (evento) {

            evento.preventDefault();

            const botonGuardar = formularioEditarUsuario.querySelector(
                'button[type="submit"]'
            );

            if (botonGuardar) {
                botonGuardar.disabled = true;
            }

            try {

                const respuesta = await fetch(
                    formularioEditarUsuario.action,
                    {
                        method: "POST",
                        body: new FormData(formularioEditarUsuario)
                    }
                );

                const datos = await respuesta.json();

                if (!respuesta.ok || !datos.ok) {

                    await alertaGestionUsuarios({
                        icon: "error",
                        title: "No se pudieron guardar los cambios",
                        text: datos.mensaje || "Ocurrió un error al actualizar los datos del usuario.",
                        confirmButtonText: "Entendido"
                    });

                    return;
                }

                modalEditarUsuario.close();

                await alertaGestionUsuarios({
                    icon: "success",
                    title: "Cambios realizados",
                    text: datos.mensaje || "Los datos del usuario se actualizaron correctamente.",
                    confirmButtonText: "Aceptar"
                });

                

                await cargarUsuarios();

            } catch (error) {

                console.error("Error al actualizar el usuario:", error);

                await alertaGestionUsuarios({
                    icon: "error",
                    title: "Error de conexión",
                    text: "No fue posible comunicarse con el servidor. Inténtalo nuevamente.",
                    confirmButtonText: "Entendido"
                });

            } finally {

                if (botonGuardar) {
                    botonGuardar.disabled = false;
                }

            }

        }
    );


    // =========================================
    // CERRAR EL FORMULARIO DE EDICIÓN
    // =========================================

    if (botonCerrarEdicion) {

        botonCerrarEdicion.addEventListener("click", function () {
            modalEditarUsuario.close();
        });

    }

    if (botonCancelarEdicion) {

        botonCancelarEdicion.addEventListener("click", function () {
            modalEditarUsuario.close();
        });

    }

    modalEditarUsuario.addEventListener("click", function (event) {

        if (event.target === modalEditarUsuario) {
            modalEditarUsuario.close();
        }

    });

}


// =========================================
// DESACTIVAR CUENTAS DE USUARIOS
// =========================================

const tablaAccionesUsuarios = document.querySelector("#tabla-usuarios");

if (tablaAccionesUsuarios) {

    $("#tabla-usuarios tbody").on(
        "click",
        ".boton-desactivar-usuario",
        async function () {

            const botonDesactivar = this;
            const idUsuario = Number(botonDesactivar.dataset.id);

            if (!Number.isInteger(idUsuario) || idUsuario <= 0) {
                return;
            }

            // Obtener el token CSRF
            const campoToken = document.querySelector(
                '#form-editar-usuario input[name="csrf_token"]'
            );

            if (!campoToken || !campoToken.value) {

                await alertaGestionUsuarios({
                    icon: "error",
                    title: "Error de seguridad",
                    text: "No se encontró el token de seguridad. Actualiza la página e inténtalo nuevamente.",
                    confirmButtonText: "Entendido"
                });

                return;
            }

            // Confirmar la desactivación
            const confirmacion = await alertaGestionUsuarios({
                title: "¿Desactivar esta cuenta?",
                text: "El usuario ya no podrá acceder al sistema. Sus reportes y registros se conservarán.",
                icon: "warning",
                showCancelButton: true,
                confirmButtonText: "Sí, desactivar",
                cancelButtonText: "Cancelar",
                reverseButtons: true,
                focusCancel: true
            });

            if (!confirmacion.isConfirmed) {
                return;
            }

            botonDesactivar.disabled = true;

            try {

                const formulario = new FormData();

                formulario.append("id_usuario", idUsuario);
                formulario.append("csrf_token", campoToken.value);

                const respuesta = await fetch(
                    "cambiar_estado_usuario.php",
                    {
                        method: "POST",
                        body: formulario
                    }
                );

                const datos = await respuesta.json();

                if (!respuesta.ok || !datos.ok) {

                    await alertaGestionUsuarios({
                        icon: "error",
                        title: "No se pudo desactivar",
                        text: datos.mensaje || "Ocurrió un error al intentar desactivar la cuenta.",
                        confirmButtonText: "Entendido"
                    });

                    return;
                }

                await alertaGestionUsuarios({
                    icon: "success",
                    title: "Cuenta desactivada",
                    text: datos.mensaje || "La cuenta se desactivó correctamente.",
                    confirmButtonText: "Aceptar"
                });

                // Actualizar la tabla
                await cargarUsuarios();

            } catch (error) {

                console.error("Error al desactivar usuario:", error);

                await alertaGestionUsuarios({
                    icon: "error",
                    title: "Error de conexión",
                    text: "No fue posible comunicarse con el servidor. Inténtalo nuevamente.",
                    confirmButtonText: "Entendido"
                });

            } finally {

                botonDesactivar.disabled = false;

            }

        }
    );

}


// =========================================
// REACTIVAR CUENTAS DE USUARIOS
// =========================================

if (tablaAccionesUsuarios) {

    $("#tabla-usuarios tbody").on(
        "click",
        ".boton-reactivar-usuario",
        async function () {

            const botonReactivar = this;
            const idUsuario = Number(botonReactivar.dataset.id);

            if (!Number.isInteger(idUsuario) || idUsuario <= 0) {
                return;
            }

            // Obtener el token CSRF
            const campoToken = document.querySelector(
                '#form-editar-usuario input[name="csrf_token"]'
            );

            if (!campoToken || !campoToken.value) {

                await alertaGestionUsuarios({
                    icon: "error",
                    title: "Error de seguridad",
                    text: "No se encontró el token de seguridad. Actualiza la página e inténtalo nuevamente.",
                    confirmButtonText: "Entendido"
                });

                return;
            }

            // Solicitar confirmación
            const confirmacion = await alertaGestionUsuarios({
                title: "¿Reactivar esta cuenta?",
                text: "El usuario volverá a poder acceder al sistema con sus datos anteriores.",
                icon: "question",
                showCancelButton: true,
                confirmButtonText: "Sí, reactivar",
                cancelButtonText: "Cancelar",
                reverseButtons: true,
                focusCancel: true
            });

            if (!confirmacion.isConfirmed) {
                return;
            }

            botonReactivar.disabled = true;

            try {

                const formulario = new FormData();

                formulario.append("id_usuario", idUsuario);
                formulario.append("csrf_token", campoToken.value);

                const respuesta = await fetch(
                    "reactivar_usuario.php",
                    {
                        method: "POST",
                        body: formulario,
                        credentials: "same-origin"
                    }
                );

                const datos = await respuesta.json();

                if (!respuesta.ok || !datos.ok) {

                    await alertaGestionUsuarios({
                        icon: "error",
                        title: "No se pudo reactivar",
                        text: datos.mensaje || "Ocurrió un error al intentar reactivar la cuenta.",
                        confirmButtonText: "Entendido"
                    });

                    return;
                }

                // Actualizar primero la tabla
                await cargarUsuarios();

                await alertaGestionUsuarios({
                    icon: "success",
                    title: "Cuenta reactivada",
                    text: datos.mensaje || "La cuenta fue reactivada correctamente.",
                    confirmButtonText: "Aceptar"
                });

            } catch (error) {

                console.error("Error al reactivar usuario:", error);

                await alertaGestionUsuarios({
                    icon: "error",
                    title: "Error de conexión",
                    text: "No fue posible comunicarse con el servidor. Inténtalo nuevamente.",
                    confirmButtonText: "Entendido"
                });

            } finally {

                botonReactivar.disabled = false;

            }

        }
    );

}

// ========================================
// CREAR ADMINISTRADOR
// ========================================

const botonAbrirCrearAdmin = document.getElementById("abrir-modal-crear-admin");
const modalCrearAdmin = document.getElementById("modal-crear-admin");
const botonCerrarCrearAdmin = document.getElementById("cerrar-modal-crear-admin");
const formularioCrearAdmin = document.getElementById("form-crear-admin");


// Abrir modal
if (botonAbrirCrearAdmin && modalCrearAdmin) {
    botonAbrirCrearAdmin.addEventListener("click", () => {
        modalCrearAdmin.showModal();
        botonAbrirCrearAdmin.setAttribute("aria-expanded", "true");
    });
}


// Cerrar modal con la X
if (botonCerrarCrearAdmin && modalCrearAdmin) {
    botonCerrarCrearAdmin.addEventListener("click", () => {
        modalCrearAdmin.close();
        botonAbrirCrearAdmin?.setAttribute("aria-expanded", "false");
    });
}


// Cerrar al hacer clic fuera del contenido
if (modalCrearAdmin) {
    modalCrearAdmin.addEventListener("click", (evento) => {
        if (evento.target === modalCrearAdmin) {
            modalCrearAdmin.close();
            botonAbrirCrearAdmin?.setAttribute("aria-expanded", "false");
        }
    });

    modalCrearAdmin.addEventListener("close", () => {
        botonAbrirCrearAdmin?.setAttribute("aria-expanded", "false");
    });
}


// Enviar formulario
if (formularioCrearAdmin) {

    formularioCrearAdmin.addEventListener("submit", async (evento) => {

        evento.preventDefault();

        const contrasena = formularioCrearAdmin.querySelector("#contrasena-admin").value;
        const confirmar = formularioCrearAdmin.querySelector("#confirmar-contrasena-admin").value;

        // Comprobar que las contraseñas coincidan
        if (contrasena !== confirmar) {
            alertaGestionUsuarios({
                icon: "error",
                title: "Contraseñas diferentes",
                text: "Las contraseñas que escribiste no coinciden.",
                confirmButtonText: "Entendido"
            });
            return;
        }

        const botonGuardar = formularioCrearAdmin.querySelector("#guardar-admin");

        botonGuardar.disabled = true;
        botonGuardar.textContent = "Registrando...";

        try {

            const respuesta = await fetch(formularioCrearAdmin.action, {
                method: "POST",
                body: new FormData(formularioCrearAdmin)
            });

            const datos = await respuesta.json();

            if (!respuesta.ok || !datos.ok) {
                throw new Error(datos.mensaje || "No se pudo registrar el usuario.");
            }

            modalCrearAdmin.close();
            formularioCrearAdmin.reset();

            await alertaGestionUsuarios({
                icon: "success",
                title: "Usuario registrado",
                text: datos.mensaje,
                confirmButtonText: "Aceptar"
            });

            // Actualizar la tabla de usuarios si está disponible
            if (typeof cargarUsuarios === "function") {
                await cargarUsuarios();
            }

        } catch (error) {

            alertaGestionUsuarios({
                icon: "error",
                title: "No se pudo registrar",
                text: error.message || "Ocurrió un error inesperado.",
                confirmButtonText: "Entendido"
            });

        } finally {

            botonGuardar.disabled = false;
            botonGuardar.textContent = "Registrar usuario";

        }

    });

}


/* =========================================
   MOSTRAR / OCULTAR CONTRASEÑA - CREAR USUARIO
========================================= */

const campoContrasenaAdmin = document.getElementById("contrasena-admin");

const botonVerContrasenaAdmin = document.getElementById(
    "ver-contrasena-admin"
);

if (campoContrasenaAdmin && botonVerContrasenaAdmin) {

    botonVerContrasenaAdmin.addEventListener("click", () => {

        const mostrar = campoContrasenaAdmin.type === "password";

        campoContrasenaAdmin.type = mostrar ? "text" : "password";

        botonVerContrasenaAdmin.setAttribute(
            "aria-label",
            mostrar ? "Ocultar contraseña" : "Mostrar contraseña"
        );

        botonVerContrasenaAdmin.setAttribute(
            "aria-pressed",
            mostrar ? "true" : "false"
        );

        // Cambiar el icono del ojo
        const icono = botonVerContrasenaAdmin.querySelector("svg");

        if (mostrar) {

            icono.innerHTML = `
                <path d="M3 3l18 18"/>
                <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/>
                <path d="M9.9 5.2A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a13.5 13.5 0 0 1-3 3.8"/>
                <path d="M6.6 6.6C3.7 8.3 2 12 2 12s3.6 7 10 7a10.5 10.5 0 0 0 4.1-.8"/>
            `;

        } else {

            icono.innerHTML = `
                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/>
                <circle cx="12" cy="12" r="3"/>
            `;

        }

    });

}


/* =========================================
   MODAL CAMBIAR CONTRASEÑA
========================================= */

// Obtener elementos
const modalCambiarContrasena = document.getElementById(
    "modal-cambiar-contrasena"
);

const botonAbrirCambiarContrasena = document.getElementById(
    "abrir-modal-cambiar-contrasena"
);

const botonCerrarCambiarContrasena = document.getElementById(
    "cerrar-modal-cambiar-contrasena"
);


// Comprobar que existan los elementos
if (
    modalCambiarContrasena &&
    botonAbrirCambiarContrasena
) {

    // ABRIR MODAL
    botonAbrirCambiarContrasena.addEventListener("click", function () {

        // Cerrar menú de perfil
        if (menuUsuario) {
            menuUsuario.open = false;
        }

        modalCambiarContrasena.showModal();

        botonAbrirCambiarContrasena.setAttribute(
            "aria-expanded",
            "true"
        );

    });


    // CERRAR CON LA X
    if (botonCerrarCambiarContrasena) {

        botonCerrarCambiarContrasena.addEventListener("click", function () {

            modalCambiarContrasena.close();

        });

    }


    // CERRAR AL PULSAR FUERA
    modalCambiarContrasena.addEventListener("click", function (evento) {

        if (evento.target === modalCambiarContrasena) {

            modalCambiarContrasena.close();

        }

    });


    // RESTABLECER ESTADO AL CERRAR
    modalCambiarContrasena.addEventListener("close", function () {

        botonAbrirCambiarContrasena.setAttribute(
            "aria-expanded",
            "false"
        );

        botonAbrirCambiarContrasena.focus();

    });

}


/* =========================================
   ENVÍO DEL FORMULARIO DE CAMBIO
   DE CONTRASEÑA MEDIANTE AJAX
========================================= */

const formularioCambiarContrasena = document.getElementById(
    "form-cambiar-contrasena"
);


if (formularioCambiarContrasena) {

    formularioCambiarContrasena.addEventListener(
        "submit",
        async function (evento) {

            evento.preventDefault();

            // Obtener los campos
            const contrasenaActual = document.getElementById(
                "modal-contrasena-actual"
            ).value;

            const nuevaContrasena = document.getElementById(
                "modal-nueva-contrasena"
            ).value;

            const confirmarContrasena = document.getElementById(
                "modal-confirmar-contrasena"
            ).value;


            // Comprobar que las contraseñas coincidan
            if (nuevaContrasena !== confirmarContrasena) {

                await alertaGestionUsuarios({

                    icon: "error",

                    title: "Contraseñas diferentes",

                    text: "Las nuevas contraseñas no coinciden.",

                    confirmButtonText: "Entendido"

                });

                return;
            }


            // Obtener el botón de guardar
            const botonGuardar = formularioCambiarContrasena.querySelector(
                'button[type="submit"]'
            );

            const textoOriginal = botonGuardar.textContent;

            botonGuardar.disabled = true;

            botonGuardar.textContent = "Actualizando...";


            try {

                // Enviar formulario al servidor
                const respuesta = await fetch(
                    formularioCambiarContrasena.action,
                    {

                        method: "POST",

                        body: new FormData(formularioCambiarContrasena),

                        headers: {
                            "Accept": "application/json"
                        },

                        credentials: "same-origin"

                    }
                );


                // Interpretar respuesta JSON
                let datos;

                try {

                    datos = await respuesta.json();

                } catch (error) {

                    throw new Error(
                        "El servidor no devolvió una respuesta válida."
                    );

                }


                // Actualizar token CSRF si el servidor lo renovó
                const campoToken = formularioCambiarContrasena.querySelector(
                    'input[name="csrf_token"]'
                );

                if (campoToken && datos.csrf_token) {

                    campoToken.value = datos.csrf_token;

                    campoToken.defaultValue = datos.csrf_token;

                }


                // Comprobar respuesta del servidor
                if (!respuesta.ok || !datos.ok) {

                    throw new Error(
                        datos.mensaje ||
                        "No se pudo actualizar la contraseña."
                    );

                }


                // Limpiar los campos
                formularioCambiarContrasena.reset();


                // Mostrar confirmación
                await alertaGestionUsuarios({

                    icon: "success",

                    title: "¡Contraseña actualizada!",

                    text: datos.mensaje ||
                        "Tu contraseña se cambió correctamente.",

                    confirmButtonText: "Aceptar"

                });


                // Cerrar el modal después de confirmar
                const modal = document.getElementById(
                    "modal-cambiar-contrasena"
                );

                if (modal && modal.open) {

                    modal.close();

                }


            } catch (error) {

                console.error(
                    "Error al cambiar contraseña:",
                    error
                );


                // Mostrar error mediante SweetAlert2
                await alertaGestionUsuarios({

                    icon: "error",

                    title: "No se pudo cambiar la contraseña",

                    text: error.message ||
                        "Ocurrió un error inesperado.",

                    confirmButtonText: "Entendido"

                });


            } finally {

                // Restaurar botón
                botonGuardar.disabled = false;

                botonGuardar.textContent = textoOriginal;

            }

        }
    );

}

