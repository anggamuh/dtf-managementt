<table class="w-full text-sm">
    <thead class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-left dark:bg-[#0B1220] dark:border-[#253247]">
        <tr>
            <th class="p-4 font-semibold text-[#64748B] dark:text-[#94A3B8]">Komponen</th>
            <th class="p-4 font-semibold text-[#64748B] dark:text-[#94A3B8]">Basis</th>
            <th class="p-4 font-semibold text-[#64748B] text-right dark:text-[#94A3B8]">Total Harga</th>
            <th class="p-4 font-semibold text-[#64748B] text-right dark:text-[#94A3B8]">Rp / Meter</th>
        </tr>
    </thead>
    @foreach(['materialRows' => 'Bahan Baku', 'fixedRows' => 'Biaya Lainnya'] as $key => $label)
        @php
            $lines = collect($hpp[$key] ?? []);
            $subtotal = $lines->sum('totalHarga');
            $meters = (float) $hpp['hasilCetak'];
            $rate = $meters > 0 ? $subtotal / $meters : 0;
        @endphp
        <tbody>
            <tr class="border-y border-[#E2E8F0] bg-[#F8FAFC] dark:border-[#253247] dark:bg-[#0B1220]">
                <th scope="rowgroup" colspan="4" class="p-4 text-left text-xs font-bold uppercase tracking-wide text-[#64748B] dark:text-[#94A3B8]">{{ $label }}</th>
            </tr>
            @forelse($lines as $row)
                <tr class="border-b border-[#E2E8F0] hover:bg-[#F8FAFC] dark:border-[#253247] dark:hover:bg-[#172033]">
                    <td class="p-4 text-[#0F172A] font-medium dark:text-[#F8FAFC]">@include('closing._hpp_prices')</td>
                    <td class="p-4 text-[#64748B] dark:text-[#94A3B8]">{{ $row['basis'] }}</td>
                    <td class="p-4 text-right font-medium text-[#0F172A] dark:text-[#F8FAFC]">Rp {{ number_format($row['totalHarga'], 0, ',', '.') }}</td>
                    <td class="p-4 text-right text-[#64748B] dark:text-[#94A3B8]">Rp {{ number_format($row['rpMeter'], 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="p-4 text-center text-[#64748B] dark:text-[#94A3B8]">Belum ada data {{ strtolower($label) }}</td></tr>
            @endforelse
            <tr class="border-y border-[#E2E8F0] bg-blue-50 font-bold text-blue-700 dark:border-[#253247] dark:bg-blue-900/20 dark:text-blue-400">
                <th scope="row" colspan="2" class="p-4 text-left">Subtotal {{ $label }}</th>
                <td class="p-4 text-right">Rp {{ number_format($subtotal, 0, ',', '.') }}</td>
                <td class="p-4 text-right">Rp {{ number_format($rate, 0, ',', '.') }}</td>
            </tr>
        </tbody>
    @endforeach
    <tfoot>
        <tr class="border-t-2 border-[#0F172A] bg-[#F8FAFC] font-bold text-[#0F172A] dark:border-[#F8FAFC] dark:bg-[#0B1220] dark:text-[#F8FAFC]">
            <th scope="row" colspan="2" class="p-4 text-left">Total HPP</th>
            <td class="p-4 text-right">Rp {{ number_format($hpp['totalHpp'], 0, ',', '.') }}</td>
            <td class="p-4 text-right">Rp {{ number_format($hpp['totalRpMeter'], 0, ',', '.') }}</td>
        </tr>
    </tfoot>
</table>
