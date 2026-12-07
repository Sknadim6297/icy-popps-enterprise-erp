<?php

namespace App\Console\Commands;

use App\Models\CartShift;
use App\Models\CartShiftSettlementCorrection;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RepairCartSettlementCorrectionSnapshots extends Command
{
    protected $signature = 'cart:settlement-repair-snapshots {--shift= : Repair only this shift number} {--apply : Apply repair; default is dry-run}';

    protected $description = 'Dry-run or apply a deterministic repair of original financial snapshots for settlement corrections';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $shiftNumber = trim((string) ($this->option('shift') ?? ''));
        $query = CartShift::query()->with(['settlementCorrections' => fn ($q) => $q->orderBy('id')])
            ->whereHas('settlementCorrections')
            ->when($shiftNumber !== '', fn ($q) => $q->where('shift_number', $shiftNumber));

        $changes = [];

        foreach ($query->cursor() as $shift) {
            $first = $shift->settlementCorrections->sortBy('id')->first();
            if (! $first) {
                continue;
            }

            $originalCash = (float) $first->original_cash_brought;
            $originalBank = (float) $first->original_bank_credited;
            $originalCashVariance = round($originalCash - (float) $shift->opening_cash - (float) $shift->cash_sale_amount, 2);
            $originalUpiVariance = round($originalBank - (float) $shift->upi_sale_amount, 2);
            $originalTotalVariance = round($originalCashVariance + $originalUpiVariance, 2);

            foreach ($shift->settlementCorrections as $correction) {
                $before = [
                    (float) $correction->original_cash_brought,
                    (float) $correction->original_bank_credited,
                    (float) $correction->original_cash_variance,
                    (float) $correction->original_upi_variance,
                    (float) $correction->original_total_variance,
                ];
                $after = [$originalCash, $originalBank, $originalCashVariance, $originalUpiVariance, $originalTotalVariance];

                if ($before === $after) {
                    continue;
                }

                $changes[] = [
                    'correction' => $correction->correction_number,
                    'before' => $before,
                    'after' => $after,
                ];

                if ($apply) {
                    DB::transaction(function () use ($correction, $after) {
                        $locked = CartShiftSettlementCorrection::query()->whereKey($correction->id)->lockForUpdate()->firstOrFail();
                        $locked->original_cash_brought = $after[0];
                        $locked->original_bank_credited = $after[1];
                        $locked->original_cash_variance = $after[2];
                        $locked->original_upi_variance = $after[3];
                        $locked->original_total_variance = $after[4];
                        $locked->save();
                    });
                }
            }
        }

        $this->info($apply ? 'APPLY mode: snapshot repair completed.' : 'DRY-RUN mode: no database changes made.');

        foreach ($changes as $change) {
            $this->line(json_encode($change, JSON_UNESCAPED_UNICODE));
        }

        $this->line('CHANGES='.count($changes));

        return self::SUCCESS;
    }
}
