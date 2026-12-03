'use strict';

const lectorForm = document.getElementById('lector-pdf-form');
const lectorFiles = document.getElementById('lector-archivos');
const lectorFolder = document.getElementById('lector-carpeta');
const lectorResults = document.getElementById('lector-resultados');
const lectorList = document.getElementById('lector-lista');
const lectorStatus = document.getElementById('lector-estado');
const lectorError = document.getElementById('lector-form-error');
const lectorFolderSupported = 'webkitdirectory' in lectorFolder;

if (!lectorFolderSupported) {
    lectorFolder.disabled = true;
    document.getElementById('lector-carpeta-incompatible').hidden = false;
}

function nombreDescarga(value) {
    let name = value.trim().replace(/\.pdf$/i, '').replace(/[<>:"/\\|?*\x00-\x1f]/g, '_').replace(/[. ]+$/g, '').trim();
    if (!name || /^(con|prn|aux|nul|com[1-9]|lpt[1-9])$/i.test(name)) {
        return '';
    }
    return name.slice(0, 100).replace(/[. ]+$/g, '') + '.pdf';
}

lectorForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const folderFiles = Array.from(lectorFolder.files);
    const folderPdfs = folderFiles.filter((file) => /\.pdf$/i.test(file.name));
    const ignored = folderFiles.length - folderPdfs.length;
    const files = [...Array.from(lectorFiles.files), ...folderPdfs];
    if (!files.length) {
        lectorError.textContent = ignored
            ? 'La carpeta seleccionada no contiene archivos PDF.'
            : 'Selecciona al menos un archivo PDF o una carpeta que los contenga.';
        lectorError.hidden = false;
        return;
    }
    lectorError.hidden = true;
    const ignoredMessage = ignored === 1
        ? ' Se omitió 1 archivo que no es PDF.'
        : ignored > 1 ? ` Se omitieron ${ignored} archivos que no son PDF.` : '';

    const button = lectorForm.querySelector('button');
    button.disabled = true;
    lectorFiles.disabled = true;
    lectorFolder.disabled = true;
    lectorResults.hidden = false;
    lectorList.replaceChildren();

    try {
        for (let index = 0; index < files.length; index++) {
            const file = files[index];
            lectorStatus.textContent = `Analizando ${index + 1} de ${files.length}: ${file.webkitRelativePath || file.name}.${ignoredMessage}`;

            const item = document.createElement('div');
            item.className = 'lector-result-item';
            const title = document.createElement('h3');
            title.textContent = file.webkitRelativePath || file.name;
            const detail = document.createElement('p');
            detail.textContent = 'Analizando...';
            const label = document.createElement('label');
            label.textContent = 'Nombre para la copia';
            const input = document.createElement('input');
            input.type = 'text';
            input.maxLength = 110;
            input.placeholder = 'Escribe un nombre.pdf';
            label.append(input);
            const download = document.createElement('button');
            download.type = 'button';
            download.textContent = 'Descargar copia';
            download.disabled = true;
            const feedback = document.createElement('p');
            feedback.setAttribute('role', 'status');
            download.addEventListener('click', () => {
                const name = nombreDescarga(input.value);
                if (!name) {
                    feedback.textContent = 'Escribe un nombre válido para el archivo.';
                    return;
                }
                feedback.textContent = '';
                input.value = name;
                const url = URL.createObjectURL(file);
                const link = document.createElement('a');
                link.href = url;
                link.download = name;
                document.body.append(link);
                link.click();
                link.remove();
                setTimeout(() => URL.revokeObjectURL(url), 60000);
            });
            const actions = document.createElement('div');
            actions.className = 'lector-result-actions';
            actions.append(label, download);
            item.append(title, detail, actions, feedback);
            lectorList.append(item);

            try {
                if (file.size > 15 * 1024 * 1024) throw new Error('El archivo supera el límite de 15 MB.');
                const data = new FormData();
                data.append('csrf_token', lectorForm.elements.csrf_token.value);
                data.append('archivo', file);
                const response = await fetch('lector-pdf.php', { method: 'POST', body: data });
                if (!(response.headers.get('content-type') || '').includes('application/json')) {
                    throw new Error('No se recibió una respuesta válida. Comprueba tu sesión y vuelve a intentarlo');
                }
                const result = await response.json();
                if (!response.ok) throw new Error(result.error || 'No se pudo analizar el archivo.');
                input.value = result.nombre;
                detail.textContent = result.detalle;
            } catch (error) {
                detail.textContent = `No se pudo analizar: ${error.message}. Puedes introducir el nombre manualmente.`;
                detail.className = 'notice error';
            }
            download.disabled = false;
        }
        lectorStatus.textContent = `Análisis terminado. Revisa cada nombre antes de descargar.${ignoredMessage}`;
    } finally {
        button.disabled = false;
        lectorFiles.disabled = false;
        lectorFolder.disabled = !lectorFolderSupported;
    }
});
