<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreLeadRequest;
use App\Support\Leads\SyncLeadWithCrm;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class LeadController extends Controller
{
    /**
     * Só enfileira o envio ao CRM: o visitante nunca espera pelo CRM para chegar ao
     * WhatsApp. O reenvio do mesmo preenchimento é ignorado.
     */
    public function store(StoreLeadRequest $request): JsonResponse
    {
        // Robô recebe o mesmo 202 que gente, para a armadilha não ser denunciada.
        if ($request->isFromBot()) {
            Log::info('Lead descartado pelo campo-armadilha.', ['submission_id' => $request->input('submission_id')]);

            return response()->json(['status' => 'accepted'], 202);
        }

        $lead = $request->toLeadData();
        $submissionKey = 'leads:submission:' . $lead->submissionId;

        if (Cache::add($submissionKey, true, now()->addDay())) {
            try {
                dispatch(new SyncLeadWithCrm($lead));
            } catch (Throwable $exception) {
                // Libera a chave, para o reenvio do navegador ainda poder enfileirar este lead.
                Cache::forget($submissionKey);

                throw $exception;
            }
        }

        return response()->json(['status' => 'accepted'], 202);
    }
}
