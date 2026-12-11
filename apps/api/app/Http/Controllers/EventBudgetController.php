<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SeatingResponses;
use App\Http\Requests\SaveBudgetExpenseRequest;
use App\Http\Requests\SaveBudgetPaymentRequest;
use App\Services\Budget\BudgetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EventBudgetController extends Controller
{
    use SeatingResponses;

    private function service(): BudgetService
    {
        return new BudgetService();
    }

    public function index(int $event_id)
    {
        return $this->respond('Budget fetched', fn () => $this->service()->state($event_id, Auth::id()));
    }

    public function update(int $event_id, Request $request)
    {
        $data = $request->validate([
            'total' => 'nullable|integer|min:0',
            'guaranteed' => 'nullable|integer|min:0',
            'min_billed' => 'nullable|integer|min:0',
            'reserve_pct' => 'nullable|integer|min:0|max:100',
            'template_key' => 'nullable|string|max:32',
            'currency' => 'nullable|string|size:3',
            'forecast' => 'nullable|array',
            'forecast.guests' => 'nullable|integer|min:0',
            'forecast.avg_gift' => 'nullable|integer|min:0',
            'forecast.participation_pct' => 'nullable|numeric|min:0|max:100',
            'forecast.preset' => 'nullable|string|max:32',
        ]);

        return $this->respond('Budget updated', fn () => $this->service()->updateBudget($event_id, Auth::id(), $data));
    }

    public function reset(int $event_id)
    {
        return $this->respond('Budget reset', fn () => $this->service()->resetBudget($event_id, Auth::id()));
    }

    public function storeCategory(int $event_id, Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'color' => 'nullable|string|max:16',
            'sort' => 'nullable|integer|min:0',
        ]);

        return $this->respond('Category created', fn () => $this->service()->createCategory($event_id, Auth::id(), $data), 201);
    }

    public function updateCategory(int $event_id, int $category_id, Request $request)
    {
        $data = $request->validate([
            'name' => 'sometimes|string|max:120',
            'color' => 'nullable|string|max:16',
            'sort' => 'nullable|integer|min:0',
        ]);

        return $this->respond(
            'Category updated',
            fn () => $this->service()->updateCategory($event_id, Auth::id(), $category_id, $data)
        );
    }

    public function destroyCategory(int $event_id, int $category_id)
    {
        return $this->respond(
            'Category deleted',
            fn () => $this->service()->deleteCategory($event_id, Auth::id(), $category_id)
        );
    }

    public function storeExpense(int $event_id, SaveBudgetExpenseRequest $request)
    {
        $data = $request->validated();
        if (empty($data['title'])) {
            return response()->json(['message' => 'Title required', 'status' => false], 422);
        }

        return $this->respond(
            'Expense created',
            fn () => $this->service()->createExpense($event_id, Auth::id(), $data),
            201
        );
    }

    public function updateExpense(int $event_id, int $expense_id, SaveBudgetExpenseRequest $request)
    {
        return $this->respond(
            'Expense updated',
            fn () => $this->service()->updateExpense($event_id, Auth::id(), $expense_id, $request->validated())
        );
    }

    public function destroyExpense(int $event_id, int $expense_id)
    {
        return $this->respond(
            'Expense deleted',
            fn () => $this->service()->deleteExpense($event_id, Auth::id(), $expense_id)
        );
    }

    public function storeQuote(int $event_id, int $expense_id, Request $request)
    {
        $data = $request->validate([
            'vendor_name' => 'required|string|max:160',
            'amount' => 'required|integer|min:0',
            'includes' => 'nullable|string',
            'picked' => 'nullable|boolean',
            'sort' => 'nullable|integer|min:0',
        ]);

        return $this->respond(
            'Quote created',
            fn () => $this->service()->createQuote($event_id, Auth::id(), $expense_id, $data),
            201
        );
    }

    public function updateQuote(int $event_id, int $expense_id, int $quote_id, Request $request)
    {
        $data = $request->validate([
            'vendor_name' => 'sometimes|string|max:160',
            'amount' => 'sometimes|integer|min:0',
            'includes' => 'nullable|string',
            'picked' => 'nullable|boolean',
            'sort' => 'nullable|integer|min:0',
        ]);

        return $this->respond(
            'Quote updated',
            fn () => $this->service()->updateQuote($event_id, Auth::id(), $expense_id, $quote_id, $data)
        );
    }

    public function destroyQuote(int $event_id, int $expense_id, int $quote_id)
    {
        return $this->respond(
            'Quote deleted',
            fn () => $this->service()->deleteQuote($event_id, Auth::id(), $expense_id, $quote_id)
        );
    }

    public function pickQuote(int $event_id, int $expense_id, int $quote_id)
    {
        return $this->respond(
            'Quote picked',
            fn () => $this->service()->pickQuote($event_id, Auth::id(), $expense_id, $quote_id)
        );
    }

    public function storePayment(int $event_id, int $expense_id, SaveBudgetPaymentRequest $request)
    {
        $data = $request->validated();
        if (!isset($data['amount'])) {
            return response()->json(['message' => 'Amount required', 'status' => false], 422);
        }

        return $this->respond(
            'Payment created',
            fn () => $this->service()->createPayment($event_id, Auth::id(), $expense_id, $data),
            201
        );
    }

    public function updatePayment(int $event_id, int $expense_id, int $payment_id, SaveBudgetPaymentRequest $request)
    {
        return $this->respond(
            'Payment updated',
            fn () => $this->service()->updatePayment($event_id, Auth::id(), $expense_id, $payment_id, $request->validated())
        );
    }

    public function destroyPayment(int $event_id, int $expense_id, int $payment_id)
    {
        return $this->respond(
            'Payment deleted',
            fn () => $this->service()->deletePayment($event_id, Auth::id(), $expense_id, $payment_id)
        );
    }

    public function markPaid(int $event_id, int $expense_id, int $payment_id, Request $request)
    {
        return $this->respond(
            'Payment marked paid',
            fn () => $this->service()->markPaymentPaid(
                $event_id,
                Auth::id(),
                $expense_id,
                $payment_id,
                $request->input('paid_at')
            )
        );
    }

    public function markUnpaid(int $event_id, int $expense_id, int $payment_id)
    {
        return $this->respond(
            'Payment marked unpaid',
            fn () => $this->service()->markPaymentUnpaid($event_id, Auth::id(), $expense_id, $payment_id)
        );
    }

    public function splitPayments(int $event_id, int $expense_id, Request $request)
    {
        return $this->respond(
            'Payments split',
            fn () => $this->service()->splitPayments(
                $event_id,
                Auth::id(),
                $expense_id,
                $request->input('base_due')
            )
        );
    }

    public function storeGift(int $event_id, Request $request)
    {
        $data = $request->validate([
            'event_guest_id' => 'required|integer',
            'kind' => 'nullable|string|max:32',
            'status' => 'nullable|in:received,check_pending,expected,none',
            'amount' => 'nullable|integer|min:0',
            'date' => 'nullable|date',
            'note' => 'nullable|string',
        ]);

        return $this->respond(
            'Gift created',
            fn () => $this->service()->createGift($event_id, Auth::id(), $data),
            201
        );
    }

    public function updateGift(int $event_id, int $gift_id, Request $request)
    {
        $data = $request->validate([
            'event_guest_id' => 'sometimes|integer',
            'kind' => 'nullable|string|max:32',
            'status' => 'nullable|in:received,check_pending,expected,none',
            'amount' => 'nullable|integer|min:0',
            'date' => 'nullable|date',
            'note' => 'nullable|string',
        ]);

        return $this->respond(
            'Gift updated',
            fn () => $this->service()->updateGift($event_id, Auth::id(), $gift_id, $data)
        );
    }

    public function destroyGift(int $event_id, int $gift_id)
    {
        return $this->respond(
            'Gift deleted',
            fn () => $this->service()->deleteGift($event_id, Auth::id(), $gift_id)
        );
    }

    public function upsertGroupAvg(int $event_id, int $group_id, Request $request)
    {
        $data = $request->validate([
            'avg_per_couple' => 'required|integer|min:0',
        ]);

        return $this->respond(
            'Group average saved',
            fn () => $this->service()->upsertGroupAvg(
                $event_id,
                Auth::id(),
                $group_id,
                (int) $data['avg_per_couple']
            )
        );
    }

    public function templates(int $event_id)
    {
        return $this->respond(
            'Templates fetched',
            fn () => $this->service()->templatesCatalog($event_id, Auth::id())
        );
    }

    public function applyTemplate(int $event_id, Request $request)
    {
        $data = $request->validate([
            'type' => 'nullable|string|max:32',
            'tier' => 'nullable|in:low,mid,high',
            'region' => 'nullable|string|max:32',
            'guests' => 'nullable|integer|min:1',
            'overrides' => 'nullable|array',
        ]);

        return $this->respond(
            'Template applied',
            fn () => $this->service()->applyTemplate($event_id, Auth::id(), $data)
        );
    }
}
