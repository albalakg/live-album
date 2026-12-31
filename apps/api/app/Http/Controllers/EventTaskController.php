<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SeatingResponses;
use App\Http\Requests\SaveEventTaskRequest;
use App\Models\Event;
use App\Services\Tasks\EventTaskService;
use App\Services\Tasks\TaskAiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EventTaskController extends Controller
{
    use SeatingResponses;

    private function service(): EventTaskService
    {
        return new EventTaskService();
    }

    private function ai(): TaskAiService
    {
        return new TaskAiService();
    }

    public function index(int $event_id)
    {
        return $this->respond('Tasks fetched', fn () => $this->service()->list($event_id, Auth::id()));
    }

    public function store(int $event_id, SaveEventTaskRequest $request)
    {
        $data = $request->validated();
        if (empty($data['title'])) {
            return response()->json(['message' => 'Title required', 'status' => false], 422);
        }

        return $this->respond('Task created', fn () => $this->service()->create($event_id, Auth::id(), $data), 201);
    }

    public function update(int $event_id, int $task_id, SaveEventTaskRequest $request)
    {
        return $this->respond(
            'Task updated',
            fn () => $this->service()->update($event_id, $task_id, Auth::id(), $request->validated())
        );
    }

    public function destroy(int $event_id, int $task_id)
    {
        return $this->respond('Task deleted', fn () => $this->service()->delete($event_id, $task_id, Auth::id()));
    }

    public function setStatus(int $event_id, int $task_id, Request $request)
    {
        $status = (string) $request->input('status', '');
        if (!in_array($status, ['todo', 'in_progress', 'done'], true)) {
            return response()->json(['message' => 'Invalid status', 'status' => false], 422);
        }

        return $this->respond(
            'Status updated',
            fn () => $this->service()->setStatus($event_id, $task_id, Auth::id(), $status)
        );
    }

    public function applyTemplate(int $event_id)
    {
        return $this->respond('Template applied', fn () => $this->service()->applyTemplate($event_id, Auth::id()));
    }

    public function restore(int $event_id, Request $request)
    {
        $id = (int) $request->input('template_item_id');
        if ($id <= 0) {
            return response()->json(['message' => 'template_item_id required', 'status' => false], 422);
        }

        return $this->respond(
            'Task restored',
            fn () => $this->service()->restoreRemoved($event_id, Auth::id(), $id)
        );
    }

    public function vendorSummary(int $event_id)
    {
        return $this->respond('Vendor summary fetched', fn () => $this->service()->vendorSummary($event_id, Auth::id()));
    }

    public function aiSuggest(int $event_id, Request $request)
    {
        return $this->respond('Suggestions ready', function () use ($event_id, $request) {
            $this->service()->assertAccess($event_id, Auth::id());
            $event = Event::findOrFail($event_id);
            $rescue = (bool) $request->boolean('rescue');

            return [
                'suggestions' => $this->ai()->suggest($event, Auth::id(), $rescue),
                'rescue' => $rescue,
            ];
        });
    }

    public function aiAdd(int $event_id, Request $request)
    {
        $suggestion = (array) $request->input('suggestion', []);
        if (empty($suggestion['title'])) {
            return response()->json(['message' => 'suggestion.title required', 'status' => false], 422);
        }

        return $this->respond('Task added from AI', function () use ($event_id, $suggestion) {
            $this->service()->assertAccess($event_id, Auth::id());
            $event = Event::findOrFail($event_id);

            return $this->ai()->addSuggestion($event, Auth::id(), $suggestion);
        }, 201);
    }
}
