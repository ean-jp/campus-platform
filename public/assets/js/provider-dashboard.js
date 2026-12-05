// Person 5: the provider dashboard (counsellors, tutors, advisors).
// Publish a month of free slots, mark appointments completed / no-show, save private notes, remove free slots.
// Every change is a POST with the CSRF token; the server checks the provider owns the booking or slot.
"use strict";

// Site root taken from this script's own URL, so it works in any folder.
const SITE_BASE_PROVIDER_DASHBOARD = new URL("../../", document.currentScript.src).pathname.replace(/\/$/, "");

document.addEventListener("DOMContentLoaded", function () {

    const BASE = SITE_BASE_PROVIDER_DASHBOARD;

    const dashboard = document.getElementById("providerDashboard");

    if (!dashboard) {
        return;
    }

    const API_BASE = `${BASE}/api/v1/resources/provider`;   // all provider endpoints start here

    const elements = {   // look up every element once and keep it here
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

    // "State" of the availability form
    const state = {
        year: today.getUTCFullYear(),
        month: today.getUTCMonth() + 1,
        selectedDates: new Set(),   // days the provider clicked (a Set never holds the same day twice)
        publishedDates: new Set(),   // days that already have slots
        generatedSlots: [],
        publishing: false
    };

    const minimumYear = today.getUTCFullYear();
    const maximumYear = minimumYear + 5;

    // ==========================================
    // DATE AND TIME HELPERS
    // ==========================================

    // 5 -> "05"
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

    // "09:30" -> 570 (minutes since midnight), so times are easy to add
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

    // 570 -> "09:30:00"
    function minutesToTime(minutes) {

        const hours = Math.floor(minutes / 60);
        const remainder = minutes % 60;

        return `${pad(hours)}:${pad(remainder)}`;
    }

    // "14:30:00" -> "2:30 PM"
    function formatTime(time) {

        const [hours, minutes] = time.split(":").map(Number);

        const period = hours >= 12 ? "PM" : "AM";
        const displayHour = hours % 12 || 12;

        return `${displayHour}:${pad(minutes)} ${period}`;
    }

    // true if that date + time has not passed yet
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

    // Message box (textContent only, so never HTML)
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

    // Ask the server for this session's CSRF token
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

    // Shared POST helper: JSON body + CSRF token + session cookie; errors become exceptions
    async function sendRequest(url, body = {}) {

        const csrfToken = await getCsrfToken();

        const response = await fetch(url, {

            method: "POST",

            credentials: "same-origin",

            headers: {
                "Accept": "application/json",
                "Content-Type": "application/json",
                "X-CSRF-Token": csrfToken   // proves the request comes from our own page
            },

            body: JSON.stringify(body)   // JS object -> JSON text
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

    // Read which days already have slots from the table the PHP page printed (data-* attributes)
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

    // Fill the year dropdown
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

    // Previous / next month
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

    // Draw the month: click days to select them for publishing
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

    // Select or un-select one day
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

    // Select every Monday-Friday of the month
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

    // Un-select all days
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

    // Make one day's time slots from start time, end time, length and break.
    // e.g. 09:00-11:00, 30 min, 10 min break -> 09:00, 09:40, 10:20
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

        while (current + duration <= end) {   // keep adding slots while a whole slot still fits before the end time

            slots.push({

                start_time: minutesToTime(current),

                end_time: minutesToTime(
                    current + duration
                )
            });

            current += duration + breakTime;   // next slot starts after this one + the break
        }

        return slots;
    }

    // ==========================================
    // GENERATE MONTHLY APPOINTMENT SLOTS
    // ==========================================

    // Day slots x every selected day = the list to publish (past times skipped)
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

    // Show how many slots will be made before publishing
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

    // Lock the form while publishing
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

    // Send all slots in ONE request (POST .../slots/bulk). The server skips any that overlap.
    async function publishAvailability(event) {

        event.preventDefault();   // stop the form reloading the page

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
                result?.created_count ?? 0   // ?? = use 0 when the value is missing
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

    // Complete / No-show / Save notes buttons (data-action tells which)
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

        const allowedActions = [   // whitelist of actions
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
                new TextEncoder().encode(notes).length > 10000   // size in bytes, same limit as the server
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

        const relatedButtons = Array.from(   // disable all buttons for this booking while saving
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

    // Remove one of MY free future slots (the server refuses booked or past ones)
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

    // Show/hide rows of the slots table by month and status (no server call)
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

    // START
    initializeYearSelector();

    loadPublishedDates();

    renderCalendar();

    updatePreview();

    filterAvailability();

});