(() => {
    const form = document.querySelector('.sherpa-form-log-delete');
    if (form) {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    }
    const bulk = document.querySelector('.sherpa-form-log-bulk');
    const selectAll = bulk?.querySelector('.sherpa-form-log-select-all');
    if (!selectAll) {
        return;
    }

    const entries = [...bulk.querySelectorAll('input[name="entries[]"]')];
    const action = bulk.querySelector('[name="bulk_action"]');
    const status = bulk.querySelector('[role="status"]');
    const selectedCount = () => entries.filter(entry => entry.checked).length;
    const syncSelection = () => {
        const count = selectedCount();
        selectAll.checked = count === entries.length;
        selectAll.indeterminate = count > 0 && count < entries.length;
        status.textContent = '';
    };

    selectAll.disabled = false;
    action.querySelector('[value="delete"]').disabled = false;
    selectAll.addEventListener('change', () => {
        entries.forEach(entry => { entry.checked = selectAll.checked; });
        syncSelection();
    });
    entries.forEach(entry => entry.addEventListener('change', syncSelection));
    syncSelection();
    bulk.addEventListener('submit', event => {
        const count = selectedCount();
        if (count === 0) {
            event.preventDefault();
            status.textContent = bulk.dataset.selectEntry;
            selectAll.focus();
            return;
        }
        if (action.value === 'delete') {
            const message = count === 1
                ? bulk.dataset.confirmOne
                : bulk.dataset.confirmMany.replace('%d', count);
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        }
    });
})();
