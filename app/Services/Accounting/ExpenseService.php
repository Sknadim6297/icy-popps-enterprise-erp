<?php

namespace App\Services\Accounting;

use App\Models\AccountingJournalEntry;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExpenseService
{
    public const PAYMENT_CODES = ['1010', '1020', '1030'];
    public const ASSET_TABLES = ['cart' => ['carts', 'vid'], 'freezer' => ['freezers', 'code']];

    public function __construct(private AccountingPostingService $accounting, private AuditLogger $audit) {}

    private function branches(User $user): Builder
    {
        $branches = Branch::query();
        if (! $user->hasRole('business-owner') && ! $user->hasRole('operations-manager')
            && ($user->branches()->exists() || $user->warehouses()->exists())) {
            $branches->where(function (Builder $q) use ($user) {
                $q->whereIn('branches.id', $user->branches()->select('branches.id'))
                    ->orWhereIn('branches.id', $user->warehouses()->select('warehouses.branch_id'));
            });
        }
        return $branches;
    }

    public function payload(array $filters, User $user): array
    {
        $branches = $this->branches($user);
        $ledger = DB::table('expenses as e')->whereIn('e.branch_id', (clone $branches)->select('branches.id'));
        $historicalAssets = (clone $ledger)->whereNotNull('e.asset_type')->orderBy('e.asset_label')
            ->distinct()->get(['e.asset_type', 'e.asset_id', 'e.asset_label']);
        foreach (['category_id', 'branch_id', 'department_id'] as $field) {
            if (isset($filters[$field])) $ledger->where('e.'.$field, $filters[$field]);
        }
        if (isset($filters['asset'])) {
            [$type, $id] = explode(':', $filters['asset'], 2);
            $ledger->where('e.asset_type', $type)->where('e.asset_id', $id);
        }
        if (isset($filters['from'])) $ledger->where('e.expense_date', '>=', $filters['from']);
        if (isset($filters['to'])) $ledger->where('e.expense_date', '<=', $filters['to']);

        $totals = (clone $ledger)->selectRaw('COUNT(*) AS count, COALESCE(SUM(CASE WHEN e.reversal_journal_id IS NULL THEN e.amount ELSE 0 END), 0) AS amount')->first();
        $page = $ledger->join('expense_categories as c', 'c.id', '=', 'e.category_id')
            ->join('branches as b', 'b.id', '=', 'e.branch_id')
            ->join('departments as d', 'd.id', '=', 'e.department_id')
            ->join('accounting_accounts as a', 'a.id', '=', 'e.payment_account_id')
            ->join('users as u', 'u.id', '=', 'e.created_by')
            ->leftJoin('accounting_journal_entries as r', 'r.id', '=', 'e.reversal_journal_id')
            ->orderByDesc('e.expense_date')->orderByDesc('e.id')
            ->paginate(25, [
                'e.id', 'e.voucher_number', 'e.expense_date', 'e.amount', 'e.asset_label',
                'e.bill_reference', 'e.narration', 'u.name as creator', 'b.name as branch', 'd.name as department',
                'c.name as category', 'a.name as payment_account', 'e.reversal_journal_id',
                'r.entry_date as reversal_date', 'r.narration as reversal_note',
            ], 'page', $filters['page'] ?? 1);

        $assets = [];
        foreach (self::ASSET_TABLES as $type => [$table, $tag]) {
            $rows = DB::table($table.' as a')->join('warehouses as w', 'w.id', '=', 'a.warehouse_id')
                ->where('a.is_active', true)->where('w.is_active', true)
                ->whereIn('w.branch_id', (clone $branches)->where('branches.is_active', true)->select('branches.id'))
                ->orderBy('a.'.$tag)->get(['a.id', 'a.'.$tag.' as tag', 'w.branch_id', 'w.id as warehouse_id']);
            foreach ($rows as $row) {
                if (! $user->canAccessWarehouse((int) $row->warehouse_id)) continue;
                $assets[] = ['id' => $type.':'.$row->id, 'name' => ucfirst($type).' · '.$row->tag, 'branch_id' => $row->branch_id];
            }
        }

        return [
            'ledger' => $page,
            'totals' => $totals,
            'categories' => DB::table('expense_categories')->orderBy('id')->get(['id', 'name', 'allows_manual_posting']),
            'departments' => DB::table('departments')->orderBy('name')->get(['id', 'name', 'is_active']),
            'branches' => $branches->orderBy('name')->get(['id', 'name', 'is_active']),
            'assets' => $assets,
            'filter_assets' => $historicalAssets->map(fn ($asset) => [
                'id' => $asset->asset_type.':'.$asset->asset_id, 'name' => $asset->asset_label,
            ])->unique('id')->values(),
            'payment_accounts' => DB::table('accounting_accounts')->where('is_active', true)
                ->whereIn('code', self::PAYMENT_CODES)->orderBy('code')->get(['id', 'name']),
        ];
    }

    public function post(array $data, User $user): Expense
    {
        $data['request_key'] = strtolower($data['request_key']);
        foreach (['category_id', 'branch_id', 'department_id', 'payment_account_id'] as $field) {
            $data[$field] = (int) $data[$field];
        }
        $data['asset'] = $data['asset'] ?? null;
        $data['bill_reference'] = $data['bill_reference'] ?? null;
        $data['amount'] = bcadd($data['amount'], '0', 2);
        if (bccomp($data['amount'], '0', 2) <= 0) {
            throw ValidationException::withMessages(['amount' => 'Expense amount must be positive.']);
        }
        ksort($data);
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        try {
            return DB::transaction(function () use ($data, $hash, $user) {
                $existing = Expense::query()->where('request_key', $data['request_key'])->first();
                if ($existing) return $this->replay($existing, $hash, $user);
                $branch = $this->branches($user)->whereKey($data['branch_id'])->where('is_active', true)->lockForUpdate()->first();
                if (! $branch) {
                    throw ValidationException::withMessages(['branch_id' => 'Select an active branch you can access.']);
                }
                $category = DB::table('expense_categories as c')->join('accounting_accounts as a', 'a.id', '=', 'c.account_id')
                    ->where('c.id', $data['category_id'])->where('a.is_active', true)->where('a.classification', 'EXPENSE')
                    ->first(['c.allows_manual_posting', 'a.code']);
                if (! $category || ! $category->allows_manual_posting) {
                    throw ValidationException::withMessages(['category_id' => 'This category is unavailable for manual expenses. Salary and incentives are reserved for payroll.']);
                }
                if (! DB::table('departments')->where('id', $data['department_id'])->where('is_active', true)->exists()) {
                    throw ValidationException::withMessages(['department_id' => 'Select an active department.']);
                }
                $payment = DB::table('accounting_accounts')->where('id', $data['payment_account_id'])
                    ->where('is_active', true)->whereIn('code', self::PAYMENT_CODES)->value('code');
                if (! $payment) {
                    throw ValidationException::withMessages(['payment_account_id' => 'Select an active Cash, Bank, or UPI account.']);
                }

                $assetType = $assetId = $assetLabel = null;
                if ($data['asset'] !== null) {
                    [$assetType, $assetId] = explode(':', $data['asset'], 2);
                    [$table, $tag] = self::ASSET_TABLES[$assetType];
                    $asset = DB::table($table.' as a')->join('warehouses as w', 'w.id', '=', 'a.warehouse_id')
                        ->where('a.id', $assetId)->where('w.branch_id', $branch->id)
                        ->where('w.is_active', true)->where('a.is_active', true)->lockForUpdate()->first(['a.'.$tag.' as tag', 'w.id as warehouse_id']);
                    if (! $asset || ! $user->canAccessWarehouse((int) $asset->warehouse_id)) {
                        throw ValidationException::withMessages(['asset' => 'Select an active asset you can access in the expense branch.']);
                    }
                    $assetLabel = ucfirst($assetType).' · '.$asset->tag;
                }
                $expense = Expense::query()->create([
                    ...array_diff_key($data, ['asset' => true]),
                    'voucher_number' => 'EXP-'.Str::ulid(), 'created_by' => $user->id, 'payload_hash' => $hash,
                    'asset_type' => $assetType, 'asset_id' => $assetId, 'asset_label' => $assetLabel,
                ]);
                $journal = $this->accounting->post([
                    'entry_date' => $data['expense_date'], 'source_type' => Expense::class, 'source_id' => $expense->id,
                    'source_key' => 'expense:'.$expense->id, 'narration' => $expense->voucher_number.': '.$expense->narration,
                    'lines' => [
                        ['account_code' => $category->code, 'debit' => $expense->amount, 'credit' => '0'],
                        ['account_code' => $payment, 'debit' => '0', 'credit' => $expense->amount],
                    ],
                ], $user);
                $expense->journal_entry_id = $journal->id;
                $expense->save();
                $this->audit->log('expense.post', 'Posted expense '.$expense->voucher_number, $expense, 'expense-cost');
                return $expense;
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            $existing = Expense::query()->where('request_key', $data['request_key'])->first();
            if (! $existing) throw $error;
            return $this->replay($existing, $hash, $user);
        }
    }

    private function replay(Expense $expense, string $hash, User $user): Expense
    {
        if ((int) $expense->created_by !== (int) $user->id || ! hash_equals($expense->payload_hash, $hash)
            || ! $expense->journal_entry_id || ! $this->branches($user)->whereKey($expense->branch_id)->exists()) {
            throw ValidationException::withMessages(['request_key' => 'This request key was used with a different expense.']);
        }
        return $expense;
    }

    public function reverse(Expense $expense, array $data, User $user): Expense
    {
        return DB::transaction(function () use ($expense, $data, $user) {
            $locked = Expense::query()->whereKey($expense->id)
                ->whereIn('branch_id', $this->branches($user)->select('branches.id'))->lockForUpdate()->firstOrFail();
            if ($data['reversal_date'] < $locked->expense_date->toDateString()) {
                throw ValidationException::withMessages(['reversal_date' => 'Reversal cannot precede the expense date.']);
            }
            if ($locked->reversal_journal_id) {
                $journal = AccountingJournalEntry::query()->findOrFail($locked->reversal_journal_id);
                $original = AccountingJournalEntry::query()->findOrFail($locked->journal_entry_id);
                if ((int) $journal->posted_by === (int) $user->id && $journal->entry_date->toDateString() === $data['reversal_date']
                    && $journal->narration === 'Reversal of '.$original->entry_number.': '.trim($data['reason'])) {
                    return $locked;
                }
                throw ValidationException::withMessages(['expense' => 'This expense has already been reversed.']);
            }
            $reversal = $this->accounting->reverseExpense($locked, $data, $user);
            $locked->reversal_journal_id = $reversal->id;
            $locked->save();
            $this->audit->log('expense.reverse', 'Reversed expense '.$locked->voucher_number, $locked, 'expense-cost');
            return $locked;
        }, 3);
    }
}
