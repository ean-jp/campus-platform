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

    const serviceId = Number(app.dataset.serviceId);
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

    let availabilityRequestId = 0;

    // ==========================================
    // API REQUEST HELPER
    // ==========================================

    async function apiRequest(url, options = {}) {

        const response = await fetch(url, {

            ...options,

            credentials: "same-origin",

            cache: "no-store",

            headers: {
                "Accept": "application/json",
                ...(options.headers || {})
            }
        });

        if (response.status === 401) {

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

            error.status = response.status;

            throw error;
        }

        return result.data;
    }

    // ==========================================
    // AUTHENTICATION
    // ==========================================

    function redirectToLogin() {

        const next =
            window.location.pathname +
            window.location.search;

        window.location.href =
            `${BASE}/login.html?next=` +
            encodeURIComponent(next);
    }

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

    async function loadProviders() {

        providerSelect.disabled = true;

        const providers = await apiRequest(
            `${BASE}/api/v1/resources/services/${serviceId}/providers`
        );

        providerSelect.replaceChildren();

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

    function padNumber(number) {

        return String(number).padStart(2, "0");
    }

    function formatDateKey(year, month, day) {

        return `${year}-${padNumber(month)}-${padNumber(day)}`;
    }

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

    function formatTime(timeString) {

        const parts = timeString.split(":");

        const hours = Number(parts[0]);
        const minutes = Number(parts[1]);

        const period = hours >= 12 ? "PM" : "AM";

        const displayHours = hours % 12 || 12;

        return `${displayHours}:${padNumber(minutes)} ${period}`;
    }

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

    async function loadMonthlyAvailability() {

        const requestId = ++availabilityRequestId;

        isLoading = true;

        resetSelection();

        monthlyAvailability = {};
        availableDates = new Set();

        renderCalendar();

        showTimeMessage("Loading appointment availability...");

        updateBookingButton();

        const month =
            `${selectedYear}-${padNumber(selectedMonth)}`;

        const query = new URLSearchParams({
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

            if (requestId !== availabilityRequestId) {
                return;
            }

            monthlyAvailability =
                data.availability || {};

            availableDates = new Set(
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

        } finally {

            if (requestId === availabilityRequestId) {

                isLoading = false;

                updateBookingButton();
            }
        }
    }

    // ==========================================
    // GENERATE CALENDAR
    // ==========================================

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

            const isAvailable =
                availableDates.has(dateKey) &&
                dateKey >= todayKey;

            const button = document.createElement("button");

            button.type = "button";

            button.className = "calendar-day";

            button.textContent = String(day);

            button.dataset.date = dateKey;

            button.setAttribute(
                "aria-label",
                formatDisplayDate(dateKey) +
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

    function updateBookingButton() {

        bookAppointment.disabled =

            !authenticatedUser ||
            !selectedDate ||
            !selectedSlot ||
            isBooking ||
            isLoading ||
            bookingCompleted;
    }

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

        const confirmation = window.confirm(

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

                `${BASE}/api/v1/resources/slots/${slotId}/book`,

                {
                    method: "POST",

                    headers: {
                        "X-CSRF-Token": csrfToken
                    }
                }
            );

            bookingCompleted = true;

            if (result.email_sent === true) {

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

            if (error.status === 409) {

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

            await Promise.all([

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