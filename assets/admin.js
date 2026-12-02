(() => {
    const form = document.querySelector('.sherpa-form-log-delete');
    if (form) {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    }
})();
