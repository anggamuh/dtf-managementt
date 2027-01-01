@php
    $editable = !$closing->is_locked || $canManageLocked;
@endphp
<section id="stock-opname" class="mt-6 rounded-2xl border p-5 dark:border-slate-700 dark:text-slate-100">
    <h2 class="text-lg font-bold">Stock Opname RAPLY · Rp {{ number_format($materialRows->sum('stock_value'), 0, ',', '.') }}</h2>
    <p class="mb-4 text-sm">Buka material untuk memeriksa stok awal dan mengisi sisa per harga. Simpan satu material setiap kali. Nilai diperbarui setelah disimpan.</p>
    @if($errors->any())
        <p role="alert" class="text-red-500">{{ $errors->first() }}</p>
    @endif
    @foreach($materialRows as $m)
        <details class="border-t py-3 dark:border-slate-700">
            <summary class="cursor-pointer font-semibold">
                {{ $m['material']->display_name }} · {{ $m['stock_akhir'] }} {{ $m['material']->unit }}
                · Rp {{ number_format($m['stock_value'], 0, ',', '.') }}
                · {{ $m['actual_so'] ? 'SO aktual' : 'FIFO sementara' }}
            </summary>
            @if($m['so_warning'])
                <p class="my-2 text-amber-600">{{ $m['so_warning'] }}</p>
            @endif
            <form method="POST" action="{{ route('closing.update-stock-akhir') }}">
                @csrf
                <input type="hidden" name="branch_id" value="{{ $closing->branch_id }}">
                <input type="hidden" name="month" value="{{ $closing->month }}">
                <input type="hidden" name="year" value="{{ $closing->year }}">
                <input type="hidden" name="component_id" value="{{ $m['id'] }}">
                @if($m['legacy_opening'] && $editable)
                    <div class="my-3 text-sm">
                        <label>Stok awal lama ({{ $m['stock_awal'] }}). Koreksi hanya jika seluruh stok awal satu harga
                            <input type="number" class="rounded border bg-transparent p-2" name="opening_price" min="0.01" step="0.01" placeholder="Otomatis" value="{{ $m['opening_override'] }}">
                        </label>
                        <button class="underline" name="correct_opening" value="1" formnovalidate>Simpan harga awal saja</button>
                    </div>
                @endif
                @if($m['price_rows'])
                    <div class="overflow-x-auto">
                        <table class="w-full text-right text-sm">
                            <thead><tr><th>Harga (Rp)</th><th>Awal</th><th>Beli</th><th>SO akhir</th><th>Terpakai</th><th>HPP (Rp)</th></tr></thead>
                            <tbody>
                            @foreach($m['price_rows'] as $i => $p)
                                <tr>
                                    <td>{{ number_format($p['price'],2,',','.') }}</td>
                                    <td>{{ $p['opening'] }}</td><td>{{ $p['bought'] }}</td>
                                    <td class="py-2">
                                        <input type="hidden" name="layers[{{ $i }}][unit_price]" value="{{ $p['price'] }}">
                                        <input aria-label="SO akhir harga {{ $p['price'] }}" class="w-28 rounded border bg-transparent p-2 text-right" type="number" step="0.01" required min="0" max="{{ round($p['opening'] + $p['bought'], 2) }}" name="layers[{{ $i }}][quantity]" value="{{ $m['valuation_warning'] ? '' : $p['ending'] }}" @disabled(!$editable)>
                                    </td>
                                    <td>{{ $m['valuation_warning'] ? '—' : $p['used'] }}</td>
                                    <td>{{ $m['valuation_warning'] ? '—' : number_format($p['value'],0,',','.') }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($editable)
                        <button class="my-2 rounded-lg bg-blue-600 px-4 py-2 text-white">Simpan SO {{ $m['material']->display_name }}</button>
                    @endif
                @endif
            </form>
        </details>
    @endforeach
</section>