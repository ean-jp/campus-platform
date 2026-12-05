"use strict";

// Site root taken from this script's own URL, so it works in any folder.
const SITE_BASE_PROVIDER_DASHBOARD = new URL("../../", document.currentScript.src).pathname.replace(/\/$/, "");

document.addEventListener("DOMContentLoaded", function () {

    const BASE = SITE_BASE_PROVIDER_DASHBOARD;

    const dashboard = document.getElementById("providerDashboard");

    if (!dashboard) {
        return;
    }

    const API_BASE = `${BASE}/api/v1/resources/provider`;

    const elements = {
        feedback: document.getElementById("providerFeedback"),
        form: document.getElementById("monthlyAvailabilityForm"),
        provider: document.getElementById("availabilityProvider"),
        month: document.getElementById("providerMonth"),
        year: document.getElementById("providerYear"),
        previousMonth: document.getElementById("providerPreviousMonth"),
        nextMonth: document.getElementById("providerNextMonth"),
        calendar: document.getElementById("providerCalendarDays"),
        selectWeekdays: document.getElementById("selectWeekdays"),
        clearDates: document.getElementById("clearSelectedDates"),
        selectedCount: document.getElementById("selectedDatesCount"),
        startTime: document.getElementById("availabilityStartTime"),
        endTime: document.getElementById("availabilityEndTime"),
        duration: document.getElementById("appointmentDuration"),
        breakTime: document.getElementById("appointmentBreak"),
        preview: document.getElementById("generatedSlotsPreview"),
        estimatedSlots: document.getElementById("estimatedSlots"),
        publish: document.getElementById("publishAvailability"),
        filterMonth: document.getElementById("filterAvailabilityMonth"),
        filterStatus: document.getElementById("filterAvailabilityStatus"),
        clearFilters: document.getElementById("clearAvailabilityFilters"),
        tableBody: document.getElementById("availabilityTableBody")
    };

    const today = new Date();

    const state = {
        year: today.getUTCFullYear(),
        month: today.getUTCMonth() + 1,
        selectedDates: new Set(),
        publishedDates: new Set(),
        generatedSlots: [],
        publishing: false
    };

    const minimumYear = today.getUTCFullYear();
    const maximumYear = minimumYear + 5;

    // ==========================================
    // DATE AND TIME HELPERS
    // ==========================================

    function pad(value) {
        return String(value).padStart(2, "0");
    }

    function dateKey(year, month, day) {

        return `${year}-${pad(month)}-${pad(day)}`;
    }

    function todayKey() {

        const now = new Date();

        return dateKey(
            now.getUTCFullYear(),
            now.getUTCMonth() + 1,
            now.getUTCDate()
        );
    }

    function daysInMonth(year, month) {

        return new Date(
            Date.UTC(year, month, 0)
        ).getUTCDate();
    }

    function firstDayOfMonth(year, month) {

        return new Date(
            Date.UTC(year, month - 1, 1)
        ).getUTCDay();
    }

    function timeToMinutes(time) {

        if (!/^\d{2}:\d{2}$/.test(time)) {
            return NaN;
        }

        const [hours, minutes] = time.split(":").map(Number);

        if (hours > 23 || minutes > 59) {
            return NaN;
        }

        return hours * 60 + minutes;
    }

    function minutesToTime(minutes) {

        const hours = Math.floor(minutes / 60);
        const remainder = minutes % 60;

        return `${pad(hours)}:${pad(remainder)}`;
    }

    function formatTime(time) {

        const [hours, minutes] = time.split(":").map(Number);

        const period = hours >= 12 ? "PM" : "AM";
        const displayHour = hours % 12 || 12;

        return `${displayHour}:${pad(minutes)} ${period}`;
    }

    function isFutureSlot(date, time) {

        const timestamp = Date.parse(
            `${date}T${time}:00Z`
        );

        return Number.isFinite(timestamp) &&
               timestamp > Date.now();
    }

    // ==========================================
    // USER FEEDBACK
    // ==========================================

    function showFeedback(message, type = "success") {

        elements.feedback.hidden = false;

        elements.feedback.className =
            `provider-feedback ${type}`;

        elements.feedback.textContent = message;

        elements.feedback.scrollIntoView({
            behavior: "smooth",
            block: "nearest"
        });
    }

    function clearFeedback() {

        elements.feedback.hidden = true;
        elements.feedback.textContent = "";

        elements.feedback.className =
            "provider-feedback";
    }

    // ==========================================
    // AUTHENTICATION AND CSRF
    // ==========================================

    function redirectToLogin() {

        const next =
            window.location.pathname +
            window.location.search;

        window.location.href =
            `${BASE}/login.html?next=` +
            encodeURIComponent(next);
    }

    async function getCsrfToken() {

        const response = await fetch(
            `${BASE}/api/v1/auth/csrf`,
            {
                method: "GET",
                credentials: "same-origin",
                headers: {
                    "Accept": "application/json"
                }
            }
        );

        if (response.status === 401) {

            redirectToLogin();

            throw new Error(
                "Your session has expired."
            );
        }

        const result = await response.json();

        if (
            !response.ok ||
            !result.success ||
            !result.data?.csrf_token
        ) {

            throw new Error(
                "Unable to retrieve security token."
            );
        }

        return result.data.csrf_token;
    }

    // ==========================================
    // PROTECTED API REQUESTS
    // ==========================================

    async function sendRequest(url, body = {}) {

        const csrfToken = await getCsrfToken();

        const response = await fetch(url, {

            method: "POST",

            credentials: "same-origin",

            headers: {
                "Accept": "application/json",
                "Content-Type": "application/json",
                "X-CSRF-Token": csrfToken
            },

            body: JSON.stringify(body)
        });

        if (response.status === 401) {

            redirectToLogin();

            throw new Error(
                "Please log in again."
            );
        }

        let result;

        try {

            result = await response.json();

        } catch {

            throw new Error(
                "The server returned an invalid response."
            );
        }

        if (!response.ok || !result.success) {

            const message =
                typeof result.error === "string"
                    ? result.error
                    : result.error?.message ||
                      result.message ||
                      "The request could not be completed.";

            throw new Error(message);
        }

        return result.data;
    }

    // ==========================================
    // EXISTING PUBLISHED DATES
    // ==========================================

    function loadPublishedDates() {

        state.publishedDates.clear();

        const providerId = elements.provider.value;

        document.querySelectorAll(
            "tr[data-slot-date][data-provider-id]"
        ).forEach(function (row) {

            if (row.dataset.providerId === providerId) {

                state.publishedDates.add(
                    row.dataset.slotDate
                );
            }
        });
    }

    // ==========================================
    // MONTH AND YEAR SELECTORS
    // ==========================================

    function initializeYearSelector() {

        elements.year.replaceChildren();

        for (
            let year = minimumYear;
            year <= maximumYear;
            year++
        ) {

            const option =
                document.createElement("option");

            option.value = year;
            option.textContent = year;

            elements.year.appendChild(option);
        }

        updateSelectors();
    }

    function updateSelectors() {

        elements.month.value = state.month;
        elements.year.value = state.year;

        elements.previousMonth.disabled =
            state.year === minimumYear &&
            state.month === 1;

        elements.nextMonth.disabled =
            state.year === maximumYear &&
            state.month === 12;
    }

    function changeMonth(direction) {

        if (state.publishing) {
            return;
        }

        let nextMonth = state.month + direction;
        let nextYear = state.year;

        if (nextMonth > 12) {

            nextMonth = 1;
            nextYear++;
        }

        if (nextMonth < 1) {

            nextMonth = 12;
            nextYear--;
        }

        if (
            nextYear < minimumYear ||
            nextYear > maximumYear
        ) {
            return;
        }

        state.month = nextMonth;
        state.year = nextYear;

        state.selectedDates.clear();

        updateSelectors();
        renderCalendar();
        updatePreview();
    }

    // ==========================================
    // RENDER MONTHLY CALENDAR
    // ==========================================

    function renderCalendar() {

        elements.calendar.replaceChildren();

        const totalDays = daysInMonth(
            state.year,
            state.month
        );

        const firstDay = firstDayOfMonth(
            state.year,
            state.month
        );

        const currentDate = todayKey();

        // Empty spaces before the first day.

        for (let i = 0; i < firstDay; i++) {

            const empty =
                document.createElement("div");

            empty.className = "calendar-empty";

            elements.calendar.appendChild(empty);
        }

        // Create each calendar date.

        for (let day = 1; day <= totalDays; day++) {

            const date = dateKey(
                state.year,
                state.month,
                day
            );

            const button =
                document.createElement("button");

            button.type = "button";
            button.className = "calendar-day";
            button.textContent = day;
            button.dataset.date = date;

            button.setAttribute(
                "aria-label",
                date
            );

            button.setAttribute(
                "aria-pressed",
                String(state.selectedDates.has(date))
            );

            if (date < currentDate) {

                button.disabled = true;

                button.classList.add(
                    "unavailable"
                );
            }

            if (date === currentDate) {

                button.classList.add("today");
            }

            if (state.publishedDates.has(date)) {

                button.classList.add("published");

                button.title =
                    "This date already has published slots.";
            }

            if (state.selectedDates.has(date)) {

                button.classList.add("selected");
            }

            button.addEventListener(
                "click",
                function () {

                    toggleDate(date);
                }
            );

            elements.calendar.appendChild(button);
        }
    }

    // ==========================================
    // DATE SELECTION
    // ==========================================

    function toggleDate(date) {

        if (
            state.publishing ||
            date < todayKey()
        ) {
            return;
        }

        if (state.selectedDates.has(date)) {

            state.selectedDates.delete(date);

        } else {

            state.selectedDates.add(date);
        }

        renderCalendar();
        updatePreview();
    }

    function selectWeekdays() {

        if (state.publishing) {
            return;
        }

        const totalDays = daysInMonth(
            state.year,
            state.month
        );

        const currentDate = todayKey();

        for (let day = 1; day <= totalDays; day++) {

            const date = dateKey(
                state.year,
                state.month,
                day
            );

            const weekday = new Date(
                Date.UTC(
                    state.year,
                    state.month - 1,
                    day
                )
            ).getUTCDay();

            if (
                weekday >= 1 &&
                weekday <= 5 &&
                date >= currentDate
            ) {

                state.selectedDates.add(date);
            }
        }

        renderCalendar();
        updatePreview();
    }

    function clearSelectedDates() {

        if (state.publishing) {
            return;
        }

        state.selectedDates.clear();

        renderCalendar();
        updatePreview();
    }

    // ==========================================
    // GENERATE DAILY APPOINTMENT TIMES
    // ==========================================

    function generateDailySlots() {

        const start = timeToMinutes(
            elements.startTime.value
        );

        const end = timeToMinutes(
            elements.endTime.value
        );

        const duration = Number(
            elements.duration.value
        );

        const breakTime = Number(
            elements.breakTime.value
        );

        if (
            !Number.isFinite(start) ||
            !Number.isFinite(end) ||
            !Number.isInteger(duration) ||
            !Number.isInteger(breakTime) ||
            end <= start ||
            duration <= 0 ||
            breakTime < 0
        ) {
            return [];
        }

        const slots = [];

        let current = start;

        while (current + duration <= end) {

            slots.push({

                start_time: minutesToTime(current),

                end_time: minutesToTime(
                    current + duration
                )
            });

            current += duration + breakTime;
        }

        return slots;
    }

    // ==========================================
    // GENERATE MONTHLY APPOINTMENT SLOTS
    // ==========================================

    function generateMonthlySlots() {

        const dailySlots = generateDailySlots();

        const selectedDates = Array.from(
            state.selectedDates
        ).sort();

        const slots = [];

        selectedDates.forEach(function (date) {

            dailySlots.forEach(function (slot) {

                if (
                    isFutureSlot(
                        date,
                        slot.start_time
                    )
                ) {

                    slots.push({

                        slot_date: date,

                        start_time: slot.start_time,

                        end_time: slot.end_time
                    });
                }
            });
        });

        return slots;
    }

    // ==========================================
    // UPDATE APPOINTMENT PREVIEW
    // ==========================================

    function updatePreview() {

        const count = state.selectedDates.size;

        elements.selectedCount.textContent =
            `${count} ${count === 1 ? "date" : "dates"} selected`;

        elements.preview.replaceChildren();

        state.generatedSlots =
            generateMonthlySlots();

        elements.estimatedSlots.textContent =
            state.generatedSlots.length;

        elements.publish.disabled =
            state.publishing ||
            state.generatedSlots.length === 0 ||
            !elements.provider.value;

        if (count === 0) {

            elements.preview.textContent =
                "Select dates to preview your schedule.";

            return;
        }

        const dailySlots = generateDailySlots();

        if (dailySlots.length === 0) {

            elements.preview.textContent =
                "Choose valid working hours and appointment duration.";

            return;
        }

        if (state.generatedSlots.length === 0) {

            elements.preview.textContent =
                "There are no future appointment slots.";

            return;
        }

        dailySlots.forEach(function (slot) {

            const preview =
                document.createElement("span");

            preview.className = "preview-slot";

            preview.textContent =
                `${formatTime(slot.start_time)} – ` +
                `${formatTime(slot.end_time)}`;

            elements.preview.appendChild(preview);
        });

        const explanation =
            document.createElement("p");

        explanation.textContent =
            "Daily schedule preview. Past times are excluded " +
            "from the estimated total. Existing slot conflicts " +
            "will be checked by the server.";

        elements.preview.appendChild(explanation);
    }

    // ==========================================
    // LOCK MONTHLY FORM DURING PUBLISHING
    // ==========================================

    function setPublishing(value) {

        state.publishing = value;

        elements.form.querySelectorAll(
            "input, select, button"
        ).forEach(function (control) {

            control.disabled = value;
        });

        elements.publish.textContent = value
            ? "Publishing Availability..."
            : "Publish Monthly Availability";

        if (!value) {

            updateSelectors();
            renderCalendar();
            updatePreview();
        }
    }

    // ==========================================
    // PUBLISH MONTHLY AVAILABILITY
    // ==========================================

    async function publishAvailability(event) {

        event.preventDefault();

        if (state.publishing) {
            return;
        }

        clearFeedback();

        const slots = generateMonthlySlots();

        const providerId = Number(
            elements.provider.value
        );

        if (
            !Number.isInteger(providerId) ||
            providerId <= 0 ||
            slots.length === 0
        ) {

            showFeedback(
                "Select a provider and valid appointment dates.",
                "error"
            );

            return;
        }

        const confirmed = window.confirm(

            `Publish ${slots.length} proposed appointment slots ` +
            `across ${state.selectedDates.size} selected dates?`
        );

        if (!confirmed) {
            return;
        }

        setPublishing(true);

        try {

            const result = await sendRequest(

                `${API_BASE}/slots/bulk`,

                {
                    provider_id: providerId,
                    slots: slots
                }
            );

            const created = Number(
                result?.created_count ?? 0
            );

            const skipped = Number(
                result?.skipped_count ?? 0
            );

            showFeedback(

                `${created} appointment slots published. ` +
                `${skipped} conflicting slots skipped.`,

                created > 0 ? "success" : "warning"
            );

            setTimeout(function () {

                window.location.reload();

            }, 1800);

        } catch (error) {

            showFeedback(
                error.message,
                "error"
            );

            setPublishing(false);
        }
    }

    // ==========================================
    // APPOINTMENT MANAGEMENT
    // ==========================================

    async function manageAppointment(button) {

        const action = button.dataset.action;

        const bookingId = Number(
            button.dataset.bookingId
        );

        if (
            !Number.isInteger(bookingId) ||
            bookingId <= 0
        ) {
            return;
        }

        const allowedActions = [
            "complete",
            "no-show",
            "notes"
        ];

        if (!allowedActions.includes(action)) {
            return;
        }

        let body = {};

        if (action === "notes") {

            const textarea =
                document.getElementById(
                    `notes-${bookingId}`
                );

            if (!textarea) {

                showFeedback(
                    "The notes field could not be found.",
                    "error"
                );

                return;
            }

            const notes = textarea.value.trim();

            if (
                new TextEncoder().encode(notes).length > 10000
            ) {

                showFeedback(
                    "Provider notes exceed the permitted length.",
                    "error"
                );

                return;
            }

            body = {
                notes: notes
            };

        } else {

            const message = action === "complete"
                ? "Mark this appointment as completed?"
                : "Mark this appointment as a no-show?";

            if (!window.confirm(message)) {
                return;
            }
        }

        clearFeedback();

        const originalText = button.textContent;

        const relatedButtons = Array.from(
            document.querySelectorAll(
                `button[data-booking-id="${bookingId}"]`
            )
        );

        const previousStates = relatedButtons.map(
            control => control.disabled
        );

        relatedButtons.forEach(function (control) {
            control.disabled = true;
        });

        button.textContent = "Processing...";

        let reloadPending = false;

        try {

            await sendRequest(

                `${API_BASE}/bookings/${bookingId}/${action}`,

                body
            );

            if (action === "notes") {

                showFeedback(
                    "Private provider notes saved successfully."
                );

            } else {

                showFeedback(

                    action === "complete"

                        ? "Appointment marked as completed."

                        : "Appointment marked as a no-show."
                );

                reloadPending = true;

                setTimeout(function () {

                    window.location.reload();

                }, 1200);
            }

        } catch (error) {

            showFeedback(
                error.message,
                "error"
            );

        } finally {

            if (!reloadPending) {

                relatedButtons.forEach(function (control, index) {

                    control.disabled =
                        previousStates[index];
                });

                button.textContent = originalText;
            }
        }
    }

    // ==========================================
    // REMOVE EXISTING APPOINTMENT SLOT
    // ==========================================

    async function removeSlot(button) {

        const slotId = Number(
            button.dataset.slotId
        );

        if (
            !Number.isInteger(slotId) ||
            slotId <= 0
        ) {
            return;
        }

        const confirmed = window.confirm(

            "Remove this appointment slot? " +
            "Students will no longer be able to book it."
        );

        if (!confirmed) {
            return;
        }

        clearFeedback();

        const originalText = button.textContent;

        button.disabled = true;
        button.textContent = "Removing...";

        try {

            await sendRequest(
                `${API_BASE}/slots/${slotId}/remove`
            );

            showFeedback(
                "Appointment slot removed successfully."
            );

            setTimeout(function () {

                window.location.reload();

            }, 1200);

        } catch (error) {

            showFeedback(
                error.message,
                "error"
            );

            button.disabled = false;

            button.textContent = originalText;
        }
    }

    // ==========================================
    // FILTER EXISTING AVAILABILITY
    // ==========================================

    function filterAvailability() {

        if (!elements.tableBody) {
            return;
        }

        const month =
            elements.filterMonth?.value || "";

        const status =
            elements.filterStatus?.value || "all";

        const rows =
            elements.tableBody.querySelectorAll(
                "tr[data-slot-date]"
            );

        let visibleCount = 0;

        rows.forEach(function (row) {

            const matchesMonth =
                !month ||
                row.dataset.slotDate.startsWith(month);

            const matchesStatus =
                status === "all" ||
                row.dataset.slotStatus === status;

            row.hidden =
                !(matchesMonth && matchesStatus);

            if (!row.hidden) {
                visibleCount++;
            }
        });

        let emptyRow =
            document.getElementById(
                "availabilityFilterEmpty"
            );

        if (visibleCount === 0) {

            if (!emptyRow) {

                emptyRow =
                    document.createElement("tr");

                emptyRow.id =
                    "availabilityFilterEmpty";

                const cell =
                    document.createElement("td");

                cell.colSpan = 5;

                cell.textContent =
                    "No appointment slots match these filters.";

                cell.style.textAlign = "center";

                emptyRow.appendChild(cell);

                elements.tableBody.appendChild(
                    emptyRow
                );
            }

            emptyRow.hidden = false;

        } else if (emptyRow) {

            emptyRow.hidden = true;
        }
    }

    function clearAvailabilityFilters() {

        if (elements.filterMonth) {

            elements.filterMonth.value = "";
        }

        if (elements.filterStatus) {

            elements.filterStatus.value = "all";
        }

        filterAvailability();
    }

    // ==========================================
    // CONNECT CALENDAR CONTROLS
    // ==========================================

    elements.previousMonth.addEventListener(
        "click",
        function () {

            changeMonth(-1);
        }
    );

    elements.nextMonth.addEventListener(
        "click",
        function () {

            changeMonth(1);
        }
    );

    elements.month.addEventListener(
        "change",
        function () {

            state.month = Number(
                elements.month.value
            );

            state.selectedDates.clear();

            updateSelectors();
            renderCalendar();
            updatePreview();
        }
    );

    elements.year.addEventListener(
        "change",
        function () {

            state.year = Number(
                elements.year.value
            );

            state.selectedDates.clear();

            updateSelectors();
            renderCalendar();
            updatePreview();
        }
    );

    elements.provider.addEventListener(
        "change",
        function () {

            state.selectedDates.clear();

            loadPublishedDates();
            renderCalendar();
            updatePreview();
        }
    );

    elements.selectWeekdays.addEventListener(
        "click",
        selectWeekdays
    );

    elements.clearDates.addEventListener(
        "click",
        clearSelectedDates
    );

    // ==========================================
    // CONNECT WORKING HOURS CONTROLS
    // ==========================================

    [
        elements.startTime,
        elements.endTime,
        elements.duration,
        elements.breakTime

    ].forEach(function (element) {

        element.addEventListener(
            "input",
            updatePreview
        );

        element.addEventListener(
            "change",
            updatePreview
        );
    });

    elements.form.addEventListener(
        "submit",
        publishAvailability
    );

    // ==========================================
    // CONNECT APPOINTMENT ACTIONS
    // ==========================================

    document.querySelectorAll(

        "button[data-action][data-booking-id]"

    ).forEach(function (button) {

        button.addEventListener(
            "click",
            function () {

                manageAppointment(button);
            }
        );
    });

    document.querySelectorAll(

        'button[data-action="remove-slot"]'

    ).forEach(function (button) {

        button.addEventListener(
            "click",
            function () {

                removeSlot(button);
            }
        );
    });

    // ==========================================
    // CONNECT AVAILABILITY FILTERS
    // ==========================================

    elements.filterMonth?.addEventListener(
        "change",
        filterAvailability
    );

    elements.filterStatus?.addEventListener(
        "change",
        filterAvailability
    );

    elements.clearFilters?.addEventListener(
        "click",
        clearAvailabilityFilters
    );

    // ==========================================
    // INITIALIZE PROVIDER DASHBOARD
    // ==========================================

    initializeYearSelector();

    loadPublishedDates();

    renderCalendar();

    updatePreview();

    filterAvailability();

});