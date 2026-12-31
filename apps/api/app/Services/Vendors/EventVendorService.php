<?php

namespace App\Services\Vendors;

use App\Exceptions\SeatingHttpException;
use App\Models\Event;
use App\Models\EventBudget;
use App\Models\EventBudgetCategory;
use App\Models\EventBudgetExpense;
use App\Models\EventBudgetPayment;
use App\Models\EventTask;
use App\Models\EventVendor;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Models\VendorInquiry;
use App\Services\Budget\BudgetService;
use App\Services\Tasks\EventTaskService;
use App\Services\Tasks\VendorTaskSyncService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** "My vendors" for one event: shortlist, private vendors, statuses, inquiries, tasks & budget links. */
class EventVendorService
{
    /** Budget category names (Hebrew, free text from the template) that fit each vendor category. */
    private const BUDGET_CATEGORY_HINTS = [
        'venue' => ['אולם', 'מקום', 'גן'],
        'catering' => ['קייטרינג', 'אוכל', 'אולם'],
        'photo' => ['צילום', 'הפקה'],
        'video' => ['וידאו', 'צילום', 'הפקה'],
        'dj' => ['מוזיקה', 'DJ', 'הפקה'],
        'band' => ['מוזיקה', 'הפקה'],
        'sound' => ['הגברה', 'תאורה', 'הפקה', 'מוזיקה'],
        'flowers' => ['עיצוב', 'פרחים'],
        'makeup' => ['איפור', 'יופי', 'לבוש'],
        'attractions' => ['אטרקציות', 'הפעלות', 'בידור'],
        'cake' => ['קינוח', 'עוגה', 'קייטרינג'],
        'print' => ['הזמנות', 'דפוס', 'מדיה'],
    ];

    public function __construct(
        private ?VendorCatalogService $catalog = null,
        private ?BudgetService $budget = null,
        private ?VendorTaskSyncService $taskSync = null,
    ) {
        $this->catalog ??= new VendorCatalogService();
        $this->budget ??= new BudgetService();
        $this->taskSync ??= new VendorTaskSyncService();
    }

    public function list(int $eventId, int $userId): array
    {
        $event = $this->catalog->assertAccess($eventId, $userId);
        $ctx = $this->catalog->match()->context($event);
        $cats = $this->catalog->categories()->keyBy('key');

        $rows = EventVendor::where('event_id', $event->id)
            ->with(['vendor' => fn ($q) => $q->withTrashed()->with('category'), 'package'])
            ->orderByRaw("CASE status WHEN 'booked' THEN 0 WHEN 'quote' THEN 1 WHEN 'sent' THEN 2 WHEN 'saved' THEN 3 ELSE 4 END")
            ->orderByDesc('updated_at')
            ->get();

        $allTasks = EventTask::where('event_id', $event->id)->get();
        $countsByVendor = [];
        $unlinkedFree = [];
        foreach ($allTasks as $t) {
            if ($t->event_vendor_id) {
                $vid = (int) $t->event_vendor_id;
                if (!isset($countsByVendor[$vid])) {
                    $countsByVendor[$vid] = ['total' => 0, 'done' => 0, 'open' => 0, 'late' => 0];
                }
                $countsByVendor[$vid]['total']++;
                if ($t->status === EventTask::STATUS_DONE) {
                    $countsByVendor[$vid]['done']++;
                } else {
                    $countsByVendor[$vid]['open']++;
                    if ($t->isLate()) {
                        $countsByVendor[$vid]['late']++;
                    }
                }
            } elseif (trim((string) $t->vendor_name) !== '') {
                $unlinkedFree[] = [
                    'id' => $t->id,
                    'title' => $t->title,
                    'vendor_name' => $t->vendor_name,
                    'vendor_link_state' => $t->vendor_link_state ?: EventTask::LINK_FREE,
                    'due_date' => $t->due_date?->toDateString(),
                    'status' => $t->status,
                ];
            }
        }

        $catsArray = $cats->all();
        $items = $rows->map(fn (EventVendor $ev) => VendorPresenter::mine(
            $ev,
            $ctx,
            $this->catalog->match(),
            $countsByVendor[$ev->id] ?? ['total' => 0, 'done' => 0, 'open' => 0, 'late' => 0],
            $catsArray
        ))->values()->all();

        // Budget per category: spent = estimates of every vendor that is not declined.
        $byCat = [];
        foreach ($items as $it) {
            $key = $it['vendor']['category']['key'] ?? null;
            if (!$key || $it['status'] === EventVendor::STATUS_DECLINED) {
                continue;
            }
            $byCat[$key]['used'] = ($byCat[$key]['used'] ?? 0) + (int) ($it['estimate'] ?? 0);
            $byCat[$key]['count'] = ($byCat[$key]['count'] ?? 0) + 1;
        }

        $budgetRows = [];
        $used = 0;
        foreach ($ctx['shares'] as $key => $share) {
            if (!isset($cats[$key])) {
                continue;
            }
            $u = (int) ($byCat[$key]['used'] ?? 0);
            $used += $u;
            $budgetRows[] = [
                'category' => $cats[$key]->toCatalogArray(),
                'allocation' => $this->catalog->match()->allocation($key, $ctx),
                'used' => $u,
                'count' => (int) ($byCat[$key]['count'] ?? 0),
            ];
        }
        usort($budgetRows, fn ($a, $b) => ($b['allocation'] ?? 0) <=> ($a['allocation'] ?? 0));

        return [
            'context' => $this->catalog->publicContext($ctx),
            'items' => $items,
            'unlinked_free_tasks' => $unlinkedFree,
            'budget' => [
                'used' => $used,
                'vendors_allocation' => $this->catalog->publicContext($ctx)['vendors_allocation'],
                'event_budget' => $ctx['budget'],
                'categories' => $budgetRows,
                'has_budget_feature' => true,
            ],
        ];
    }

    private function find(int $eventId, int $userId, int $id): EventVendor
    {
        $this->catalog->assertAccess($eventId, $userId);
        $row = EventVendor::where('event_id', $eventId)->where('id', $id)->first();
        if (!$row) {
            throw new SeatingHttpException('Not found', 404);
        }

        return $row;
    }

    private function present(EventVendor $row): array
    {
        $event = Event::findOrFail($row->event_id);
        $row->load(['vendor' => fn ($q) => $q->withTrashed()->with('category'), 'package']);
        $tasks = EventTask::where('event_id', $row->event_id)->where('event_vendor_id', $row->id)->get();
        $counts = [
            'total' => $tasks->count(),
            'done' => $tasks->where('status', EventTask::STATUS_DONE)->count(),
            'open' => $tasks->where('status', '!=', EventTask::STATUS_DONE)->count(),
            'late' => $tasks->filter(fn (EventTask $t) => $t->isLate())->count(),
        ];

        return VendorPresenter::mine($row, $this->catalog->match()->context($event), $this->catalog->match(), $counts);
    }

    public function save(int $eventId, int $userId, array $data): array
    {
        $this->catalog->assertAccess($eventId, $userId);
        $vendor = $this->catalog->findActive((int) $data['vendor_id']);
        $row = EventVendor::firstOrNew(['event_id' => $eventId, 'vendor_id' => $vendor->id]);
        $wasNew = !$row->exists;
        if ($wasNew) {
            $row->status = $data['status'] ?? EventVendor::STATUS_SAVED;
            $row->is_private = false;
        } elseif (!empty($data['status'])) {
            $row->status = $data['status'];
        }
        if (array_key_exists('package_id', $data)) {
            $row->package_id = $this->validPackageId($vendor, $data['package_id']);
        }
        $this->touchBooked($row);
        $row->save();

        $autoLinked = $this->taskSync->autoLinkFreeTasksForVendor($row, $eventId);
        $presented = $this->present($row);
        $presented['auto_linked'] = $autoLinked;

        return $presented;
    }

    /** Creates a private vendor scoped only to this event (never enters the public catalog). */
    public function createCustom(int $eventId, int $userId, array $data): array
    {
        $this->catalog->assertAccess($eventId, $userId);
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new SeatingHttpException('יש להזין שם ספק', 422);
        }

        $targetNorm = VendorTaskSyncService::normalizeName($name);
        $existing = EventVendor::where('event_id', $eventId)->with('vendor:id,name')->get()
            ->first(fn (EventVendor $ev) => VendorTaskSyncService::normalizeName($ev->displayName()) === $targetNorm);
        if ($existing) {
            throw new SeatingHttpException('ספק בשם הזה כבר קיים באירוע', 422);
        }

        $row = EventVendor::create([
            'event_id' => $eventId,
            'vendor_id' => null,
            'is_private' => true,
            'custom_name' => mb_substr($name, 0, 160),
            'custom_category_key' => !empty($data['category_key']) ? mb_substr((string) $data['category_key'], 0, 32) : null,
            'custom_phone' => !empty($data['phone']) ? mb_substr(trim((string) $data['phone']), 0, 40) : null,
            'custom_city' => !empty($data['city']) ? mb_substr(trim((string) $data['city']), 0, 80) : null,
            'status' => $data['status'] ?? EventVendor::STATUS_SAVED,
            'notes' => $data['notes'] ?? null,
        ]);
        $this->touchBooked($row);
        $row->save();

        $autoLinked = $this->taskSync->autoLinkFreeTasksForVendor($row, $eventId);
        $presented = $this->present($row);
        $presented['auto_linked'] = $autoLinked;

        return $presented;
    }

    public function update(int $eventId, int $userId, int $id, array $data): array
    {
        $row = $this->find($eventId, $userId, $id);
        $oldName = $row->displayName();
        foreach (['status', 'est_price', 'agreed_price', 'notes'] as $key) {
            if (array_key_exists($key, $data)) {
                $row->{$key} = $data[$key];
            }
        }
        if ($row->is_private) {
            foreach (['custom_name', 'custom_category_key', 'custom_phone', 'custom_city'] as $key) {
                if (array_key_exists($key, $data)) {
                    $row->{$key} = $data[$key] !== null ? trim((string) $data[$key]) : null;
                }
            }
        } elseif (array_key_exists('package_id', $data) && $row->vendor_id) {
            $row->package_id = $this->validPackageId(Vendor::withTrashed()->findOrFail($row->vendor_id), $data['package_id']);
        }
        $this->touchBooked($row);
        $row->save();
        $this->syncLinkedExpense($row);

        $autoLinked = ['count' => 0, 'task_ids' => []];
        $newName = $row->displayName();
        if ($row->is_private && $newName !== '' && $newName !== $oldName) {
            EventTask::where('event_id', $eventId)
                ->where('event_vendor_id', $row->id)
                ->update(['vendor_name' => $newName]);
            if ($row->budget_expense_id) {
                EventBudgetExpense::where('id', $row->budget_expense_id)->update(['vendor_name' => $newName]);
            }
            $autoLinked = $this->taskSync->autoLinkFreeTasksForVendor($row, $eventId);
        }

        $presented = $this->present($row);
        $presented['auto_linked'] = $autoLinked;

        return $presented;
    }

    /** Removes the vendor from the event. Never deletes linked tasks, meetings, or budget expenses. */
    public function remove(int $eventId, int $userId, int $id): array
    {
        $row = $this->find($eventId, $userId, $id);
        $row->loadMissing('vendor:id,name');
        $displayName = $row->displayName();

        $preserved = DB::transaction(function () use ($eventId, $row, $displayName) {
            $count = EventTask::where('event_id', $eventId)
                ->where('event_vendor_id', $row->id)
                ->update([
                    'event_vendor_id' => null,
                    'vendor_name' => $displayName ?: null,
                    'vendor_link_state' => EventTask::LINK_REMOVED,
                ]);
            $row->delete(); // budget expense (if any) stays: it belongs to the budget now

            return $count;
        });

        return ['deleted' => true, 'id' => $id, 'preserved_tasks' => $preserved];
    }

    /** Returns tasks, meetings, and budget payments linked to one event vendor. */
    public function vendorTasks(int $eventId, int $userId, int $id): array
    {
        $row = $this->find($eventId, $userId, $id);
        $taskService = new EventTaskService();
        $tasks = EventTask::where('event_id', $eventId)
            ->where('event_vendor_id', $row->id)
            ->with(['checklistItems', 'dependsOn:id,title,status', 'eventVendor.vendor.category', 'budgetPayment'])
            ->orderBy('due_date')
            ->orderBy('due_time')
            ->orderBy('id')
            ->get()
            ->map(fn (EventTask $t) => $taskService->format($t))
            ->values()
            ->all();

        $payments = [];
        if ($row->budget_expense_id) {
            $payments = EventBudgetPayment::where('expense_id', $row->budget_expense_id)
                ->orderBy('sort')
                ->orderBy('id')
                ->get()
                ->map(fn (EventBudgetPayment $p) => [
                    'id' => $p->id,
                    'expense_id' => $p->expense_id,
                    'label' => $p->label,
                    'amount' => (int) $p->amount,
                    'due_date' => $p->due_date?->toDateString(),
                    'paid_at' => $p->paid_at?->toDateString(),
                    'method' => $p->method,
                    'task_id' => $p->task_id,
                ])
                ->values()
                ->all();
        }

        return [
            'mine' => $this->present($row),
            'tasks' => $tasks,
            'payments' => $payments,
        ];
    }

    /** Links or unlinks tasks to/from this event vendor (supports undo of auto-linking). */
    public function linkTasks(int $eventId, int $userId, int $id, array $data): array
    {
        $row = $this->find($eventId, $userId, $id);
        $row->loadMissing('vendor:id,name');
        $display = $row->displayName();

        $linked = [];
        foreach ((array) ($data['task_ids'] ?? []) as $tid) {
            $t = EventTask::where('event_id', $eventId)->where('id', (int) $tid)->first();
            if ($t) {
                $t->event_vendor_id = $row->id;
                $t->vendor_name = $display ?: $t->vendor_name;
                $t->vendor_link_state = EventTask::LINK_LINKED;
                $t->save();
                $linked[] = $t->id;
            }
        }

        $unlinked = [];
        foreach ((array) ($data['unlink_task_ids'] ?? []) as $tid) {
            $t = EventTask::where('event_id', $eventId)
                ->where('id', (int) $tid)
                ->where('event_vendor_id', $row->id)
                ->first();
            if ($t) {
                $t->event_vendor_id = null;
                $t->vendor_name = $display ?: $t->vendor_name;
                $t->vendor_link_state = EventTask::LINK_UNLINKED;
                $t->save();
                $unlinked[] = $t->id;
            }
        }

        return [
            'linked_task_ids' => $linked,
            'unlinked_task_ids' => $unlinked,
            'mine' => $this->present($row),
        ];
    }

    public function taskSuggestions(int $eventId, int $userId, int $id): array
    {
        $row = $this->find($eventId, $userId, $id);
        $event = Event::findOrFail($eventId);

        return $this->taskSync->suggestionsForVendor($event, $row);
    }

    public function applyTaskSuggestions(int $eventId, int $userId, int $id, array $data): array
    {
        $row = $this->find($eventId, $userId, $id);
        $event = Event::findOrFail($eventId);

        return $this->taskSync->applySuggestions($event, $row, $userId, $data, new EventTaskService());
    }

    private function validPackageId(Vendor $vendor, mixed $packageId): ?int
    {
        if ($packageId === null || $packageId === '') {
            return null;
        }
        $ok = $vendor->packages()->where('id', (int) $packageId)->exists();
        if (!$ok) {
            throw new SeatingHttpException('Package does not belong to this vendor', 422);
        }

        return (int) $packageId;
    }

    private function touchBooked(EventVendor $row): void
    {
        if ($row->status === EventVendor::STATUS_BOOKED && !$row->booked_at) {
            $row->booked_at = Carbon::now();
        } elseif ($row->status !== EventVendor::STATUS_BOOKED) {
            $row->booked_at = null;
        }
    }

    // ───────────────────────── inquiry ─────────────────────────

    public function inquire(int $eventId, User $user, int $vendorId, array $data): array
    {
        $event = $this->catalog->assertAccess($eventId, $user->id);
        $vendor = $this->catalog->findActive($vendorId);
        $ctx = $this->catalog->match()->context($event);
        $packageId = $this->validPackageId($vendor, $data['package_id'] ?? null);
        $share = (bool) ($data['share_contact'] ?? false);

        $snapshot = [
            'event_type' => $ctx['event_type_name'],
            'date' => $ctx['date'],
            'city' => $ctx['city'],
            'guests' => $ctx['guests'],
        ];
        if ($share) {
            $snapshot['contact'] = [
                'name' => trim($user->first_name . ' ' . $user->last_name) ?: null,
                'email' => $user->email,
                'phone' => $data['contact_phone'] ?? null,
            ];
        }

        $result = DB::transaction(function () use ($event, $vendor, $user, $data, $snapshot, $share, $packageId) {
            $inq = VendorInquiry::create([
                'event_id' => $event->id,
                'vendor_id' => $vendor->id,
                'user_id' => $user->id,
                'package_id' => $packageId,
                'message' => mb_substr((string) $data['message'], 0, 2000),
                'snapshot' => $snapshot,
                'contact_shared' => $share,
                'consent_at' => Carbon::now(),
                'channel' => $data['channel'] ?? 'whatsapp',
                'status' => 'new',
            ]);
            $row = EventVendor::firstOrNew(['event_id' => $event->id, 'vendor_id' => $vendor->id]);
            if (!$row->exists || in_array($row->status, [EventVendor::STATUS_SAVED, EventVendor::STATUS_DECLINED], true)) {
                $row->status = EventVendor::STATUS_SENT;
            }
            if ($packageId) {
                $row->package_id = $packageId;
            }
            $row->save();

            return [$inq, $row];
        });
        [$inq, $row] = $result;
        $autoLinked = $this->taskSync->autoLinkFreeTasksForVendor($row, $eventId);

        $text = $this->inquiryText($vendor, $snapshot, (string) $data['message']);
        $wa = $vendor->whatsapp ?: $vendor->phone;
        $presented = $this->present($row);
        $presented['auto_linked'] = $autoLinked;

        return [
            'inquiry' => ['id' => $inq->id, 'status' => $inq->status, 'created_at' => $inq->created_at->toIso8601String()],
            'mine' => $presented,
            'whatsapp_url' => $wa ? 'https://wa.me/' . $this->intlPhone($wa) . '?text=' . rawurlencode($text) : null,
            'text' => $text,
        ];
    }

    private function inquiryText(Vendor $vendor, array $snap, string $message): string
    {
        $lines = ['שלום ' . $vendor->name . ', הגעתי אליכם דרך SnapShare.'];
        $facts = array_filter([
            $snap['event_type'] ?? null,
            !empty($snap['date']) ? Carbon::parse($snap['date'])->format('d.m.Y') : null,
            $snap['city'] ?? null,
            !empty($snap['guests']) ? $snap['guests'] . ' אורחים' : null,
        ]);
        if ($facts) {
            $lines[] = 'האירוע: ' . implode(' · ', $facts);
        }
        $lines[] = trim($message);
        if (!empty($snap['contact'])) {
            $c = $snap['contact'];
            $lines[] = trim(implode(' · ', array_filter([$c['name'] ?? null, $c['phone'] ?? null, $c['email'] ?? null])));
        }

        return implode("\n", array_filter($lines));
    }

    private function intlPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '0')) {
            $digits = '972' . substr($digits, 1);
        }

        return $digits;
    }

    // ───────────────────────── budget link ─────────────────────────

    /** Creates (or refreshes) a budget expense for this vendor (catalog or private) and links it. */
    public function linkBudget(int $eventId, int $userId, int $id): array
    {
        $row = $this->find($eventId, $userId, $id);
        $existing = $row->budget_expense_id ? EventBudgetExpense::find($row->budget_expense_id) : null;
        if ($existing) {
            $this->syncLinkedExpense($row);

            return ['mine' => $this->present($row), 'expense_id' => $existing->id, 'created' => false];
        }

        $event = Event::findOrFail($eventId);
        $ctx = $this->catalog->match()->context($event);
        $vendor = $row->vendor_id ? Vendor::withTrashed()->with('category')->find($row->vendor_id) : null;
        $catKey = (string) ($row->categoryKey() ?? '');
        $catName = $vendor?->category?->name_he
            ?: ($catKey ? (VendorCategory::where('key', $catKey)->value('name_he') ?: 'ספק') : 'ספק');
        $displayName = $row->displayName() ?: ($vendor?->name ?? 'ספק');
        $estimate = $row->est_price ?? ($vendor ? $this->catalog->match()->estimate($vendor, $ctx, $row->package?->price) : null);

        $budget = $this->budget->getOrCreateBudget($eventId);
        $expense = $this->budget->createExpense($eventId, $userId, [
            'title' => $catName . ' · ' . $displayName,
            'category_id' => $this->budgetCategoryId($budget, $catKey),
            'vendor_name' => $displayName,
            'vendor_ref' => $vendor ? ('vendor:' . $vendor->id) : ('event_vendor:' . $row->id),
            'mode' => 'fixed',
            'planned' => (int) ($this->catalog->match()->allocation($catKey, $ctx) ?? $estimate ?? 0),
            'quote' => $row->status === EventVendor::STATUS_QUOTE || $row->status === EventVendor::STATUS_BOOKED ? ($row->est_price ?? $estimate) : null,
            'agreed' => $row->status === EventVendor::STATUS_BOOKED ? ($row->agreed_price ?? $row->est_price ?? $estimate) : null,
            'status' => $this->expenseStatus($row->status),
            'note' => 'נוסף מ«ספקים»',
        ]);
        $row->budget_expense_id = (int) $expense['id'];
        $row->save();

        return ['mine' => $this->present($row), 'expense_id' => (int) $expense['id'], 'created' => true];
    }

    private function expenseStatus(string $status): string
    {
        return match ($status) {
            EventVendor::STATUS_BOOKED => EventBudgetExpense::STATUS_BOOKED,
            EventVendor::STATUS_QUOTE => EventBudgetExpense::STATUS_QUOTED,
            default => EventBudgetExpense::STATUS_IDEA,
        };
    }

    /** Keeps a linked expense in step with the vendor status and agreed price. Never touches payments. */
    private function syncLinkedExpense(EventVendor $row): void
    {
        if (!$row->budget_expense_id) {
            return;
        }
        $e = EventBudgetExpense::find($row->budget_expense_id);
        if (!$e || $e->status === EventBudgetExpense::STATUS_PAID) {
            return;
        }
        $e->status = $this->expenseStatus($row->status);
        if ($row->agreed_price !== null && $row->status === EventVendor::STATUS_BOOKED) {
            $e->agreed = $row->agreed_price;
        }
        if ($row->est_price !== null && $e->quote === null) {
            $e->quote = $row->est_price;
        }
        $e->save();
    }

    private function budgetCategoryId(EventBudget $budget, string $key): ?int
    {
        $hints = self::BUDGET_CATEGORY_HINTS[$key] ?? [];
        if (!$hints) {
            return null;
        }
        $cats = EventBudgetCategory::where('budget_id', $budget->id)->orderBy('sort')->get(['id', 'name']);
        foreach ($hints as $hint) {
            foreach ($cats as $c) {
                if (mb_stripos((string) $c->name, $hint) !== false) {
                    return $c->id;
                }
            }
        }

        return null;
    }
}
