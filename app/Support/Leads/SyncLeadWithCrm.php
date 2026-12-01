<?php

declare(strict_types=1);

namespace App\Support\Leads;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Leva o lead ao CRM fora da requisição do navegador, então a lentidão ou a queda do CRM
 * nunca segura o redirecionamento para o WhatsApp. Falha transitória tenta de novo com
 * backoff; erro de credencial ou de dado é definitivo e não fica em loop.
 */
final class SyncLeadWithCrm implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * Respostas que repetir não resolve: credencial, permissão, dado recusado.
     *
     * @var list<int>
     */
    private const array PERMANENT_STATUSES = [400, 401, 403, 404, 422];

    public function __construct(public readonly LeadData $lead) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    /**
     * @throws Throwable
     */
    public function handle(LeadCrm $crm): void
    {
        if (! $crm->isConfigured()) {
            Log::warning('O CRM de leads não está configurado; o lead não foi enviado.', $this->lead->logContext());

            return;
        }

        try {
            $crm->syncContact($this->lead);
        } catch (RequestException $requestException) {
            if (in_array($requestException->response->status(), self::PERMANENT_STATUSES, true)) {
                $this->fail($requestException);

                return;
            }

            throw $requestException;
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('O envio do lead ao CRM falhou de vez; reprocesse pelo failed_jobs com php artisan queue:retry.', [
            ...$this->lead->logContext(),
            'exception' => $exception instanceof Throwable ? $exception::class : null,
            'status' => $exception instanceof RequestException ? $exception->response->status() : null,
        ]);
    }
}
