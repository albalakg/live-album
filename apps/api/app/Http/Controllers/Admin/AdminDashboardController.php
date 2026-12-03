<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\AdminDashboardService;

class AdminDashboardController extends AdminBaseController
{
    public function show(AdminDashboardService $service)
    {
        return $this->run('Admin dashboard', fn () => $service->stats());
    }
}
