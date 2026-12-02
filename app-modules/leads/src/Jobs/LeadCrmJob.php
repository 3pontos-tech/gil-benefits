<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Jobs;

use Closure;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Throwable;
use TresPontosTech\Leads\DTOs\LeadData;

abstract class LeadCrmJob implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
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

    public function failed(?Throwable $exception): void
    {
        Log::error('O envio do lead ao CRM falhou de vez; reprocesse pelo failed_jobs com php artisan queue:retry.', [
            ...$this->lead->logContext(),
            'step' => static::class,
            'exception' => $exception instanceof Throwable ? $exception::class : null,
            'status' => $exception instanceof RequestException ? $exception->response->status() : null,
        ]);
    }

    /**
     * @param  Closure(): void  $work
     *
     * @throws Throwable
     */
    protected function guard(Closure $work): void
    {
        try {
            $work();
        } catch (RequestException $requestException) {
            if (in_array($requestException->response->status(), self::PERMANENT_STATUSES, true)) {
                $this->fail($requestException);

                return;
            }

            throw $requestException;
        }
    }
}
