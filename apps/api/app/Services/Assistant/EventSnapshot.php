<?php

namespace App\Services\Assistant;

use App\Models\Event;
use App\Models\EventBudget;
use App\Models\EventBudgetExpense;
use App\Models\EventGuest;
use App\Models\EventTask;
use App\Models\EventVendor;
use App\Models\SeatingAssignment;
use App\Models\SeatingPlan;
use App\Models\SeatingTable;
use App\Services\Enums\EventGuestStatusEnum;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Compact facts about one event (~500 tokens as JSON) for the insights engine, the numeric fast path and the model.
 * Counts and amounts only: NO guest names, phones or emails ever go in here. Task titles and budget line titles are the
 * host's own planning labels and are kept short. Cached per event; anything the assistant writes forgets the cache.
 */
class EventSnapshot
{
    /** Vendor categories every wedding needs: shown as "missing" until one is saved or booked. */
    public const KEY_VENDOR_CATEGORIES = ['venue', 'catering', 'photo', 'dj'];

    public function get(Event $event): array
    {
        $ttl = (int) config('assistant.snapshot_ttl', 300);

        return Cache::remember($this->key((int) $event->id), $ttl, fn () => $this->build($event));
    }

    public function forget(int $event_id): void
    {
        Cache::forget($this->key($event_id));
    }

    private function key(int $event_id): string
    {
        return 'assistant:snapshot:' . $event_id;
    }

    public function build(Event $event): array
    {
        $today = Carbon::today();
        $date = $event->starts_at ? Carbon::parse($event->starts_at) : null;

        return [
            'event' => [
                'type'      => (string) ($event->event_type ?: 'event'),
                'date'      => $date?->toDateString(),
                'days_left' => $date ? (int) $today->diffInDays($date->copy()->startOfDay(), false) : null,
            ],
            'guests'  => $this->guests((int) $event->id),
            'seating' => $this->seating((int) $event->id),
            'budget'  => $this->budget((int) $event->id),
            'tasks'   => $this->tasks((int) $event->id),
            'vendors' => $this->vendors((int) $event->id),
        ];
    }

    private function guests(int $event_id): array
    {
        $rows = EventGuest::where('event_id', $event_id)
            ->selectRaw('status, COUNT(*) as invitations, COALESCE(SUM(party_size),0) as people, SUM(CASE WHEN phone IS NULL THEN 1 ELSE 0 END) as no_phone')
            ->groupBy('status')->get()->keyBy('status');
        $pick = fn (int $s) => ['invitations' => (int) ($rows[$s]->invitations ?? 0), 'people' => (int) ($rows[$s]->people ?? 0)];
        $active = $rows->reject(fn ($r, $s) => (int) $s === EventGuestStatusEnum::CANCELLED);

        return [
            'invitations'   => (int) $active->sum('invitations'),
            'people'        => (int) $active->sum('people'),
            'confirmed'     => $pick(EventGuestStatusEnum::CONFIRMED),
            'pending'       => $pick(EventGuestStatusEnum::INVITED),
            'maybe'         => $pick(EventGuestStatusEnum::MAYBE),
            'declined'      => $pick(EventGuestStatusEnum::DECLINED),
            'without_phone' => (int) $active->sum('no_phone'),
        ];
    }

    private function seating(int $event_id): array
    {
        $plan = SeatingPlan::where('event_id', $event_id)->first();
        if (!$plan) {
            return ['tables' => 0, 'seats' => 0, 'seated_people' => 0];
        }
        $tables = SeatingTable::where('plan_id', $plan->id)->get(['id', 'seats']);
        $seated = (int) EventGuest::whereIn('id', SeatingAssignment::where('plan_id', $plan->id)->select('guest_id'))
            ->where('event_id', $event_id)->sum('party_size');

        return ['tables' => $tables->count(), 'seats' => (int) $tables->sum('seats'), 'seated_people' => $seated];
    }

    private function budget(int $event_id): array
    {
        $budget = EventBudget::where('event_id', $event_id)->first();
        if (!$budget) {
            return ['exists' => false, 'total' => 0, 'planned' => 0, 'committed' => 0, 'paid' => 0, 'unallocated' => 0, 'lines' => 0, 'overruns' => [], 'by_category' => []];
        }
        $expenses = EventBudgetExpense::where('budget_id', $budget->id)->with(['payments', 'category:id,name'])->get();
        $open = $expenses->where('reserve', false);
        $planned = (int) $open->sum(fn (EventBudgetExpense $e) => $e->expectedAmount());
        $committed = (int) $open->whereIn('status', [EventBudgetExpense::STATUS_BOOKED, EventBudgetExpense::STATUS_PAID])
            ->sum(fn (EventBudgetExpense $e) => $e->expectedAmount());
        $paid = (int) $expenses->sum(fn (EventBudgetExpense $e) => $e->paidAmount());

        $overruns = $open->filter(fn (EventBudgetExpense $e) => $e->planned && ($e->agreed ?? $e->quote) && ($e->agreed ?? $e->quote) > $e->planned)
            ->sortByDesc(fn (EventBudgetExpense $e) => ($e->agreed ?? $e->quote) - $e->planned)
            ->take(3)
            ->map(fn (EventBudgetExpense $e) => [
                'title'   => mb_substr((string) $e->title, 0, 40),
                'planned' => (int) $e->planned,
                'actual'  => (int) ($e->agreed ?? $e->quote),
            ])->values()->all();

        $byCat = $open->groupBy(fn (EventBudgetExpense $e) => $e->category?->name ?? 'כללי')
            ->map(fn ($g, $name) => ['category' => mb_substr((string) $name, 0, 30), 'expected' => (int) $g->sum(fn ($e) => $e->expectedAmount())])
            ->sortByDesc('expected')->take(8)->values()->all();

        return [
            'exists'      => true,
            'total'       => (int) $budget->total,
            'planned'     => $planned,
            'committed'   => $committed,
            'paid'        => $paid,
            'unallocated' => (int) $budget->total - $planned,
            'lines'       => $open->count(),
            'overruns'    => $overruns,
            'by_category' => $byCat,
        ];
    }

    private function tasks(int $event_id): array
    {
        $today = Carbon::today()->toDateString();
        $q = EventTask::where('event_id', $event_id);
        $open = (clone $q)->where('status', '!=', EventTask::STATUS_DONE);
        $overdue = (clone $open)->whereNotNull('due_date')->where('due_date', '<', $today);

        return [
            'total'         => (clone $q)->count(),
            'open'          => (clone $open)->count(),
            'done'          => (clone $q)->where('status', EventTask::STATUS_DONE)->count(),
            'overdue'       => (clone $overdue)->count(),
            'overdue_top'   => (clone $overdue)->orderBy('due_date')->limit(3)->get(['title', 'due_date'])
                ->map(fn ($t) => ['title' => mb_substr((string) $t->title, 0, 50), 'due' => Carbon::parse($t->due_date)->toDateString()])->all(),
            'due_this_week' => (clone $open)->whereBetween('due_date', [$today, Carbon::today()->addDays(7)->toDateString()])->count(),
        ];
    }

    private function vendors(int $event_id): array
    {
        $rows = EventVendor::where('event_vendors.event_id', $event_id)
            ->join('vendors', 'vendors.id', '=', 'event_vendors.vendor_id')
            ->join('vendor_categories', 'vendor_categories.id', '=', 'vendors.category_id')
            ->get(['event_vendors.status', 'vendor_categories.key as category']);
        $booked = $rows->where('status', EventVendor::STATUS_BOOKED)->pluck('category')->unique()->values()->all();
        $have = $rows->where('status', '!=', EventVendor::STATUS_DECLINED)->pluck('category')->unique()->all();

        return [
            'saved'            => $rows->count(),
            'booked'           => count($booked),
            'booked_categories' => $booked,
            'missing_key'      => array_values(array_diff(self::KEY_VENDOR_CATEGORIES, $have)),
        ];
    }
}
