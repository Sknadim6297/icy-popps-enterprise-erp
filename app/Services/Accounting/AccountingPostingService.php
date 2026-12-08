<?php

namespace App\Services\Accounting;

use App\Models\AccountingAccount;
use App\Models\AccountingJournalEntry;
use App\Models\AccountingJournalLine;
use App\Models\FranchiseSettlement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountingPostingService
{
    public function post(array $data, User $user, bool $allowSameAccount = false): AccountingJournalEntry
    {
        try {
            return DB::transaction(function () use ($data, $user): AccountingJournalEntry {
            $sourceKey = trim((string) $data['source_key']);
            $existing = AccountingJournalEntry::query()->where('source_key', $sourceKey)->lockForUpdate()->first();
            if ($existing) return $existing->load('lines.account');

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
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = AccountingJournalEntry::query()->where('source_key', $data['source_key'])->first();
            if ($existing) return $existing->load('lines.account');
            throw $exception;
        }
    }

    public function postFranchiseSettlement(FranchiseSettlement $settlement, User $user): AccountingJournalEntry
    {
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

    public function reverse(AccountingJournalEntry $entry, array $data, User $user): AccountingJournalEntry
    {
        return DB::transaction(function () use ($entry, $user): AccountingJournalEntry {
            $locked = AccountingJournalEntry::query()->with('lines')->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'POSTED' || $locked->reversal_of_id || $locked->source_type === AccountingJournalEntry::class) {
                throw ValidationException::withMessages(['journal' => 'This journal is already reversed or is not eligible for reversal.']);
            }
            $reversal = $this->post([
                'entry_date' => $data['reversal_date'], 'source_type' => AccountingJournalEntry::class, 'source_id' => $locked->id,
                'source_key' => 'reversal:'.$locked->id, 'narration' => 'Reversal of '.$locked->entry_number,
                'lines' => $locked->lines->map(fn ($line) => ['account_code' => $line->account->code, 'debit' => (string) $line->credit, 'credit' => (string) $line->debit])->all(),
            ], $user, true);
            $reversal->narration = 'Reversal of '.$locked->entry_number.': '.trim($data['reason']);
            $reversal->save();
            $locked->status = 'REVERSED'; $locked->reversal_of_id = $reversal->id; $locked->save();
            return $reversal;
        });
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
        $base = AccountingJournalEntry::query()->with(['lines.account'])->where('status', 'POSTED')
            ->when($filters['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('entry_date', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $q, $date) => $q->whereDate('entry_date', '<=', $date))
            ->when($filters['account_id'] ?? null, fn (Builder $q, $id) => $q->whereHas('lines', fn (Builder $l) => $l->where('account_id', $id)))
            ->latest('entry_date')->latest('id');
        $journals = (clone $base)->whereIn('status', ['POSTED', 'REVERSED'])->limit(100)->get();
        $totals = DB::table('accounting_journal_lines as l')->join('accounting_journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->where('e.status', 'POSTED')
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->whereDate('e.entry_date', '>=', $date))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->whereDate('e.entry_date', '<=', $date))
            ->selectRaw('COALESCE(SUM(l.debit),0) debit, COALESCE(SUM(l.credit),0) credit')->first();
        $balances = DB::table('accounting_journal_lines as l')->join('accounting_journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->where('e.status', 'POSTED')
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->whereDate('e.entry_date', '>=', $date))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->whereDate('e.entry_date', '<=', $date))
            ->selectRaw('l.account_id, SUM(l.debit) - SUM(l.credit) AS balance')
            ->groupBy('l.account_id')->pluck('balance', 'account_id');
        return [
            'accounts' => $accounts->map(fn ($a) => ['id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'classification' => $a->classification, 'normal_balance' => $a->normal_balance, 'balance' => (string) ($balances[$a->id] ?? '0.00')])->values(),
            'journals' => $journals->map(fn ($e) => ['id' => $e->id, 'entry_number' => $e->entry_number, 'entry_date' => $e->entry_date->format('Y-m-d'), 'source_type' => class_basename((string) $e->source_type), 'narration' => $e->narration, 'status' => $e->status, 'can_reverse' => $e->status === 'POSTED' && ! $e->reversal_of_id && $e->source_type !== AccountingJournalEntry::class, 'lines' => $e->lines->map(fn ($l) => ['account' => $l->account->code.' — '.$l->account->name, 'debit' => (string) $l->debit, 'credit' => (string) $l->credit])]),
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
        return ((int) $m[1] * 100) + (int) str_pad($m[2] ?? '', 2, '0');
    }

    private function money(int $cents): string { return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT); }
}
