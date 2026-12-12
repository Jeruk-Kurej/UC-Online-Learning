// --- Ask before a form is submitted ---
// <form data-confirm="Are you sure?"> — cancelling stops the submission.

export function confirmAction(element) {
    const message = element.dataset?.confirm;
    return !message || confirm(message);
}

export default function registerConfirmForm() {
    document.addEventListener('submit', (event) => {
        if (!confirmAction(event.target)) {
            event.preventDefault();
        }
    });
}
