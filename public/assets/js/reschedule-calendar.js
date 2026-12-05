
// Person 5: the reschedule page. Shows free slots of the SAME provider and moves the booking to the one picked.
// The server does the real checks (ownership, slot still free, same provider) inside one transaction.
// Site root taken from this script's own URL, so it works in any folder.
const SITE_BASE_RESCHEDULE = new URL("../../", document.currentScript.src).pathname.replace(/\/$/, "");

document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    const BASE = SITE_BASE_RESCHEDULE;

    const app = document.getElementById('rescheduleApp');

    if (!app) {
        return;
    }

    // ==========================================
    // APPLICATION CONFIGURATION
    // ==========================================

    const bookingId = Number(app.dataset.bookingId);   // values printed by reschedule.php as data-* attributes
    const serviceId = Number(app.dataset.serviceId);
    const providerId = Number(app.dataset.providerId);
    const currentSlotId = Number(app.dataset.currentSlotId);   // sent back so the server can spot an outdated page
    const currentDate = app.dataset.currentDate;

    const monthSelect = document.getElementById('monthSelect');
    const yearSelect = document.getElementById('yearSelect');
    const previousMonth = document.getElementById('previousMonth');
    const nextMonth = document.getElementById('nextMonth');

    const calendarDays = document.getElementById('calendarDays');
    const selectedDateLabel = document.getElementById('selectedDateLabel');
    const timeSlots = document.getElementById('timeSlots');

    const summaryDate = document.getElementById('summaryDate');
    const summaryTime = document.getElementById('summaryTime');
    const summaryDuration = document.getElementById('summaryDuration');

    const confirmButton = document.getElementById('confirmReschedule');
    const feedback = document.getElementById('rescheduleFeedback');

    const months = [
        'January',
        'February',
        'March',
        'April',
        'May',
        'June',
        'July',
        'August',
        'September',
        'October',
        'November',
        'December'
    ];

    // ==========================================
    // APPLICATION STATE
    // ==========================================

    const today = new Date();

    const minimumYear = today.getUTCFullYear();
    const minimumMonth = today.getUTCMonth();
    const maximumYear = minimumYear + 2;

    const initialDate = new Date(currentDate + 'T00:00:00Z');

    let displayedYear = initialDate.getUTCFullYear();
    let displayedMonth = initialDate.getUTCMonth();

    if (
        displayedYear < minimumYear ||
        (
            displayedYear === minimumYear &&
            displayedMonth < minimumMonth
        )
    ) {
        displayedYear = minimumYear;
        displayedMonth = minimumMonth;
    }

    // "State": what the student has picked so far
    let availability = {};
    let selectedDate = null;
    let selectedSlot = null;

    let isLoading = false;
    let isSubmitting = false;
    let isCompleted = false;
    let requiresReload = false;   // set when we can't be sure if the change was saved

    let requestSequence = 0;   // numbers each availability request (old answers are ignored)

    // ==========================================
    // DATE AND TIME UTILITIES
    // ==========================================

    // 5 -> "05"
    function pad(value) {
        return String(value).padStart(2, '0');
    }

    // -> "YYYY-MM-DD", the format the server uses
    function dateKey(year, month, day) {
        return `${year}-${pad(month + 1)}-${pad(day)}`;
    }

    function getTodayKey() {

        const now = new Date();

        return dateKey(
            now.getUTCFullYear(),
            now.getUTCMonth(),
            now.getUTCDate()
        );
    }

    function formatDate(value) {

        const date = new Date(value + 'T00:00:00Z');

        return new Intl.DateTimeFormat('en-GB', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
            timeZone: 'UTC'
        }).format(date);
    }

    function formatTime(value) {

        const parts = value.split(':');

        const hour = Number(parts[0]);
        const minute = parts[1];

        const period = hour >= 12 ? 'PM' : 'AM';
        const displayHour = hour % 12 || 12;

        return `${displayHour}:${minute} ${period}`;
    }

    function formatTimeRange(start, end) {

        return `${formatTime(start)} – ${formatTime(end)}`;
    }

    function calculateDuration(start, end) {

        const startParts = start.split(':').map(Number);
        const endParts = end.split(':').map(Number);

        const startMinutes =
            startParts[0] * 60 + startParts[1];

        const endMinutes =
            endParts[0] * 60 + endParts[1];

        return endMinutes - startMinutes;
    }

    // true if the slot has not started yet
    function isFutureSlot(date, slot) {

        const start = new Date(
            `${date}T${slot.start_time}Z`
        );

        return start.getTime() > Date.now();
    }

    // ==========================================
    // FEEDBACK MESSAGES
    // ==========================================

    // Message box (textContent only, so never HTML)
    function showFeedback(message, type = 'info') {

        feedback.hidden = false;

        feedback.className =
            `reschedule-feedback ${type}`;

        feedback.textContent = message;
    }

    function clearFeedback() {

        feedback.hidden = true;
        feedback.textContent = '';
        feedback.className = 'reschedule-feedback';
    }

    function showEmptyState(message) {

        timeSlots.replaceChildren();

        const empty = document.createElement('div');

        empty.className = 'reschedule-empty-state';
        empty.textContent = message;

        timeSlots.appendChild(empty);
    }

    // ==========================================
    // API REQUESTS
    // ==========================================

    function redirectToLogin() {

        const next = encodeURIComponent(
            window.location.pathname +
            window.location.search
        );

        window.location.href =
            `${BASE}/login.html?next=${next}`;
    }

    // Shared fetch helper: session cookie, JSON reply, errors become exceptions with .status
    async function apiRequest(url, options = {}) {

        const response = await fetch(url, {

            ...options,

            credentials: 'same-origin',
            cache: 'no-store',

            headers: {
                'Accept': 'application/json',
                ...(options.headers || {})
            }

        });

        if (response.status === 401) {

            redirectToLogin();

            throw new Error(
                'Your session has expired. Please log in again.'
            );
        }

        let result;

        try {

            result = await response.json();

        } catch (error) {

            const requestError = new Error(
                'The server returned an unexpected response.'
            );

            requestError.status = response.status;

            throw requestError;
        }

        if (!response.ok || !result.success) {

            const message =
                typeof result.error === 'string'
                    ? result.error
                    : result.error?.message ||
                      result.message ||
                      'The request could not be completed.';

            const requestError = new Error(message);

            requestError.status = response.status;

            throw requestError;
        }

        return result.data;
    }

    // This session's CSRF token (sent in the X-CSRF-Token header)
    async function getCsrfToken() {

        const data = await apiRequest(
            `${BASE}/api/v1/auth/csrf`
        );

        if (!data.csrf_token) {

            throw new Error(
                'Unable to obtain a security token.'
            );
        }

        return data.csrf_token;
    }

    // ==========================================
    // MONTH AND YEAR SELECTORS
    // ==========================================

    // Fill the month and year dropdowns (this month up to 2 years ahead)
    function populateSelectors() {

        monthSelect.replaceChildren();
        yearSelect.replaceChildren();

        months.forEach(function (month, index) {

            const option = document.createElement('option');

            option.value = String(index);
            option.textContent = month;

            monthSelect.appendChild(option);
        });

        const finalYear = Math.max(
            maximumYear,
            displayedYear
        );

        for (
            let year = minimumYear;
            year <= finalYear;
            year++
        ) {

            const option = document.createElement('option');

            option.value = String(year);
            option.textContent = String(year);

            yearSelect.appendChild(option);
        }

        updateSelectors();
    }

    function updateSelectors() {

        monthSelect.value = String(displayedMonth);
        yearSelect.value = String(displayedYear);

        Array.from(monthSelect.options).forEach(
            function (option) {

                option.disabled =
                    displayedYear === minimumYear &&
                    Number(option.value) < minimumMonth;

            }
        );

        updateNavigation();
    }

    function updateNavigation() {

        const atMinimum =
            displayedYear === minimumYear &&
            displayedMonth === minimumMonth;

        const finalYear = Number(
            yearSelect.options[
                yearSelect.options.length - 1
            ].value
        );

        const atMaximum =
            displayedYear === finalYear &&
            displayedMonth === 11;

        const locked =
            isSubmitting ||
            isCompleted ||
            requiresReload;

        previousMonth.disabled = atMinimum || locked;
        nextMonth.disabled = atMaximum || locked;

        monthSelect.disabled = locked;
        yearSelect.disabled = locked;
    }

    // Previous (-1) / next (+1) month buttons
    function changeMonth(amount) {

        if (
            isSubmitting ||
            isCompleted ||
            requiresReload
        ) {
            return;
        }

        const date = new Date(
            Date.UTC(
                displayedYear,
                displayedMonth + amount,
                1
            )
        );

        const year = date.getUTCFullYear();
        const month = date.getUTCMonth();

        if (
            year < minimumYear ||
            (
                year === minimumYear &&
                month < minimumMonth
            )
        ) {
            return;
        }

        const finalYear = Number(
            yearSelect.options[
                yearSelect.options.length - 1
            ].value
        );

        if (year > finalYear) {
            return;
        }

        displayedYear = year;
        displayedMonth = month;

        updateSelectors();
        loadAvailability();
    }

    // ==========================================
    // RESET APPOINTMENT SELECTION
    // ==========================================

    // Forget the chosen day and time
    function resetSelection() {

        selectedDate = null;
        selectedSlot = null;

        selectedDateLabel.textContent =
            'Choose an available date from the calendar.';

        showEmptyState('No date selected.');

        updateSummary();
    }

    // "Current" vs "new" appointment comparison box
    function updateSummary() {

        if (!selectedDate || !selectedSlot) {

            summaryDate.textContent = 'Not selected';
            summaryTime.textContent = 'Not selected';
            summaryDuration.textContent = 'Duration: —';

        } else {

            summaryDate.textContent =
                formatDate(selectedDate);

            summaryTime.textContent =
                formatTimeRange(
                    selectedSlot.start_time,
                    selectedSlot.end_time
                );

            const duration = calculateDuration(
                selectedSlot.start_time,
                selectedSlot.end_time
            );

            summaryDuration.textContent =
                `Duration: ${duration} minutes`;
        }

        confirmButton.disabled =
            !selectedSlot ||
            isLoading ||
            isSubmitting ||
            isCompleted ||
            requiresReload;
    }

    // ==========================================
    // LOAD MONTHLY AVAILABILITY
    // ==========================================

    // GET free slots for this month and THIS provider only, then redraw
    async function loadAvailability() {

        const requestId = ++requestSequence;

        isLoading = true;

        availability = {};

        clearFeedback();
        resetSelection();
        renderCalendar();

        showEmptyState(
            'Loading appointment availability...'
        );

        const month =
            `${displayedYear}-${pad(displayedMonth + 1)}`;

        const url =
            `${BASE}/api/v1/resources/services/${serviceId}/availability` +
            `?month=${encodeURIComponent(month)}` +   // encodeURIComponent makes the value URL-safe
            `&provider_id=${providerId}`;

        try {

            const data = await apiRequest(url);

            // Ignore outdated requests when the user
            // navigates between months quickly.

            if (requestId !== requestSequence) {   // a newer request exists: ignore this old answer
                return;
            }

            const returnedAvailability =
                data.availability || {};

            Object.entries(returnedAvailability).forEach(
                function ([date, slots]) {

                    if (!Array.isArray(slots)) {
                        return;
                    }

                    const validSlots = slots.filter(
                        function (slot) {

                            return (
                                Number(slot.slot_id) !== currentSlotId &&
                                Number(slot.provider_id) === providerId &&
                                isFutureSlot(date, slot)
                            );

                        }
                    );

                    if (validSlots.length > 0) {

                        availability[date] = validSlots;

                    }

                }
            );

            showEmptyState(
                'Select an available date to view appointment times.'
            );

            if (Object.keys(availability).length === 0) {

                showEmptyState(
                    'No available appointments this month. ' +
                    'Please select another month.'
                );
            }

        } catch (error) {

            if (requestId !== requestSequence) {
                return;
            }

            availability = {};

            showEmptyState(
                'Unable to load appointment availability.'
            );

            showFeedback(error.message, 'error');

        } finally {

            if (requestId === requestSequence) {

                isLoading = false;

                renderCalendar();
                updateSummary();

            }

        }
    }

    // ==========================================
    // RENDER CALENDAR
    // ==========================================

    // Draw the month: days with free slots are clickable
    function renderCalendar() {

        calendarDays.replaceChildren();

        const firstDay = new Date(
            Date.UTC(
                displayedYear,
                displayedMonth,
                1
            )
        ).getUTCDay();

        const daysInMonth = new Date(
            Date.UTC(
                displayedYear,
                displayedMonth + 1,
                0
            )
        ).getUTCDate();

        const todayKey = getTodayKey();

        for (let index = 0; index < firstDay; index++) {

            const empty = document.createElement('span');

            empty.className = 'reschedule-day empty';

            empty.setAttribute('aria-hidden', 'true');

            calendarDays.appendChild(empty);
        }

        for (let day = 1; day <= daysInMonth; day++) {

            const date = dateKey(
                displayedYear,
                displayedMonth,
                day
            );

            const availableSlots =
                (availability[date] || []).filter(
                    slot => isFutureSlot(date, slot)
                );

            const isAvailable =
                date >= todayKey &&
                availableSlots.length > 0;

            const button = document.createElement('button');

            button.type = 'button';
            button.className = 'reschedule-day';
            button.textContent = String(day);

            button.setAttribute(
                'aria-label',
                formatDate(date) +
                (
                    isAvailable
                        ? `, ${availableSlots.length} available appointments`
                        : ', unavailable'
                )
            );

            if (date === todayKey) {

                button.classList.add('today');

                button.setAttribute(
                    'aria-current',
                    'date'
                );
            }

            if (isAvailable) {

                button.classList.add('available');

            } else {

                button.classList.add('unavailable');

            }

            button.disabled =
                !isAvailable ||
                isLoading ||
                isSubmitting ||
                isCompleted ||
                requiresReload;

            if (date === selectedDate) {

                button.classList.add('selected');

            }

            button.setAttribute(
                'aria-pressed',
                String(date === selectedDate)
            );

            button.addEventListener('click', function () {

                selectDate(date);

            });

            calendarDays.appendChild(button);
        }
    }

    // ==========================================
    // SELECT APPOINTMENT DATE
    // ==========================================

    // A day was clicked
    function selectDate(date) {

        if (
            isLoading ||
            isSubmitting ||
            isCompleted ||
            requiresReload
        ) {
            return;
        }

        const slots = availability[date] || [];

        if (!slots.some(slot => isFutureSlot(date, slot))) {
            return;
        }

        selectedDate = date;
        selectedSlot = null;

        clearFeedback();

        selectedDateLabel.textContent =
            formatDate(date);

        renderCalendar();
        renderTimeSlots();
        updateSummary();
    }

    // ==========================================
    // RENDER AVAILABLE TIME SLOTS
    // ==========================================

    // Buttons for each free time on the chosen day
    function renderTimeSlots() {

        timeSlots.replaceChildren();

        if (!selectedDate) {

            showEmptyState('No date selected.');

            return;
        }

        const slots = (availability[selectedDate] || [])
            .filter(
                slot => isFutureSlot(selectedDate, slot)
            )
            .sort(
                (a, b) =>
                    a.start_time.localeCompare(b.start_time)
            );

        if (slots.length === 0) {

            showEmptyState(
                'No available appointments for this date.'
            );

            return;
        }

        slots.forEach(function (slot) {

            const button = document.createElement('button');

            button.type = 'button';

            button.className = 'reschedule-time-slot';

            const time = document.createElement('span');

            time.textContent = formatTimeRange(
                slot.start_time,
                slot.end_time
            );

            const duration = document.createElement('small');

            duration.textContent =
                `${calculateDuration(
                    slot.start_time,
                    slot.end_time
                )} minutes`;

            button.appendChild(time);
            button.appendChild(duration);

            const isSelected =
                selectedSlot !== null &&
                Number(selectedSlot.slot_id) ===
                Number(slot.slot_id);

            if (isSelected) {

                button.classList.add('selected');

            }

            button.setAttribute(
                'aria-pressed',
                String(isSelected)
            );

            button.disabled =
                isSubmitting ||
                isCompleted ||
                requiresReload;

            button.addEventListener('click', function () {

                selectTimeSlot(slot);

            });

            timeSlots.appendChild(button);
        });
    }

    // ==========================================
    // SELECT APPOINTMENT TIME
    // ==========================================

    // A time was clicked
    function selectTimeSlot(slot) {

        if (
            !selectedDate ||
            isLoading ||
            isSubmitting ||
            isCompleted ||
            requiresReload
        ) {
            return;
        }

        if (!isFutureSlot(selectedDate, slot)) {

            showFeedback(
                'This appointment time has already passed.',
                'error'
            );

            return;
        }

        if (Number(slot.slot_id) === currentSlotId) {

            showFeedback(
                'Please select a different appointment.',
                'error'
            );

            return;
        }

        selectedSlot = slot;

        clearFeedback();

        renderTimeSlots();
        updateSummary();
    }

    // ==========================================
    // CONFIRM RESCHEDULING
    // ==========================================

    // Send the change: POST { current_slot_id, new_slot_id } with the CSRF token
    async function confirmRescheduling() {

        if (
            !selectedDate ||
            !selectedSlot ||
            isLoading ||
            isSubmitting ||
            isCompleted ||
            requiresReload
        ) {
            return;
        }

        if (!isFutureSlot(selectedDate, selectedSlot)) {

            await loadAvailability();

            showFeedback(
                'The selected appointment has already passed. ' +
                'Please choose another time.',
                'error'
            );

            return;
        }

        const newSlotId = Number(selectedSlot.slot_id);

        const confirmation = window.confirm(   // OK / Cancel box

            'Confirm your appointment changes?\n\n' +

            'New date: ' +
            formatDate(selectedDate) + '\n' +

            'New time: ' +
            formatTimeRange(
                selectedSlot.start_time,
                selectedSlot.end_time
            ) + '\n\n' +

            'Your previous appointment slot will be released.'

        );

        if (!confirmation) {
            return;
        }

        isSubmitting = true;

        confirmButton.textContent =
            'Rescheduling Appointment...';

        updateNavigation();
        renderCalendar();
        renderTimeSlots();
        updateSummary();

        showFeedback(
            'Please wait while your appointment is being rescheduled.',
            'info'
        );

        let submissionAttempted = false;

        try {

            const csrfToken = await getCsrfToken();

            submissionAttempted = true;

            const data = await apiRequest(

                `${BASE}/api/v1/resources/bookings/${bookingId}/reschedule`,

                {

                    method: 'POST',

                    headers: {

                        'Content-Type': 'application/json',

                        'X-CSRF-Token': csrfToken

                    },

                    body: JSON.stringify({   // JS object -> JSON text

                        current_slot_id: currentSlotId,

                        new_slot_id: newSlotId

                    })

                }

            );

            isCompleted = true;

            confirmButton.textContent =
                'Appointment Rescheduled';

            showFeedback(

                data.message ||
                'Your appointment has been rescheduled successfully.',

                'success'

            );

            window.setTimeout(function () {

                window.location.href =
                    `${BASE}/resources/bookings`;

            }, 1500);

        } catch (error) {

            // A lost response does not necessarily mean
            // the database transaction failed.

            if (
                submissionAttempted &&
                (
                    !error.status ||
                    error.status === 409 ||
                    error.status >= 500
                )
            ) {

                requiresReload = true;   // don't let them press again until they check My Bookings

                showFeedback(

                    error.message +
                    ' Return to My Bookings and verify your ' +
                    'current appointment before trying again.',

                    'error'

                );

                confirmButton.textContent =
                    'Verify Current Appointment';

            } else {

                isSubmitting = false;

                await loadAvailability();

                showFeedback(error.message, 'error');

            }

        } finally {

            isSubmitting = false;

            if (!isCompleted && !requiresReload) {

                confirmButton.textContent =
                    'Confirm Rescheduling';

            }

            updateNavigation();
            renderCalendar();
            renderTimeSlots();
            updateSummary();

        }
    }

    // ==========================================
    // EVENT LISTENERS
    // ==========================================

    // Buttons and dropdowns
    previousMonth.addEventListener('click', function () {

        changeMonth(-1);

    });

    nextMonth.addEventListener('click', function () {

        changeMonth(1);

    });

    monthSelect.addEventListener('change', function () {

        displayedMonth = Number(monthSelect.value);

        updateSelectors();
        loadAvailability();

    });

    yearSelect.addEventListener('change', function () {

        displayedYear = Number(yearSelect.value);

        if (
            displayedYear === minimumYear &&
            displayedMonth < minimumMonth
        ) {

            displayedMonth = minimumMonth;

        }

        updateSelectors();
        loadAvailability();

    });

    confirmButton.addEventListener(
        'click',
        confirmRescheduling
    );

    // ==========================================
    // INITIALISE APPLICATION
    // ==========================================

    populateSelectors();

    resetSelection();

    loadAvailability();

});
