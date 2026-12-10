<?php

namespace App\Services\Accounting;

use App\Enums\GrnStatus;
use App\Models\AccountingAccount;
use App\Models\AccountingJournalEntry;
use App\Models\AccountingJournalLine;
use App\Models\Expense;
use App\Models\FranchiseSale;
use App\Models\FranchiseSettlement;
use App\Models\FreezingBatch;
use App\Models\GrnReceipt;
use App\Models\LiquidStockBatch;
use App\Models\PosSale;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountingPostingService
{
    public function post(array $data, User $user, bool $allowSameAccount = false): AccountingJournalEntry
    {
        $data['source_key'] = trim((string) $data['source_key']);
        $data['entry_date'] = Carbon::parse($data['entry_date'])->toDateString();
        try {
            return DB::transaction(function () use ($data, $user, $allowSameAccount): AccountingJournalEntry {
            $sourceKey = $data['source_key'];
            $existing = AccountingJournalEntry::query()->where('source_key', $sourceKey)->lockForUpdate()->first();
            if ($existing) return $this->replayJournal($existing, $data, $user);

            $debitCents = 0;
            $creditCents = 0;
            $resolved = [];
            $debitAccounts = [];
            $creditAccounts = [];
            foreach ($data['lines'] as $line) {
                $debit = $this->cents($line['debit'] ?? '0');
                $credit = $this->cents($line['credit'] ?? '0');
                if (($debit > 0 && $credit > 0) || ($debit === 0 && $credit === 0)) {
                    throw ValidationException::withMessages(['lines' => 'Each journal line must contain either a positive debit or credit.']);
                }
                $account = AccountingAccount::query()->where('code', $line['account_code'])->where('is_active', true)->lockForUpdate()->first();
                if (! $account) throw ValidationException::withMessages(['lines' => "Account {$line['account_code']} is inactive or unavailable."]);
                if ($account->code === '5106' && ($data['source_type'] ?? null) === null) {
                    throw ValidationException::withMessages(['lines' => 'The Salary and incentives account is reserved for source-linked payroll.']);
                }
                if ($debit > PHP_INT_MAX - $debitCents || $credit > PHP_INT_MAX - $creditCents) {
                    throw ValidationException::withMessages(['lines' => 'Journal totals exceed the supported amount range.']);
                }
                $debitCents += $debit;
                $creditCents += $credit;
                if ($debit > 0) $debitAccounts[$account->id] = true;
                if ($credit > 0) $creditAccounts[$account->id] = true;
                $resolved[] = [$account, $debit, $credit, $line['description'] ?? null];
            }
            if (! $allowSameAccount && array_intersect_key($debitAccounts, $creditAccounts) !== []) {
                throw ValidationException::withMessages(['lines' => 'A journal cannot debit and credit the same account.']);
            }
            if ($resolved === [] || $debitCents !== $creditCents) {
                throw ValidationException::withMessages(['lines' => 'Every posted journal must have equal total debit and credit.']);
            }

            $entry = AccountingJournalEntry::query()->create([
                'entry_number' => 'JV-'.now()->format('Ymd').'-'.substr((string) Str::ulid(), -16),
                'entry_date' => $data['entry_date'], 'source_type' => $data['source_type'] ?? null,
                'source_id' => $data['source_id'] ?? null, 'source_key' => $sourceKey,
                'narration' => trim((string) $data['narration']), 'status' => 'POSTED',
                'posted_by' => $user->id, 'posted_at' => now(),
            ]);
            foreach ($resolved as [$account, $debit, $credit, $description]) {
                AccountingJournalLine::query()->create([
                    'journal_entry_id' => $entry->id, 'account_id' => $account->id,
                    'debit' => $this->money($debit), 'credit' => $this->money($credit), 'description' => $description,
                ]);
            }
            return $entry->load('lines.account');
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = AccountingJournalEntry::query()->where('source_key', $data['source_key'])->first();
            if ($existing) return $this->replayJournal($existing, $data, $user);
            throw $exception;
        }
    }

    private function replayJournal(AccountingJournalEntry $entry, array $data, User $user): AccountingJournalEntry
    {
        $type = $data['source_type'] ?? null;
        if ($entry->source_key !== $data['source_key'] || $entry->source_type !== $type
            || (string) $entry->source_id !== (string) ($data['source_id'] ?? null)
            || ($type === null && (int) $entry->posted_by !== (int) $user->id)
            || $entry->entry_date->toDateString() !== $data['entry_date']
            || $entry->narration !== trim((string) $data['narration'])) {
            throw ValidationException::withMessages(['source_key' => 'This source key was used with a different journal.']);
        }

        $entry->load('lines.account');
        $expected = array_map(fn ($line) => [
            (string) $line['account_code'], $this->cents($line['debit'] ?? '0'),
            $this->cents($line['credit'] ?? '0'), $line['description'] ?? null,
        ], $data['lines']);
        $actual = $entry->lines->map(fn ($line) => [
            (string) $line->account->code, $this->cents($line->debit),
            $this->cents($line->credit), $line->description,
        ])->all();
        sort($expected);
        sort($actual);
        if ($expected !== $actual) {
            throw ValidationException::withMessages(['source_key' => 'This source key was used with a different journal.']);
        }
        return $entry;
    }

    public function postFranchiseSettlement(FranchiseSettlement $settlement, User $user): AccountingJournalEntry
    {
        // The caller holds the franchise row lock in the settlement transaction.
        $receivableEntries = AccountingJournalEntry::query()
            ->where('status', 'POSTED')->whereNull('reversal_of_id')
            ->where(function (Builder $query) use ($settlement) {
                $query->where(function (Builder $query) use ($settlement) {
                    $query->where('source_type', FranchiseSale::class)->whereIn('source_id',
                        FranchiseSale::query()->select('id')->where('franchise_id', $settlement->franchise_id));
                })->orWhere(function (Builder $query) use ($settlement) {
                    $query->where('source_type', FranchiseSettlement::class)->whereIn('source_id',
                        FranchiseSettlement::query()->select('id')->where('franchise_id', $settlement->franchise_id));
                });
            })->with('lines.account')->orderBy('id')->lockForUpdate()->get();

        $recognized = 0;
        foreach ($receivableEntries as $entry) {
            foreach ($entry->lines as $line) {
                if ($line->account->code === '1100') {
                    $recognized += $this->cents($line->debit) - $this->cents($line->credit);
                }
            }
        }
        $amount = $this->cents($settlement->amount);
        if ($amount <= 0 || $amount > $recognized) {
            throw ValidationException::withMessages(['amount' => 'Settlement requires sufficient posted GL receivables for this franchise.']);
        }

        $debit = match (strtoupper((string) $settlement->payment_method)) {
            'CASH' => '1010', 'UPI' => '1030', 'BANK' => '1020', 'CARD' => '1040',
            default => throw ValidationException::withMessages(['payment_method' => 'Unsupported settlement payment method.']),
        };
        return $this->post([
            'entry_date' => $settlement->settled_on->format('Y-m-d'), 'source_type' => FranchiseSettlement::class,
            'source_id' => $settlement->id, 'source_key' => 'franchise-settlement:'.$settlement->id,
            'narration' => 'Franchise collection '.$settlement->payment_reference,
            'lines' => [
                ['account_code' => $debit, 'debit' => (string) $settlement->amount, 'credit' => '0'],
                ['account_code' => '1100', 'debit' => '0', 'credit' => (string) $settlement->amount],
            ],
        ], $user);
    }

    public function requirePostedPosSale(PosSale $sale): void
    {
        // Keep the recognition journal locked until the refund transaction ends.
        $entry = AccountingJournalEntry::query()
            ->where('source_key', 'pos-sale:'.$sale->id)
            ->where('source_type', PosSale::class)->where('source_id', $sale->id)
            ->where('status', 'POSTED')->whereNull('reversal_of_id')
            ->with('lines.account')->lockForUpdate()->first();

        if (! $entry) {
            throw ValidationException::withMessages(['sale' => 'Refund requires the original posted, unreversed POS sale journal.']);
        }

        $tender = match ($sale->payment_method) {
            'CASH' => '1010', 'UPI' => '1030', 'CARD' => '1040', default => null,
        };
        $expected = [
            $tender => $this->cents($sale->total_amount),
            '4010' => -$this->cents($sale->subtotal),
            '5030' => $this->cents($sale->discount_amount),
            '5010' => $this->cents($sale->cogs_amount),
            '1200' => -$this->cents($sale->cogs_amount),
        ];
        foreach ($entry->lines as $line) {
            $code = $line->account->code;
            $expected[$code] = ($expected[$code] ?? 0) - $this->cents($line->debit) + $this->cents($line->credit);
        }
        if ($tender === null || array_filter($expected) !== []) {
            throw ValidationException::withMessages(['sale' => 'The original POS journal does not match the sale amounts and accounts.']);
        }
    }

    public function reverse(AccountingJournalEntry $entry, array $data, User $user): AccountingJournalEntry
    {
        return $this->reverseEntry($entry, $data, $user);
    }

    public function reverseExpense(Expense $expense, array $data, User $user): AccountingJournalEntry
    {
        $entry = AccountingJournalEntry::query()->whereKey($expense->journal_entry_id)
            ->where('source_type', Expense::class)->where('source_id', $expense->id)
            ->where('source_key', 'expense:'.$expense->id)->first();
        if (! $entry) {
            throw ValidationException::withMessages(['expense' => 'The original expense journal is unavailable.']);
        }
        return $this->reverseEntry($entry, $data, $user, $expense);
    }

    private function reverseEntry(AccountingJournalEntry $entry, array $data, User $user, ?Expense $expense = null): AccountingJournalEntry
    {
        return DB::transaction(function () use ($entry, $data, $user, $expense): AccountingJournalEntry {
            $locked = AccountingJournalEntry::query()->with('lines')->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'POSTED' || $locked->reversal_of_id || $locked->source_type === AccountingJournalEntry::class) {
                throw ValidationException::withMessages(['journal' => 'This journal is already reversed or is not eligible for reversal.']);
            }
            if (($locked->source_type !== null || $locked->source_id !== null)
                && ($expense === null || $locked->source_type !== Expense::class
                    || (int) $locked->source_id !== $expense->id || $locked->source_key !== 'expense:'.$expense->id)) {
                throw ValidationException::withMessages(['journal' => 'Source-linked journals require a reversal through their originating workflow.']);
            }
            $reversal = $this->post([
                'entry_date' => $data['reversal_date'], 'source_type' => AccountingJournalEntry::class, 'source_id' => $locked->id,
                'source_key' => 'reversal:'.$locked->id, 'narration' => 'Reversal of '.$locked->entry_number.': '.trim($data['reason']),
                'lines' => $locked->lines->map(fn ($line) => ['account_code' => $line->account->code, 'debit' => (string) $line->credit, 'credit' => (string) $line->debit])->all(),
            ], $user, true);
            $locked->status = 'REVERSED'; $locked->reversal_of_id = $reversal->id; $locked->save();
            return $reversal;
        }, 3);
    }

    public function profitAndLossTotals(): object
    {
        $totals = DB::table('accounting_journal_lines as l')
            ->join('accounting_journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')
            ->whereIn('e.status', ['POSTED', 'REVERSED'])
            ->selectRaw("COALESCE(SUM(CASE WHEN a.classification = 'INCOME' OR a.code = '5030' THEN l.credit - l.debit ELSE 0 END), 0) AS revenue,
                COALESCE(SUM(CASE WHEN a.code = '5010' THEN l.debit - l.credit ELSE 0 END), 0) AS cogs,
                COALESCE(SUM(CASE WHEN a.classification = 'EXPENSE' AND a.code NOT IN ('5010', '5030') THEN l.debit - l.credit ELSE 0 END), 0) AS operating_expenses,
                COALESCE(SUM(CASE WHEN a.code = '1010' THEN l.debit - l.credit ELSE 0 END), 0) AS cash,
                COALESCE(SUM(CASE WHEN a.code = '1020' THEN l.debit - l.credit ELSE 0 END), 0) AS bank,
                COALESCE(SUM(CASE WHEN a.code = '1030' THEN l.debit - l.credit ELSE 0 END), 0) AS upi")
            ->first();
        $totals->gross_profit = bcsub((string) $totals->revenue, (string) $totals->cogs, 2);
        $totals->net_profit = bcsub($totals->gross_profit, (string) $totals->operating_expenses, 2);
        $totals->liquidity = bcadd(bcadd((string) $totals->cash, (string) $totals->bank, 2), (string) $totals->upi, 2);
        return $totals;
    }

    public function requireRecognizedGrn(GrnReceipt $receipt): void
    {
        $baseKey = 'grn:'.$receipt->id;
        $entries = AccountingJournalEntry::query()
            ->where('source_type', GrnReceipt::class)->where('source_id', $receipt->id)
            ->where(function (Builder $query) use ($baseKey, $receipt) {
                $query->where('source_key', $baseKey)->orWhere('source_key', 'like', 'grn-excess:'.$receipt->id.':%');
            })->where('status', 'POSTED')->whereNull('reversal_of_id')
            ->with('lines.account')->orderBy('id')->lockForUpdate()->get();
        $base = bcmul((string) $receipt->stocked_pcs, (string) $receipt->unit_rate_snapshot, 2);
        $baseRecognized = 0;
        $recognized = 0;
        foreach ($entries as $entry) {
            $net = ['1200' => 0, '2010' => 0];
            foreach ($entry->lines as $line) {
                $code = $line->account->code;
                $net[$code] = ($net[$code] ?? 0) + $this->cents($line->debit) - $this->cents($line->credit);
            }
            if (count($net) !== 2 || $net['1200'] <= 0 || $net['1200'] !== -$net['2010']) continue;
            $recognized += $net['1200'];
            if ($entry->source_key === $baseKey) $baseRecognized = $net['1200'];
        }
        if ($receipt->status !== GrnStatus::Posted || $baseRecognized <= 0 || $baseRecognized !== $this->cents($base)
            || $recognized !== $this->cents($receipt->accepted_value)) {
            throw ValidationException::withMessages(['inventory' => 'Inventory requires a reconciled GRN with posted, unreversed inventory recognition.']);
        }
    }

    public function recognizedStockLayerCost(?int $batchId): string
    {
        $batch = $batchId === null ? null : FreezingBatch::query()->find($batchId);
        $liquid = $batch ? LiquidStockBatch::query()->find($batch->liquid_stock_batch_id) : null;
        $receipt = $liquid?->grn_receipt_id ? GrnReceipt::query()->whereKey($liquid->grn_receipt_id)->lockForUpdate()->first() : null;
        if (! $receipt || bccomp((string) $batch->unit_cost, '0', 4) <= 0
            || bccomp((string) $batch->unit_cost, (string) $receipt->unit_rate_snapshot, 4) !== 0) {
            throw ValidationException::withMessages(['inventory' => 'Stock layer has no authoritative recognized acquisition cost.']);
        }
        $this->requireRecognizedGrn($receipt);
        return (string) $batch->unit_cost;
    }

    public function amountForUnits(mixed $unitAmount, int $quantity): string
    {
        $text = trim((string) $unitAmount);
        if (! preg_match('/^(\d+)(?:\.(\d{1,4}))?$/', $text, $m) || $quantity < 0) {
            throw ValidationException::withMessages(['amount' => 'Historical cost must be a non-negative fixed-precision amount.']);
        }
        $micros = ((int) $m[1] * 10000) + (int) str_pad($m[2] ?? '', 4, '0');
        return $this->money(intdiv(($micros * $quantity) + 50, 100));
    }

    public function addAmounts(array $amounts): string
    {
        return $this->money(array_sum(array_map(fn ($amount) => $this->cents($amount), $amounts)));
    }

    public function payload(array $filters = []): array
    {
        $accounts = AccountingAccount::query()->where('is_active', true)->orderBy('code')->get();
        $reportableStatuses = ['POSTED', 'REVERSED'];
        $journals = AccountingJournalEntry::query()->with(['lines.account'])->whereIn('status', $reportableStatuses)
            ->when($filters['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('entry_date', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $q, $date) => $q->whereDate('entry_date', '<=', $date))
            ->when($filters['account_id'] ?? null, fn (Builder $q, $id) => $q->whereHas('lines', fn (Builder $l) => $l->where('account_id', $id)))
            ->latest('entry_date')->latest('id')->limit(100)->get();
        $reportableLines = DB::table('accounting_journal_lines as l')
            ->join('accounting_journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->whereIn('e.status', $reportableStatuses)
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->whereDate('e.entry_date', '>=', $date))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->whereDate('e.entry_date', '<=', $date));
        $totals = (clone $reportableLines)
            ->selectRaw('COALESCE(SUM(l.debit),0) debit, COALESCE(SUM(l.credit),0) credit')->first();
        $balances = $reportableLines
            ->selectRaw('l.account_id, SUM(l.debit) - SUM(l.credit) AS balance')
            ->groupBy('l.account_id')->pluck('balance', 'account_id');
        return [
            'accounts' => $accounts->map(fn ($a) => ['id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'classification' => $a->classification, 'normal_balance' => $a->normal_balance, 'balance' => (string) ($balances[$a->id] ?? '0.00')])->values(),
            'journals' => $journals->map(fn ($e) => ['id' => $e->id, 'entry_number' => $e->entry_number, 'entry_date' => $e->entry_date->format('Y-m-d'), 'source_type' => class_basename((string) $e->source_type), 'narration' => $e->narration, 'status' => $e->status, 'can_reverse' => $e->status === 'POSTED' && ! $e->reversal_of_id && $e->source_type === null && $e->source_id === null, 'lines' => $e->lines->map(fn ($l) => ['account' => $l->account->code.' — '.$l->account->name, 'debit' => (string) $l->debit, 'credit' => (string) $l->credit])]),
            'totals' => ['debit' => (string) $totals->debit, 'credit' => (string) $totals->credit],
            'reconciliation' => $this->reconciliation(),
        ];
    }

    protected function reconciliation(): array
    {
        return [
            'eligible' => [
                'grn' => DB::table('grn_receipts')->where('status', 'posted')->count(),
                'pos_sales' => DB::table('pos_sales')->where('status', 'completed')->count(),
                'pos_refunds' => DB::table('pos_sale_returns')->where('status', 'completed')->count(),
                'cart_sales' => DB::table('cart_sales')->count(), 'franchise_sales' => DB::table('franchise_sales')->count(),
                'franchise_settlements' => DB::table('franchise_settlements')->count(),
            ],
            'blockers' => [
                'Historical transactions are not auto-posted.',
                'Opening balances require owner approval and source documents.',
                'Franchise turnover, stock-cost ownership, cart settlement reconciliation, and supplier payment timing require approved accounting policy.',
            ],
        ];
    }

    private function cents(mixed $value): int
    {
        $text = trim((string) $value);
        if (! preg_match('/^-?(\d+)(?:\.(\d{1,2}))?$/', $text, $m)) throw ValidationException::withMessages(['lines' => 'Accounting amounts must be fixed-precision decimal values.']);
        $sign = str_starts_with($text, '-') ? -1 : 1;
        if ($sign < 0) throw ValidationException::withMessages(['lines' => 'Accounting amounts cannot be negative.']);
        $cents = ltrim($m[1].str_pad($m[2] ?? '', 2, '0'), '0');
        $limit = (string) PHP_INT_MAX;
        if (strlen($cents) > strlen($limit) || (strlen($cents) === strlen($limit) && strcmp($cents, $limit) > 0)) {
            throw ValidationException::withMessages(['lines' => 'Accounting amount exceeds the supported range.']);
        }
        return (int) $cents;
    }

    private function money(int $cents): string { return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT); }
}
