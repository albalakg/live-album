<?php

namespace App\Services\Budget;

use App\Models\Event;
use App\Models\EventBudget;
use App\Models\EventBudgetCategory;
use App\Models\EventBudgetExpense;
use App\Models\EventBudgetGift;
use App\Models\EventBudgetGroupAvg;
use App\Models\EventBudgetPayment;
use App\Models\EventBudgetQuote;
use App\Models\EventGuest;
use App\Models\EventGuestGroup;
use App\Models\EventVendor;
use Illuminate\Support\Facades\DB;
use App\Services\Events\EventService;
use App\Services\Guests\GuestCrmService;
use App\Services\Users\UserService;
use Carbon\Carbon;
use InvalidArgumentException;

class BudgetService
{
    public function __construct(
        private ?EventService $eventService = null,
        private ?BudgetTemplateService $templates = null,
        private ?BudgetPaymentTaskSync $taskSync = null,
        private ?GuestCrmService $guests = null,
    ) {
        $this->eventService ??= new EventService(new UserService());
        $this->templates ??= new BudgetTemplateService();
        $this->taskSync ??= new BudgetPaymentTaskSync();
        $this->guests ??= new GuestCrmService();
    }

    public function assertAccess(int $eventId, int $userId): Event
    {
        return $this->eventService->assertEventAccess($eventId, $userId);
    }

    public function getOrCreateBudget(int $eventId): EventBudget
    {
        return EventBudget::firstOrCreate(
            ['event_id' => $eventId],
            ['total' => 0, 'currency' => 'ILS']
        );
    }

    public function state(int $eventId, int $userId): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $budget = $this->getOrCreateBudget($eventId);
        $budget->load([
            'categories',
            'expenses.payments',
            'expenses.quotes',
            'gifts.guest:id,full_name,group_id,party_size',
            'groupAvgs',
        ]);

        $guestList = EventGuest::where('event_id', $eventId)->get()->map(fn (EventGuest $g) => [
            'status' => (int) $g->status,
            'party_size' => (int) $g->party_size,
            'table_id' => null,
            'phone' => $g->phone,
        ]);
        $guestStats = $this->guests->stats($guestList);

        $groups = EventGuestGroup::where('event_id', $eventId)
            ->orderBy('sort_order')->orderBy('id')->get();
        $avgMap = $budget->groupAvgs->keyBy('event_guest_group_id');

        $expenses = $budget->expenses->map(fn (EventBudgetExpense $e) => $this->formatExpense($e))->values();
        $stats = $this->computeStats($budget, $expenses, $guestStats);

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'event_type' => $event->event_type,
                'starts_at' => $event->starts_at,
            ],
            'budget' => $this->formatBudget($budget),
            'categories' => $budget->categories->map(fn (EventBudgetCategory $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'color' => $c->color,
                'sort' => $c->sort,
            ])->values(),
            'expenses' => $expenses,
            'gifts' => $budget->gifts->map(fn (EventBudgetGift $g) => $this->formatGift($g))->values(),
            'group_avgs' => $groups->map(fn (EventGuestGroup $g) => [
                'event_guest_group_id' => $g->id,
                'name' => $g->name,
                'side' => $g->side,
                'color' => $g->color,
                'avg_per_couple' => (int) ($avgMap[$g->id]->avg_per_couple ?? 0),
            ])->values(),
            'guest_stats' => $guestStats,
            'stats' => $stats,
            'show_income' => $event->event_type !== 'corporate',
            'templates' => $this->templates->listCatalog(),
        ];
    }

    public function updateBudget(int $eventId, int $userId, array $data): array
    {
        $this->assertAccess($eventId, $userId);
        $budget = $this->getOrCreateBudget($eventId);

        foreach (['total', 'guaranteed', 'min_billed', 'reserve_pct', 'template_key', 'currency'] as $key) {
            if (array_key_exists($key, $data)) {
                $budget->{$key} = $data[$key];
            }
        }
        if (array_key_exists('forecast', $data) && is_array($data['forecast'])) {
            $budget->forecast = array_merge($budget->forecast ?? [], $data['forecast']);
        }
        $budget->save();

        return $this->state($eventId, $userId);
    }

    /**
     * "Start from scratch": clears the event's expenses (with their quotes and payments), categories and the
     * tasks created from payments, and resets the budget settings (total, applied template, reserve, venue
     * minimums, forecast) to their defaults. Gifts and group gift averages are income data, not template
     * items, so they are kept. Vendors linked to a deleted expense stay in "my vendors" and are only unlinked
     * (event_vendors.budget_expense_id -> null). Returns the fresh budget state.
     */
    public function resetBudget(int $eventId, int $userId): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $budget = $this->getOrCreateBudget($eventId);

        DB::transaction(function () use ($event, $budget, $userId) {
            $expenses = EventBudgetExpense::where('budget_id', $budget->id)->with('payments')->lockForUpdate()->get();
            $expenseIds = $expenses->pluck('id')->all();

            foreach ($expenses as $expense) {
                foreach ($expense->payments as $payment) {
                    $this->taskSync->destroyLinkedTask($event, $payment, $userId);
                }
            }

            if ($expenseIds) {
                EventVendor::where('event_id', $event->id)
                    ->whereIn('budget_expense_id', $expenseIds)
                    ->update(['budget_expense_id' => null]);
                EventBudgetQuote::whereIn('expense_id', $expenseIds)->delete();
                EventBudgetPayment::whereIn('expense_id', $expenseIds)->delete();
                EventBudgetExpense::where('budget_id', $budget->id)->whereIn('id', $expenseIds)->delete();
            }
            EventBudgetCategory::where('budget_id', $budget->id)->delete();

            $budget->forceFill([
                'total' => 0,
                'template_key' => null,
                'reserve_pct' => null,
                'guaranteed' => null,
                'min_billed' => null,
                'forecast' => null,
            ])->save();
        });

        return $this->state($eventId, $userId);
    }

    public function createCategory(int $eventId, int $userId, array $data): array
    {
        $this->assertAccess($eventId, $userId);
        $budget = $this->getOrCreateBudget($eventId);
        $sort = (int) ($data['sort'] ?? ($budget->categories()->max('sort') + 1));
        $cat = EventBudgetCategory::create([
            'budget_id' => $budget->id,
            'name' => mb_substr((string) ($data['name'] ?? 'קטגוריה'), 0, 120),
            'color' => (string) ($data['color'] ?? '#12100e'),
            'sort' => $sort,
        ]);

        return [
            'id' => $cat->id,
            'name' => $cat->name,
            'color' => $cat->color,
            'sort' => $cat->sort,
        ];
    }

    public function updateCategory(int $eventId, int $userId, int $categoryId, array $data): array
    {
        $cat = $this->findCategory($eventId, $userId, $categoryId);
        foreach (['name', 'color', 'sort'] as $key) {
            if (array_key_exists($key, $data)) {
                $cat->{$key} = $data[$key];
            }
        }
        $cat->save();

        return ['id' => $cat->id, 'name' => $cat->name, 'color' => $cat->color, 'sort' => $cat->sort];
    }

    public function deleteCategory(int $eventId, int $userId, int $categoryId): array
    {
        $cat = $this->findCategory($eventId, $userId, $categoryId);
        EventBudgetExpense::where('category_id', $cat->id)->update(['category_id' => null]);
        $cat->delete();

        return ['deleted' => true, 'id' => $categoryId];
    }

    public function createExpense(int $eventId, int $userId, array $data): array
    {
        $this->assertAccess($eventId, $userId);
        $budget = $this->getOrCreateBudget($eventId);
        $expense = EventBudgetExpense::create($this->expenseAttrs($budget->id, $data));

        return $this->formatExpense($expense->fresh(['payments', 'quotes']));
    }

    public function updateExpense(int $eventId, int $userId, int $expenseId, array $data): array
    {
        $expense = $this->findExpense($eventId, $userId, $expenseId);
        $attrs = $this->expenseAttrs($expense->budget_id, $data, true);
        $expense->fill($attrs);
        $expense->save();

        return $this->formatExpense($expense->fresh(['payments', 'quotes']));
    }

    public function deleteExpense(int $eventId, int $userId, int $expenseId): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $expense = $this->findExpense($eventId, $userId, $expenseId);
        foreach ($expense->payments as $payment) {
            $this->taskSync->destroyLinkedTask($event, $payment, $userId);
        }
        $expense->quotes()->delete();
        $expense->payments()->delete();
        $expense->delete();

        return ['deleted' => true, 'id' => $expenseId];
    }

    public function createQuote(int $eventId, int $userId, int $expenseId, array $data): array
    {
        $expense = $this->findExpense($eventId, $userId, $expenseId);
        $quote = EventBudgetQuote::create([
            'expense_id' => $expense->id,
            'vendor_name' => mb_substr((string) ($data['vendor_name'] ?? ''), 0, 160),
            'amount' => (int) ($data['amount'] ?? 0),
            'includes' => $data['includes'] ?? null,
            'picked' => (bool) ($data['picked'] ?? false),
            'sort' => (int) ($data['sort'] ?? ($expense->quotes()->max('sort') + 1)),
        ]);

        return $this->formatQuote($quote);
    }

    public function updateQuote(int $eventId, int $userId, int $expenseId, int $quoteId, array $data): array
    {
        $expense = $this->findExpense($eventId, $userId, $expenseId);
        $quote = EventBudgetQuote::where('expense_id', $expense->id)->where('id', $quoteId)->firstOrFail();
        foreach (['vendor_name', 'amount', 'includes', 'picked', 'sort'] as $key) {
            if (array_key_exists($key, $data)) {
                $quote->{$key} = $data[$key];
            }
        }
        $quote->save();

        return $this->formatQuote($quote);
    }

    public function deleteQuote(int $eventId, int $userId, int $expenseId, int $quoteId): array
    {
        $expense = $this->findExpense($eventId, $userId, $expenseId);
        EventBudgetQuote::where('expense_id', $expense->id)->where('id', $quoteId)->delete();

        return ['deleted' => true, 'id' => $quoteId];
    }

    public function pickQuote(int $eventId, int $userId, int $expenseId, int $quoteId): array
    {
        $expense = $this->findExpense($eventId, $userId, $expenseId);
        $quote = EventBudgetQuote::where('expense_id', $expense->id)->where('id', $quoteId)->firstOrFail();
        EventBudgetQuote::where('expense_id', $expense->id)->update(['picked' => false]);
        $quote->picked = true;
        $quote->save();

        $expense->vendor_name = $quote->vendor_name;
        $expense->agreed = $quote->amount;
        $expense->quote = $quote->amount;
        $expense->status = EventBudgetExpense::STATUS_BOOKED;
        $expense->save();

        return $this->formatExpense($expense->fresh(['payments', 'quotes']));
    }

    public function createPayment(int $eventId, int $userId, int $expenseId, array $data): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $expense = $this->findExpense($eventId, $userId, $expenseId);
        $payment = EventBudgetPayment::create([
            'expense_id' => $expense->id,
            'label' => mb_substr((string) ($data['label'] ?? 'תשלום'), 0, 160),
            'amount' => (int) ($data['amount'] ?? 0),
            'due_date' => !empty($data['due_date']) ? Carbon::parse($data['due_date'])->toDateString() : null,
            'paid_at' => !empty($data['paid_at']) ? Carbon::parse($data['paid_at'])->toDateString() : null,
            'method' => $data['method'] ?? null,
            'sort' => (int) ($data['sort'] ?? ($expense->payments()->max('sort') + 1)),
        ]);

        $this->taskSync->sync($event, $expense, $payment, $userId);

        return $this->formatPayment($payment->fresh());
    }

    public function updatePayment(int $eventId, int $userId, int $expenseId, int $paymentId, array $data): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $expense = $this->findExpense($eventId, $userId, $expenseId);
        $payment = EventBudgetPayment::where('expense_id', $expense->id)->where('id', $paymentId)->firstOrFail();

        foreach (['label', 'amount', 'method', 'sort'] as $key) {
            if (array_key_exists($key, $data)) {
                $payment->{$key} = $data[$key];
            }
        }
        if (array_key_exists('due_date', $data)) {
            $payment->due_date = $data['due_date'] ? Carbon::parse($data['due_date'])->toDateString() : null;
        }
        if (array_key_exists('paid_at', $data)) {
            $payment->paid_at = $data['paid_at'] ? Carbon::parse($data['paid_at'])->toDateString() : null;
        }
        $payment->save();
        $this->taskSync->sync($event, $expense, $payment, $userId);

        return $this->formatPayment($payment->fresh());
    }

    public function deletePayment(int $eventId, int $userId, int $expenseId, int $paymentId): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $expense = $this->findExpense($eventId, $userId, $expenseId);
        $payment = EventBudgetPayment::where('expense_id', $expense->id)->where('id', $paymentId)->firstOrFail();
        $this->taskSync->destroyLinkedTask($event, $payment, $userId);
        $payment->delete();

        return ['deleted' => true, 'id' => $paymentId];
    }

    public function markPaymentPaid(int $eventId, int $userId, int $expenseId, int $paymentId, ?string $paidAt = null): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $expense = $this->findExpense($eventId, $userId, $expenseId);
        $payment = EventBudgetPayment::where('expense_id', $expense->id)->where('id', $paymentId)->firstOrFail();
        $payment->paid_at = $paidAt ? Carbon::parse($paidAt)->toDateString() : Carbon::today()->toDateString();
        $payment->save();
        $this->taskSync->sync($event, $expense, $payment, $userId);
        $this->taskSync->markPaid($event, $payment, $userId);

        return $this->formatPayment($payment->fresh());
    }

    public function markPaymentUnpaid(int $eventId, int $userId, int $expenseId, int $paymentId): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $expense = $this->findExpense($eventId, $userId, $expenseId);
        $payment = EventBudgetPayment::where('expense_id', $expense->id)->where('id', $paymentId)->firstOrFail();
        $payment->paid_at = null;
        $payment->save();
        $this->taskSync->sync($event, $expense, $payment, $userId);
        $this->taskSync->markUnpaid($event, $payment, $userId);

        return $this->formatPayment($payment->fresh());
    }

    public function splitPayments(int $eventId, int $userId, int $expenseId, ?string $baseDue = null): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $expense = $this->findExpense($eventId, $userId, $expenseId);
        $total = $expense->expectedAmount();
        if ($total <= 0) {
            throw new InvalidArgumentException('Expense has no expected amount');
        }

        foreach ($expense->payments as $existing) {
            $this->taskSync->destroyLinkedTask($event, $existing, $userId);
        }
        $expense->payments()->delete();

        $parts = [
            ['label' => 'מקדמה (30%)', 'pct' => 0.30, 'offset' => 0],
            ['label' => 'תשלום ב׳ (40%)', 'pct' => 0.40, 'offset' => 60],
            ['label' => 'יתרה (30%)', 'pct' => 0.30, 'offset' => 120],
        ];
        $start = $baseDue ? Carbon::parse($baseDue) : Carbon::today();
        $created = [];
        $sum = 0;
        foreach ($parts as $i => $part) {
            $amount = $i === count($parts) - 1
                ? $total - $sum
                : (int) round($total * $part['pct']);
            $sum += $amount;
            $payment = EventBudgetPayment::create([
                'expense_id' => $expense->id,
                'label' => $part['label'],
                'amount' => $amount,
                'due_date' => $start->copy()->addDays($part['offset'])->toDateString(),
                'sort' => $i + 1,
            ]);
            $this->taskSync->sync($event, $expense, $payment, $userId);
            $created[] = $this->formatPayment($payment->fresh());
        }

        return $created;
    }

    public function createGift(int $eventId, int $userId, array $data): array
    {
        $this->assertAccess($eventId, $userId);
        $budget = $this->getOrCreateBudget($eventId);
        $guestId = (int) ($data['event_guest_id'] ?? 0);
        $guest = EventGuest::where('event_id', $eventId)->where('id', $guestId)->firstOrFail();

        $gift = EventBudgetGift::create([
            'budget_id' => $budget->id,
            'event_guest_id' => $guest->id,
            'kind' => (string) ($data['kind'] ?? 'transfer'),
            'status' => (string) ($data['status'] ?? 'expected'),
            'amount' => (int) ($data['amount'] ?? 0),
            'date' => !empty($data['date']) ? Carbon::parse($data['date'])->toDateString() : null,
            'note' => $data['note'] ?? null,
        ]);

        return $this->formatGift($gift->fresh(['guest:id,full_name,group_id,party_size']));
    }

    public function updateGift(int $eventId, int $userId, int $giftId, array $data): array
    {
        $this->assertAccess($eventId, $userId);
        $budget = $this->getOrCreateBudget($eventId);
        $gift = EventBudgetGift::where('budget_id', $budget->id)->where('id', $giftId)->firstOrFail();

        if (array_key_exists('event_guest_id', $data)) {
            $guest = EventGuest::where('event_id', $eventId)->where('id', (int) $data['event_guest_id'])->firstOrFail();
            $gift->event_guest_id = $guest->id;
        }
        foreach (['kind', 'status', 'amount', 'note'] as $key) {
            if (array_key_exists($key, $data)) {
                $gift->{$key} = $data[$key];
            }
        }
        if (array_key_exists('date', $data)) {
            $gift->date = $data['date'] ? Carbon::parse($data['date'])->toDateString() : null;
        }
        $gift->save();

        return $this->formatGift($gift->fresh(['guest:id,full_name,group_id,party_size']));
    }

    public function deleteGift(int $eventId, int $userId, int $giftId): array
    {
        $this->assertAccess($eventId, $userId);
        $budget = $this->getOrCreateBudget($eventId);
        EventBudgetGift::where('budget_id', $budget->id)->where('id', $giftId)->delete();

        return ['deleted' => true, 'id' => $giftId];
    }

    public function upsertGroupAvg(int $eventId, int $userId, int $groupId, int $avg): array
    {
        $this->assertAccess($eventId, $userId);
        $budget = $this->getOrCreateBudget($eventId);
        EventGuestGroup::where('event_id', $eventId)->where('id', $groupId)->firstOrFail();

        $row = EventBudgetGroupAvg::updateOrCreate(
            ['budget_id' => $budget->id, 'event_guest_group_id' => $groupId],
            ['avg_per_couple' => max(0, $avg)]
        );

        return [
            'event_guest_group_id' => $row->event_guest_group_id,
            'avg_per_couple' => $row->avg_per_couple,
        ];
    }

    public function applyTemplate(int $eventId, int $userId, array $opts): array
    {
        $event = $this->assertAccess($eventId, $userId);
        $budget = $this->getOrCreateBudget($eventId);
        $budget->setRelation('event', $event);
        $result = $this->templates->apply($budget, $opts);

        return array_merge($result, ['state' => $this->state($eventId, $userId)]);
    }

    public function templatesCatalog(int $eventId, int $userId): array
    {
        $this->assertAccess($eventId, $userId);

        return $this->templates->listCatalog();
    }

    private function findCategory(int $eventId, int $userId, int $categoryId): EventBudgetCategory
    {
        $this->assertAccess($eventId, $userId);
        $budget = $this->getOrCreateBudget($eventId);

        return EventBudgetCategory::where('budget_id', $budget->id)->where('id', $categoryId)->firstOrFail();
    }

    private function findExpense(int $eventId, int $userId, int $expenseId): EventBudgetExpense
    {
        $this->assertAccess($eventId, $userId);
        $budget = $this->getOrCreateBudget($eventId);

        return EventBudgetExpense::where('budget_id', $budget->id)
            ->where('id', $expenseId)
            ->with(['payments', 'quotes'])
            ->firstOrFail();
    }

    private function expenseAttrs(int $budgetId, array $data, bool $partial = false): array
    {
        $keys = [
            'category_id', 'title', 'vendor_name', 'vendor_ref', 'mode',
            'unit_price', 'qty', 'planned', 'quote', 'agreed', 'status',
            'note', 'reserve', 'scale', 'sort',
        ];
        $out = $partial ? [] : [
            'budget_id' => $budgetId,
            'title' => mb_substr((string) ($data['title'] ?? 'הוצאה'), 0, 255),
            'mode' => (string) ($data['mode'] ?? EventBudgetExpense::MODE_FIXED),
            'status' => (string) ($data['status'] ?? EventBudgetExpense::STATUS_IDEA),
            'reserve' => (bool) ($data['reserve'] ?? false),
            'scale' => (bool) ($data['scale'] ?? false),
            'sort' => (int) ($data['sort'] ?? 0),
        ];

        foreach ($keys as $key) {
            if (array_key_exists($key, $data)) {
                $out[$key] = $data[$key];
            }
        }
        if (isset($out['title'])) {
            $out['title'] = mb_substr((string) $out['title'], 0, 255);
        }
        if (isset($out['mode']) && $out['mode'] === 'head') {
            $out['mode'] = EventBudgetExpense::MODE_PER_HEAD;
        }

        return $out;
    }

    private function formatBudget(EventBudget $b): array
    {
        return [
            'id' => $b->id,
            'event_id' => $b->event_id,
            'total' => $b->total,
            'currency' => $b->currency,
            'template_key' => $b->template_key,
            'reserve_pct' => $b->reserve_pct,
            'guaranteed' => $b->guaranteed,
            'min_billed' => $b->min_billed,
            'forecast' => $b->forecast ?? [],
        ];
    }

    private function formatExpense(EventBudgetExpense $e): array
    {
        $expected = $e->expectedAmount();
        $paid = $e->relationLoaded('payments') ? $e->paidAmount() : 0;

        return [
            'id' => $e->id,
            'category_id' => $e->category_id,
            'title' => $e->title,
            'vendor_name' => $e->vendor_name,
            'vendor_ref' => $e->vendor_ref,
            'mode' => $e->mode,
            'unit_price' => $e->unit_price,
            'qty' => $e->qty,
            'planned' => $e->planned,
            'quote' => $e->quote,
            'agreed' => $e->agreed,
            'expected' => $expected,
            'paid' => $paid,
            'remaining' => max(0, $expected - $paid),
            'status' => $e->status,
            'note' => $e->note,
            'reserve' => (bool) $e->reserve,
            'scale' => (bool) $e->scale,
            'sort' => $e->sort,
            'payments' => $e->relationLoaded('payments')
                ? $e->payments->map(fn (EventBudgetPayment $p) => $this->formatPayment($p))->values()
                : [],
            'quotes' => $e->relationLoaded('quotes')
                ? $e->quotes->map(fn (EventBudgetQuote $q) => $this->formatQuote($q))->values()
                : [],
        ];
    }

    private function formatPayment(EventBudgetPayment $p): array
    {
        $due = $p->due_date?->toDateString();
        $isLate = !$p->isPaid() && $due && Carbon::parse($due)->lt(Carbon::today());

        return [
            'id' => $p->id,
            'expense_id' => $p->expense_id,
            'label' => $p->label,
            'amount' => $p->amount,
            'due_date' => $due,
            'paid_at' => $p->paid_at?->toDateString(),
            'method' => $p->method,
            'task_id' => $p->task_id,
            'is_paid' => $p->isPaid(),
            'is_late' => $isLate,
            'sort' => $p->sort,
        ];
    }

    private function formatQuote(EventBudgetQuote $q): array
    {
        return [
            'id' => $q->id,
            'expense_id' => $q->expense_id,
            'vendor_name' => $q->vendor_name,
            'amount' => $q->amount,
            'includes' => $q->includes,
            'picked' => (bool) $q->picked,
            'sort' => $q->sort,
        ];
    }

    private function formatGift(EventBudgetGift $g): array
    {
        return [
            'id' => $g->id,
            'event_guest_id' => $g->event_guest_id,
            'guest_name' => $g->guest?->full_name,
            'group_id' => $g->guest?->group_id,
            'party_size' => $g->guest?->party_size,
            'kind' => $g->kind,
            'status' => $g->status,
            'amount' => $g->amount,
            'date' => $g->date?->toDateString(),
            'note' => $g->note,
        ];
    }

    private function computeStats(EventBudget $budget, $expenses, array $guestStats): array
    {
        $open = $expenses->where('reserve', false);
        $expected = (int) $open->sum('expected');
        $paid = (int) $expenses->sum('paid');
        $remaining = max(0, $expected - $paid);
        $giftsReceived = (int) $budget->gifts
            ->whereIn('status', ['received', 'check_pending'])
            ->sum('amount');
        $giftsExpected = (int) $budget->gifts->sum('amount');

        return [
            'budget_total' => (int) $budget->total,
            'expected_cost' => $expected,
            'paid' => $paid,
            'remaining' => $remaining,
            'gifts_received' => $giftsReceived,
            'gifts_expected' => $giftsExpected,
            'balance_expected' => $giftsExpected - $expected,
            'overdue_payments' => $expenses->sum(fn ($e) => collect($e['payments'])->where('is_late', true)->count()),
            'people_invited' => (int) ($guestStats['people_invited'] ?? 0),
            'people_confirmed' => (int) ($guestStats['confirmed'] ?? 0),
        ];
    }
}
