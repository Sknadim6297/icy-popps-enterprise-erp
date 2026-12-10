<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\User;
use App\Services\Accounting\ExpenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpenseController extends Controller
{
    private const ASSET_RULE = 'regex:/\A(?:cart|freezer):[1-9][0-9]{0,17}\z/';

    public function __construct(private ExpenseService $expenses) {}

    public function payload(Request $request): JsonResponse
    {
        $user = $this->authorizeExpense($request, 'view');
        $data = $request->validate([
            'category_id' => ['nullable', 'integer', 'min:1'], 'branch_id' => ['nullable', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', 'min:1'], 'asset' => ['nullable', 'string', self::ASSET_RULE],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => $request->filled('from') ? ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'] : ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        return response()->json($this->expenses->payload($data, $user) + [
            'can_post' => $user->hasPermission('expense.post'),
            'can_reverse' => $user->hasPermission('expense.reverse'),
        ]);
    }

    public function post(Request $request): JsonResponse
    {
        $user = $this->authorizeExpense($request, 'post');
        $data = $request->validate([
            'request_key' => ['required', 'uuid'], 'category_id' => ['required', 'integer', 'min:1'],
            'branch_id' => ['required', 'integer', 'min:1'], 'department_id' => ['required', 'integer', 'min:1'],
            'asset' => ['nullable', 'string', self::ASSET_RULE], 'expense_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'string', 'regex:/\A[0-9]{1,12}(?:\.[0-9]{1,2})?\z/'],
            'payment_account_id' => ['required', 'integer', 'min:1'],
            'bill_reference' => ['nullable', 'string', 'max:120'], 'narration' => ['required', 'string', 'max:450'],
        ]);
        $expense = $this->expenses->post($data, $user);
        return response()->json(['voucher_number' => $expense->voucher_number, 'id' => $expense->id]);
    }

    public function reverse(Request $request, Expense $expense): JsonResponse
    {
        $user = $this->authorizeExpense($request, 'reverse');
        $data = $request->validate([
            'reversal_date' => ['required', 'date_format:Y-m-d'], 'reason' => ['required', 'string', 'max:440'],
        ]);
        $expense = $this->expenses->reverse($expense, $data, $user);
        return response()->json(['voucher_number' => $expense->voucher_number, 'id' => $expense->id]);
    }

    private function authorizeExpense(Request $request, string $ability): User
    {
        $user = $request->user();
        abort_unless($user?->is_active && $user->hasPermission('expense.view') && $user->hasPermission('expense.'.$ability), 403);
        return $user;
    }
}
