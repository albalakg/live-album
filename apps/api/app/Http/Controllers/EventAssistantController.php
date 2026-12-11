<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SeatingResponses;
use App\Services\Assistant\AssistantService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Event AI assistant ("ליאור · מפיקת האירוע שלך"). All routes: auth:api, event access checked in AssistantService. */
class EventAssistantController extends Controller
{
    use SeatingResponses;

    private function service(): AssistantService
    {
        return new AssistantService();
    }

    public function bootstrap(Request $request, int $event_id)
    {
        return $this->respond('Assistant ready', fn () => $this->service()->bootstrap($event_id, (int) Auth::id(), $request->query('page')));
    }

    public function threads(Request $request, int $event_id)
    {
        return $this->respond('Threads fetched', fn () => $this->service()->threads($event_id, (int) Auth::id(), $request->query('q')));
    }

    public function createThread(Request $request, int $event_id)
    {
        $data = $request->validate(['page' => 'nullable|string|max:24']);

        return $this->respond('Thread created', fn () => $this->service()->createThread($event_id, (int) Auth::id(), $data['page'] ?? null), 201);
    }

    public function showThread(int $event_id, int $thread_id)
    {
        return $this->respond('Thread fetched', fn () => $this->service()->showThread($event_id, (int) Auth::id(), $thread_id));
    }

    public function renameThread(Request $request, int $event_id, int $thread_id)
    {
        $data = $request->validate(['title' => 'required|string|max:80']);

        return $this->respond('Thread renamed', fn () => $this->service()->renameThread($event_id, (int) Auth::id(), $thread_id, $data['title']));
    }

    public function deleteThread(int $event_id, int $thread_id)
    {
        return $this->respond('Thread deleted', fn () => $this->service()->deleteThread($event_id, (int) Auth::id(), $thread_id));
    }

    public function send(Request $request, int $event_id, int $thread_id)
    {
        $data = $request->validate([
            'text'          => 'required|string|max:' . (int) config('assistant.max_message_chars', 1000),
            'page'          => 'nullable|string|max:24',
            'client_msg_id' => 'nullable|string|max:64',
        ]);

        return $this->respond('Message answered', fn () => $this->service()->send(
            $event_id, Auth::user(), $thread_id, $data['text'], $data['page'] ?? null, $data['client_msg_id'] ?? null
        ));
    }

    public function confirm(Request $request)
    {
        $data = $request->validate(['edits' => 'nullable|array']);

        return $this->respond('Action confirmed', fn () => $this->service()->confirm((int) $request->route('event_id'), Auth::user(), (string) $request->route('action_id'), (array) ($data['edits'] ?? [])));
    }

    public function reject(Request $request)
    {
        return $this->respond('Action rejected', fn () => $this->service()->reject((int) $request->route('event_id'), (int) Auth::id(), (string) $request->route('action_id')));
    }

    public function dismissInsight(Request $request)
    {
        return $this->respond('Insight dismissed', fn () => $this->service()->dismissInsight((int) $request->route('event_id'), (int) Auth::id(), (string) $request->route('key')));
    }
}
