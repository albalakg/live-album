<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;

class AdminSessionController extends AdminBaseController
{
    /** Who is signed in to the admin app, and which server answered. */
    public function me(Request $request)
    {
        return $this->run('Admin session', function () use ($request) {
            $u = $request->user();

            return [
                'id' => $u->id,
                'first_name' => $u->first_name,
                'last_name' => $u->last_name,
                'email' => $u->email,
                'role' => 'admin',
                'server_environment' => (string) app()->environment(),
                'protected_event_ids' => (array) config('admin.protected_event_ids', []),
            ];
        });
    }
}
