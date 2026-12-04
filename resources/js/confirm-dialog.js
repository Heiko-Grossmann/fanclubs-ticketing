// Confirmation before submitting forms marked with data-confirm (see components/confirm-dialog.blade.php).
// Optional: data-confirm-ok="Label" for the confirm button, data-confirm-danger for a red button.
// Runs in the capture phase so no other submit handler sees the event before the user confirmed.

const DEFAULT_OK = 'Bestätigen';

function openDialog(dialog, form, submitter) {
    const danger = 'confirmDanger' in form.dataset;
    const ok = dialog.querySelector('[data-confirm-ok]');

    dialog.querySelector('[data-confirm-text]').textContent = form.dataset.confirm;
    ok.textContent = form.dataset.confirmOk || DEFAULT_OK;
    ok.classList.toggle('btn-danger', danger);
    ok.classList.toggle('btn-dark', !danger);
    dialog.returnValue = '';

    dialog.addEventListener('close', () => {
        if (dialog.returnValue !== 'ok') {
            return;
        }
        form.dataset.confirmed = '1';
        form.requestSubmit(submitter?.form === form ? submitter : undefined);
    }, { once: true });

    dialog.showModal();
}

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) {
        return;
    }

    if (form.dataset.confirmed === '1') {
        delete form.dataset.confirmed;
        return;
    }

    const dialog = document.getElementById('confirm-dialog');

    if (!(dialog instanceof HTMLDialogElement) || typeof dialog.showModal !== 'function') {
        // Fallback for very old browsers: the browser's own dialog.
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
            event.stopPropagation();
        }
        return;
    }

    event.preventDefault();
    event.stopPropagation();
    openDialog(dialog, form, event.submitter);
}, { capture: true });

// Click on the dimmed backdrop cancels.
document.addEventListener('click', (event) => {
    if (event.target instanceof HTMLDialogElement && event.target.id === 'confirm-dialog') {
        event.target.close('cancel');
    }
});
