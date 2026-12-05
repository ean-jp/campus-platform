// Person 5: Book and Cancel buttons on the server-made Campus Resources pages (slots.php, bookings.php).
"use strict";

// Site root taken from this script's own URL, so it works in any folder.
const SITE_BASE_RESOURCES = new URL("../../", document.currentScript.src).pathname.replace(/\/$/, "");

document.addEventListener("DOMContentLoaded", function () {   // run after the HTML has fully loaded

    const BASE = SITE_BASE_RESOURCES;

    // Retrieve a CSRF token for the current session.
    async function getCsrfToken() {   // async = can use "await" to wait for fetch() without blocking the page

        const response = await fetch(`${BASE}/api/v1/auth/csrf`, {   // template literal: ${BASE} is replaced by the value
            method: "GET",
            credentials: "same-origin",   // send our session cookie
            headers: {
                "Accept": "application/json"
            }
        });

        const result = await response.json();

        if (!response.ok ||
            !result.success ||
            !result.data?.csrf_token) {   // ?. = optional chaining: no error if data is missing

            throw new Error("Unable to retrieve security token.");
        }

        return result.data.csrf_token;
    }

    // Redirect unauthenticated users to the login page.
    function redirectToLogin() {

        const next = window.location.pathname +
                     window.location.search;

        window.location.href =
            `${BASE}/login.html?next=` + encodeURIComponent(next);
    }

    // Display feedback to the user.
    function showMessage(message, isError = false) {

        let messageBox = document.getElementById(
            "resource-message"
        );

        if (!messageBox) {

            messageBox = document.createElement("div");

            messageBox.id = "resource-message";

            messageBox.setAttribute("role", "status");

            document.body.prepend(messageBox);
        }

        messageBox.textContent = message;   // textContent: the message is never run as HTML (stops XSS)

        messageBox.style.padding = "15px";
        messageBox.style.margin = "15px";
        messageBox.style.borderRadius = "6px";

        messageBox.style.backgroundColor = isError
            ? "#f8d7da"
            : "#d1e7dd";

        messageBox.style.color = isError
            ? "#842029"
            : "#0f5132";

        messageBox.scrollIntoView({
            behavior: "smooth",
            block: "nearest"
        });
    }

    // Send a protected POST request.
    async function sendRequest(url) {

        const csrfToken = await getCsrfToken();

        const response = await fetch(url, {

            method: "POST",

            credentials: "same-origin",

            headers: {
                "Accept": "application/json",
                "X-CSRF-Token": csrfToken   // the server checks this token on every POST
            }
        });

        if (response.status === 401) {   // not logged in (or session expired)

            redirectToLogin();

            return null;
        }

        const result = await response.json();

        if (!response.ok || !result.success) {

            throw new Error(
                result.error || "The request could not be completed."
            );
        }

        return result.data;
    }

    // Book an appointment.
    async function bookAppointment(button) {

        const slotId = button.dataset.slotId;   // reads data-slot-id="..." from the button

        if (!slotId) {
            return;
        }

        const confirmed = window.confirm(
            "Are you sure you want to book this appointment?"
        );

        if (!confirmed) {
            return;
        }

        const originalText = button.textContent;

        button.disabled = true;   // stop double clicks while booking
        button.textContent = "Booking...";

        try {

            const result = await sendRequest(
                `${BASE}/api/v1/resources/slots/${slotId}/book`   // the server makes sure the slot can only be booked once
            );

            if (!result) {
                return;
            }

            showMessage(
                result.message ||
                "Appointment booked successfully."
            );

            button.textContent = "Booked";

            setTimeout(function () {

                window.location.href = `${BASE}/resources/bookings`;

            }, 1200);

        } catch (error) {   // e.g. 409 "This appointment is no longer available"

            showMessage(error.message, true);

            button.disabled = false;
            button.textContent = originalText;
        }
    }

    // Cancel an appointment.
    async function cancelAppointment(button) {

        const bookingId = button.dataset.bookingId;

        if (!bookingId) {
            return;
        }

        const confirmed = window.confirm(
            "Are you sure you want to cancel this appointment?"
        );

        if (!confirmed) {
            return;
        }

        const originalText = button.textContent;

        button.disabled = true;
        button.textContent = "Cancelling...";

        try {

            const result = await sendRequest(
                `${BASE}/api/v1/resources/bookings/${bookingId}/cancel`   // the server checks the booking is yours and still in the future
            );

            if (!result) {
                return;
            }

            showMessage(
                result.message ||
                "Appointment cancelled successfully."
            );

            button.textContent = "Cancelled";

            setTimeout(function () {

                window.location.reload();

            }, 1200);

        } catch (error) {

            showMessage(error.message, true);

            button.disabled = false;
            button.textContent = originalText;
        }
    }

    // Connect booking buttons.
    document.querySelectorAll(
        "button[data-slot-id]"   // every Book button on the page
    ).forEach(function (button) {

        button.addEventListener("click", function () {

            bookAppointment(button);
        });
    });

    // Connect cancellation buttons.
    document.querySelectorAll(
        "button[data-booking-id]"   // every Cancel button on the page
    ).forEach(function (button) {

        button.addEventListener("click", function () {

            cancelAppointment(button);
        });
    });

});