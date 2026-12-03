<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\AdminAuditLogIndexRequest;
use App\Models\AdminAuditLog;
use App\Services\Admin\AdminAuditLogger;

class AdminAuditLogController extends AdminBaseController
{
    public function index(AdminAuditLogIndexRequest $request)
    {
        return $this->run('Admin audit log', function () use ($request) {
            $f = $request->validated();
            $q = AdminAuditLog::with('admin:id,first_name,last_name,email')->orderByDesc('id');
            foreach (['target_type', 'target_id', 'admin_user_id'] as $key) {
                if (!empty($f[$key])) {
                    $q->where($key, $f[$key]);
                }
            }
            $page = $q->paginate(min(100, (int) ($f['per_page'] ?? 50)), ['*'], 'page', (int) ($f['page'] ?? 1));

            return [
                'items' => collect($page->items())->map(fn ($l) => AdminAuditLogger::format($l))->values()->all(),
                'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
            ];
        });
    }
}
