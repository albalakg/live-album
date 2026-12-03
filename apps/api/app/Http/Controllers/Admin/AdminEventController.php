<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\AdminEventFeaturesRequest;
use App\Http\Requests\Admin\AdminEventIndexRequest;
use App\Http\Requests\Admin\AdminUnarchiveEventRequest;
use App\Services\Admin\AdminEventService;
use Illuminate\Http\Request;

class AdminEventController extends AdminBaseController
{
    public function __construct(private AdminEventService $events) {}

    public function index(AdminEventIndexRequest $request)
    {
        return $this->run('Events', fn () => $this->events->list($request->validated()));
    }

    public function show(int $id)
    {
        return $this->run('Event', fn () => $this->events->detail($id));
    }

    public function features(AdminEventFeaturesRequest $request, int $id)
    {
        return $this->run('Event features updated', fn () => $this->events->setFeatures($request->user(), $id, $request->validated()));
    }

    public function archive(Request $request, int $id)
    {
        return $this->run('Event archived', fn () => $this->events->archive($request->user(), $id));
    }

    public function unarchive(AdminUnarchiveEventRequest $request, int $id)
    {
        return $this->run('Event restored', fn () => $this->events->unarchive($request->user(), $id, $request->validated('status')));
    }
}
