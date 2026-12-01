'use strict';

document.querySelectorAll('.personal-add').forEach((button) => {
    const key = button.dataset.repeat;
    const list = document.querySelector(`.personal-repeat-list[data-repeat="${key}"]`);
    const template = document.getElementById(`template-${key}`);
    if (!list || !template) return;

    let nextIndex = list.querySelectorAll('.personal-repeat').length;
    button.hidden = false;
    button.addEventListener('click', () => {
        if (list.querySelectorAll('.personal-repeat').length >= 50) {
            alert('Se permite un máximo de 50 registros por sección.');
            return;
        }
        const container = document.createElement('div');
        container.innerHTML = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
        list.append(container.firstElementChild);
        list.querySelectorAll('.personal-remove').forEach((remove) => { remove.hidden = false; });
    });
    list.querySelectorAll('.personal-remove').forEach((remove) => { remove.hidden = false; });
    list.addEventListener('click', (event) => {
        const remove = event.target.closest('.personal-remove');
        if (remove) remove.closest('.personal-repeat').remove();
    });
});

document.querySelectorAll('.personal-print').forEach((button) => {
    button.hidden = false;
    button.addEventListener('click', () => window.print());
});
