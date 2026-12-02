<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;
use TresPontosTech\Leads\Http\Requests\StoreLeadRequest;
use TresPontosTech\Leads\Jobs\SyncLeadWithCrm;

final class LeadController
{
    /**
     * @throws Throwable
     */
    public function store(StoreLeadRequest $request): JsonResponse
    {
        if ($request->isFromBot()) {
            Log::info('Lead descartado pelo campo-armadilha.', ['submission_id' => $request->input('submission_id')]);

            return $this->accepted();
        }

        $lead = $request->toLeadData();
        $submissionKey = 'leads:submission:' . $lead->submissionId;

        if (Cache::add($submissionKey, true, now()->addDay())) {
            try {
                dispatch(new SyncLeadWithCrm($lead));
            } catch (Throwable $exception) {
                Cache::forget($submissionKey);

                throw $exception;
            }
        }

        return $this->accepted();
    }

    public function token(): JsonResponse
    {
        return response()
            ->json(['token' => csrf_token()])
            ->header('Cache-Control', 'no-store');
    }

    private function accepted(): JsonResponse
    {
        return response()->json(['status' => 'accepted'], 202);
    }
}
