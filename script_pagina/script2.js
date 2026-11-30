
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
