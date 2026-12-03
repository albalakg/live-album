<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\AdminPasswordResetLinkRequest;
use App\Http\Requests\Admin\AdminUpdateUserRequest;
use App\Http\Requests\Admin\AdminUserIndexRequest;
use App\Http\Requests\Admin\AdminUserStatusRequest;
use App\Services\Admin\AdminUserService;
use Illuminate\Http\Request;

class AdminUserController extends AdminBaseController
{
    public function __construct(private AdminUserService $users) {}

    public function index(AdminUserIndexRequest $request)
    {
        return $this->run('Users', fn () => $this->users->list($request->validated()));
    }

    public function show(int $id)
    {
        return $this->run('User', fn () => $this->users->detail($id));
    }

    public function update(AdminUpdateUserRequest $request, int $id)
    {
        return $this->run('User updated', fn () => $this->users->update($request->user(), $id, $request->payload()));
    }

    public function status(AdminUserStatusRequest $request, int $id)
    {
        return $this->run('User status updated', fn () => $this->users->setStatus($request->user(), $id, $request->validated('status')));
    }

    public function passwordResetLink(AdminPasswordResetLinkRequest $request, int $id)
    {
        return $this->run('Password reset link created', fn () => $this->users->passwordResetLink($request->user(), $id, (bool) $request->boolean('send_email')));
    }
}
