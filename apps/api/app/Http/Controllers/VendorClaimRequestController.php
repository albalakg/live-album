<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SeatingResponses;
use App\Http\Requests\Vendors\VendorClaimRequestRequest;
use App\Services\Vendors\VendorClaimService;
use Illuminate\Support\Facades\Auth;

/** POST /api/vendors/{vendor}/claim-request. Open to visitors and signed-in users (a business owner may not have an account). */
class VendorClaimRequestController extends Controller
{
    use SeatingResponses;

    public function store(int $vendor, VendorClaimRequestRequest $request)
    {
        return $this->respond(
            'Request received',
            fn () => (new VendorClaimService())->submit($vendor, $request->validated(), Auth::guard('api')->user(), $request->ip()),
            201
        );
    }
}
