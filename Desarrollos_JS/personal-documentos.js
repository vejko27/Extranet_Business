document.querySelectorAll('.document-expiry-form').forEach((form) => {
    const option = form.querySelector('[name="no_vence"]');
    const date = form.querySelector('[name="vencimiento"]');
    const updateDate = () => {
        date.disabled = option.value === '1';
    };
    option.addEventListener('change', updateDate);
    updateDate();
});
