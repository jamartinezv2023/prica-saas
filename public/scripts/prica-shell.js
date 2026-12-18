(() => {
    "use strict";

    const toggle = document.getElementById("sidebar-toggle");
    const sidebar = document.getElementById("primary-sidebar");

    if (!toggle || !sidebar) {
        return;
    }

    const storageKey = "prica.sidebar.collapsed";

    const applyState = (collapsed) => {
        document.body.classList.toggle(
            "sidebar-collapsed",
            collapsed
        );

        toggle.setAttribute(
            "aria-expanded",
            collapsed ? "false" : "true"
        );

        toggle.setAttribute(
            "aria-label",
            collapsed
                ? "Mostrar menú principal"
                : "Ocultar menú principal"
        );
    };

    let collapsed = false;

    try {
        collapsed = (
            window.localStorage.getItem(storageKey) === "true"
        );
    } catch (_error) {
        collapsed = false;
    }

    applyState(collapsed);

    toggle.addEventListener("click", () => {
        const nextCollapsed = !document.body.classList.contains(
            "sidebar-collapsed"
        );

        applyState(nextCollapsed);

        try {
            window.localStorage.setItem(
                storageKey,
                nextCollapsed ? "true" : "false"
            );
        } catch (_error) {
            // La navegación continúa funcionando sin almacenamiento local.
        }
    });

    document.addEventListener("keydown", (event) => {
        if (
            event.key === "Escape"
            && !document.body.classList.contains(
                "sidebar-collapsed"
            )
        ) {
            applyState(true);

            try {
                window.localStorage.setItem(
                    storageKey,
                    "true"
                );
            } catch (_error) {
                // Sin persistencia, el estado accesible sigue funcionando.
            }

            toggle.focus();
        }
    });
})();