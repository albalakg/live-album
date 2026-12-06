<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SeatingResponses;
use App\Http\Requests\Vendors\SaveVendorProfileRequest;
use App\Models\Vendor;
use App\Services\Vendors\VendorSignupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** "Join as a vendor" requests (closed catalog: they land as pending, an admin approves). /api/vendors/... */
class VendorApplicationController extends Controller
{
    use SeatingResponses;

    public function index(Request $request)
    {
        return $this->respond('My vendor requests', fn () => (new VendorSignupService())->dashboard($request->user()));
    }

    public function store(SaveVendorProfileRequest $request)
    {
        return $this->respond('Vendor request sent', fn () => (new VendorSignupService())->apply($request->user(), $request->validated()), 201);
    }

    public function update(SaveVendorProfileRequest $request, int $id)
    {
        $vendor = Vendor::find($id);
        if (!$vendor || Gate::forUser($request->user())->denies('update', $vendor)) {
            return response()->json(['message' => 'Not found', 'status' => false], 404);
        }

        return $this->respond('Vendor request updated', fn () => (new VendorSignupService())->update($request->user(), $vendor, $request->validated()));
    }
}
