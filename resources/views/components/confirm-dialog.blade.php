{{--
    Shared confirmation dialog (instead of the browser's confirm(), which always sits at the top edge).
    Forms opt in with data-confirm="Question?" and optionally data-confirm-ok="Button label" and
    data-confirm-danger (red button); resources/js/confirm-dialog.js opens this dialog on submit.
--}}
<dialog id="confirm-dialog" class="confirm-dialog" aria-labelledby="confirm-dialog-text">
    <form method="dialog" class="grid gap-5 p-5 sm:p-6">
        <p id="confirm-dialog-text" class="text-base leading-relaxed font-semibold" data-confirm-text></p>
        <div class="flex flex-wrap justify-end gap-2">
            <button type="submit" value="cancel" class="btn" autofocus>Abbrechen</button>
            <button type="submit" value="ok" class="btn btn-dark" data-confirm-ok>Bestätigen</button>
        </div>
    </form>
</dialog>
