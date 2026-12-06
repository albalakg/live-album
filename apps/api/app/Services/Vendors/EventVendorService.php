<?php

namespace App\Services\Vendors;

use App\Exceptions\SeatingHttpException;
use App\Models\Event;
use App\Models\EventBudget;
use App\Models\EventBudgetCategory;
use App\Models\EventBudgetExpense;
use App\Models\EventVendor;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorInquiry;
use App\Services\Budget\BudgetService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** "My vendors" for one event: shortlist, statuses, inquiries and the link to the budget. */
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
    ) {
        $this->catalog ??= new VendorCatalogService();
        $this->budget ??= new BudgetService();
    }

    public function list(int $eventId, int $userId): array
    {
        $event = $this->catalog->assertAccess($eventId, $userId);
        $ctx = $this->catalog->match()->context($event);
        $rows = EventVendor::where('event_id', $event->id)
            ->with(['vendor' => fn ($q) => $q->withTrashed()->with('category'), 'package'])
            ->orderByRaw("CASE status WHEN 'booked' THEN 0 WHEN 'quote' THEN 1 WHEN 'sent' THEN 2 WHEN 'saved' THEN 3 ELSE 4 END")
            ->orderByDesc('updated_at')
            ->get();

        $items = $rows->map(fn (EventVendor $ev) => VendorPresenter::mine($ev, $ctx, $this->catalog->match()))->values()->all();

        // Budget per category: spent = estimates of every vendor that is not declined.
        $byCat = [];
        foreach ($items as $it) {
            $key = $it['vendor']['category']['key'] ?? null;
            if (!$key || $it['status'] === EventVendor::STATUS_DECLINED) {
                continue;
            }
            $byCat[$key]['used'] = ($byCat[$key]['used'] ?? 0) + (int) $it['estimate'];
            $byCat[$key]['count'] = ($byCat[$key]['count'] ?? 0) + 1;
        }
        $cats = $this->catalog->categories()->keyBy('key');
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

        return VendorPresenter::mine($row, $this->catalog->match()->context($event), $this->catalog->match());
    }

    public function save(int $eventId, int $userId, array $data): array
    {
        $this->catalog->assertAccess($eventId, $userId);
        $vendor = $this->catalog->findActive((int) $data['vendor_id']);
        $row = EventVendor::firstOrNew(['event_id' => $eventId, 'vendor_id' => $vendor->id]);
        if (!$row->exists) {
            $row->status = $data['status'] ?? EventVendor::STATUS_SAVED;
        } elseif (!empty($data['status'])) {
            $row->status = $data['status'];
        }
        if (array_key_exists('package_id', $data)) {
            $row->package_id = $this->validPackageId($vendor, $data['package_id']);
        }
        $this->touchBooked($row);
        $row->save();

        return $this->present($row);
    }

    public function update(int $eventId, int $userId, int $id, array $data): array
    {
        $row = $this->find($eventId, $userId, $id);
        foreach (['status', 'est_price', 'agreed_price', 'notes'] as $key) {
            if (array_key_exists($key, $data)) {
                $row->{$key} = $data[$key];
            }
        }
        if (array_key_exists('package_id', $data)) {
            $row->package_id = $this->validPackageId(Vendor::withTrashed()->findOrFail($row->vendor_id), $data['package_id']);
        }
        $this->touchBooked($row);
        $row->save();
        $this->syncLinkedExpense($row);

        return $this->present($row);
    }

    public function remove(int $eventId, int $userId, int $id): array
    {
        $row = $this->find($eventId, $userId, $id);
        $row->delete(); // the budget expense (if any) stays: it belongs to the budget now

        return ['deleted' => true, 'id' => $id];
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

    /**
     * Records the inquiry and moves the vendor to "sent". Phase 1 does not message the vendor from the server:
     * the host sends it from their own WhatsApp (whatsapp_url) or calls. The host's contact details are included
     * only after explicit consent.
     */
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

        $text = $this->inquiryText($vendor, $snapshot, (string) $data['message']);
        $wa = $vendor->whatsapp ?: $vendor->phone;

        return [
            'inquiry' => ['id' => $inq->id, 'status' => $inq->status, 'created_at' => $inq->created_at->toIso8601String()],
            'mine' => $this->present($row),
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

    /** Creates (or refreshes) a budget expense for this vendor and links it. */
    public function linkBudget(int $eventId, int $userId, int $id): array
    {
        $row = $this->find($eventId, $userId, $id);
        $vendor = Vendor::withTrashed()->with('category')->findOrFail($row->vendor_id);
        $existing = $row->budget_expense_id ? EventBudgetExpense::find($row->budget_expense_id) : null;
        if ($existing) {
            $this->syncLinkedExpense($row);

            return ['mine' => $this->present($row), 'expense_id' => $existing->id, 'created' => false];
        }

        $event = Event::findOrFail($eventId);
        $ctx = $this->catalog->match()->context($event);
        $estimate = $row->est_price ?? $this->catalog->match()->estimate($vendor, $ctx, $row->package?->price);
        $budget = $this->budget->getOrCreateBudget($eventId);
        $expense = $this->budget->createExpense($eventId, $userId, [
            'title' => ($vendor->category->name_he ?? 'ספק') . ' · ' . $vendor->name,
            'category_id' => $this->budgetCategoryId($budget, (string) ($vendor->category->key ?? '')),
            'vendor_name' => $vendor->name,
            'vendor_ref' => 'vendor:' . $vendor->id,
            'mode' => 'fixed',
            'planned' => (int) ($this->catalog->match()->allocation((string) ($vendor->category->key ?? ''), $ctx) ?? $estimate ?? 0),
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
