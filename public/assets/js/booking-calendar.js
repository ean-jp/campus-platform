// Person 5: the booking page calendar. Loads free slots for a month, lets the student pick a day and time,
// then books it with a POST. The SERVER stops double booking; this file only shows what is free.
"use strict";

// Site root taken from this script's own URL, so it works in any folder.
const SITE_BASE_BOOKING_CALENDAR = new URL("../../", document.currentScript.src).pathname.replace(/\/$/, "");

document.addEventListener("DOMContentLoaded", function () {

    const BASE = SITE_BASE_BOOKING_CALENDAR;

    // ==========================================
    // APPLICATION INITIALIZATION
    // ==========================================

    const app = document.getElementById("bookingApp");

    if (!app) {
        return;
    }

    const serviceId = Number(app.dataset.serviceId);   // from data-service-id on <main>, printed by booking.php
    const serviceName = app.dataset.serviceName;

    // ==========================================
    // HTML ELEMENTS
    // ==========================================

    const providerSelect = document.getElementById("providerSelect");

    const monthSelect = document.getElementById("monthSelect");
    const yearSelect = document.getElementById("yearSelect");

    const previousMonth = document.getElementById("previousMonth");
    const nextMonth = document.getElementById("nextMonth");

    const calendarDays = document.getElementById("calendarDays");

    const selectedDateLabel = document.getElementById(
        "selectedDateLabel"
    );

    const timeSlots = document.getElementById("timeSlots");

    const studentName = document.getElementById("studentName");
    const studentEmail = document.getElementById("studentEmail");

    const summaryService = document.getElementById("summaryService");
    const summaryProvider = document.getElementById("summaryProvider");
    const summaryDate = document.getElementById("summaryDate");
    const summaryTime = document.getElementById("summaryTime");
    const summaryDuration = document.getElementById("summaryDuration");

    const bookingFeedback = document.getElementById("bookingFeedback");
    const bookAppointment = document.getElementById("bookAppointment");

    // ==========================================
    // APPLICATION STATE
    // ==========================================

    const today = new Date();

    const currentYear = today.getUTCFullYear();
    const currentMonth = today.getUTCMonth() + 1;

    // "State": the page remembers what the student picked in these variables
    let selectedYear = currentYear;
    let selectedMonth = currentMonth;

    let selectedProvider = "";
    let selectedDate = null;
    let selectedSlot = null;

    let monthlyAvailability = {};
    let availableDates = new Set();

    let authenticatedUser = null;

    let isBooking = false;
    let isLoading = false;
    let bookingCompleted = false;

    let availabilityRequestId = 0;   // counts requests so an old, slow answer can't overwrite a newer one

    // ==========================================
    // API REQUEST HELPER
    // ==========================================

    // Shared fetch helper: sends the session cookie, reads JSON, turns errors into exceptions
    async function apiRequest(url, options = {}) {

        const response = await fetch(url, {

            ...options,   // spread: copy every setting the caller passed in

            credentials: "same-origin",

            cache: "no-store",   // always fresh data (slots change all the time)

            headers: {
                "Accept": "application/json",
                ...(options.headers || {})
            }
        });

        if (response.status === 401) {   // session expired: go to login

            redirectToLogin();

            throw new Error("Your session has expired.");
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

            const error = new Error(message);

            error.status = response.status;   // keep the HTTP status, e.g. 409 = slot already taken

            throw error;
        }

        return result.data;   // success: just the "data" part of { success, data }
    }

    // ==========================================
    // AUTHENTICATION
    // ==========================================

    // Go to the login page and come back here afterwards (?next=)
    function redirectToLogin() {

        const next =
            window.location.pathname +
            window.location.search;

        window.location.href =
            `${BASE}/login.html?next=` +
            encodeURIComponent(next);
    }

    // Fill in the student's name and email from GET /auth/me (read-only on the form)
    async function loadStudentDetails() {

        const data = await apiRequest(
            `${BASE}/api/v1/auth/me`
        );

        if (!data?.user) {

            throw new Error(
                "Unable to retrieve your account details."
            );
        }

        authenticatedUser = data.user;

        studentName.value =
            authenticatedUser.name || "";

        studentEmail.value =
            authenticatedUser.email || "";

        updateBookingButton();
    }

    // ==========================================
    // CSRF SECURITY
    // ==========================================

    // Get this session's CSRF token; it is sent in the X-CSRF-Token header when booking
    async function getCsrfToken() {

        const data = await apiRequest(
            `${BASE}/api/v1/auth/csrf`
        );

        if (!data?.csrf_token) {

            throw new Error(
                "Unable to retrieve security token."
            );
        }

        return data.csrf_token;
    }

    // ==========================================
    // LOAD SERVICE PROVIDERS
    // ==========================================

    // Fill the "Staff" dropdown ("Anyone" + each provider of this service)
    async function loadProviders() {

        providerSelect.disabled = true;

        const providers = await apiRequest(
            `${BASE}/api/v1/resources/services/${serviceId}/providers`
        );

        providerSelect.replaceChildren();   // remove the old options

        const anyoneOption = document.createElement("option");

        anyoneOption.value = "";
        anyoneOption.textContent = "Anyone";

        providerSelect.appendChild(anyoneOption);

        providers.forEach(function (provider) {

            const option = document.createElement("option");

            option.value = String(provider.id);
            option.textContent = provider.name;

            providerSelect.appendChild(option);
        });

        providerSelect.value = "";

        providerSelect.disabled = false;
    }

    // ==========================================
    // DATE AND TIME FORMATTING
    // ==========================================

    // 5 -> "05"
    function padNumber(number) {

        return String(number).padStart(2, "0");
    }

    // (2026, 12, 5) -> "2026-12-05", the same format the server uses
    function formatDateKey(year, month, day) {

        return `${year}-${padNumber(month)}-${padNumber(day)}`;
    }

    // "2026-12-05" -> "Saturday 5 December 2026" in Ghana time (Intl = built-in date formatting)
    function formatDisplayDate(dateString) {

        const date = new Date(
            `${dateString}T00:00:00Z`
        );

        return new Intl.DateTimeFormat("en-GB", {

            weekday: "long",
            day: "numeric",
            month: "long",
            year: "numeric",
            timeZone: "Africa/Accra"

        }).format(date);
    }

    // "14:30:00" -> "2:30 PM"
    function formatTime(timeString) {

        const parts = timeString.split(":");

        const hours = Number(parts[0]);
        const minutes = Number(parts[1]);

        const period = hours >= 12 ? "PM" : "AM";

        const displayHours = hours % 12 || 12;

        return `${displayHours}:${padNumber(minutes)} ${period}`;
    }

    // length of a slot in minutes
    function calculateDuration(startTime, endTime) {

        const start = startTime.split(":").map(Number);
        const end = endTime.split(":").map(Number);

        const startMinutes =
            start[0] * 60 + start[1];

        const endMinutes =
            end[0] * 60 + end[1];

        return endMinutes - startMinutes;
    }

    // ==========================================
    // CALENDAR SELECTORS
    // ==========================================

    // Fill the month and year dropdowns
    function initializeCalendarSelectors() {

        yearSelect.replaceChildren();

        // Display the current year and the next 10 years.

        for (
            let year = currentYear;
            year <= currentYear + 10;
            year++
        ) {

            const option = document.createElement("option");

            option.value = String(year);
            option.textContent = String(year);

            yearSelect.appendChild(option);
        }

        updateCalendarSelectors();
    }

    function updateCalendarSelectors() {

        monthSelect.value = String(selectedMonth);
        yearSelect.value = String(selectedYear);

        Array.from(monthSelect.options).forEach(
            function (option) {

                option.disabled =
                    selectedYear === currentYear &&
                    Number(option.value) < currentMonth;
            }
        );

        previousMonth.disabled =
            isBooking ||
            bookingCompleted ||
            (
                selectedYear === currentYear &&
                selectedMonth === currentMonth
            );

        nextMonth.disabled =
            isBooking ||
            bookingCompleted ||
            (
                selectedYear === currentYear + 10 &&
                selectedMonth === 12
            );
    }

    // ==========================================
    // LOAD MONTHLY AVAILABILITY
    // ==========================================

    // GET the free slots for the chosen month (and staff member), then redraw the calendar
    async function loadMonthlyAvailability() {

        const requestId = ++availabilityRequestId;   // number this request

        isLoading = true;

        resetSelection();

        monthlyAvailability = {};
        availableDates = new Set();

        renderCalendar();

        showTimeMessage("Loading appointment availability...");

        updateBookingButton();

        const month =
            `${selectedYear}-${padNumber(selectedMonth)}`;

        const query = new URLSearchParams({   // builds ?month=2026-12&provider_id=3 safely
            month: month
        });

        if (selectedProvider !== "") {

            query.set(
                "provider_id",
                selectedProvider
            );
        }

        try {

            const data = await apiRequest(

                `${BASE}/api/v1/resources/services/${serviceId}/availability?${query.toString()}`
            );

            // Ignore outdated responses.

            if (requestId !== availabilityRequestId) {   // a newer request was started: ignore this old answer
                return;
            }

            monthlyAvailability =
                data.availability || {};

            availableDates = new Set(   // a Set makes "is this date free?" a fast check
                data.available_dates || []
            );

            isLoading = false;

            renderCalendar();

            if (availableDates.size === 0) {

                showTimeMessage(
                    "No appointments are available for this month."
                );

            } else {

                showTimeMessage(
                    "Select an available date to view appointment times."
                );
            }

        } catch (error) {

            if (requestId !== availabilityRequestId) {
                return;
            }

            isLoading = false;

            renderCalendar();

            showTimeMessage(
                "Unable to load appointment availability."
            );

            showFeedback(error.message, "error");

        } finally {   // runs whether the request worked or failed

            if (requestId === availabilityRequestId) {

                isLoading = false;

                updateBookingButton();
            }
        }
    }

    // ==========================================
    // GENERATE CALENDAR
    // ==========================================

    // Draw the month grid: free days are clickable buttons, others are disabled
    function renderCalendar() {

        calendarDays.replaceChildren();

        const firstDay = new Date(
            Date.UTC(
                selectedYear,
                selectedMonth - 1,
                1
            )
        ).getUTCDay();

        const daysInMonth = new Date(
            Date.UTC(
                selectedYear,
                selectedMonth,
                0
            )
        ).getUTCDate();

        const todayKey = formatDateKey(
            currentYear,
            currentMonth,
            today.getUTCDate()
        );

        // Add empty spaces before the first day.

        for (let index = 0; index < firstDay; index++) {

            const emptyCell = document.createElement("span");

            emptyCell.className = "calendar-empty";

            emptyCell.setAttribute(
                "aria-hidden",
                "true"
            );

            calendarDays.appendChild(emptyCell);
        }

        // Generate every date in the selected month.

        for (let day = 1; day <= daysInMonth; day++) {

            const dateKey = formatDateKey(
                selectedYear,
                selectedMonth,
                day
            );

            const isAvailable =   // free AND not in the past
                availableDates.has(dateKey) &&
                dateKey >= todayKey;

            const button = document.createElement("button");

            button.type = "button";

            button.className = "calendar-day";

            button.textContent = String(day);   // textContent: never HTML

            button.dataset.date = dateKey;

            button.setAttribute(
                "aria-label",
                formatDisplayDate(dateKey) +   // aria-label: screen readers say the full date and whether it is free
                (isAvailable ? ", available" : ", unavailable")
            );

            if (isAvailable) {

                button.classList.add("available");

                button.disabled =
                    isLoading ||
                    isBooking ||
                    bookingCompleted;

                button.addEventListener(
                    "click",
                    function () {

                        selectDate(dateKey);
                    }
                );

            } else {

                button.classList.add("unavailable");

                button.disabled = true;
            }

            if (dateKey === todayKey) {

                button.classList.add("today");
            }

            if (dateKey === selectedDate) {

                button.classList.add("selected");
            }

            button.setAttribute(
                "aria-pressed",
                String(dateKey === selectedDate)
            );

            calendarDays.appendChild(button);
        }

        updateCalendarSelectors();
    }

    // ==========================================
    // SELECT APPOINTMENT DATE
    // ==========================================

    // A free day was clicked: remember it and show its times
    function selectDate(dateKey) {

        if (
            !availableDates.has(dateKey) ||
            isLoading ||
            isBooking ||
            bookingCompleted
        ) {
            return;
        }

        selectedDate = dateKey;
        selectedSlot = null;

        selectedDateLabel.textContent =
            formatDisplayDate(dateKey);

        clearFeedback();

        renderCalendar();

        renderTimeSlots();

        updateSummary();
    }

    // ==========================================
    // DISPLAY AVAILABLE APPOINTMENT TIMES
    // ==========================================

    // Show a button for each free time on the chosen day
    function renderTimeSlots() {

        timeSlots.replaceChildren();

        if (!selectedDate) {

            showTimeMessage(
                "Select an available date."
            );

            return;
        }

        const slots =
            monthlyAvailability[selectedDate] || [];

        if (slots.length === 0) {

            showTimeMessage(
                "No appointment times are available."
            );

            return;
        }

        slots.forEach(function (slot) {

            const button = document.createElement("button");

            button.type = "button";

            button.className = "time-slot";

            button.dataset.slotId =
                String(slot.slot_id);

            const timeLabel = document.createElement("span");

            timeLabel.textContent =
                `${formatTime(slot.start_time)} - ${formatTime(slot.end_time)}`;

            button.appendChild(timeLabel);

            // Identify the provider when Anyone is selected.

            if (selectedProvider === "") {

                const providerLabel =
                    document.createElement("small");

                providerLabel.textContent =
                    slot.provider_name;

                button.appendChild(providerLabel);
            }

            const isSelected =
                selectedSlot !== null &&
                Number(selectedSlot.slot_id) ===
                Number(slot.slot_id);

            if (isSelected) {

                button.classList.add("selected");
            }

            button.setAttribute(
                "aria-pressed",
                String(isSelected)
            );

            button.disabled =
                isBooking ||
                bookingCompleted;

            button.addEventListener(
                "click",
                function () {

                    selectTimeSlot(slot);
                }
            );

            timeSlots.appendChild(button);
        });
    }

    function showTimeMessage(message) {

        timeSlots.replaceChildren();

        const paragraph = document.createElement("p");

        paragraph.className = "empty-state";

        paragraph.textContent = message;

        timeSlots.appendChild(paragraph);
    }

    // ==========================================
    // SELECT APPOINTMENT TIME
    // ==========================================

    // A time was clicked: remember it and update the summary
    function selectTimeSlot(slot) {

        if (
            isBooking ||
            isLoading ||
            bookingCompleted
        ) {
            return;
        }

        selectedSlot = slot;

        clearFeedback();

        renderTimeSlots();

        updateSummary();
    }

    // ==========================================
    // RESET DATE AND TIME SELECTION
    // ==========================================

    // Clear the chosen day and time (e.g. after changing month)
    function resetSelection() {

        selectedDate = null;
        selectedSlot = null;

        selectedDateLabel.textContent =
            "Select an available date.";

        showTimeMessage(
            "Available appointment times will appear here."
        );

        updateSummary();
    }

    // ==========================================
    // APPOINTMENT SUMMARY
    // ==========================================

    // The summary box: service, staff, date, time, length
    function updateSummary() {

        summaryService.textContent = serviceName;

        if (selectedSlot) {

            summaryProvider.textContent =
                selectedSlot.provider_name;

        } else if (selectedProvider !== "") {

            summaryProvider.textContent =
                providerSelect.selectedOptions[0]?.textContent ||
                "Anyone";

        } else {

            summaryProvider.textContent = "Anyone";
        }

        summaryDate.textContent = selectedDate
            ? formatDisplayDate(selectedDate)
            : "Not selected";

        if (selectedSlot) {

            summaryTime.textContent =
                `${formatTime(selectedSlot.start_time)} - ${formatTime(selectedSlot.end_time)}`;

            const duration = calculateDuration(
                selectedSlot.start_time,
                selectedSlot.end_time
            );

            summaryDuration.textContent =
                `${duration} minutes`;

        } else {

            summaryTime.textContent = "Not selected";

            summaryDuration.textContent = "--";
        }

        updateBookingButton();
    }

    // ==========================================
    // BOOKING BUTTON STATE
    // ==========================================

    // "Book" only works when a day and a time are chosen and nothing is loading
    function updateBookingButton() {

        bookAppointment.disabled =

            !authenticatedUser ||
            !selectedDate ||
            !selectedSlot ||
            isBooking ||
            isLoading ||
            bookingCompleted;
    }

    // Freeze the controls while the booking is being sent
    function lockBookingControls(locked) {

        providerSelect.disabled = locked;

        monthSelect.disabled = locked;
        yearSelect.disabled = locked;

        renderCalendar();
        renderTimeSlots();

        updateBookingButton();
    }

    // ==========================================
    // USER FEEDBACK
    // ==========================================

    // Green / orange / red message box (textContent only)
    function showFeedback(message, type = "success") {

        bookingFeedback.hidden = false;

        bookingFeedback.className =
            `booking-feedback ${type}`;

        bookingFeedback.textContent = message;

        bookingFeedback.scrollIntoView({

            behavior: "smooth",
            block: "nearest"
        });
    }

    function clearFeedback() {

        bookingFeedback.hidden = true;

        bookingFeedback.textContent = "";

        bookingFeedback.className =
            "booking-feedback";
    }

    // ==========================================
    // SUBMIT APPOINTMENT BOOKING
    // ==========================================

    // Book the chosen slot: confirm, then POST with the CSRF token
    async function submitBooking() {

        if (
            !authenticatedUser ||
            !selectedDate ||
            !selectedSlot ||
            isBooking ||
            isLoading ||
            bookingCompleted
        ) {
            return;
        }

        const slotId = selectedSlot.slot_id;

        const confirmation = window.confirm(   // the browser's OK / Cancel box

            `Confirm your ${serviceName} appointment?\n\n` +

            `Provider: ${selectedSlot.provider_name}\n` +

            `Date: ${formatDisplayDate(selectedDate)}\n` +

            `Time: ${formatTime(selectedSlot.start_time)} - ${formatTime(selectedSlot.end_time)}`
        );

        if (!confirmation) {
            return;
        }

        isBooking = true;

        clearFeedback();

        bookAppointment.textContent = "Booking...";

        lockBookingControls(true);

        try {

            const csrfToken = await getCsrfToken();

            const result = await apiRequest(

                `${BASE}/api/v1/resources/slots/${slotId}/book`,   // the server marks the slot taken only if it is still free

                {
                    method: "POST",

                    headers: {
                        "X-CSRF-Token": csrfToken   // proves the request comes from our own page
                    }
                }
            );

            bookingCompleted = true;

            if (result.email_sent === true) {   // the booking stands even if the email failed

                showFeedback(

                    "Appointment booked successfully. A confirmation email has been sent.",

                    "success"
                );

            } else if (result.email_sent === false) {

                showFeedback(

                    "Your appointment has been booked successfully, but the confirmation email could not be sent. You can view your appointment in My Bookings.",

                    "warning"
                );

            } else {

                showFeedback(

                    "Appointment booked successfully.",

                    "success"
                );
            }

            bookAppointment.textContent =
                "Appointment Booked";

            setTimeout(function () {

                window.location.href =
                    `${BASE}/resources/bookings`;

            }, result.email_sent === false ? 3500 : 1800);

        } catch (error) {

            isBooking = false;

            bookAppointment.textContent =
                "Book Appointment";

            lockBookingControls(false);

            if (error.status === 409) {   // 409 = someone else booked it a moment ago: reload the free slots

                await loadMonthlyAvailability();

                showFeedback(

                    "This appointment is no longer available. Please select another appointment time.",

                    "warning"
                );

            } else {

                showFeedback(
                    error.message,
                    "error"
                );
            }

        } finally {

            isBooking = false;

            updateBookingButton();
        }
    }

    // ==========================================
    // STAFF SELECTION EVENT
    // ==========================================

    providerSelect.addEventListener(

        "change",

        async function () {

            selectedProvider =
                providerSelect.value;

            clearFeedback();

            await loadMonthlyAvailability();
        }
    );

    // ==========================================
    // MONTH SELECTION EVENT
    // ==========================================

    monthSelect.addEventListener(

        "change",

        async function () {

            selectedMonth =
                Number(monthSelect.value);

            clearFeedback();

            await loadMonthlyAvailability();
        }
    );

    // ==========================================
    // YEAR SELECTION EVENT
    // ==========================================

    yearSelect.addEventListener(

        "change",

        async function () {

            selectedYear =
                Number(yearSelect.value);

            if (
                selectedYear === currentYear &&
                selectedMonth < currentMonth
            ) {

                selectedMonth = currentMonth;
            }

            clearFeedback();

            await loadMonthlyAvailability();
        }
    );

    // ==========================================
    // PREVIOUS MONTH
    // ==========================================

    previousMonth.addEventListener(

        "click",

        async function () {

            if (
                selectedYear === currentYear &&
                selectedMonth === currentMonth
            ) {
                return;
            }

            selectedMonth--;

            if (selectedMonth < 1) {

                selectedMonth = 12;

                selectedYear--;
            }

            clearFeedback();

            await loadMonthlyAvailability();
        }
    );

    // ==========================================
    // NEXT MONTH
    // ==========================================

    nextMonth.addEventListener(

        "click",

        async function () {

            if (
                selectedYear === currentYear + 10 &&
                selectedMonth === 12
            ) {
                return;
            }

            selectedMonth++;

            if (selectedMonth > 12) {

                selectedMonth = 1;

                selectedYear++;
            }

            clearFeedback();

            await loadMonthlyAvailability();
        }
    );

    // ==========================================
    // BOOK APPOINTMENT EVENT
    // ==========================================

    bookAppointment.addEventListener(

        "click",

        submitBooking
    );

    // ==========================================
    // INITIALIZE APPLICATION
    // ==========================================

    // START: check the service id, draw an empty calendar, then load the student, staff and free slots
    async function initializeApplication() {

        if (!Number.isInteger(serviceId) || serviceId < 1) {

            showFeedback(
                "Invalid campus resource service.",
                "error"
            );

            return;
        }

        initializeCalendarSelectors();

        updateSummary();

        renderCalendar();

        try {

            await Promise.all([   // both requests at the same time

                loadStudentDetails(),

                loadProviders()
            ]);

            await loadMonthlyAvailability();

        } catch (error) {

            showFeedback(
                error.message,
                "error"
            );
        }
    }

    initializeApplication();

});