@php
    $totalPembelian = $materialRows->sum('purchase_value');
    $showMachineGroups = $materialRows->contains(fn ($row) => $row['material']->machine_id !== null);
    $lastMachineGroup = null;
    $soTotal = $materialRows->sum('stock_value');
    $meters = (float) $hpp['hasilCetak'];
    $rp = static fn ($amount) => 'Rp '.number_format((float) $amount, 0, ',', '.');
    $priceLabel = static fn ($amount) => 'Rp '.number_format($amount, round($amount, 2) == round($amount) ? 0 : 2, ',', '.');
    $qty = static fn ($amount) => number_format((float) $amount, 2, ',', '.');
@endphp
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        /* PORTRAIT A4 */
        @page { size: A4 portrait; margin: 12mm 10mm; }

        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #111; }
        h1 { text-align: center; font-size: 14px; margin: 0 0 4px; }
        .subtitle { text-align: center; font-size: 9px; color: #64748B; margin: 0 0 4px; }
        .badge { text-align: center; margin: 0 0 12px; }
        .badge span {
            display: inline-block; padding: 3px 10px; border-radius: 999px;
            font-size: 8.5px; font-weight: bold;
        }
        .badge-locked { background: #ECFDF5; color: #047857; border: 1px solid #A7F3D0; }

        h2 { font-size: 11px; margin: 16px 0 6px; padding-bottom: 3px; border-bottom: 2px solid #0F172A; page-break-after: avoid; }
        h3.section-sub { font-size: 9px; color: #64748B; margin: -4px 0 6px; font-weight: normal; page-break-after: avoid; }

        table { width: 100%; border-collapse: collapse; margin: 4px 0; }
        th, td { border: 1px solid #E2E8F0; padding: 3px 4px; word-wrap: break-word; }
        th { background: #F1F5F9; font-size: 8.5px; text-align: left; color: #334155; }
        tr { page-break-inside: avoid; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .muted { color: #64748B; }
        .nowrap { white-space: nowrap; }
        .total-row td { border-top: 2px solid #0F172A; font-weight: bold; background: #F8FAFC; }
        .empty-row td { text-align: center; color: #94A3B8; padding: 10px; }

        /* tabel data panjang (pesanan, invoice, expense) */
        table.compact th, table.compact td { font-size: 8px; padding: 2px 3px; }

        /* summary stat cards */
        .stat-grid { width: 100%; border-collapse: separate; border-spacing: 4px; margin: 6px 0 12px; }
        .stat-grid td {
            border: 1px solid #E2E8F0; border-radius: 6px; padding: 6px 7px;
            width: 25%; vertical-align: top;
        }
        .stat-label { font-size: 7.5px; text-transform: uppercase; color: #64748B; letter-spacing: .03em; }
        .stat-value { font-size: 11px; font-weight: bold; color: #0F172A; margin-top: 3px; }
        .stat-positive { color: #059669; }
        .stat-negative { color: #E11D48; }

        /* saldo & selisih boxes */
        .box-grid { width: 100%; border-collapse: separate; border-spacing: 4px; }
        .box-grid td {
            background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 6px;
            padding: 6px 7px; width: 33.33%;
        }
        .box-label { font-size: 7.5px; text-transform: uppercase; color: #64748B; }
        .box-value { font-size: 10px; font-weight: bold; color: #0F172A; margin-top: 3px; }

        /* status pill */
        .pill { display: inline-block; padding: 1px 6px; border-radius: 999px; font-size: 7.5px; font-weight: bold; }
        .pill-paid { background: #ECFDF5; color: #047857; }
        .pill-unpaid { background: #FFFBEB; color: #B45309; }
        .pill-cat { background: #FFFBEB; color: #B45309; }

        /* profit summary */
        .profit-cols { width: 100%; border-collapse: collapse; }
        .profit-cols td { border: none; padding: 0 6px; width: 50%; vertical-align: top; }
        .profit-line { width: 100%; border-collapse: collapse; }
        .profit-line td { border: none; border-bottom: 1px solid #E2E8F0; padding: 3px 0; font-size: 9px; }
        .profit-line tr:last-child td { border-bottom: 2px solid #0F172A; font-weight: bold; }
        .profit-net {
            margin-top: 12px; padding-top: 8px; border-top: 2px solid #0F172A;
            text-align: right; font-size: 13px; font-weight: bold;
        }

        thead { display: table-header-group; }
        .group td { background: #E2E8F0; color: #0F172A; font-weight: bold; }
        .subtotal td { background: #EFF6FF; color: #1D4ED8; font-weight: bold; }
        .detail td { background: #F8FAFC; color: #475569; font-size: 8px; }
        .detail td:first-child { padding-left: 14px; }
        .grand td { background: #0F172A; color: white; font-weight: bold; padding: 5px; }
        .badge-draft { background: #FEF3C7; color: #92400E; }
        .summary { page-break-inside: avoid; }
    </style>
</head>
<body>

    {{-- HEADER --}}
    <h1>Closing {{ $branch->name ?? $branch->code ?? '-' }} — {{ \Carbon\Carbon::create()->month($closing->month)->translatedFormat('F') }} {{ $closing->year }}</h1>
    <p class="subtitle">Patokan HPP: Pemakaian = Stock Awal + Pembelian (Qty) - Stock Akhir</p>
    @if($closing->is_locked)
        <p class="badge"><span class="badge-locked">Terkunci sejak {{ $closing->locked_at?->translatedFormat('d M Y H:i') }}</span></p>
    @else
        <p class="badge"><span class="badge-draft">Draft</span></p>
    @endif

    {{-- SUMMARY CARDS --}}
    <table class="stat-grid">
        <tr>
            <td>
                <div class="stat-label">Hasil Cetak</div>
                <div class="stat-value">{{ number_format($hpp['hasilCetak'],2,',','.') }} m</div>
            </td>
            <td>
                <div class="stat-label">Total HPP</div>
                <div class="stat-value">Rp {{ number_format($hpp['totalHpp'], 0, ',', '.') }}</div>
            </td>
            <td>
                <div class="stat-label">HPP / Meter</div>
                <div class="stat-value">Rp {{ number_format($hpp['totalRpMeter'],0,',','.') }}</div>
            </td>
            <td>
                <div class="stat-label">Laba/Rugi</div>
                <div class="stat-value {{ $profit >= 0 ? 'stat-positive' : 'stat-negative' }}">Rp {{ number_format($profit,0,',','.') }}</div>
            </td>
        </tr>
    </table>

    <h2>Pemasukan (Invoice)</h2>
    <p class="subtitle" style="text-align:left;">Total: Rp {{ number_format($totalIncome,0,',','.') }}</p>
    <table class="compact">
        <thead><tr>
            <th class="nowrap">Tanggal</th>
            <th>Customer</th>
            <th>No. Invoice</th>
            <th class="right">Total</th>
            <th>Status</th>
        </tr></thead>
        @forelse($invoices as $invoice)
            <tr>
                <td class="nowrap">{{ $invoice->date->format('Y-m-d') }}</td>
                <td>{{ $invoice->customer->name ?? '-' }}</td>
                <td>{{ $invoice->invoice_number ?? '-' }}</td>
                <td class="right bold nowrap">Rp {{ number_format($invoice->total,0,',','.') }}</td>
                <td><span class="pill {{ $invoice->status == 'paid' ? 'pill-paid' : 'pill-unpaid' }}">{{ ucfirst($invoice->status ?? 'unpaid') }}</span></td>
            </tr>
        @empty
            <tr class="empty-row"><td colspan="5">Tidak ada invoice bulan ini</td></tr>
        @endforelse
    </table>

    <h2>Pengeluaran (Expenses)</h2>
    <p class="subtitle" style="text-align:left;">Total (semua kategori, termasuk Bahan Baku): Rp {{ number_format($totalExpense,0,',','.') }}</p>
    <table class="compact">
        <thead><tr>
            <th class="nowrap">Tanggal</th>
            <th>Kategori</th>
            <th>Deskripsi</th>
            <th class="right">Total</th>
            <th>Keterangan</th>
        </tr></thead>
        @forelse($expenses as $expense)
            <tr>
                <td class="nowrap">{{ $expense->date->format('Y-m-d') }}</td>
                <td><span class="pill pill-cat">{{ $expense->category }}</span></td>
                <td>{{ $expense->material?->display_name ?? $expense->description }}</td>
                <td class="right bold nowrap">Rp {{ number_format($expense->amount,0,',','.') }}</td>
                <td class="muted">{{ $expense->payment_method ?? '-' }}</td>
            </tr>
        @empty
            <tr class="empty-row"><td colspan="5">Tidak ada pengeluaran bulan ini</td></tr>
        @endforelse
    </table>

    <h2>Saldo &amp; Selisih</h2>
    <table class="box-grid">
        <tr>
            <td>
                <div class="box-label">Saldo Tahanan</div>
                <div class="box-value">Rp {{ number_format($saldoTahanan,0,',','.') }}</div>
            </td>
            <td>
                <div class="box-label">Remaining Material</div>
                <div class="box-value">Rp {{ number_format($remainingMaterial,0,',','.') }}</div>
            </td>
            <td>
                <div class="box-label">Saldo Tahanan Sisa</div>
                <div class="box-value" style="color: {{ $saldoTahananSisa >= 0 ? '#059669' : '#E11D48' }};">Rp {{ number_format($saldoTahananSisa,0,',','.') }}</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="box-label">Sisa Saldo (Profit + Saldo Tahanan Sisa)</div>
                <div class="box-value" style="color: {{ $sisaSaldo >= 0 ? '#059669' : '#E11D48' }};">Rp {{ number_format($sisaSaldo,0,',','.') }}</div>
            </td>
            <td>
                <div class="box-label">Saldo Realtime</div>
                <div class="box-value">Rp {{ number_format($saldoRealtime,0,',','.') }}</div>
            </td>
            <td>
                <div class="box-label">Selisih (Realtime - Sisa Saldo)</div>
                <div class="box-value" style="color: {{ $selisih >= 0 ? '#059669' : '#E11D48' }};">Rp {{ number_format($selisih,0,',','.') }}</div>
            </td>
        </tr>
    </table>

    <h2>Stock Opname Bahan Baku</h2>
    <table>
        <thead><tr>
            <th>Stok Bahan Baku</th><th class="right">Harga Satuan</th>
            <th class="right">Qty Stok Akhir</th><th class="right">Total</th>
        </tr></thead>
        <tbody>
        @forelse($materialRows as $row)
            @php
                $unit = $row['material']->unit ?? '';
                $name = $row['material']->display_name ?? '-';
                $layers = !empty($row['actual_so']) ? collect($row['price_rows'] ?? []) : collect();
            @endphp
            @forelse($layers as $layer)
                <tr>
                    <td>{{ $name }}</td>
                    <td class="right">{{ $priceLabel($layer['price']) }}</td>
                    <td class="right">{{ $qty($layer['ending']) }} {{ $unit }}</td>
                    <td class="right">{{ $rp($layer['balance']) }}</td>
                </tr>
            @empty
                <tr>
                    <td>{{ $name }} @if(!empty($row['so_warning']))<br><span class="muted">{{ $row['so_warning'] }}</span>@endif</td>
                    <td class="right">{{ $priceLabel($row['so_unit_cost'] ?? $row['unit_cost'] ?? 0) }}</td>
                    <td class="right">{{ $qty($row['stock_akhir']) }} {{ $unit }}</td>
                    <td class="right">{{ $rp($row['stock_value']) }}</td>
                </tr>
            @endforelse
        @empty
            <tr class="empty-row"><td colspan="4">Belum ada material</td></tr>
        @endforelse
        <tr class="total-row"><td colspan="3">Total Stock Opname</td><td class="right">{{ $rp($soTotal) }}</td></tr>
        </tbody>
    </table>

    <h2>Rincian Material</h2>
    <h3 class="section-sub">Pembelian bahan baku selama periode closing &middot; {{ $rp($totalPembelian) }}</h3>
    <table class="compact">
        <thead><tr>
            <th>Nama Komponen</th>
            <th class="right">Stock Awal</th>
            <th class="right">Harga Komponen</th>
            <th class="right">Qty</th>
            <th class="right">Pembelian</th>
            <th class="right">Stock Akhir</th>
        </tr></thead>

        @foreach($materialRows as $row)
            @php $machineGroup = $row['material']->machine?->name ?? 'Belum Ditentukan'; @endphp

            @if($showMachineGroups && $lastMachineGroup !== $machineGroup)
                @php
                    $lastMachineGroup = $machineGroup;
                    $machineSubtotal = $materialRows
                        ->filter(fn ($item) => ($item['material']->machine?->name ?? 'Belum Ditentukan') === $machineGroup)
                        ->sum('purchase_value');
                @endphp
                <tr>
                    <td colspan="3" class="bold" style="background:#EFF6FF;color:#1D4ED8;">
                        {{ strtoupper($machineGroup) }}
                    </td>
                    <td colspan="3" class="right bold nowrap" style="background:#EFF6FF;color:#1D4ED8;">
                        Subtotal pembelian: Rp {{ number_format($machineSubtotal, 0, ',', '.') }}
                    </td>
                </tr>
            @endif

            <tr>
                <td>
                    {{ $row['material']->display_name }}
                    <span class="muted">({{ $row['material']->unit }})</span>
                </td>
                <td class="right">{{ number_format($row['stock_awal'], 2, ',', '.') }}</td>
                <td class="right nowrap">
                    @if($branch?->code === 'RAPLY')
                        @forelse($row['purchase_details'] as $priceRow)
                            {{ $priceLabel($priceRow['unit_price']) }} × {{ number_format($priceRow['quantity'],2,',','.') }} {{ $row['material']->unit }}<br>
                        @empty
                            Tidak ada pembelian periode ini
                        @endforelse
                    @else
                        Rp {{ number_format($row['unit_cost'], 0, ',', '.') }}
                    @endif
                </td>
                <td class="right">
                    {{ $row['incoming_quantity'] > 0 ? number_format($row['incoming_quantity'], 2, ',', '.') : '' }}
                </td>
                <td class="right nowrap">
                    {{ $row['purchase_value'] > 0 ? 'Rp '.number_format($row['purchase_value'], 0, ',', '.') : '' }}
                </td>
                <td class="right">{{ number_format($row['stock_akhir'], 2, ',', '.') }}</td>
            </tr>
        @endforeach
        <tr class="total-row">
            <td colspan="4">Total Pembelian Bahan Baku</td>
            <td class="right">{{ $rp($totalPembelian) }}</td><td></td>
        </tr>
    </table>

    <h2>Rincian HPP / Meter</h2>
    <h3 class="section-sub">Hasil cetak {{ $qty($meters) }} m &middot; Biaya per meter dihitung dari total sebelum pembulatan.</h3>
    <table>
        <thead><tr>
            <th style="width:37%">Komponen</th><th>Basis</th>
            <th class="right">Total Harga</th><th class="right">Rp / Meter</th>
        </tr></thead>
        <tbody>
        @foreach(['materialRows' => 'Bahan Baku', 'fixedRows' => 'Biaya Lainnya'] as $key => $label)
            @php
                $lines = collect($hpp[$key] ?? []);
                $subtotal = $lines->sum('totalHarga');
            @endphp
            <tr class="group"><td colspan="4">{{ $label }}</td></tr>
            @forelse($lines as $item)
                <tr>
                    <td class="bold">{{ $item['nama'] }}</td>
                    <td>{{ $item['basis'] }}</td>
                    <td class="right bold">{{ $rp($item['totalHarga']) }}</td>
                    <td class="right">{{ $rp($item['rpMeter']) }}</td>
                </tr>
                @if(!empty($item['price_rows']) && empty($item['invalid_so']))
                    @php
                        $unit = trim(preg_replace('/^[0-9.,]+\s*/', '', $item['basis']));
                    @endphp
                    @foreach(collect($item['price_rows'])->where('used', '>', 0) as $price)
                        @php
                            $source = $price['opening'] > 0 && $price['bought'] > 0
                                ? 'Stok awal + pembelian'
                                : ($price['opening'] > 0 ? 'SO awal' : 'Pembelian');
                        @endphp
                        <tr class="detail">
                            <td>{{ $priceLabel($price['price']) }}{{ $unit ? '/'.$unit : '' }} &middot; {{ $source }}{{ empty($item['actual_so']) ? ' (FIFO)' : '' }}</td>
                            <td>{{ $qty($price['used']) }} {{ $unit }}</td>
                            <td class="right">{{ $priceLabel($price['value']) }}</td><td></td>
                        </tr>
                    @endforeach
                @endif
            @empty
                <tr class="empty-row"><td colspan="4">Belum ada data {{ strtolower($label) }}</td></tr>
            @endforelse
            <tr class="subtotal">
                <td colspan="2">Subtotal {{ $label }}</td>
                <td class="right">{{ $rp($subtotal) }}</td>
                <td class="right">{{ $rp($meters > 0 ? $subtotal / $meters : 0) }}</td>
            </tr>
        @endforeach
        <tr class="grand">
            <td colspan="2">Total HPP</td><td class="right">{{ $rp($hpp['totalHpp']) }}</td>
            <td class="right">{{ $rp($hpp['totalRpMeter']) }}</td>
        </tr>
        </tbody>
    </table>

    <div class="summary">
    <h2>Ringkasan Laba/Rugi</h2>
    <table class="profit-cols">
        <tr>
            <td>
                <table class="profit-line">
                    <tr><td>Total Pemasukan (Invoice)</td><td class="right">Rp {{ number_format($totalIncome,0,',','.') }}</td></tr>
                    <tr><td>Saldo Tahanan</td><td class="right">Rp {{ number_format($saldoTahanan,0,',','.') }}</td></tr>
                    <tr><td>Saldo Realtime</td><td class="right">Rp {{ number_format($saldoRealtime,0,',','.') }}</td></tr>
                    <tr><td>Total Pemasukan + Saldo</td><td class="right">Rp {{ number_format($totalIncome + $saldoTahanan + $saldoRealtime,0,',','.') }}</td></tr>
                </table>
            </td>
            <td>
                <table class="profit-line">
                    <tr><td>Total Pengeluaran (semua kategori)</td><td class="right">Rp {{ number_format($totalExpense,0,',','.') }}</td></tr>
                    <tr><td>Remaining Material</td><td class="right">Rp {{ number_format($remainingMaterial,0,',','.') }}</td></tr>
                    <tr><td>HPP / Meter</td><td class="right">Rp {{ number_format($hpp['totalRpMeter'],0,',','.') }}</td></tr>
                    <tr><td>Total HPP</td><td class="right">Rp {{ number_format($hpp['totalHpp'],0,',','.') }}</td></tr>
                </table>
            </td>
        </tr>
    </table>
    <div class="profit-net {{ $profit >= 0 ? 'stat-positive' : 'stat-negative' }}">
        Laba/Rugi = (Rp25.000 − HPP/m dibulatkan) × Hasil Cetak: Rp {{ number_format($profit,0,',','.') }}
    </div>
    </div>
</body>
</html>
