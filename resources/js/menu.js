const rows = document.getElementById('variant-rows');
const addButton = document.getElementById('add-variant');
const template = document.getElementById('variant-template');

if (rows && addButton && template) {
    let index = 0;

    const addRow = () => {
        const html = template.innerHTML.replaceAll('__INDEX__', String(index++));
        const wrapper = document.createElement('div');
        wrapper.innerHTML = html.trim();
        const row = wrapper.firstElementChild;
        row.querySelector('[data-remove-variant]').addEventListener('click', () => row.remove());
        rows.appendChild(row);
    };

    addButton.addEventListener('click', addRow);
    addRow();
}
