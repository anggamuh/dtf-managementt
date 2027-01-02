<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesBranch;
use App\Models\Branch;
use App\Models\Closing;
use App\Services\ClosingService;
use App\Models\Invoice;
use App\Models\LedgerPeriodBalance;
use Carbon\Carbon;
use Illuminate\Http\Request;

class LedgerController extends Controller
{
    use ResolvesBranch;

    public function index(Request $request, ClosingService $closingService)
    {
        /*
        |--------------------------------------------------------------------------
        | CABANG
        |--------------------------------------------------------------------------
        */

        $branchId = $this->branchId($request);

        $branches = $this->branches();

        $currentBranch = collect($branches)->first(function ($branch) use ($branchId) {
            return (int) data_get($branch, 'id') === (int) $branchId;
        });

        $branchName = data_get($currentBranch, 'name')
            ?? data_get($currentBranch, 'branch_name')
            ?? 'Cabang';


        /*
        |--------------------------------------------------------------------------
        | PERIODE
        |--------------------------------------------------------------------------
        */

        $startDateInput = $request->input('start_date');
        $endDateInput = $request->input('end_date');

        try {
            $start = $startDateInput
                ? Carbon::parse($startDateInput)->startOfDay()
                : now()->startOfMonth()->startOfDay();
        } catch (\Throwable $e) {
            $start = now()->startOfMonth()->startOfDay();
        }

        try {
            $end = $endDateInput
                ? Carbon::parse($endDateInput)->endOfDay()
                : now()->endOfMonth()->endOfDay();
        } catch (\Throwable $e) {
            $end = now()->endOfMonth()->endOfDay();
        }

        if ($start->gt($end)) {
            [$start, $end] = [
                $end->copy()->startOfDay(),
                $start->copy()->endOfDay(),
            ];
        }


        $closing = $this->matchingClosing($branchId, $start, $end);
        if ($closing) {
            // Use the same report data as the Closing page without changing its stored profit.
            $report = $closingService->getData(
                $branchId, (int) $closing->month, (int) $closing->year, $closing, $start, $end
            );
            $hpp = $report['hpp'];
            $invoices = $report['invoices'];
            $expenses = $report['expenses'];
            $totalPemasukan = (float) $report['totalIncome'];
            $totalPengeluaran = (float) $report['totalExpense'];
            $remainingMaterial = (float) $report['remainingMaterial'];
            $saldoTahanan = (float) $report['saldoTahanan'];
            $saldoRealtime = (float) $report['saldoRealtime'];
            $saldoRealtimeLocked = (bool) $closing->is_locked;
            $saldoRealtimeLockedAt = $closing->locked_at;
        } else {
            // Custom ranges without a matching closing keep their own ledger balances.
            // Hasil cetak tersedia dari pesanan. HPP menunggu closing periode ini.
            $hpp = [
                'hasilCetak' => $closingService->calculateHasilCetak($branchId, $start, $end),
                'totalHpp' => null,
                'totalRpMeter' => null,
            ];
            $invoices = $closingService->getInvoicesForPeriod($branchId, $start, $end);
            $expenses = $closingService->getExpensesForPeriod($branchId, $start, $end);
            $totalPemasukan = $closingService->calculateIncomeFromCollection($invoices);
            $totalPengeluaran = $closingService->calculateExpenseFromCollection($expenses);
            $balance = $this->findPeriodBalance($branchId, $start, $end);
            $remainingMaterial = 0.0;
            $saldoTahanan = (float) ($balance?->saldo_tahanan ?? 0);
            $saldoRealtime = (float) ($balance?->saldo_realtime ?? 0);
            $saldoRealtimeLocked = (bool) $balance?->locked_at;
            $saldoRealtimeLockedAt = $balance?->locked_at;
        }

        $profit = $totalPemasukan - $totalPengeluaran;
        $saldoTahananSisa = $saldoTahanan - $remainingMaterial;
        $sisaSaldo = $profit + $saldoTahananSisa;
        $selisih = $saldoRealtime - $sisaSaldo;
        $lockedPeriods = $this->lockedHistory($branchId);

        /*
        |--------------------------------------------------------------------------
        | MUTASI
        |--------------------------------------------------------------------------
        */

        $entries = collect();


        /*
        |--------------------------------------------------------------------------
        | INVOICE
        |--------------------------------------------------------------------------
        */

        foreach ($invoices as $invoice) {
            $invoiceDate =
                $this->getInvoicePeriodEndDate($invoice);

            $entries->push([
                'date' => $invoiceDate,

                'ref' =>
                    $invoice->invoice_number ?? '-',

                'keterangan' =>
                    'Pembayaran dari '
                    . ($invoice->customer->name ?? 'pelanggan'),

                'debit' =>
                    (float) $invoice->total,

                'kredit' =>
                    0.0,

                'sort' =>
                    $invoice->id,
            ]);
        }


        /*
        |--------------------------------------------------------------------------
        | EXPENSE
        |--------------------------------------------------------------------------
        */

        foreach ($expenses as $expense) {
            $entries->push([
                'date' =>
                    Carbon::parse($expense->date),

                'ref' =>
                    'EXP-'
                    . str_pad(
                        $expense->id,
                        4,
                        '0',
                        STR_PAD_LEFT
                    ),

                'keterangan' =>
                    $expense->description,

                'debit' =>
                    0.0,

                'kredit' =>
                    (float) $expense->amount,

                'sort' =>
                    $expense->id,
            ]);
        }


        /*
        |--------------------------------------------------------------------------
        | URUTKAN MUTASI
        |--------------------------------------------------------------------------
        */

        $entries = $entries
            ->sort(function ($a, $b) {
                $dateCompare =
                    $a['date']->timestamp
                    <=> $b['date']->timestamp;

                if ($dateCompare !== 0) {
                    return $dateCompare;
                }

                return $a['sort']
                    <=> $b['sort'];
            })
            ->values();


        /*
        |--------------------------------------------------------------------------
        | RUNNING BALANCE
        |--------------------------------------------------------------------------
        */

        $rows = collect();

        $running = 0.0;


        /*
        |--------------------------------------------------------------------------
        | SALDO AWAL
        |--------------------------------------------------------------------------
        */

        $running += $saldoTahanan;

        $rows->push([
            'date' =>
                $start->copy(),

            'ref' =>
                '-',

            'keterangan' =>
                'Saldo Awal (Saldo Tahanan)',

            'debit' =>
                $saldoTahanan,

            'kredit' =>
                0.0,

            'saldo' =>
                $running,
        ]);


        /*
        |--------------------------------------------------------------------------
        | MUTASI TRANSAKSI
        |--------------------------------------------------------------------------
        */

        foreach ($entries as $entry) {
            $running +=
                $entry['debit']
                - $entry['kredit'];

            $rows->push([
                'date' =>
                    $entry['date'],

                'ref' =>
                    $entry['ref'],

                'keterangan' =>
                    $entry['keterangan'],

                'debit' =>
                    $entry['debit'],

                'kredit' =>
                    $entry['kredit'],

                'saldo' =>
                    $running,
            ]);
        }


        /*
        |--------------------------------------------------------------------------
        | PENYESUAIAN STOCK OPNAME
        |--------------------------------------------------------------------------
        */

        if ($remainingMaterial > 0) {
            $running -= $remainingMaterial;

            $rows->push([
                'date' =>
                    $end->copy(),

                'ref' =>
                    '-',

                'keterangan' =>
                    'Penyesuaian: Stock Opname bahan baku (belum jadi kas)',

                'debit' =>
                    0.0,

                'kredit' =>
                    $remainingMaterial,

                'saldo' =>
                    $running,
            ]);
        }


        /*
        |--------------------------------------------------------------------------
        | VIEW
        |--------------------------------------------------------------------------
        */

        return view('ledger.index', [
            'hpp' => $hpp,
            'rows' =>
                $rows,

            'branchId' =>
                $branchId,

            'branches' =>
                $branches,

            'branchName' =>
                $branchName,

            'startDate' =>
                $start->toDateString(),

            'endDate' =>
                $end->toDateString(),

            'saldoTahanan' =>
                $saldoTahanan,

            'saldoTahananSisa' =>
                $saldoTahananSisa,

            'saldoRealtime' =>
                $saldoRealtime,

            'saldoRealtimeLocked' =>
                $saldoRealtimeLocked,

            'saldoRealtimeLockedAt' =>
                $saldoRealtimeLockedAt,

            'totalPemasukan' =>
                $totalPemasukan,

            'totalPengeluaran' =>
                $totalPengeluaran,

            'profit' =>
                $profit,

            'sisaSaldo' =>
                $sisaSaldo,

            'selisih' =>
                $selisih,

            'remainingMaterial' =>
                $remainingMaterial,

            'closing' =>
                $closing,

            'lockedPeriods' =>
                $lockedPeriods,
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | TANGGAL AKHIR PERIODE INVOICE
    |--------------------------------------------------------------------------
    */

    private function getInvoicePeriodEndDate(
        Invoice $invoice
    ): Carbon {
        $possibleDateFields = [
            'period_end',
            'period_to',
            'end_date',
            'date_end',
            'until_date',
            'tanggal_akhir',
            'periode_akhir',
        ];

        foreach ($possibleDateFields as $field) {
            if (
                array_key_exists(
                    $field,
                    $invoice->getAttributes()
                )
                && !empty($invoice->{$field})
            ) {
                try {
                    return Carbon::parse(
                        $invoice->{$field}
                    );
                } catch (\Throwable $e) {
                    //
                }
            }
        }


        /*
        |--------------------------------------------------------------------------
        | PERIODE STRING
        |--------------------------------------------------------------------------
        */

        $possiblePeriodFields = [
            'period',
            'periode',
            'invoice_period',
        ];

        foreach ($possiblePeriodFields as $field) {
            if (
                array_key_exists(
                    $field,
                    $invoice->getAttributes()
                )
                && !empty($invoice->{$field})
            ) {
                $period = trim(
                    (string) $invoice->{$field}
                );

                if (str_contains($period, '-')) {
                    $parts = preg_split(
                        '/\s*-\s*/',
                        $period
                    );

                    $lastPart = trim(
                        end($parts)
                    );

                    try {
                        return Carbon::createFromFormat(
                            'd/m/Y',
                            $lastPart
                        );
                    } catch (\Throwable $e) {
                        //
                    }

                    try {
                        return Carbon::parse(
                            $lastPart
                        );
                    } catch (\Throwable $e) {
                        //
                    }
                }
            }
        }


        /*
        |--------------------------------------------------------------------------
        | FALLBACK
        |--------------------------------------------------------------------------
        */

        return Carbon::parse(
            $invoice->date
        );
    }


    /*
    |--------------------------------------------------------------------------
    | UPDATE SALDO PERIODE
    |--------------------------------------------------------------------------
    */

    public function updateRealtime(
        Request $request
    ) {
        $branchId =
            $this->branchId($request);

        $validated = $request->validate([
            'start_date' => [
                'required',
                'date',
            ],

            'end_date' => [
                'required',
                'date',
                'after_or_equal:start_date',
            ],

            'saldo_tahanan' => [
                'required',
                'numeric',
                'min:0',
            ],

            'saldo_realtime' => [
                'required',
                'numeric',
                'min:0',
            ],
        ]);

        abort_if(
            $branchId === 0,
            422,
            'Pilih cabang terlebih dahulu.'
        );

        [$start, $end] =
            $this->parsedPeriod(
                $validated['start_date'],
                $validated['end_date']
            );

        $periodBalance =
            $this->findOrCreatePeriodBalance(
                $branchId,
                $start,
                $end
            );

        abort_if(
            $periodBalance->locked_at,
            422,
            'Saldo periode ini sudah dikunci dan tidak dapat diubah.'
        );

        // Assign langsung agar tidak bergantung pada $fillable model.
        $periodBalance->saldo_tahanan =
            (float) $validated['saldo_tahanan'];

        $periodBalance->saldo_realtime =
            (float) $validated['saldo_realtime'];

        $periodBalance->save();

        return $this->redirectToPeriod(
            $branchId,
            $start,
            $end,
            'Saldo tahanan dan saldo realtime periode berhasil diperbarui.'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | KUNCI SALDO PERIODE
    |--------------------------------------------------------------------------
    */

    public function lockRealtime(
        Request $request
    ) {
        $branchId =
            $this->branchId($request);

        $validated = $request->validate([
            'start_date' => [
                'required',
                'date',
            ],

            'end_date' => [
                'required',
                'date',
                'after_or_equal:start_date',
            ],
        ]);

        abort_if(
            $branchId === 0,
            422,
            'Pilih cabang terlebih dahulu.'
        );

        [$start, $end] =
            $this->parsedPeriod(
                $validated['start_date'],
                $validated['end_date']
            );

        $periodBalance =
            $this->findOrCreatePeriodBalance(
                $branchId,
                $start,
                $end
            );

        abort_if(
            $periodBalance->locked_at,
            422,
            'Saldo periode ini sudah dikunci.'
        );

        $periodBalance->update([
            'locked_at' =>
                now(),
        ]);

        return $this->redirectToPeriod(
            $branchId,
            $start,
            $end,
            'Saldo tahanan dan saldo realtime periode berhasil dikunci.'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | UPDATE SALDO TAHANAN
    |--------------------------------------------------------------------------
    */

    public function updateSaldoTahanan(
        Request $request
    ) {
        $branchId =
            $this->branchId($request);

        $validated = $request->validate([
            'saldo_tahanan' => [
                'required',
                'numeric',
                'min:0',
            ],
        ]);

        abort_if(
            $branchId === 0,
            422,
            'Pilih cabang terlebih dahulu.'
        );

        $start = $request->input('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : now()->startOfMonth()->startOfDay();

        $end = $request->input('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : now()->endOfMonth()->endOfDay();

        $this->assertStandalone($branchId, $start, $end);
        $branch = Branch::query()->findOrFail($branchId);

        $branch->update([
            'saldo_tahanan' => (float) $validated['saldo_tahanan'],
        ]);

        return $this->redirectToPeriod(
            $branchId,
            $start,
            $end,
            'Saldo tahanan cabang berhasil diperbarui.'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | FIND PERIOD BALANCE
    |--------------------------------------------------------------------------
    */

    private function matchingClosing(int $branchId, Carbon $start, Carbon $end): ?Closing
    {
        return Closing::query()
            ->where('branch_id', $branchId)
            ->where(function ($period) use ($start, $end) {
                $period->where(function ($range) use ($start, $end) {
                    $range->whereDate('period_start', $start->toDateString())
                        ->whereDate('period_end', $end->toDateString());
                });

                // Closing lama yang hanya menyimpan bulan dan tahun.
                if ($start->isStartOfMonth() && $end->isSameDay($start->copy()->endOfMonth())) {
                    $period->orWhere(function ($legacy) use ($start) {
                        $legacy->whereNull('period_start')->whereNull('period_end')
                            ->where('month', $start->month)->where('year', $start->year);
                    });
                }
            })
            ->orderByDesc('period_start')
            ->latest('id')
            ->first();
    }

    private function lockedHistory(int $branchId)
    {
        if (!$branchId) {
            return collect();
        }

        $periods = LedgerPeriodBalance::where('branch_id', $branchId)
            ->whereNotNull('locked_at')->get()->toBase()
            ->keyBy(fn ($row) => Carbon::parse($row->period_start)->toDateString().'|'.Carbon::parse($row->period_end)->toDateString());

        $closings = Closing::where('branch_id', $branchId)
            ->orderBy('period_start')->orderBy('id')->get();
        foreach ($closings as $item) {
            $start = $item->period_start ?? Carbon::create($item->year, $item->month, 1);
            $end = $item->period_end ?? $start->copy()->endOfMonth();
            $key = $start->toDateString().'|'.$end->toDateString();
            $periods->forget($key);
            if ($item->is_locked) {
                $periods->put($key, (object) [
                    'period_start' => $start, 'period_end' => $end,
                    'saldo_tahanan' => $item->saldo_tahanan,
                    'saldo_realtime' => $item->saldo_realtime,
                    'locked_at' => $item->locked_at,
                ]);
            }
        }

        return $periods->sortByDesc(fn ($row) => Carbon::parse($row->period_end)->timestamp)->values();
    }

    private function assertStandalone(int $branchId, Carbon $start, Carbon $end): void
    {
        abort_if($this->matchingClosing($branchId, $start, $end) !== null, 422,
            'Saldo periode ini mengikuti Closing. Buka halaman Closing untuk mengelolanya.');
    }

    private function findPeriodBalance(
        int $branchId,
        Carbon $start,
        Carbon $end
    ): ?LedgerPeriodBalance {
        return LedgerPeriodBalance::query()
            ->where(
                'branch_id',
                $branchId
            )
            ->whereDate(
                'period_start',
                $start->toDateString()
            )
            ->whereDate(
                'period_end',
                $end->toDateString()
            )
            ->first();
    }


    /*
    |--------------------------------------------------------------------------
    | FIND OR CREATE PERIOD BALANCE
    |--------------------------------------------------------------------------
    */

    private function findOrCreatePeriodBalance(
        int $branchId,
        Carbon $start,
        Carbon $end
    ): LedgerPeriodBalance {
        $this->assertStandalone($branchId, $start, $end);

        return LedgerPeriodBalance::firstOrCreate(
            [
                'branch_id' =>
                    $branchId,

                'period_start' =>
                    $start->toDateString(),

                'period_end' =>
                    $end->toDateString(),
            ],
            [
                'saldo_realtime' =>
                    0,
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | PARSE PERIODE
    |--------------------------------------------------------------------------
    */

    private function parsedPeriod(
        string $startDate,
        string $endDate
    ): array {
        $start =
            Carbon::parse($startDate)
                ->startOfDay();

        $end =
            Carbon::parse($endDate)
                ->endOfDay();

        abort_if(
            $start->gt($end),
            422,
            'Tanggal akhir harus sama atau setelah tanggal awal.'
        );

        return [
            $start,
            $end,
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | REDIRECT
    |--------------------------------------------------------------------------
    */

    private function redirectToPeriod(
        int $branchId,
        Carbon $start,
        Carbon $end,
        string $message
    ) {
        return redirect()
            ->route(
                'ledger.index',
                [
                    'branch_id' =>
                        $branchId,

                    'start_date' =>
                        $start->toDateString(),

                    'end_date' =>
                        $end->toDateString(),
                ]
            )
            ->with(
                'success',
                $message
            );
    }
}
