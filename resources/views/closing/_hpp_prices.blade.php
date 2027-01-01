@php
    $usedPrices = collect($row['price_rows'] ?? [])->where('used', '>', 0);
    $unit = trim(preg_replace('/^[0-9.,]+\s*/', '', $row['basis'] ?? ''));
    $formatPrice = static fn ($value) => number_format($value, round($value, 2) == round($value) ? 0 : 2, ',', '.');
@endphp
@if($usedPrices->isEmpty() || !empty($row['invalid_so']))
    {{ $row['nama'] }}
@else
    <button type="button" data-hpp-prices aria-expanded="false" class="inline-flex items-center gap-2 text-left"
            aria-label="Rincian harga {{ $row['nama'] }}">
        {{ $row['nama'] }}
        <svg aria-hidden="true" width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="M6 3l5 5-5 5"/>
        </svg>
    </button>
    <template>
        @foreach($usedPrices as $price)
            @php
                $source = $price['opening'] > 0 && $price['bought'] > 0
                    ? 'Stok awal + pembelian'
                    : ($price['opening'] > 0 ? 'SO awal' : 'Pembelian');
            @endphp
            <tr class="border-b border-[#E2E8F0] bg-[#F8FAFC] text-xs dark:border-[#253247] dark:bg-[#0B1220]">
                <td class="p-3">
                    <span class="font-semibold">Rp {{ $formatPrice($price['price']) }}{{ $unit ? '/'.$unit : '' }}</span>
                    <span class="block text-[#64748B] dark:text-[#94A3B8]">{{ $source }}{{ empty($row['actual_so']) ? ' · Estimasi FIFO' : '' }}</span>
                </td>
                <td class="p-3">{{ number_format($price['used'], 2, ',', '.') }} {{ $unit }}</td>
                <td class="p-3 text-right font-medium">Rp {{ $formatPrice($price['value']) }}</td>
                <td></td>
            </tr>
        @endforeach
    </template>
    @once
        <script>
            document.addEventListener('click', function (event) {
                const button = event.target.closest('[data-hpp-prices]');
                if (!button) return;
                const expand = button.getAttribute('aria-expanded') !== 'true';
                if (expand) {
                    const fragment = button.nextElementSibling.content.cloneNode(true);
                    button.priceRows = Array.from(fragment.children);
                    button.closest('tr').after(fragment);
                } else {
                    button.priceRows.forEach(row => row.remove());
                    button.priceRows = [];
                }
                button.setAttribute('aria-expanded', String(expand));
                button.querySelector('svg').style.transform = expand ? 'rotate(90deg)' : '';
            });
        </script>
    @endonce
@endif
