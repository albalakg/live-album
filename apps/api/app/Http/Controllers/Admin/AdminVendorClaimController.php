<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\AdminClaimRequestIndexRequest;
use App\Http\Requests\Admin\AdminClaimRequestReviewRequest;
use App\Services\Admin\AdminVendorClaimService;

/** Claim / removal requests on unverified index listings. /api/admin/vendor-claim-requests */
class AdminVendorClaimController extends AdminBaseController
{
    public function __construct(private AdminVendorClaimService $claims) {}

    public function index(AdminClaimRequestIndexRequest $request)
    {
        return $this->run('Claim requests', fn () => $this->claims->list($request->validated()));
    }

    public function approve(AdminClaimRequestReviewRequest $request, int $id)
    {
        return $this->run('Request approved', fn () => $this->claims->approve($request->user(), $id, $request->validated('note')));
    }

    public function reject(AdminClaimRequestReviewRequest $request, int $id)
    {
        return $this->run('Request rejected', fn () => $this->claims->reject($request->user(), $id, $request->validated('note')));
    }
}
