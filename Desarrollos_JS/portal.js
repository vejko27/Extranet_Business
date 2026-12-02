const portalShell = document.getElementById("portal-shell");
const sidebarToggle = document.getElementById("sidebar-toggle");
const mobileMenuToggle = document.getElementById("mobile-menu-toggle");

if (portalShell && sidebarToggle) {
    let collapsed = false;
    try {
        collapsed = localStorage.getItem("smartBusinessSidebarCollapsed") === "1";
    } catch (error) {
        console.warn("No se pudo recuperar el estado del menú lateral.", error);
    }

    const payslipsTable = document.querySelector(".payslips-table");
    if (payslipsTable) {
        const changedForms = new Set();
        const selects = payslipsTable.querySelectorAll("select.payslips-state:not(:disabled)");

        selects.forEach((select) => {
            const initialValue = select.value;
            select.addEventListener("change", () => {
                select.dataset.changed = select.value === initialValue ? "0" : "1";
                const form = select.form;
                const hasChanges = Array.from(form.elements).some((element) => element.dataset.changed === "1");
                if (hasChanges) changedForms.add(form);
                else changedForms.delete(form);
            });
        });

        document.querySelectorAll(".vacations-form").forEach((form) => {
            form.querySelectorAll("input:not([type=hidden])").forEach((input) => {
                input.addEventListener("input", () => {
                    if (Array.from(form.querySelectorAll("input:not([type=hidden])")).some((field) => field.value !== "")) changedForms.add(form);
                    else changedForms.delete(form);
                });
            });
        });

        document.querySelectorAll("form[id^='payslips-person-'], .vacations-form, .vacations-delete").forEach((form) => {
            form.addEventListener("submit", (event) => {
                if (form.classList.contains("vacations-delete") && !window.confirm("¿Eliminar este período de vacaciones?")) {
                    event.preventDefault();
                    return;
                }
                const otherChanges = Array.from(changedForms).some((changedForm) => changedForm !== form);
                if (otherChanges && !window.confirm("Hay cambios sin guardar en otros formularios. ¿Deseas descartarlos?")) {
                    event.preventDefault();
                    return;
                }
                changedForms.clear();
            });
        });
        window.addEventListener("beforeunload", (event) => {
            if (changedForms.size > 0) {
                event.preventDefault();
                event.returnValue = "";
            }
        });
    }

    const clientsSearch = document.getElementById("clients-search");
    const clientsSearchForm = document.getElementById("clients-search-form");
    const clientsSearchInput = document.getElementById("clients-search-input");
    const clientsSearchYear = document.getElementById("clients-search-year");
    const clientsSearchState = document.getElementById("clients-search-state");
    const clientsSearchClassification = document.getElementById("clients-search-classification");
    const clientsSearchStatus = document.getElementById("clients-search-status");
    const clientsTable = document.getElementById("clients-active-table");

    if (clientsSearch && clientsSearchForm && clientsSearchInput && clientsSearchYear && clientsSearchStatus && clientsTable) {
        const normalizeSearch = (value) => value.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();
        const rows = Array.from(clientsTable.querySelectorAll("tbody tr")).map((row) => ({
            element: row,
            fields: [row.dataset.name, row.dataset.ruc, row.dataset.certificate].map(normalizeSearch),
            year: row.dataset.year,
            state: row.dataset.state,
            classification: row.dataset.classification,
        }));

        const filterClients = () => {
            const query = normalizeSearch(clientsSearchInput.value);
            const selectedYear = clientsSearchYear.value;
            const selectedState = clientsSearchState ? clientsSearchState.value : "";
            const selectedClassification = clientsSearchClassification ? clientsSearchClassification.value : "";
            let matches = 0;
            rows.forEach(({ element, fields, year, state, classification }) => {
                const yearMatches = selectedYear === "" || (selectedYear === "sin_fecha" ? year === "" : year === selectedYear);
                const visible = yearMatches && (selectedState === "" || state === selectedState)
                    && (selectedClassification === "" || classification === selectedClassification)
                    && fields.some((field) => field.includes(query));
                element.hidden = !visible;
                if (visible) matches += 1;
            });
            clientsSearchStatus.textContent = matches === 0
                ? "No se encontraron clientes."
                : `${matches} ${matches === 1 ? "cliente encontrado" : "clientes encontrados"}.`;
        };

        clientsSearchInput.addEventListener("input", filterClients);
        clientsSearchYear.addEventListener("change", filterClients);
        if (clientsSearchState) clientsSearchState.addEventListener("change", filterClients);
        if (clientsSearchClassification) clientsSearchClassification.addEventListener("change", filterClients);
        clientsSearchForm.addEventListener("submit", (event) => {
            event.preventDefault();
            filterClients();
        });
        clientsSearch.hidden = false;
        filterClients();
    }

    const collectionsClientSelect = document.getElementById("collections-client-select");
    const collectionsClientSearch = document.getElementById("collections-client-search");
    const collectionsClientOptions = document.getElementById("collections-client-options");
    const collectionsClientLabel = document.getElementById("collections-client-label");
    const collectionsClientHelp = document.getElementById("collections-client-help");

    if (collectionsClientSelect && collectionsClientSearch && collectionsClientOptions && collectionsClientLabel && collectionsClientHelp) {
        const clients = Array.from(collectionsClientSelect.options)
            .filter((option) => option.value !== "")
            .map((option) => ({ code: option.value, label: option.textContent }));
        clients.forEach((client) => {
            const option = document.createElement("option");
            option.value = client.label;
            collectionsClientOptions.appendChild(option);
        });

        const selected = clients.find((client) => client.code === collectionsClientSelect.value);
        collectionsClientSearch.value = selected ? selected.label : "";
        collectionsClientSearch.addEventListener("input", () => {
            const value = collectionsClientSearch.value.trim();
            const client = clients.find((item) => item.label === value || item.code === value);
            collectionsClientSelect.value = client ? client.code : "";
            collectionsClientSearch.setCustomValidity(value !== "" && !client
                ? "Selecciona un cliente de la lista o borra la búsqueda."
                : "");
        });
        collectionsClientLabel.htmlFor = collectionsClientSearch.id;
        collectionsClientSelect.hidden = true;
        collectionsClientSearch.hidden = false;
        collectionsClientHelp.hidden = false;
    }

    document.querySelectorAll("form[data-confirm]").forEach((form) => {
        form.addEventListener("submit", (event) => {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });

    const updateSidebar = () => {
        portalShell.classList.toggle("sidebar-collapsed", collapsed);
        sidebarToggle.setAttribute("aria-pressed", String(collapsed));
        const label = collapsed ? "Expandir menú lateral" : "Reducir menú lateral";
        sidebarToggle.setAttribute("aria-label", label);
        sidebarToggle.title = label;
    };

    updateSidebar();
    sidebarToggle.hidden = false;
    sidebarToggle.addEventListener("click", () => {
        collapsed = !collapsed;
        updateSidebar();
        try {
            localStorage.setItem("smartBusinessSidebarCollapsed", collapsed ? "1" : "0");
        } catch (error) {
            console.warn("No se pudo guardar el estado del menú lateral.", error);
        }
    });

    if (mobileMenuToggle) {
        portalShell.classList.add("mobile-menu-closed");
        mobileMenuToggle.hidden = false;
        mobileMenuToggle.addEventListener("click", () => {
            const isOpen = portalShell.classList.toggle("mobile-menu-closed") === false;
            mobileMenuToggle.setAttribute("aria-expanded", String(isOpen));
        });
    }
}
