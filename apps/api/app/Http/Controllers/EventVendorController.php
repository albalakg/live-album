<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SeatingResponses;
use App\Http\Requests\Vendors\SaveEventVendorRequest;
use App\Http\Requests\Vendors\SendVendorInquiryRequest;
use App\Http\Requests\Vendors\UpdateVendorPrefsRequest;
use App\Http\Requests\Vendors\VendorAiSearchRequest;
use App\Http\Requests\Vendors\VendorCatalogRequest;
use App\Services\Vendors\EventVendorService;
use App\Services\Vendors\VendorAiService;
use App\Services\Vendors\VendorCatalogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Vendors inside a signed-in event: /api/events/{event_id}/vendors/... (owner of the event or admin). */
class EventVendorController extends Controller
{
    use SeatingResponses;

    private function catalog(): VendorCatalogService
    {
        return new VendorCatalogService();
    }

    private function mine(): EventVendorService
    {
        return new EventVendorService();
    }

    public function meta(int $event_id)
    {
        return $this->respond('Vendors meta', fn () => $this->catalog()->meta($event_id, Auth::id()));
    }

    public function updatePrefs(int $event_id, UpdateVendorPrefsRequest $request)
    {
        return $this->respond('Vendor preferences saved', fn () => $this->catalog()->updatePrefs($event_id, Auth::id(), $request->validated()));
    }

    public function recommendations(int $event_id)
    {
        return $this->respond('Recommendations', fn () => $this->catalog()->recommendations($event_id, Auth::id()));
    }

    public function catalogIndex(int $event_id, VendorCatalogRequest $request)
    {
        return $this->respond('Catalog', fn () => $this->catalog()->catalog($event_id, Auth::id(), $request->validated()));
    }

    public function show(int $event_id, int $vendor_id)
    {
        return $this->respond('Vendor', fn () => $this->catalog()->show($event_id, Auth::id(), $vendor_id));
    }

    public function explain(int $event_id, int $vendor_id)
    {
        return $this->respond('Explanation', function () use ($event_id, $vendor_id) {
            $catalog = $this->catalog();
            $event = $catalog->assertAccess($event_id, Auth::id());
            $vendor = $catalog->findActive($vendor_id);
            $ctx = $catalog->match()->context($event);
            $score = $catalog->match()->score($vendor, $ctx);

            return (new VendorAiService())->explain($event, Auth::id(), $vendor, $ctx, $score);
        });
    }

    public function aiSearch(int $event_id, VendorAiSearchRequest $request)
    {
        return $this->respond('Search parsed', function () use ($event_id, $request) {
            $event = $this->catalog()->assertAccess($event_id, Auth::id());

            return (new VendorAiService())->parse($event, Auth::id(), (string) $request->validated('text'));
        });
    }

    public function inquire(int $event_id, int $vendor_id, SendVendorInquiryRequest $request)
    {
        return $this->respond('Inquiry saved', fn () => $this->mine()->inquire($event_id, Auth::user(), $vendor_id, $request->validated()), 201);
    }

    public function mineIndex(int $event_id)
    {
        return $this->respond('My vendors', fn () => $this->mine()->list($event_id, Auth::id()));
    }

    public function mineStore(int $event_id, SaveEventVendorRequest $request)
    {
        return $this->respond('Vendor saved', fn () => $this->mine()->save($event_id, Auth::id(), $request->validated()), 201);
    }

    public function mineCustomStore(int $event_id, Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:160',
            'category_key' => 'nullable|string|max:32',
            'phone' => 'nullable|string|max:40',
            'city' => 'nullable|string|max:80',
            'status' => 'nullable|string|in:saved,sent,quote,booked,declined',
            'notes' => 'nullable|string|max:2000',
        ]);

        return $this->respond('Custom vendor saved', fn () => $this->mine()->createCustom($event_id, Auth::id(), $data), 201);
    }

    public function mineUpdate(int $event_id, int $id, SaveEventVendorRequest $request)
    {
        return $this->respond('Vendor updated', fn () => $this->mine()->update($event_id, Auth::id(), $id, $request->validated()));
    }

    public function mineDestroy(int $event_id, int $id)
    {
        return $this->respond('Vendor removed', fn () => $this->mine()->remove($event_id, Auth::id(), $id));
    }

    public function mineBudget(int $event_id, int $id)
    {
        return $this->respond('Linked to budget', fn () => $this->mine()->linkBudget($event_id, Auth::id(), $id));
    }

    public function mineTasks(int $event_id, int $id)
    {
        return $this->respond('Vendor tasks', fn () => $this->mine()->vendorTasks($event_id, Auth::id(), $id));
    }

    public function mineLinkTasks(int $event_id, int $id, Request $request)
    {
        $data = $request->validate([
            'task_ids' => 'nullable|array',
            'task_ids.*' => 'integer',
            'unlink_task_ids' => 'nullable|array',
            'unlink_task_ids.*' => 'integer',
        ]);

        return $this->respond('Vendor tasks linked', fn () => $this->mine()->linkTasks($event_id, Auth::id(), $id, $data));
    }

    public function mineTaskSuggestions(int $event_id, int $id)
    {
        return $this->respond('Vendor task suggestions', fn () => $this->mine()->taskSuggestions($event_id, Auth::id(), $id));
    }

    public function mineApplyTaskSuggestions(int $event_id, int $id, Request $request)
    {
        $data = $request->validate([
            'create_keys' => 'nullable|array',
            'create_keys.*' => 'string|max:64',
            'link_task_ids' => 'nullable|array',
            'link_task_ids.*' => 'integer',
            'detach_task_ids' => 'nullable|array',
            'detach_task_ids.*' => 'integer',
        ]);

        return $this->respond('Vendor task suggestions applied', fn () => $this->mine()->applyTaskSuggestions($event_id, Auth::id(), $id, $data));
    }
}
