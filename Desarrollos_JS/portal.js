const portalShell = document.getElementById("portal-shell");
const sidebarToggle = document.getElementById("sidebar-toggle");
const mobileMenuToggle = document.getElementById("mobile-menu-toggle");

document.querySelectorAll(".statement-print").forEach((button) => {
    button.hidden = false;
    button.addEventListener("click", () => window.print());
});

document.querySelectorAll("[data-password-toggle]").forEach((button) => {
    const password = document.getElementById(button.dataset.passwordToggle);
    if (!password) return;

    const visibleEye = button.querySelector("[data-password-eye]");
    const hiddenEye = button.querySelector("[data-password-eye-hidden]");
    button.addEventListener("click", () => {
        const isVisible = password.type === "password";
        password.type = isVisible ? "text" : "password";
        button.setAttribute("aria-pressed", String(isVisible));
        button.setAttribute("aria-label", isVisible ? "Ocultar contraseña" : "Mostrar contraseña");
        button.title = isVisible ? "Ocultar contraseña" : "Mostrar contraseña";
        if (visibleEye) visibleEye.hidden = isVisible;
        if (hiddenEye) hiddenEye.hidden = !isVisible;
    });
});

document.querySelectorAll("[data-password-generate]").forEach((button) => {
    const password = document.getElementById(button.dataset.passwordGenerate);
    const status = document.getElementById("password-generator-status");
    if (!password || !status) return;

    button.addEventListener("click", () => {
        try {
            const characterGroups = [
                "abcdefghijklmnopqrstuvwxyz",
                "ABCDEFGHIJKLMNOPQRSTUVWXYZ",
                "0123456789",
                "!@#$%^&*()-_=+[]{};:,.?",
            ];
            const allCharacters = characterGroups.join("");
            const randomIndex = (max) => {
                const limit = Math.floor(256 / max) * max;
                const byte = new Uint8Array(1);
                do {
                    window.crypto.getRandomValues(byte);
                } while (byte[0] >= limit);
                return byte[0] % max;
            };
            const generated = characterGroups.map((group) => group[randomIndex(group.length)]);
            while (generated.length < 16) {
                generated.push(allCharacters[randomIndex(allCharacters.length)]);
            }
            for (let index = generated.length - 1; index > 0; index -= 1) {
                const swapIndex = randomIndex(index + 1);
                [generated[index], generated[swapIndex]] = [generated[swapIndex], generated[index]];
            }

            password.value = generated.join("");
            password.dispatchEvent(new Event("input", { bubbles: true }));
            status.textContent = "Contraseña segura de 16 caracteres generada.";
            status.hidden = false;
        } catch (error) {
            console.error("No se pudo generar una contraseña segura.", error);
            status.textContent = "No se pudo generar la contraseña. Inténtalo de nuevo.";
            status.hidden = false;
        }
    });
});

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
        const dashboard = document.querySelector(".clients-dashboard");
        const dashboardYear = dashboard ? dashboard.dataset.dashboardYear : "";
        let dashboardFilter = { kind: "", value: "" };
        const normalizeSearch = (value) => value.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();
        const rows = Array.from(clientsTable.querySelectorAll("tbody tr")).map((row) => ({
            element: row,
            fields: [row.dataset.name, row.dataset.ruc, row.dataset.certificate].map(normalizeSearch),
            year: row.dataset.year,
            month: row.dataset.month,
            type: row.dataset.type,
            state: row.dataset.state,
            classification: row.dataset.classification,
        }));

        const filterClients = () => {
            const query = normalizeSearch(clientsSearchInput.value);
            const selectedYear = clientsSearchYear.value;
            const selectedState = clientsSearchState ? clientsSearchState.value : "";
            const selectedClassification = clientsSearchClassification ? clientsSearchClassification.value : "";
            let matches = 0;
            rows.forEach(({ element, fields, year, month, type, state, classification }) => {
                const yearMatches = selectedYear === "" || (selectedYear === "sin_fecha" ? year === "" : year === selectedYear);
                const dashboardMatches = dashboardFilter.kind === ""
                    || (dashboardFilter.kind === "type" && type === dashboardFilter.value)
                    || (dashboardFilter.kind === "month" && month === dashboardFilter.value);
                const visible = yearMatches && dashboardMatches && (selectedState === "" || state === selectedState)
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

        document.querySelectorAll("[data-client-filter]").forEach((control) => {
            const activateFilter = () => {
                const kind = control.dataset.clientFilter;
                const label = control.dataset.clientFilterLabel || "Filtro aplicado / Filter applied";
                dashboardFilter = { kind: "", value: "" };
                clientsSearchInput.value = "";
                clientsSearchYear.value = dashboardYear;
                if (clientsSearchState) clientsSearchState.value = "";
                if (clientsSearchClassification) clientsSearchClassification.value = "";

                if (kind === "state" && clientsSearchState) {
                    clientsSearchState.value = control.dataset.clientState || "";
                } else if (kind === "classification" && clientsSearchClassification) {
                    clientsSearchClassification.value = control.dataset.clientClassification || "";
                } else if (kind === "type") {
                    dashboardFilter = { kind, value: control.dataset.clientType || "" };
                } else if (kind === "month") {
                    dashboardFilter = { kind, value: control.dataset.clientMonth || "" };
                }

                document.querySelectorAll("[data-client-filter]").forEach((item) => item.classList.remove("is-selected"));
                control.classList.add("is-selected");
                filterClients();
                clientsSearchStatus.textContent = `${label}: ${clientsSearchStatus.textContent}`;
                document.getElementById("clientes-registrados-title")?.scrollIntoView({ behavior: "smooth", block: "start" });
            };
            control.addEventListener("click", activateFilter);
            if (control.getAttribute("role") === "button") {
                control.addEventListener("keydown", (event) => {
                    if (event.key === "Enter" || event.key === " ") {
                        event.preventDefault();
                        activateFilter();
                    }
                });
            }
        });
    }

    const collectionsClientSelect = document.getElementById("collections-client-select");
    const collectionsClientSearch = document.getElementById("collections-client-search");
    const collectionsClientOptions = document.getElementById("collections-client-options");
    const collectionsClientLabel = document.getElementById("collections-client-label");
    const collectionsClientHelp = document.getElementById("collections-client-help");

    if (collectionsClientSelect && collectionsClientSearch && collectionsClientOptions && collectionsClientLabel && collectionsClientHelp) {
        const normalizeSearch = (value) => value.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();
        const clients = Array.from(collectionsClientSelect.options)
            .filter((option) => option.value !== "")
            .map((option) => ({ code: option.value, label: option.textContent }));
        const searchControl = collectionsClientSearch.closest(".collections-client-search-control");
        const emptyMessage = collectionsClientOptions.querySelector("[data-collections-client-empty]");
        clients.forEach((client) => {
            const item = document.createElement("li");
            item.setAttribute("role", "presentation");
            const option = document.createElement("button");
            option.type = "button";
            option.setAttribute("role", "option");
            option.setAttribute("aria-selected", "false");
            option.tabIndex = -1;
            option.dataset.code = client.code;
            option.dataset.label = client.label;
            const name = document.createElement("span");
            name.textContent = client.label.replace(/\s+\([^)]*\)$/, "");
            const code = document.createElement("small");
            code.textContent = client.code;
            option.append(name, code);
            item.appendChild(option);
            collectionsClientOptions.insertBefore(item, emptyMessage);
        });
        const options = Array.from(collectionsClientOptions.querySelectorAll("button"));
        let visibleOptions = [];
        let activeIndex = -1;

        const closeSuggestions = () => {
            collectionsClientOptions.hidden = true;
            collectionsClientSearch.setAttribute("aria-expanded", "false");
            activeIndex = -1;
            options.forEach((option) => option.setAttribute("aria-selected", "false"));
        };
        const setActiveOption = (index) => {
            if (!visibleOptions.length) return;
            activeIndex = (index + visibleOptions.length) % visibleOptions.length;
            visibleOptions.forEach((option, optionIndex) => {
                const active = optionIndex === activeIndex;
                option.setAttribute("aria-selected", String(active));
                if (active) option.scrollIntoView({ block: "nearest" });
            });
        };
        const selectOption = (option) => {
            collectionsClientSelect.value = option.dataset.code;
            collectionsClientSearch.value = option.dataset.label;
            collectionsClientSearch.setCustomValidity("");
            closeSuggestions();
            collectionsClientSearch.form.requestSubmit();
        };
        const updateSuggestions = () => {
            const query = normalizeSearch(collectionsClientSearch.value);
            if (query === "") {
                closeSuggestions();
                collectionsClientSelect.value = "";
                collectionsClientSearch.setCustomValidity("");
                return;
            }
            visibleOptions = options.filter((option) => {
                const matches = normalizeSearch(`${option.dataset.label} ${option.dataset.code}`).includes(query);
                option.closest("li").hidden = !matches;
                option.setAttribute("aria-selected", "false");
                return matches;
            }).slice(0, 8);
            options.forEach((option) => {
                if (!visibleOptions.includes(option)) option.closest("li").hidden = true;
            });
            activeIndex = -1;
            collectionsClientOptions.hidden = false;
            collectionsClientSearch.setAttribute("aria-expanded", "true");
            if (emptyMessage) emptyMessage.hidden = visibleOptions.length > 0;
        };

        const selected = clients.find((client) => client.code === collectionsClientSelect.value);
        collectionsClientSearch.value = selected ? selected.label : "";
        collectionsClientSearch.addEventListener("input", () => {
            const value = collectionsClientSearch.value.trim();
            const client = clients.find((item) => item.label === value || item.code === value);
            collectionsClientSelect.value = client ? client.code : "";
            collectionsClientSearch.setCustomValidity(value !== "" && !client
                ? "Selecciona un cliente de la lista o borra la búsqueda."
                : "");
            updateSuggestions();
        });
        collectionsClientSearch.addEventListener("focus", updateSuggestions);
        collectionsClientSearch.addEventListener("keydown", (event) => {
            if (event.key === "ArrowDown") {
                event.preventDefault();
                if (collectionsClientOptions.hidden) updateSuggestions();
                setActiveOption(activeIndex + 1);
            } else if (event.key === "ArrowUp") {
                event.preventDefault();
                if (collectionsClientOptions.hidden) updateSuggestions();
                setActiveOption(activeIndex - 1);
            } else if (event.key === "Enter" && !collectionsClientOptions.hidden && activeIndex >= 0) {
                event.preventDefault();
                selectOption(visibleOptions[activeIndex]);
            } else if (event.key === "Escape") {
                closeSuggestions();
            }
        });
        options.forEach((option) => {
            option.addEventListener("mousedown", (event) => event.preventDefault());
            option.addEventListener("click", () => selectOption(option));
        });
        document.addEventListener("click", (event) => {
            if (!collectionsClientSearch.contains(event.target) && !collectionsClientOptions.contains(event.target)) {
                closeSuggestions();
            }
        });
        collectionsClientLabel.htmlFor = collectionsClientSearch.id;
        collectionsClientSelect.hidden = true;
        if (searchControl) searchControl.hidden = false;
        collectionsClientHelp.hidden = false;
    }

    const debtClientSearch = document.getElementById("debt-client-search");
    const debtClientSuggestions = document.getElementById("debt-client-suggestions");

    if (debtClientSearch && debtClientSuggestions) {
        const normalizeSearch = (value) => value.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();
        const options = Array.from(debtClientSuggestions.querySelectorAll("[data-debt-client-option]"));
        const emptyMessage = debtClientSuggestions.querySelector("[data-debt-client-empty]");
        let visibleOptions = [];
        let activeIndex = -1;

        const closeSuggestions = () => {
            debtClientSuggestions.hidden = true;
            debtClientSearch.setAttribute("aria-expanded", "false");
            activeIndex = -1;
            options.forEach((option) => option.setAttribute("aria-selected", "false"));
        };

        const setActiveOption = (index) => {
            if (!visibleOptions.length) return;
            activeIndex = (index + visibleOptions.length) % visibleOptions.length;
            visibleOptions.forEach((option, optionIndex) => {
                const active = optionIndex === activeIndex;
                option.setAttribute("aria-selected", String(active));
                if (active) option.scrollIntoView({ block: "nearest" });
            });
        };

        const selectOption = (option) => {
            debtClientSearch.value = option.dataset.code;
            debtClientSearch.form.requestSubmit();
        };

        const updateSuggestions = () => {
            const query = normalizeSearch(debtClientSearch.value);
            if (query === "") {
                closeSuggestions();
                return;
            }

            visibleOptions = options.filter((option) => {
                const matches = `${normalizeSearch(option.dataset.name)} ${normalizeSearch(option.dataset.code)}`.includes(query);
                option.closest("li").hidden = !matches;
                option.setAttribute("aria-selected", "false");
                return matches;
            }).slice(0, 8);
            options.forEach((option) => {
                if (!visibleOptions.includes(option)) option.closest("li").hidden = true;
            });

            activeIndex = -1;
            debtClientSuggestions.hidden = false;
            debtClientSearch.setAttribute("aria-expanded", "true");
            if (emptyMessage) emptyMessage.hidden = visibleOptions.length > 0;
        };

        debtClientSearch.addEventListener("input", updateSuggestions);
        debtClientSearch.addEventListener("focus", updateSuggestions);
        debtClientSearch.addEventListener("keydown", (event) => {
            if (event.key === "ArrowDown") {
                event.preventDefault();
                if (debtClientSuggestions.hidden) updateSuggestions();
                setActiveOption(activeIndex + 1);
            } else if (event.key === "ArrowUp") {
                event.preventDefault();
                if (debtClientSuggestions.hidden) updateSuggestions();
                setActiveOption(activeIndex - 1);
            } else if (event.key === "Enter" && !debtClientSuggestions.hidden && activeIndex >= 0) {
                event.preventDefault();
                selectOption(visibleOptions[activeIndex]);
            } else if (event.key === "Escape") {
                closeSuggestions();
            }
        });

        options.forEach((option) => {
            option.addEventListener("mousedown", (event) => event.preventDefault());
            option.addEventListener("click", () => selectOption(option));
        });
        document.addEventListener("click", (event) => {
            if (!debtClientSearch.contains(event.target) && !debtClientSuggestions.contains(event.target)) {
                closeSuggestions();
            }
        });
    }

    document.querySelectorAll("[data-observation-open]").forEach((openButton) => {
        const id = openButton.dataset.observationOpen;
        const dialog = document.getElementById(`observation-dialog-${id}`);
        const list = document.querySelector(`[data-observation-list="${id}"]`);
        const counter = document.querySelector(`[data-observation-count="${id}"]`);
        const allBox = document.querySelector(`[data-observation-all="${id}"]`);
        const boxes = Array.from(document.querySelectorAll(`[data-observation-client="${id}"]`));
        if (!dialog || !list || !counter) return;

        const selectedBoxes = () => boxes.filter((box) => box.checked);
        const refresh = () => {
            const count = selectedBoxes().length;
            counter.textContent = String(count);
            openButton.disabled = count === 0;
            if (allBox) {
                allBox.checked = count === boxes.length && count > 0;
                allBox.indeterminate = count > 0 && count < boxes.length;
            }
        };
        const openDialog = () => {
            list.replaceChildren(...selectedBoxes().map((box) => {
                const item = document.createElement("li");
                item.textContent = `${box.dataset.name} (${box.value})`;
                return item;
            }));
            dialog.showModal();
            dialog.querySelector("textarea").focus();
        };

        boxes.forEach((box) => box.addEventListener("change", refresh));
        if (allBox) {
            allBox.addEventListener("change", () => {
                boxes.forEach((box) => { box.checked = allBox.checked; });
                refresh();
            });
        }
        openButton.addEventListener("click", openDialog);
        document.querySelectorAll(`[data-observation-single="${id}"]`).forEach((button) => {
            button.addEventListener("click", () => {
                boxes.forEach((box) => { box.checked = box.value === button.dataset.code; });
                refresh();
                openDialog();
            });
        });
        document.querySelector(`[data-observation-cancel="${id}"]`).addEventListener("click", () => dialog.close());
        refresh();
    });

    document.querySelectorAll("[data-observation-edit-cancel]").forEach((cancelButton) => {
        const id = cancelButton.dataset.observationEditCancel;
        const dialog = document.getElementById(`observation-edit-dialog-${id}`);
        cancelButton.addEventListener("click", () => dialog.close());
        document.querySelectorAll(`[data-observation-edit="${id}"]`).forEach((button) => {
            button.addEventListener("click", () => {
                dialog.querySelector("[name=observacion_id]").value = button.dataset.id;
                const textarea = dialog.querySelector("textarea");
                textarea.value = button.dataset.text;
                dialog.showModal();
                textarea.focus();
            });
        });
    });

    const recurringTableScroll = document.querySelector("#detalle-documentos .table-wrap");
    const paymentScrollKey = "smartBusinessPaymentScroll";
    if (recurringTableScroll) {
        try {
            const saved = sessionStorage.getItem(paymentScrollKey);
            sessionStorage.removeItem(paymentScrollKey);
            if (saved && window.location.hash === "#pago-guardado") {
                const position = JSON.parse(saved);
                if (position.path === window.location.pathname) {
                    window.addEventListener("load", () => {
                        requestAnimationFrame(() => {
                            window.scrollTo(position.pageX, position.pageY);
                            recurringTableScroll.scrollLeft = position.tableX;
                            recurringTableScroll.scrollTop = position.tableY;
                        });
                    });
                }
            }
        } catch (error) {
            console.warn("No se pudo recuperar la posición de la tabla de pagos.", error);
        }
        if (window.location.hash === "#pago-guardado") {
            history.replaceState(history.state, "", window.location.pathname + window.location.search + "#detalle-documentos");
        }
    }

    document.querySelectorAll(".recurring-payment-select").forEach((select) => {
        select.addEventListener("change", () => {
            if (recurringTableScroll) {
                try {
                    sessionStorage.setItem(paymentScrollKey, JSON.stringify({
                        path: window.location.pathname,
                        pageX: window.scrollX,
                        pageY: window.scrollY,
                        tableX: recurringTableScroll.scrollLeft,
                        tableY: recurringTableScroll.scrollTop,
                    }));
                } catch (error) {
                    console.warn("No se pudo guardar la posición de la tabla de pagos.", error);
                }
            }
            select.form.action = window.location.pathname + window.location.search + "#";
            select.form.submit();
            select.disabled = true;
        });
    });

    document.querySelectorAll(".recurring-bank-date-form").forEach((form) => {
        form.addEventListener("submit", () => {
            try {
                sessionStorage.setItem(paymentScrollKey, JSON.stringify({
                    path: window.location.pathname,
                    pageX: window.scrollX,
                    pageY: window.scrollY,
                    tableX: recurringTableScroll ? recurringTableScroll.scrollLeft : 0,
                    tableY: recurringTableScroll ? recurringTableScroll.scrollTop : 0,
                }));
            } catch (error) {
                console.warn("No se pudo guardar la posición de la fecha de ingreso.", error);
            }
        });
    });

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
