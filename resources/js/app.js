// Only the Bootstrap components the pages use (data attributes and the modal opened on load).
import "bootstrap/js/dist/collapse";
import "bootstrap/js/dist/dropdown";
import Modal from "bootstrap/js/dist/modal";

const applyScheduleFilters = () => {
    const selected = [...document.querySelectorAll(".schedule-filter:checked")].map((item) => item.value);
    const showConsultations = document.querySelector(".schedule-consultation-filter")?.checked ?? true;

    document.querySelectorAll("[data-schedule-status]").forEach((event) => {
        event.hidden = !selected.includes(event.dataset.scheduleStatus)
            || (!showConsultations && event.dataset.scheduleKind === "consultation");
    });
};

document.querySelectorAll(".schedule-filter, .schedule-consultation-filter").forEach((filter) => {
    filter.addEventListener("change", applyScheduleFilters);
});

const showScheduleTab = (tab) => {
    if (!document.querySelector(`[data-schedule-panel="${tab}"]`)) {
        return;
    }

    document.querySelectorAll("[data-schedule-tab]").forEach((item) => {
        item.classList.toggle("is-active", item.dataset.scheduleTab === tab);
    });
    document.querySelectorAll("[data-schedule-panel]").forEach((panel) => {
        panel.hidden = panel.dataset.schedulePanel !== tab;
    });
};

document.querySelectorAll("[data-schedule-tab], [data-open-schedule-tab]").forEach((trigger) => {
    trigger.addEventListener("click", (event) => {
        event.preventDefault();
        showScheduleTab(trigger.dataset.scheduleTab || trigger.dataset.openScheduleTab);
    });
});

// After a form on the schedule page redirects back (e.g. to #locations-panel) or fails validation, reopen its tab.
const initialScheduleTab = document.querySelector("[data-initial-schedule-tab]")?.dataset.initialScheduleTab
    || window.location.hash.replace(/^#/, "").replace(/-panel$/, "");
if (initialScheduleTab) {
    showScheduleTab(initialScheduleTab);
}

// Open the timeline near the current time (today) or its first event, not always at the first hour.
const calendarScroll = document.querySelector("[data-calendar-scroll]");
if (calendarScroll) {
    const now = calendarScroll.querySelector(".doctor-calendar-now");
    const tops = [...calendarScroll.querySelectorAll(".doctor-calendar-event")].map((event) => event.offsetTop);
    const target = now ? now.offsetTop : Math.min(...tops);

    if (Number.isFinite(target)) {
        calendarScroll.scrollTop = Math.max(0, target - 120);
    }
}

const slotGenerationForm = document.querySelector("[data-slot-generation-form]");
const slotPreviewOutput = document.querySelector("[data-slot-preview-output]");
const hasSelectedWeekday = () => slotGenerationForm.querySelector("[name='weekdays[]']:checked") !== null;

slotGenerationForm?.addEventListener("submit", (event) => {
    if (!hasSelectedWeekday()) {
        event.preventDefault();
        slotPreviewOutput.textContent = "Select at least one weekday.";
    }
});

// Dates and times come from the server as ISO strings in Bangladesh time; slicing keeps that wall-clock time.
const renderSlotPreview = (result) => {
    const element = (tag, text, className = "") => Object.assign(document.createElement(tag), { textContent: text, className });
    const plural = (count) => `${count} ${count === 1 ? "slot" : "slots"}`;
    const weekdays = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"];
    const fresh = result.slots.filter((slot) => !slot.existing && !slot.overlapping && !slot.past);
    const parts = [element("p", `${plural(fresh.length)} will be created`, "doctor-slot-preview__total")];

    if (result.total === 0) {
        parts.push(element("p", "The weekly availability has no hours on these dates and weekdays."));
    } else if (fresh.length === 0) {
        parts.push(element("p", "Every time in this range already has a slot, overlaps one or is in the past."));
    }

    const byWeekday = new Map();
    fresh.forEach((slot) => {
        const weekday = new Date(`${slot.date}T00:00:00Z`).getUTCDay();
        byWeekday.set(weekday, (byWeekday.get(weekday) ?? 0) + 1);
    });
    const list = element("ul", "", "doctor-slot-preview__days");
    [...byWeekday.entries()]
        .sort(([first], [second]) => ((first + 6) % 7) - ((second + 6) % 7))
        .forEach(([weekday, count]) => list.append(element("li", `${weekdays[weekday]}: ${count}`)));
    if (byWeekday.size > 0) {
        parts.push(list);
    }

    const skipped = [
        [result.slots.filter((slot) => slot.past).length, "in the past"],
        [result.slots.filter((slot) => slot.existing && !slot.past).length, "already exist"],
        [result.slots.filter((slot) => slot.overlapping && !slot.past).length, "overlap an existing slot"],
    ].filter(([count]) => count > 0);
    if (skipped.length > 0) {
        parts.push(element("p", `Skipped: ${skipped.map(([count, reason]) => `${count} ${reason}`).join(", ")}.`));
    }

    const overlapping = result.slots.filter((slot) => slot.overlapping && !slot.past);
    if (overlapping.length > 0) {
        const details = document.createElement("details");
        details.append(element("summary", "Show overlapping times"), element("p", overlapping.map((slot) => `${slot.date} ${slot.starts_at.slice(11, 16)}`).join(", ")));
        parts.push(details);
    }

    if (fresh.length > 0) {
        const locations = [...new Set(fresh.map((slot) => slot.location || "Location not specified"))];
        parts.push(element("p", `Location: ${locations.join(", ")}`));
    }

    slotPreviewOutput.replaceChildren(...parts);
};

// A preview describes the choices it was made with; changing them makes it out of date.
slotGenerationForm?.addEventListener("change", () => slotPreviewOutput.replaceChildren());

document.querySelector("[data-slot-preview]")?.addEventListener("click", async () => {
    if (!hasSelectedWeekday()) {
        slotPreviewOutput.textContent = "Select at least one weekday.";

        return;
    }

    const data = new FormData(slotGenerationForm);
    data.delete("_token");

    slotPreviewOutput.textContent = "Loading preview...";
    try {
        const response = await fetch(slotGenerationForm.dataset.previewUrl, {
            method: "POST",
            headers: {
                Accept: "application/json",
                "X-CSRF-TOKEN": slotGenerationForm.querySelector("[name='_token']").value,
            },
            body: data,
        });
        const result = await response.json();
        if (!response.ok) {
            throw new Error(result.message || "Unable to preview slots.");
        }
        renderSlotPreview(result);
    } catch (error) {
        slotPreviewOutput.textContent = error.message;
    }
});

// Patient search pickers (booking, document upload): type to search the doctor's patients, then pick one. The root
// says which field of the result is submitted (data-value-field, default "id").
document.querySelectorAll("[data-patient-picker]").forEach((picker) => {
    const patientSearchInput = picker.querySelector("[data-patient-search]");
    const patientResults = picker.querySelector("[data-patient-search-results]");
    const patientIdInput = picker.querySelector("[data-patient-id]");
    const patientLabelInput = picker.querySelector("[data-patient-label]");
    const patientSelected = picker.querySelector("[data-patient-selected]");
    const valueField = picker.dataset.valueField || "id";
    let searchTimer;
    let searchController;

    const selectPatient = (patient) => {
        patientIdInput.value = patient ? patient[valueField] : "";
        if (patientLabelInput) {
            patientLabelInput.value = patient ? `${patient.name} (${patient.email})` : "";
        }
        patientSelected.textContent = patient ? `Selected: ${patient.name} (${patient.email})` : "";
        patientResults.replaceChildren();
    };

    patientSearchInput.addEventListener("input", () => {
        clearTimeout(searchTimer);
        selectPatient(null);
        const term = patientSearchInput.value.trim();

        if (term.length < 2) {
            return;
        }

        searchTimer = setTimeout(async () => {
            searchController?.abort();
            searchController = new AbortController();

            try {
                const url = new URL(patientSearchInput.dataset.searchUrl, window.location.origin);
                url.searchParams.set("search", term);
                const response = await fetch(url, {
                    headers: { Accept: "application/json" },
                    signal: searchController.signal,
                });
                if (!response.ok) {
                    throw new Error("Unable to search patients.");
                }
                const { data } = await response.json();

                patientResults.replaceChildren(
                    ...(data.length
                        ? data.map((patient) => {
                              const button = document.createElement("button");
                              button.type = "button";
                              button.className = "list-group-item list-group-item-action";
                              button.textContent = `${patient.name} (${patient.email})`;
                              button.addEventListener("click", () => selectPatient(patient));

                              return button;
                          })
                        : [Object.assign(document.createElement("div"), {
                              className: "list-group-item text-secondary",
                              textContent: picker.dataset.emptyText || "No matching patients with previous appointments.",
                          })]),
                );
            } catch (error) {
                if (error.name !== "AbortError") {
                    patientResults.replaceChildren(Object.assign(document.createElement("div"), {
                        className: "list-group-item text-danger",
                        textContent: error.message,
                    }));
                }
            }
        }, 300);
    });
});

document.querySelectorAll("form[data-confirm]").forEach((form) => {
    form.addEventListener("submit", (event) => {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});

// Medical document previews: one shared modal, filled from the thumbnail that opened it. Images come from the
// authorized preview endpoint, never from a storage URL.
const documentPreview = document.querySelector("[data-document-preview]");

if (documentPreview) {
    const previewImage = documentPreview.querySelector("[data-preview-modal-image]");
    const previewTitle = documentPreview.querySelector("[data-preview-modal-title]");
    const previewDownload = documentPreview.querySelector("[data-preview-modal-download]");

    documentPreview.addEventListener("show.bs.modal", (event) => {
        const trigger = event.relatedTarget;

        if (!trigger?.dataset.previewSrc) {
            event.preventDefault();

            return;
        }

        previewTitle.textContent = trigger.dataset.previewTitle;
        previewImage.alt = `Preview of ${trigger.dataset.previewTitle}`;
        previewImage.src = trigger.dataset.previewSrc;
        previewDownload.href = trigger.dataset.previewDownload;
    });

    documentPreview.addEventListener("hidden.bs.modal", () => {
        previewImage.removeAttribute("src");
        previewImage.alt = "";
    });
}

document.querySelectorAll("[data-preview-thumbnail]").forEach((thumbnail) => {
    const showFallback = () => {
        thumbnail.hidden = true;
        thumbnail.parentElement.querySelector("[data-preview-fallback]").hidden = false;
        thumbnail.closest("button").disabled = true;
    };

    thumbnail.addEventListener("error", showFallback);
    if (thumbnail.complete && thumbnail.naturalWidth === 0 && thumbnail.getAttribute("src")) {
        showFallback();
    }
});

// Reject files above the server's real upload limit before they are sent: PHP silently discards them otherwise.
document.querySelectorAll("input[type='file'][data-max-file-bytes]").forEach((input) => {
    const feedback = (input.closest("[data-file-field]") ?? input.parentElement).querySelector("[data-file-size-error]");

    input.addEventListener("change", () => {
        const file = input.files[0];
        const tooLarge = file !== undefined && file.size > Number(input.dataset.maxFileBytes);
        const message = tooLarge ? `"${file.name}" is larger than ${input.dataset.maxFileLabel}. Choose a smaller file.` : "";

        input.setCustomValidity(message);
        input.classList.toggle("is-invalid", tooLarge);
        input.closest("[data-dropzone]")?.classList.toggle("is-invalid", tooLarge);
        if (feedback) {
            feedback.textContent = message;
        }
    });
});

// File drop zones: highlight while a file is dragged over, and show the chosen file's name and size.
document.querySelectorAll("[data-dropzone]").forEach((zone) => {
    const input = zone.querySelector("input[type='file']");
    const empty = zone.querySelector("[data-dropzone-empty]");
    const chosen = zone.querySelector("[data-dropzone-chosen]");
    const formatSize = (bytes) => (bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`);
    const showFile = () => {
        const file = input.files[0];

        empty.hidden = file !== undefined;
        chosen.hidden = file === undefined;
        zone.classList.toggle("has-file", file !== undefined);
        if (file !== undefined) {
            chosen.querySelector("[data-dropzone-file-name]").textContent = file.name;
            chosen.querySelector("[data-dropzone-file-size]").textContent = formatSize(file.size);
            chosen.querySelector("[data-dropzone-file-icon]").className = file.type.startsWith("image/") ? "fa-regular fa-file-image" : file.type === "application/pdf" ? "fa-regular fa-file-pdf" : "fa-regular fa-file-lines";
        }
    };

    ["dragenter", "dragover"].forEach((type) => input.addEventListener(type, () => zone.classList.add("is-dragging")));
    ["dragleave", "drop"].forEach((type) => input.addEventListener(type, () => zone.classList.remove("is-dragging")));
    input.addEventListener("change", showFile);
    showFile();
});

// Copy buttons: copy the text of the element named by data-copy, and confirm briefly on the button.
document.querySelectorAll("[data-copy]").forEach((button) => {
    button.addEventListener("click", async () => {
        const source = document.querySelector(`[data-copy-source='${button.dataset.copy}']`);

        if (!source || !navigator.clipboard) {
            return;
        }

        await navigator.clipboard.writeText(source.textContent.trim());
        button.classList.add("is-copied");
        setTimeout(() => button.classList.remove("is-copied"), 1500);
    });
});

// Add assistant: the password fields apply only when the admin sets the password themselves.
document.querySelectorAll("form[data-account-setup]").forEach((form) => {
    const fields = form.querySelector("[data-setup-password]");
    const update = () => {
        const setsPassword = form.querySelector("[name='setup']:checked")?.value === "password";

        fields.hidden = !setsPassword;
        fields.querySelectorAll("input").forEach((input) => {
            input.disabled = !setsPassword;
            input.required = setsPassword && !("optional" in input.dataset);
        });
    };

    form.querySelectorAll("[name='setup']").forEach((option) => option.addEventListener("change", update));
    update();
});

// New appointment: show and send only the fields of the chosen way to add the patient.
document.querySelectorAll("[data-patient-modes]").forEach((modes) => {
    const form = modes.closest("form");
    const update = () => {
        const mode = modes.querySelector("[name='patient_mode']:checked")?.value;

        form.querySelectorAll("[data-patient-panel]").forEach((panel) => {
            const active = panel.dataset.patientPanel === mode;

            panel.hidden = !active;
            panel.querySelectorAll("input").forEach((input) => {
                input.disabled = !active;
            });
        });
    };

    modes.addEventListener("change", update);
    update();
});

// Every password field gets a show/hide button.
document.querySelectorAll("input[type='password']").forEach((input) => {
    const field = document.createElement("div");
    const toggle = document.createElement("button");
    const icon = document.createElement("i");
    const label = document.querySelector(`label[for="${input.id}"]`)?.textContent.trim().toLowerCase() ?? "password";

    field.className = "password-field";
    toggle.type = "button";
    toggle.className = "password-field__toggle";
    icon.setAttribute("aria-hidden", "true");
    toggle.append(icon);

    const render = () => {
        const visible = input.type === "text";
        icon.className = visible ? "fa-regular fa-eye-slash" : "fa-regular fa-eye";
        toggle.setAttribute("aria-label", `${visible ? "Hide" : "Show"} ${label}`);
    };

    toggle.addEventListener("click", () => {
        input.type = input.type === "password" ? "text" : "password";
        render();
    });
    // Submit as a password field, so browsers never remember it as ordinary text.
    input.form?.addEventListener("submit", () => {
        input.type = "password";
        render();
    });

    const hadFocus = document.activeElement === input;
    input.replaceWith(field);
    field.append(input, toggle);
    if (hadFocus) {
        input.focus();
    }
    render();
});

// Doctor photo: preview the chosen image (or its removal) before the profile is saved.
document.querySelectorAll("[data-photo-editor]").forEach((editor) => {
    const input = editor.querySelector("input[type='file']");
    const preview = editor.querySelector("[data-photo-preview]");
    const pending = editor.querySelector("[data-photo-pending]");
    const remove = editor.querySelector("[data-photo-remove]");
    const fallback = editor.querySelector("[data-photo-fallback]");
    const save = editor.querySelector("[data-photo-save]");
    const savedSrc = preview.getAttribute("src");
    let objectUrl = null;

    const update = () => {
        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        }

        const file = input.files[0];
        const usable = file !== undefined && input.validity.valid && input.accept.split(",").includes(file.type);

        if (usable) {
            objectUrl = URL.createObjectURL(file);
            preview.src = objectUrl;
            pending.textContent = "New photo: save to apply.";
        } else if (remove?.checked) {
            preview.src = preview.dataset.photoDefault;
            pending.textContent = "Photo will be removed when you save.";
        } else {
            preview.src = savedSrc;
            pending.textContent = "";
        }

        // Patients without a photo show their initials instead of a picture.
        if (fallback) {
            const hasPicture = preview.getAttribute("src") !== "";
            preview.hidden = !hasPicture;
            fallback.hidden = hasPicture;
        }
        if (save) {
            save.hidden = pending.textContent === "";
        }
    };

    // Uploading and removing exclude each other.
    input.addEventListener("change", () => {
        if (remove && input.files.length > 0) {
            remove.checked = false;
        }
        update();
    });
    remove?.addEventListener("change", () => {
        if (remove.checked) {
            input.value = "";
            input.dispatchEvent(new Event("change"));
        }
        update();
    });
});

document.querySelectorAll("form[data-disable-on-submit]").forEach((form) => {
    form.addEventListener("submit", (event) => {
        if (event.defaultPrevented) {
            return;
        }

        form.querySelectorAll("button[type='submit']:not(:disabled)").forEach((button) => {
            button.dataset.originalHtml = button.innerHTML;
            button.dataset.disabledBySubmit = "true";
            button.disabled = true;
            button.setAttribute("aria-busy", "true");
            if (button.dataset.loadingText) {
                button.textContent = button.dataset.loadingText;
            }
        });
    });
});

// When the browser restores a page from its back/forward cache, buttons disabled by a submit would stay in their
// "Sending…" state. Restore only the buttons this script disabled; buttons rendered disabled by the server stay so.
window.addEventListener("pageshow", (event) => {
    if (!event.persisted) {
        return;
    }

    document.querySelectorAll("button[data-disabled-by-submit]").forEach((button) => {
        button.disabled = false;
        button.removeAttribute("aria-busy");
        if (button.dataset.originalHtml !== undefined) {
            button.innerHTML = button.dataset.originalHtml;
        }
        delete button.dataset.disabledBySubmit;
    });
});

// Re-open a dialog after a failed submission (e.g. a missing cancellation reason) so the error is visible.
document.querySelectorAll(".modal[data-show-on-load]").forEach((dialog) => Modal.getOrCreateInstance(dialog).show());

// Print buttons on printable pages.
document.querySelectorAll("[data-print-page]").forEach((button) => button.addEventListener("click", () => window.print()));
// "Finish visit" lands on the print page: open the print dialog straight away.
// Pages such as today's queue reload themselves while open, unless the user is typing or the tab is hidden.
const autoRefresh = document.querySelector("[data-auto-refresh]");
if (autoRefresh) {
    const seconds = Math.max(30, Number(autoRefresh.dataset.autoRefresh) || 60);
    window.setInterval(() => {
        const typing = document.activeElement?.matches("input, textarea, select");
        if (document.visibilityState === "visible" && !typing && !document.querySelector(".modal.show")) {
            window.location.reload();
        }
    }, seconds * 1000);
}

if (document.body.hasAttribute("data-auto-print")) {
    window.addEventListener("load", () => window.print());
}

// Prescription pages shown on screen: the real-size page scaled down to fit its container.
const fitRxPreview = (container) => {
    const sheet = container.querySelector("[data-rx-sheet]");
    if (!sheet) {
        return;
    }
    const scale = Math.min(1, (container.clientWidth - 24) / sheet.offsetWidth);
    sheet.style.setProperty("--rx-scale", scale.toFixed(4));
    container.style.height = `${Math.ceil(sheet.offsetHeight * scale) + 24}px`;
};
const rxPreviews = document.querySelectorAll("[data-rx-preview]");
const fitAllRxPreviews = () => rxPreviews.forEach(fitRxPreview);
rxPreviews.forEach((container) => container.querySelectorAll("img").forEach((image) => image.addEventListener("load", () => fitRxPreview(container))));
window.addEventListener("resize", fitAllRxPreviews);
fitAllRxPreviews();

// Prescription pad settings: keep the preview page in step with the form, scaled to fit its panel.
const prescriptionPadForm = document.querySelector("[data-rx-pad-form]");
const prescriptionPreview = document.querySelector("[data-rx-preview]");
if (prescriptionPadForm && prescriptionPreview) {
    const sheet = prescriptionPreview.querySelector("[data-rx-sheet]");
    const field = (name) => prescriptionPadForm.querySelector(`[data-rx-input="${name}"]:checked, [data-rx-input="${name}"]:not([type="radio"])`);

    const fitPreview = () => fitRxPreview(prescriptionPreview);

    const renderHeader = (side) => {
        const block = sheet.querySelector(`[data-rx-header="${side}"]`);
        const lines = (field(`header_${side}`)?.value ?? "").split(/\r?\n/).map((line) => line.trim()).filter((line) => line !== "");
        block.replaceChildren(...lines.map((line, index) => {
            const paragraph = document.createElement("p");
            paragraph.className = index === 0 ? "rx-letterhead__line rx-letterhead__name" : "rx-letterhead__line";
            paragraph.textContent = line;
            return paragraph;
        }));
    };

    const render = () => {
        const preprinted = field("print_mode")?.value === "preprinted";
        const paper = field("paper_size");
        const margins = ["top", "right", "bottom", "left"].map((side) => preprinted ? Math.max(0, Number(field(`margin_${side}`)?.value) || 0) : 12);

        sheet.classList.toggle("rx-sheet--preprinted", preprinted);
        sheet.style.setProperty("--rx-width", `${paper?.dataset.width ?? 210}mm`);
        sheet.style.setProperty("--rx-height", `${paper?.dataset.height ?? 297}mm`);
        ["top", "right", "bottom", "left"].forEach((side, index) => sheet.style.setProperty(`--rx-margin-${side}`, `${margins[index]}mm`));
        prescriptionPadForm.querySelector("[data-rx-margin-fields]").hidden = !preprinted;
        prescriptionPadForm.querySelector("[data-rx-letterhead-fields]").hidden = preprinted;

        renderHeader("left");
        renderHeader("right");
        const note = sheet.querySelector("[data-rx-footer-note]");
        note.textContent = field("footer_note")?.value.trim() ?? "";
        note.hidden = note.textContent === "";
        fitPreview();
    };

    const showImage = (kind, src) => {
        const image = sheet.querySelector(kind === "logo" ? "[data-rx-logo]" : "[data-rx-signature]");
        const target = kind === "logo" ? sheet.querySelector("[data-rx-logo-wrap]") : image;
        if (src) {
            image.src = src;
        }
        target.hidden = !src;
    };

    prescriptionPadForm.querySelectorAll("[data-rx-image]").forEach((input) => {
        const kind = input.dataset.rxImage;
        const original = sheet.querySelector(kind === "logo" ? "[data-rx-logo]" : "[data-rx-signature]").getAttribute("src") || null;
        const remove = prescriptionPadForm.querySelector(`[data-rx-remove="${kind}"]`);
        let chosen = null;

        const update = () => {
            if (chosen) {
                URL.revokeObjectURL(chosen);
                chosen = null;
            }
            const file = input.files[0];
            if (file && file.type.startsWith("image/") && input.validity.valid) {
                chosen = URL.createObjectURL(file);
            }
            showImage(kind, chosen ?? (remove?.checked ? null : original));
            fitPreview();
        };

        input.addEventListener("change", update);
        remove?.addEventListener("change", update);
    });

    prescriptionPadForm.addEventListener("input", render);
    prescriptionPadForm.addEventListener("change", render);
    render();
}

// Prescription writer: add and remove medicine lines, and fill the dose of the line being edited with one tap.
const rxWriter = document.querySelector("[data-rx-writer]");
if (rxWriter) {
    const itemList = rxWriter.querySelector("[data-rx-items]");
    const template = rxWriter.querySelector("[data-rx-item-template]");
    let nextIndex = Number(itemList.dataset.nextIndex) || itemList.children.length;
    let activeItem = itemList.querySelector("[data-rx-item]");

    const addItem = (values = null) => {
        const fragment = template.content.cloneNode(true);
        fragment.querySelectorAll("[name], [id], label[for]").forEach((element) => {
            ["name", "id", "for"].forEach((attribute) => {
                if (element.hasAttribute(attribute)) {
                    element.setAttribute(attribute, element.getAttribute(attribute).replaceAll("__INDEX__", String(nextIndex)));
                }
            });
        });
        nextIndex += 1;
        const item = fragment.querySelector("[data-rx-item]");
        if (values) {
            item.querySelectorAll("[data-rx-field]").forEach((field) => {
                field.value = values[field.dataset.rxField] ?? (field.dataset.rxField === "duration_unit" ? "days" : "");
            });
        }
        itemList.append(fragment);
        activeItem = item;
        if (!values) {
            item.querySelector("input")?.focus();
        }
    };

    rxWriter.querySelector("[data-rx-add-item]")?.addEventListener("click", () => addItem());

    // Templates: fill the treatment fields and add the template's medicines after any already written.
    const templates = JSON.parse(rxWriter.querySelector("[data-rx-templates]")?.textContent || "{}");
    // The picker sits in the page header, outside the form.
    document.querySelector("[data-rx-apply-template]")?.addEventListener("click", () => {
        const chosen = templates[document.querySelector("[data-rx-template-select]").value];
        if (!chosen) {
            return;
        }
        ["diagnosis", "investigations", "advice", "next_visit"].forEach((name) => {
            const field = rxWriter.querySelector(`#${name}`);
            if (field && chosen[name]) {
                field.value = chosen[name];
                field.dispatchEvent(new Event("input", { bubbles: true }));
            }
        });
        itemList.querySelectorAll("[data-rx-item]").forEach((item) => {
            if (item.querySelector("[data-rx-field='medicine']").value.trim() === "") {
                item.remove();
            }
        });
        (chosen.items ?? []).forEach((values) => addItem(values));
        if (!itemList.querySelector("[data-rx-item]")) {
            addItem();
        }
        activeItem = itemList.querySelector("[data-rx-item]");
    });

    // Medicine safety: the same checks as MedicineSafety on the server, shown live. Finalising with warnings needs the
    // "I have checked" box; the server checks again.
    const safetyPanel = rxWriter.querySelector("[data-rx-safety]");
    const allergyField = rxWriter.querySelector("#allergies");
    if (safetyPanel && allergyField) {
        const groups = JSON.parse(rxWriter.querySelector("[data-rx-allergy-groups]")?.textContent || "[]");
        const knownMedicines = JSON.parse(rxWriter.querySelector("[data-rx-medicines]")?.textContent || "[]");
        const genericOf = (name) => knownMedicines.find((medicine) => medicine.name.toLowerCase() === name.toLowerCase())?.generic ?? null;
        const noAllergy = ["none", "nil", "no", "nkda", "nka", "no known allergy", "no known allergies", "no known drug allergy", "not known", "n/a"];
        const allergyTerms = (text) => text.split(/[\r\n,;/]+|\.\s+|\s+and\s+/i)
            .map((term) => term.replace(/\b(allerg(y|ic|ies)|to|drugs?|group)\b/gi, "").replace(/^[\s.:-]+|[\s.:-]+$/g, ""))
            .filter((term) => term.length >= 3 && !noAllergy.includes(term.toLowerCase()));
        const needlesFor = (term) => {
            const needles = new Set([term]);
            groups.forEach(([keys, members]) => {
                if (keys.some((key) => term.includes(key))) {
                    members.forEach((member) => needles.add(member));
                }
            });
            return [...needles];
        };
        const ingredients = (generic) => [...new Set((generic ?? "").split(/\s*\+\s*/).map((part) => part.trim().toLowerCase()).filter(Boolean))];
        const describe = (item) => (item.generic && !item.name.toLowerCase().includes(item.generic.toLowerCase()) ? `${item.name} (${item.generic})` : item.name);
        const list = safetyPanel.querySelector("[data-rx-safety-list]");

        const checkSafety = () => {
            const items = [...rxWriter.querySelectorAll("[data-rx-items] [data-rx-field='medicine']")]
                .map((input) => input.value.trim())
                .filter(Boolean)
                .map((name) => ({ name, generic: genericOf(name) }));
            const warnings = [];
            allergyTerms(allergyField.value).forEach((term) => {
                const needles = needlesFor(term.toLowerCase());
                items.forEach((item) => {
                    const haystack = `${item.name} ${item.generic ?? ""}`.toLowerCase();
                    if (needles.some((needle) => haystack.includes(needle))) {
                        warnings.push(`${describe(item)}: the patient is allergic to ${term}.`);
                    }
                });
            });
            const counts = new Map();
            items.forEach((item) => counts.set(item.name.toLowerCase(), [...(counts.get(item.name.toLowerCase()) ?? []), item]));
            counts.forEach((same) => {
                if (same.length > 1) {
                    warnings.push(`${same[0].name} is written ${same.length} times.`);
                }
            });
            const byIngredient = new Map();
            [...counts.values()].map((same) => same[0]).forEach((item) => {
                ingredients(item.generic).forEach((ingredient) => byIngredient.set(ingredient, [...(byIngredient.get(ingredient) ?? []), item.name]));
            });
            byIngredient.forEach((names, ingredient) => {
                if (names.length > 1) {
                    warnings.push(`${names.join(" and ")} both contain ${ingredient.charAt(0).toUpperCase()}${ingredient.slice(1)}.`);
                }
            });

            const unique = [...new Set(warnings)];
            list.replaceChildren(...unique.map((warning) => {
                const item = document.createElement("li");
                item.textContent = warning;
                return item;
            }));
            safetyPanel.hidden = unique.length === 0;
        };

        ["input", "change"].forEach((type) => rxWriter.addEventListener(type, checkSafety));
        rxWriter.addEventListener("click", () => window.setTimeout(checkSafety, 0));
        document.querySelector("[data-rx-apply-template]")?.addEventListener("click", () => window.setTimeout(checkSafety, 0));
        checkSafety();
    }

    // Test tick boxes: ticking adds the test to the investigations field (one per line), unticking removes it, and
    // the boxes follow whatever the doctor types there.
    const testPicks = rxWriter.querySelector("[data-rx-test-picks]");
    const testField = testPicks ? rxWriter.querySelector(`#${testPicks.dataset.rxTestTarget}`) : null;
    if (testPicks && testField) {
        const testsIn = (text) => text.split(/[\r\n,;]+/).map((test) => test.trim()).filter((test) => test !== "");
        const sameTest = (a, b) => a.toLowerCase() === b.toLowerCase();
        const syncTestPicks = () => {
            const written = testsIn(testField.value);
            testPicks.querySelectorAll("[data-rx-test-pick]").forEach((box) => {
                box.checked = written.some((test) => sameTest(test, box.value));
            });
        };

        testPicks.addEventListener("change", (event) => {
            const box = event.target.closest("[data-rx-test-pick]");
            if (!box) {
                return;
            }
            const written = testsIn(testField.value);
            if (box.checked) {
                if (!written.some((test) => sameTest(test, box.value))) {
                    testField.value = [...written, box.value].join("\n");
                }
            } else {
                testField.value = written.filter((test) => !sameTest(test, box.value)).join("\n");
            }
            syncTestPicks();
        });
        testField.addEventListener("input", syncTestPicks);
        syncTestPicks();

        // Find a test by typing; a name that is not on the list can be added to it (and ticked) without leaving.
        const search = testPicks.querySelector("[data-rx-test-search]");
        const addButton = testPicks.querySelector("[data-rx-test-add]");
        const addLabel = testPicks.querySelector("[data-rx-test-add-label]");
        const addError = testPicks.querySelector("[data-rx-test-error]");
        const allBoxes = () => [...testPicks.querySelectorAll("[data-rx-test-pick]")];
        const filterTests = () => {
            const term = search.value.trim().toLowerCase();
            allBoxes().forEach((box) => {
                box.closest(".rx-test-pick").hidden = term !== "" && !box.value.toLowerCase().includes(term);
            });
            const exact = allBoxes().some((box) => box.value.toLowerCase() === term);
            addButton.hidden = term === "" || exact;
            addLabel.textContent = `Add "${search.value.trim()}"`;
            addError.hidden = true;
        };
        const addTest = async () => {
            const name = search.value.trim();
            const existing = allBoxes().find((box) => sameTest(box.value, name));
            if (name === "" || existing) {
                if (existing && !existing.checked) {
                    existing.checked = true;
                    existing.dispatchEvent(new Event("change", { bubbles: true }));
                }
                return;
            }
            addButton.disabled = true;
            try {
                const response = await fetch(testPicks.dataset.rxTestAddUrl, {
                    method: "POST",
                    headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": rxWriter.querySelector("input[name='_token']")?.value ?? "" },
                    body: JSON.stringify({ name }),
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) {
                    addError.textContent = data.errors?.name?.[0] ?? data.message ?? "The test could not be added. Please try again.";
                    addError.hidden = false;
                    return;
                }
                const label = document.createElement("label");
                label.className = "rx-test-pick";
                const box = document.createElement("input");
                box.className = "form-check-input";
                box.type = "checkbox";
                box.value = data.test;
                box.dataset.rxTestPick = "";
                const text = document.createElement("span");
                text.textContent = data.test;
                label.append(box, text);
                testPicks.querySelector("[data-rx-test-group='others'] [data-rx-test-list]").append(label);
                testPicks.querySelector("[data-rx-test-empty]")?.setAttribute("hidden", "");
                box.checked = true;
                box.dispatchEvent(new Event("change", { bubbles: true }));
                search.value = "";
                filterTests();
            } finally {
                addButton.disabled = false;
            }
        };
        search.addEventListener("input", filterTests);
        search.addEventListener("keydown", (event) => {
            if (event.key === "Enter") {
                event.preventDefault();
                addTest();
            }
        });
        addButton.addEventListener("click", addTest);
    }

    const intent = rxWriter.querySelector("[data-rx-intent]");
    rxWriter.querySelectorAll("[data-rx-intent-value]").forEach((button) => {
        button.addEventListener("click", () => { intent.value = button.dataset.rxIntentValue; });
    });

    itemList.addEventListener("click", (event) => {
        const remove = event.target.closest("[data-rx-remove-item]");
        if (!remove) {
            return;
        }
        const item = remove.closest("[data-rx-item]");
        if (itemList.querySelectorAll("[data-rx-item]").length === 1) {
            item.querySelectorAll("input").forEach((input) => { input.value = ""; });
            item.querySelectorAll("select").forEach((select) => { select.selectedIndex = 0; });
            return;
        }
        item.remove();
        activeItem = itemList.querySelector("[data-rx-item]");
    });

    itemList.addEventListener("focusin", (event) => {
        activeItem = event.target.closest("[data-rx-item]") ?? activeItem;
    });

    // Medicine dropdown: the doctor's own list, filtered as they type, with "Add to the medicine list" for a new name.
    const medicines = JSON.parse(rxWriter.querySelector("[data-rx-medicines]")?.textContent || "[]");
    const addMedicineUrl = rxWriter.dataset.rxMedicineAddUrl;
    const csrfToken = rxWriter.querySelector("input[name='_token']")?.value;
    const MAX_OPTIONS = 50;

    const pickerParts = (input) => {
        const picker = input.closest(".rx-medicine-picker");
        return { picker, list: picker.querySelector("[data-rx-medicine-list]"), error: picker.querySelector("[data-rx-medicine-error]") };
    };

    const closeList = (input) => {
        const { list } = pickerParts(input);
        list.hidden = true;
        input.setAttribute("aria-expanded", "false");
        input.removeAttribute("aria-activedescendant");
    };

    const renderList = (input) => {
        const { list } = pickerParts(input);
        const query = input.value.trim().toLowerCase();
        const matches = medicines
            .filter((medicine) => `${medicine.name} ${medicine.details ?? ""}`.toLowerCase().includes(query))
            .slice(0, MAX_OPTIONS);
        const exact = medicines.some((medicine) => medicine.name.toLowerCase() === query);
        list.replaceChildren();

        matches.forEach((medicine, index) => {
            const option = document.createElement("li");
            option.id = `${list.id}-option-${index}`;
            option.setAttribute("role", "option");
            option.dataset.medicineName = medicine.name;
            const label = document.createElement("div");
            label.textContent = medicine.name;
            if (medicine.details) {
                const details = document.createElement("small");
                details.textContent = medicine.details;
                label.append(details);
            }
            option.append(label);
            if (medicine.dose) {
                const hint = document.createElement("span");
                hint.textContent = medicine.dose;
                option.append(hint);
            }
            list.append(option);
        });

        if (query !== "" && !exact) {
            const add = document.createElement("li");
            add.id = `${list.id}-option-add`;
            add.setAttribute("role", "option");
            add.dataset.addMedicine = input.value.trim();
            add.className = "rx-medicine-picker__add";
            add.textContent = `+ Add “${input.value.trim()}” to the medicine list`;
            list.append(add);
        }

        if (list.children.length === 0) {
            const empty = document.createElement("li");
            empty.className = "rx-medicine-picker__empty";
            empty.textContent = "No medicines on your list yet. Type a name to add one.";
            list.append(empty);
        }

        list.hidden = false;
        input.setAttribute("aria-expanded", "true");
    };

    const setActive = (input, option) => {
        const { list } = pickerParts(input);
        list.querySelectorAll("[role='option']").forEach((item) => item.classList.toggle("is-active", item === option));
        if (option) {
            input.setAttribute("aria-activedescendant", option.id);
            option.scrollIntoView({ block: "nearest" });
        }
    };

    const chooseMedicine = (input, medicine) => {
        input.value = medicine.name;
        const item = input.closest("[data-rx-item]");
        const field = (name) => item.querySelector(`[data-rx-field='${name}']`);
        if (medicine.dose && field("dose").value === "") {
            field("dose").value = medicine.dose;
        }
        if (medicine.timing && field("timing").value === "") {
            field("timing").value = medicine.timing;
        }
        if ((medicine.duration_value || medicine.duration_unit) && field("duration_value").value === "") {
            field("duration_value").value = medicine.duration_value ?? "";
            if (medicine.duration_unit) {
                field("duration_unit").value = medicine.duration_unit;
            }
        }
        closeList(input);
    };

    const addMedicine = async (input, name) => {
        const { error } = pickerParts(input);
        error.hidden = true;
        try {
            const response = await fetch(addMedicineUrl, {
                method: "POST",
                headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrfToken },
                body: JSON.stringify({ name }),
            });
            const body = await response.json();
            if (!response.ok) {
                error.textContent = body.errors?.name?.[0] ?? body.message ?? "This medicine could not be added.";
                error.hidden = false;
                return;
            }
            medicines.push(body.medicine);
            medicines.sort((first, second) => first.name.localeCompare(second.name));
            chooseMedicine(input, body.medicine);
        } catch {
            error.textContent = "This medicine could not be added. Check your connection and try again.";
            error.hidden = false;
        }
    };

    const chooseOption = (input, option) => {
        if (option?.dataset.addMedicine) {
            addMedicine(input, option.dataset.addMedicine);
        } else if (option?.dataset.medicineName) {
            chooseMedicine(input, medicines.find((medicine) => medicine.name === option.dataset.medicineName));
        }
    };

    itemList.addEventListener("focusin", (event) => {
        if (event.target.matches("[data-rx-medicine-input]")) {
            renderList(event.target);
        }
    });
    itemList.addEventListener("input", (event) => {
        if (event.target.matches("[data-rx-medicine-input]")) {
            pickerParts(event.target).error.hidden = true;
            renderList(event.target);
        }
    });
    itemList.addEventListener("focusout", (event) => {
        if (event.target.matches("[data-rx-medicine-input]")) {
            closeList(event.target);
        }
    });
    itemList.addEventListener("keydown", (event) => {
        const input = event.target;
        if (!input.matches("[data-rx-medicine-input]")) {
            return;
        }
        const { list } = pickerParts(input);
        const options = [...list.querySelectorAll("[role='option']")];
        const current = list.querySelector(".is-active");
        const index = options.indexOf(current);

        if (event.key === "ArrowDown" || event.key === "ArrowUp") {
            event.preventDefault();
            if (list.hidden) {
                renderList(input);
            }
            const next = event.key === "ArrowDown" ? Math.min(index + 1, options.length - 1) : Math.max(index - 1, 0);
            setActive(input, options[next]);
        } else if (event.key === "Enter" && !list.hidden && current) {
            event.preventDefault();
            chooseOption(input, current);
        } else if (event.key === "Escape" && !list.hidden) {
            event.preventDefault();
            closeList(input);
        }
    });
    // Choose on mousedown so the input does not lose focus (and close the list) before the click lands.
    itemList.addEventListener("mousedown", (event) => {
        const option = event.target.closest(".rx-medicine-picker__list [role='option']");
        if (option) {
            event.preventDefault();
            chooseOption(option.closest(".rx-medicine-picker").querySelector("[data-rx-medicine-input]"), option);
        }
    });

    // Next visit: one tap fills both the printed text and the follow-up date used to book it.
    rxWriter.querySelectorAll("[data-rx-next-visit-choice]").forEach((button) => {
        button.addEventListener("click", () => {
            rxWriter.querySelector("[data-rx-next-visit]").value = button.dataset.rxNextVisitChoice;
            rxWriter.querySelector("[data-rx-next-visit-on]").value = button.dataset.date;
        });
    });
    rxWriter.querySelector("[data-rx-next-visit-clear]")?.addEventListener("click", () => {
        rxWriter.querySelector("[data-rx-next-visit]").value = "";
        rxWriter.querySelector("[data-rx-next-visit-on]").value = "";
    });

    rxWriter.querySelectorAll("[data-rx-quick-dose]").forEach((button) => {
        button.addEventListener("click", () => {
            const dose = activeItem?.querySelector("[data-rx-dose]");
            if (dose) {
                dose.value = button.dataset.rxQuickDose;
                dose.focus();
            }
        });
    });
}

// Complaint and advice tick boxes: ticking adds the line to the field, unticking removes it, and the boxes follow
// what is typed. A line counts as ticked when it starts with the phrase, so "Fever for 3 days" ticks "Fever".
document.querySelectorAll("[data-rx-phrase-picks]").forEach((picks) => {
    const field = document.getElementById(picks.dataset.rxPhraseTarget);
    if (!field) {
        return;
    }
    const separators = picks.hasAttribute("data-rx-phrase-commas") ? /[\r\n,;]+/ : /[\r\n]+/;
    const linesIn = () => field.value.split(separators).map((line) => line.trim()).filter((line) => line !== "");
    const escape = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
    const hasPhrase = (line, phrase) => new RegExp(`^${escape(phrase)}(?![\\p{L}\\p{N}])`, "iu").test(line);
    const boxes = () => picks.querySelectorAll("[data-rx-phrase-pick]");
    const sync = () => {
        const lines = linesIn();
        boxes().forEach((box) => {
            box.checked = lines.some((line) => hasPhrase(line, box.value));
        });
    };

    picks.addEventListener("change", (event) => {
        const box = event.target.closest("[data-rx-phrase-pick]");
        if (!box) {
            return;
        }
        const lines = linesIn();
        if (box.checked) {
            if (!lines.some((line) => hasPhrase(line, box.value))) {
                field.value = [...lines, box.value].join("\n");
            }
        } else {
            field.value = lines.filter((line) => !hasPhrase(line, box.value)).join("\n");
        }
        field.dispatchEvent(new Event("input", { bubbles: true }));
    });
    field.addEventListener("input", sync);
    sync();
});

// Submit buttons that need a confirmation of their own (the form's other buttons do not).
document.querySelectorAll("button[data-confirm-submit]").forEach((button) => {
    button.addEventListener("click", (event) => {
        if (!window.confirm(button.dataset.confirmSubmit)) {
            event.preventDefault();
        }
    });
});

// "My medicines": the edit form of a medicine opens under it.
document.querySelectorAll(".medicine-list__edit").forEach((toggle) => {
    toggle.addEventListener("toggle", () => {
        toggle.closest("li").querySelector("[data-medicine-edit-form]").hidden = !toggle.open;
    });
});

// Medicine forms show the printed name as it is typed: "Tab." + name + strength.
document.querySelectorAll("[data-medicine-form]").forEach((form) => {
    const preview = form.querySelector("[data-medicine-preview]");
    const update = () => {
        const select = form.querySelector("[name='form']");
        const parts = [select.selectedOptions[0]?.dataset.print, form.querySelector("[name='name']").value, form.querySelector("[name='strength']").value];
        preview.textContent = parts.map((part) => (part ?? "").trim()).filter((part) => part !== "").join(" ") || "—";
    };
    form.querySelectorAll("[data-medicine-preview-field]").forEach((field) => field.addEventListener("input", update));
    update();
});
