{{-- Pilihan spare part + ringkasan stok (dipakai di barang masuk & keluar) --}}
<label class="form-label" for="spare_part_id">Spare part <span class="req">*</span></label>
<input class="form-control form-control-sm mb-1" type="search" id="part_filter" data-part-filter autocomplete="off"
       placeholder="Ketik untuk mencari: unique code, part code, atau nama" aria-label="Cari spare part di daftar">
<select class="form-select @error('spare_part_id') is-invalid @enderror" id="spare_part_id" name="spare_part_id" required data-part-select>
    <option value="">— Pilih spare part —</option>
    @foreach ($parts as $p)
        <option value="{{ $p->id }}" @selected((string) old('spare_part_id', $preselect ?? request('part')) === (string) $p->id)
                data-stock="{{ $p->current_stock }}" data-unit="{{ $p->unit }}" data-die="{{ $p->die_number }}"
                data-rop="{{ $p->reorder_point !== null ? \App\Support\Format::num($p->reorder_point, 2) : '' }}"
                data-status="{{ \App\Models\SparePart::STOCK_LABELS[$p->stock_status] }}">
            {{ $p->unique_code }} · {{ $p->part_code }} · {{ $p->part_name }}
        </option>
    @endforeach
</select>
@error('spare_part_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
<dl class="kv part-info" data-part-info hidden>
    <dt>Die number</dt><dd class="mono" data-f="die">—</dd>
    <dt>Stok saat ini</dt><dd data-f="stock">—</dd>
    <dt>Reorder point</dt><dd data-f="rop">—</dd>
    <dt>Status</dt><dd data-f="status">—</dd>
</dl>
<div class="form-text" data-part-filter-info hidden></div>
<script>
(function () {
    // Pencarian di daftar spare part (ratusan pilihan): ketik untuk menyaring.
    const filter = document.querySelector('[data-part-filter]');
    const select = document.querySelector('[data-part-select]');
    const info = document.querySelector('[data-part-filter-info]');
    if (!filter || !select) return;
    const placeholder = select.options[0];
    const all = Array.from(select.options).slice(1);
    filter.addEventListener('input', function () {
        const words = filter.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
        const current = select.value;
        const match = all.filter(o => words.every(w => o.text.toLowerCase().includes(w)));
        select.replaceChildren(placeholder, ...match);
        if (match.some(o => o.value === current)) {
            select.value = current;
        } else if (match.length === 1) {
            select.value = match[0].value;
        } else {
            select.value = '';
        }
        select.dispatchEvent(new Event('change'));
        info.hidden = words.length === 0;
        info.textContent = match.length === 0 ? 'Tidak ada spare part yang cocok.'
            : match.length === 1 ? '1 spare part cocok dan langsung dipilih.'
            : match.length + ' spare part cocok. Pilih dari daftar di bawah.';
    });
    filter.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); select.focus(); }
    });
})();
</script>
