<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\AdminSaveVendorRequest;
use App\Http\Requests\Admin\AdminVendorIndexRequest;
use App\Http\Requests\Admin\AdminVendorStatusRequest;
use App\Services\Admin\AdminVendorService;
use Illuminate\Http\Request;

class AdminVendorController extends AdminBaseController
{
    public function __construct(private AdminVendorService $vendors) {}

    public function meta()
    {
        return $this->run('Vendor meta', fn () => $this->vendors->meta());
    }

    public function index(AdminVendorIndexRequest $request)
    {
        return $this->run('Vendors', fn () => $this->vendors->list($request->validated()));
    }

    public function show(int $id)
    {
        return $this->run('Vendor', fn () => $this->vendors->detail($id));
    }

    public function store(AdminSaveVendorRequest $request)
    {
        return $this->run('Vendor created', fn () => $this->vendors->create($request->user(), $request->validated()));
    }

    public function update(AdminSaveVendorRequest $request, int $id)
    {
        return $this->run('Vendor updated', fn () => $this->vendors->update($request->user(), $id, $request->validated()));
    }

    public function status(AdminVendorStatusRequest $request, int $id)
    {
        return $this->run('Vendor status updated', fn () => $this->vendors->setStatus(
            $request->user(),
            $id,
            (string) $request->validated('status'),
            $request->validated('reason')
        ));
    }

    public function destroy(Request $request, int $id)
    {
        return $this->run('Vendor deleted', fn () => $this->vendors->destroy($request->user(), $id));
    }
}
