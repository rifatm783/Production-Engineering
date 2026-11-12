<script>
(function () {
    const select = document.querySelector('[data-part-select]');
    const info = document.querySelector('[data-part-info]');
    const qty = document.getElementById('quantity');
    const preview = document.querySelector('[data-preview]');
    const sign = {{ $sign }};
    const dieInput = document.getElementById('die_number');
    if (!select) return;

    function update() {
        const o = select.selectedOptions[0];
        if (!o || !o.value) { info.hidden = true; if (preview) preview.hidden = true; return; }
        const stock = parseInt(o.dataset.stock, 10);
        info.hidden = false;
        info.querySelector('[data-f=die]').textContent = o.dataset.die || '—';
        info.querySelector('[data-f=stock]').textContent = stock + ' ' + o.dataset.unit;
        info.querySelector('[data-f=rop]').textContent = o.dataset.rop ? o.dataset.rop + ' ' + o.dataset.unit : 'belum dihitung';
        info.querySelector('[data-f=status]').textContent = o.dataset.status;
        if (dieInput && !dieInput.dataset.touched) dieInput.value = o.dataset.die || '';
        const q = parseInt(qty.value, 10);
        if (preview) {
            if (q > 0) {
                const after = stock + sign * q;
                preview.hidden = false;
                preview.querySelector('b').textContent = stock + ' → ' + after + ' ' + o.dataset.unit;
                preview.classList.toggle('note-err', after < 0);
                preview.querySelector('span').textContent = after < 0 ? 'Melebihi stok tersedia' : 'Stok setelah disimpan';
            } else {
                preview.hidden = true;
            }
        }
    }
    if (dieInput) {
        if (dieInput.value) dieInput.dataset.touched = '1';
        dieInput.addEventListener('input', () => dieInput.dataset.touched = '1');
    }
    select.addEventListener('change', update);
    qty.addEventListener('input', update);
    update();
})();
</script>
