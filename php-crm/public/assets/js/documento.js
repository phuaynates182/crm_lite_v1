/* ============================================================
   CRM Lite - Lógica del documento (temas, ítems, totales, T.C., PDF)
   Portada desde COTIZADOR_FORMATO.html y orden_de_compra.html
   ============================================================ */

let rowCount = 0;
const rowStart = document.getElementById('row-start');
if (rowStart) rowCount = parseInt(rowStart.value, 10) || 0;

function fmt(n) {
    return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

/* ----- Temas ----- */
function changeTheme(themeId) {
    document.getElementById('quote-document').setAttribute('data-theme', themeId);
}

/* ----- Filas de ítems (solo editor) ----- */
function addNewRow(data) {
    const tbody = document.getElementById('items-body');
    if (!tbody) return;
    rowCount++;
    /* Los name con índice son OBLIGATORIOS: sin ellos los campos no se envían
       al guardar y el servidor responde "agrega al menos un ítem". */
    const n = rowCount;
    const desc = data && data.desc ? String(data.desc) : '';
    const price = data && data.price !== undefined ? data.price : '0.00';
    const tr = document.createElement('tr');
    tr.innerHTML =
        '<td class="cell-c"><input type="number" min="0" step="0.01" value="1" name="items[' + n + '][quantity]" class="table-input row-qty" style="font-weight:700" oninput="calculateRow(this)"></td>' +
        '<td><textarea rows="1" placeholder="Descripción del ítem" name="items[' + n + '][description]" class="table-input row-desc" oninput="autoResize(this)"></textarea></td>' +
        '<td class="cell-r"><input type="number" min="0" step="0.01" value="' + price + '" name="items[' + n + '][unit_price]" class="table-input row-price" style="font-weight:700" oninput="calculateRow(this)"></td>' +
        '<td class="cell-r"><span class="row-subtotal">0.00</span></td>' +
        '<td class="cell-c no-print"><button type="button" class="row-del" title="Eliminar" onclick="removeRow(this)">✕</button></td>';
    tbody.appendChild(tr);
    if (desc) {
        tr.querySelector('.row-desc').value = desc;
    }
    autoResize(tr.querySelector('.row-desc'));
    calculateRow(tr.querySelector('.row-qty'));
    if (rowCount > 1) setTimeout(() => tr.querySelector('.row-desc').focus(), 10);
}

/* Agrega una fila tomando descripción y precio del catálogo de productos/servicios */
function addFromCatalog(sel) {
    const opt = sel.selectedOptions[0];
    if (!opt || !opt.value) return;
    addNewRow({ desc: opt.dataset.name, price: opt.dataset.price });
    sel.selectedIndex = 0;
}

/* ----- Nuevo producto creado desde el editor (se guarda en el catálogo) ----- */
function toggleNewProduct() {
    const box = document.getElementById('new-product-fields');
    if (!box) return;
    box.classList.toggle('hidden');
    if (!box.classList.contains('hidden')) document.getElementById('np_name').focus();
}

async function saveNewProduct() {
    const box  = document.getElementById('new-product-fields');
    const name = document.getElementById('np_name').value.trim();
    const type = document.getElementById('np_type').value;
    const unit = document.getElementById('np_unit').value.trim();
    const cost = parseFloat(document.getElementById('np_cost').value) || 0;
    const price = parseFloat(document.getElementById('np_price').value) || 0;

    if (name === '') {
        alert('Ingresa el nombre del producto o servicio.');
        document.getElementById('np_name').focus();
        return;
    }

    const fd = new FormData();
    fd.append('name', name);
    fd.append('type', type);
    fd.append('unit', unit);
    fd.append('cost', cost);
    fd.append('unit_price', price);

    let data;
    try {
        const res = await fetch('producto-add.php', { method: 'POST', body: fd });
        data = await res.json();
    } catch (e) {
        alert('No se pudo conectar con el servidor.');
        return;
    }
    if (data.error) {
        alert(data.error);
        return;
    }

    /* Agregar la fila al documento con el producto recién creado */
    addNewRow({ desc: data.name, price: data.unit_price });

    /* Dejarlo disponible también en el selector del catálogo */
    const sel = document.querySelector('select[data-role="catalog-picker"]');
    if (sel) {
        const opt = document.createElement('option');
        opt.value = data.id;
        opt.dataset.name = data.name;
        opt.dataset.price = data.unit_price;
        opt.textContent = (data.code ? data.code + ' · ' : '') + data.name + ' (' + type + ')';
        sel.appendChild(opt);
    }

    box.classList.add('hidden');
    document.getElementById('np_name').value = '';
    document.getElementById('np_unit').value = '';
    document.getElementById('np_cost').value = '';
    document.getElementById('np_price').value = '';
    document.getElementById('np_type').value = 'Producto';
}

function removeRow(btn) {
    const tbody = document.getElementById('items-body');
    if (tbody.children.length > 1) {
        btn.closest('tr').remove();
    }
    calculateTotals();
}

function autoResize(ta) {
    ta.style.height = 'auto';
    ta.style.height = ta.scrollHeight + 'px';
}

/* ----- Cálculos ----- */
function calculateRow(inputEl) {
    const tr = inputEl.closest('tr');
    const qty = parseFloat(tr.querySelector('.row-qty').value) || 0;
    const price = parseFloat(tr.querySelector('.row-price').value) || 0;
    tr.querySelector('.row-subtotal').textContent = fmt(qty * price);
    calculateTotals();
}

function calculateTotals() {
    const subEl = document.getElementById('calc-subtotal');
    if (!subEl) return; // página de solo lectura

    let subtotal = 0;
    document.querySelectorAll('#items-body tr').forEach(tr => {
        const q = tr.querySelector('.row-qty');
        const p = tr.querySelector('.row-price');
        if (q && p) subtotal += (parseFloat(q.value) || 0) * (parseFloat(p.value) || 0);
    });

    const taxRate = parseFloat(document.getElementById('tax-rate').value) || 0;
    const tax = subtotal * (taxRate / 100);
    const total = subtotal + tax;

    subEl.textContent = fmt(subtotal);
    document.getElementById('calc-tax').textContent = fmt(tax);
    document.getElementById('calc-total').textContent = fmt(total);

    /* Tipo de cambio (solo Orden de Compra) */
    const er = document.getElementById('exchange-rate');
    if (er) {
        const rate = parseFloat(er.value) || 1;
        const op = document.getElementById('exchange-op').value;
        const converted = op === '/' ? total / rate : total * rate;
        document.getElementById('calc-converted-total').textContent = fmt(converted);
    }
}

function updateCurrencySymbols() {
    const sel = document.getElementById('currency-selector');
    if (!sel) return;
    const cur = sel.value;
    const sub = document.getElementById('currency-symbol-sub');
    const tax = document.getElementById('currency-symbol-tax');
    if (sub) sub.textContent = cur;
    if (tax) tax.textContent = cur;
    document.querySelectorAll('.currency-display').forEach(el => el.textContent = cur);
}

/* ----- Generación de PDF (transforma inputs en texto plano) ----- */
function generatePDF() {
    const element = document.getElementById('quote-document');
    const quoteNumber = (document.getElementById('quote-number') || {}).value || 'Sin_Num';
    const docTitle = document.title.includes('Orden') ? 'Orden_Compra' : 'Cotizacion';
    const fileName = docTitle + '_' + quoteNumber + '.pdf';

    const inputs = element.querySelectorAll('input:not([type="file"]), textarea, select');
    const replacements = [];

    inputs.forEach(input => {
        const isTextarea = input.tagName === 'TEXTAREA';
        const isSelect = input.tagName === 'SELECT';
        const replacement = document.createElement(isTextarea ? 'div' : 'span');

        replacement.textContent = isSelect
            ? input.options[input.selectedIndex].text
            : input.value;
        replacement.className = input.className;
        replacement.classList.remove('hover:border-slate-300', 'focus:border-blue-400',
            'border-b', 'border-transparent', 'border', 'rounded', 'resize-none', 'overflow-hidden');

        const computed = window.getComputedStyle(input);
        replacement.style.cssText = `
            display: ${isTextarea ? 'block' : 'inline-block'};
            width: 100%;
            min-height: ${computed.height};
            white-space: ${isTextarea ? 'pre-wrap' : 'normal'};
            word-break: break-word;
            overflow-wrap: break-word;
            background: transparent !important;
            border: none !important;
            padding: ${computed.padding};
            font-size: ${computed.fontSize};
            font-family: ${computed.fontFamily};
            font-weight: ${computed.fontWeight};
            text-align: ${computed.textAlign};
            color: ${computed.color};
            box-sizing: border-box;`;

        input.parentNode.insertBefore(replacement, input);
        input.style.display = 'none';
        replacements.push({ input, replacement });
    });

    const noPrintElements = document.querySelectorAll('.no-print');
    const noPrintDisplays = [];
    noPrintElements.forEach(el => {
        noPrintDisplays.push({ el, display: el.style.display });
        el.style.display = 'none';
    });

    const originalWidth = element.style.width;
    const originalHeight = element.style.height;
    const originalMargin = element.style.margin;
    element.style.width = '210mm';
    element.style.maxWidth = '210mm';
    element.style.height = 'auto';
    element.style.maxHeight = '297mm';
    element.style.margin = '0';
    element.style.overflow = 'hidden';
    window.scrollTo(0, 0);

    const opt = {
        margin: 0,
        filename: fileName,
        image: { type: 'jpeg', quality: 0.98 },
        html2canvas: { scale: 2, useCORS: true, scrollX: 0, scrollY: 0 },
        jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
        pagebreak: { mode: ['avoid-all'] }
    };

    const btn = document.getElementById('btn-pdf');
    const originalText = btn ? btn.innerHTML : '';
    if (btn) { btn.innerHTML = 'Generando...'; btn.disabled = true; }

    html2pdf().set(opt).from(element).save().then(restore, onErr);

    function restore() {
        element.style.width = originalWidth;
        element.style.height = originalHeight;
        element.style.maxHeight = '';
        element.style.maxWidth = '';
        element.style.margin = originalMargin;
        element.style.overflow = '';
        replacements.forEach(item => {
            item.input.style.display = '';
            item.replacement.remove();
        });
        noPrintDisplays.forEach(item => item.el.style.display = item.display);
        if (btn) { btn.innerHTML = originalText; btn.disabled = false; }
    }
    function onErr(err) {
        console.error(err);
        restore();
    }
}

/* ----- Inicialización ----- */
window.addEventListener('load', () => {
    const dateInput = document.getElementById('quote-date');
    if (dateInput && !dateInput.value) dateInput.valueAsDate = new Date();

    const tbody = document.getElementById('items-body');
    if (tbody && tbody.children.length === 0 && document.getElementById('tax-rate')) {
        addNewRow();
    }
    document.querySelectorAll('.row-desc').forEach(autoResize);
    calculateTotals();
    updateCurrencySymbols();
});
