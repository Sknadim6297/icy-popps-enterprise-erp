<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\AccountingJournalEntry;
use App\Services\Accounting\AccountingPostingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class AccountingController extends Controller
{
    public function __construct(protected AccountingPostingService $accounting) {}

    public function payload(Request $request): JsonResponse
    {
        $this->authorizeAccounting($request, 'view');
        return response()->json($this->accounting->payload($request->only(['from', 'to', 'account_id'])));
    }

    public function profitAndLoss(Request $request): JsonResponse
    {
        $this->authorizeAccounting($request, 'view');
        return response()->json($this->accounting->profitAndLossTotals());
    }

    public function post(Request $request): JsonResponse
    {
        $this->authorizeAccounting($request, 'post');
        $data = $request->validate([
            'entry_date' => ['required', 'date'], 'source_key' => ['required', 'string', 'max:180'],
            'narration' => ['required', 'string', 'max:500'], 'lines' => ['required', 'array', 'min:2'],
            'lines.*' => ['array:account_code,debit,credit,description'],
            'lines.*.account_code' => ['required', 'string', 'max:20'], 'lines.*.debit' => ['required', 'decimal:0,2'],
            'lines.*.credit' => ['required', 'decimal:0,2'], 'lines.*.description' => ['nullable', 'string', 'max:255'],
        ]);
        if (! preg_match('/\A[\x20-\x39\x3B-\x7E]+\z/', $data['source_key'])) {
            throw ValidationException::withMessages(['source_key' => 'Use printable ASCII characters without colons for manual journal keys.']);
        }
        return response()->json(['message' => 'Journal posted.', 'journal' => $this->accounting->post($data, $request->user())], 201);
    }

    public function reverse(Request $request, AccountingJournalEntry $journal): JsonResponse
    {
        $this->authorizeAccounting($request, 'reverse');
        $data = $request->validate([
            'reversal_date' => ['required', 'date'], 'reason' => ['required', 'string', 'max:500'],
        ]);
        return response()->json(['message' => 'Reversal posted.', 'journal' => $this->accounting->reverse($journal, $data, $request->user())]);
    }

    public function reversePage(Request $request): RedirectResponse
    {
        $this->authorizeAccounting($request, 'reverse');
        return redirect()->route('erp.module', ['slug' => 'accounts'])
            ->with('warning', 'Use the Accounts reversal dialog to submit an authorized POST request.');
    }

    private function authorizeAccounting(Request $request, string $ability): void
    {
        abort_unless($request->user()->hasRole('business-owner') || $request->user()->hasPermission('accounting.'.$ability), 403);
    }
}
