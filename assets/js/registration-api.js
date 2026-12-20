
(function () {
    "use strict";

    const form = document.getElementById("registerForm");

    if (!form) return;

    const successBox = document.getElementById("registerSuccess");
    const anotherButton = document.getElementById("registerAnother");

    const status = document.createElement("div");
    status.id = "registrationApiStatus";
    status.setAttribute("role", "status");
    status.setAttribute("aria-live", "polite");
    status.style.marginTop = "15px";
    form.appendChild(status);

    function showMessage(message, isError) {
        status.textContent = message;
        status.style.color = isError ? "#b42318" : "#167a45";
        status.style.padding = "12px";
        status.style.borderRadius = "8px";
        status.style.background = isError ? "#fff0ef" : "#ecfdf3";
    }

    document.addEventListener("submit", async function (event) {
        if (event.target !== form) return;

        event.preventDefault();
        event.stopImmediatePropagation();

        const submitButton = form.querySelector(
            'button[type="submit"], input[type="submit"]'
        );

        if (submitButton) {
            submitButton.disabled = true;
        }

        showMessage("Submitting your registration...", false);

        try {
            const response = await fetch(
                new URL("api/registrations/store.php", document.baseURI),
                {
                    method: "POST",
                    body: new FormData(form),
                    headers: {
                        "Accept": "application/json"
                    },
                    credentials: "same-origin"
                }
            );

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(
                    result.message || "Registration could not be completed."
                );
            }

            form.style.display = "none";

            if (successBox) {
                successBox.style.display = "block";
                successBox.hidden = false;

                successBox.textContent = "";

                const heading = document.createElement("h3");
                heading.textContent = "Registration Received";

                const message = document.createElement("p");
                message.textContent =
                    "Thank you. Your registration has been received and is awaiting payment.";

                const registration = document.createElement("p");
                registration.textContent =
                    "Registration Code: " + result.registration.code;

                const invoice = document.createElement("p");
                invoice.textContent =
                    "Invoice Number: " + result.invoice.number;

                const amount = document.createElement("p");
                amount.textContent =
                    "Amount Due: TZS " +
                    Number(result.invoice.amount).toLocaleString("en-TZ");

                const reference = document.createElement("p");
                reference.textContent =
                    "Payment Reference: " +
                    result.invoice.payment_reference;

                successBox.append(
                    heading,
                    message,
                    registration,
                    invoice,
                    amount,
                    reference
                );
            } else {
                showMessage(
                    "Registration received. Reference: " +
                    result.registration.code,
                    false
                );
            }

        } catch (error) {
            showMessage(error.message, true);

            if (submitButton) {
                submitButton.disabled = false;
            }
        }
    }, true);

    if (anotherButton) {
        anotherButton.addEventListener("click", function () {
            form.reset();
            form.style.display = "";
            status.textContent = "";

            if (successBox) {
                successBox.style.display = "none";
                successBox.hidden = true;
            }

            const submitButton = form.querySelector(
                'button[type="submit"], input[type="submit"]'
            );

            if (submitButton) {
                submitButton.disabled = false;
            }
        });
    }
})();
