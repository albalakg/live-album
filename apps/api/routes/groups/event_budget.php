<?php

use App\Http\Controllers\EventBudgetController;
use Illuminate\Support\Facades\Route;

Route::group(['middleware' => 'auth:api'], function () {
    Route::get('{event_id}/budget', [EventBudgetController::class, 'index'])->whereNumber('event_id');
    Route::patch('{event_id}/budget', [EventBudgetController::class, 'update'])->whereNumber('event_id');

    Route::post('{event_id}/budget/reset', [EventBudgetController::class, 'reset'])->whereNumber('event_id');

    Route::post('{event_id}/budget/categories', [EventBudgetController::class, 'storeCategory'])->whereNumber('event_id');
    Route::patch('{event_id}/budget/categories/{category_id}', [EventBudgetController::class, 'updateCategory'])
        ->whereNumber('event_id')->whereNumber('category_id');
    Route::delete('{event_id}/budget/categories/{category_id}', [EventBudgetController::class, 'destroyCategory'])
        ->whereNumber('event_id')->whereNumber('category_id');

    Route::post('{event_id}/budget/expenses', [EventBudgetController::class, 'storeExpense'])->whereNumber('event_id');
    Route::patch('{event_id}/budget/expenses/{expense_id}', [EventBudgetController::class, 'updateExpense'])
        ->whereNumber('event_id')->whereNumber('expense_id');
    Route::delete('{event_id}/budget/expenses/{expense_id}', [EventBudgetController::class, 'destroyExpense'])
        ->whereNumber('event_id')->whereNumber('expense_id');

    Route::post('{event_id}/budget/expenses/{expense_id}/quotes', [EventBudgetController::class, 'storeQuote'])
        ->whereNumber('event_id')->whereNumber('expense_id');
    Route::patch('{event_id}/budget/expenses/{expense_id}/quotes/{quote_id}', [EventBudgetController::class, 'updateQuote'])
        ->whereNumber('event_id')->whereNumber('expense_id')->whereNumber('quote_id');
    Route::delete('{event_id}/budget/expenses/{expense_id}/quotes/{quote_id}', [EventBudgetController::class, 'destroyQuote'])
        ->whereNumber('event_id')->whereNumber('expense_id')->whereNumber('quote_id');
    Route::post('{event_id}/budget/expenses/{expense_id}/quotes/{quote_id}/pick', [EventBudgetController::class, 'pickQuote'])
        ->whereNumber('event_id')->whereNumber('expense_id')->whereNumber('quote_id');

    Route::post('{event_id}/budget/expenses/{expense_id}/payments/split', [EventBudgetController::class, 'splitPayments'])
        ->whereNumber('event_id')->whereNumber('expense_id');
    Route::post('{event_id}/budget/expenses/{expense_id}/payments', [EventBudgetController::class, 'storePayment'])
        ->whereNumber('event_id')->whereNumber('expense_id');
    Route::patch('{event_id}/budget/expenses/{expense_id}/payments/{payment_id}', [EventBudgetController::class, 'updatePayment'])
        ->whereNumber('event_id')->whereNumber('expense_id')->whereNumber('payment_id');
    Route::delete('{event_id}/budget/expenses/{expense_id}/payments/{payment_id}', [EventBudgetController::class, 'destroyPayment'])
        ->whereNumber('event_id')->whereNumber('expense_id')->whereNumber('payment_id');
    Route::post('{event_id}/budget/expenses/{expense_id}/payments/{payment_id}/paid', [EventBudgetController::class, 'markPaid'])
        ->whereNumber('event_id')->whereNumber('expense_id')->whereNumber('payment_id');
    Route::post('{event_id}/budget/expenses/{expense_id}/payments/{payment_id}/unpaid', [EventBudgetController::class, 'markUnpaid'])
        ->whereNumber('event_id')->whereNumber('expense_id')->whereNumber('payment_id');

    Route::post('{event_id}/budget/gifts', [EventBudgetController::class, 'storeGift'])->whereNumber('event_id');
    Route::patch('{event_id}/budget/gifts/{gift_id}', [EventBudgetController::class, 'updateGift'])
        ->whereNumber('event_id')->whereNumber('gift_id');
    Route::delete('{event_id}/budget/gifts/{gift_id}', [EventBudgetController::class, 'destroyGift'])
        ->whereNumber('event_id')->whereNumber('gift_id');

    Route::put('{event_id}/budget/group-avgs/{group_id}', [EventBudgetController::class, 'upsertGroupAvg'])
        ->whereNumber('event_id')->whereNumber('group_id');

    Route::get('{event_id}/budget/templates', [EventBudgetController::class, 'templates'])->whereNumber('event_id');
    Route::post('{event_id}/budget/apply-template', [EventBudgetController::class, 'applyTemplate'])->whereNumber('event_id');
});
