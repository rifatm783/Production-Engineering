{{-- Pilihan spare part + ringkasan stok (dipakai di barang masuk & keluar) --}}
<label class="form-label" for="spare_part_id">Spare part <span class="req">*</span></label>
<select class="form-select @error('spare_part_id') is-invalid @enderror" id="spare_part_id" name="spare_part_id" required data-part-select>
    <option value="">— Pilih spare part —</option>
    @foreach ($parts as $p)
        <option value="{{ $p->id }}" @selected((string) old('spare_part_id', request('part')) === (string) $p->id)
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
