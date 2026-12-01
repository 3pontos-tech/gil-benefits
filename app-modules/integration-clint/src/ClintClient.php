<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationClint;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Server-side only: the api-token never reaches the browser.
 */
class ClintClient
{
    /**
     * Só a credencial: com ela o contato é criado mesmo sem funil configurado.
     */
    public function isConfigured(): bool
    {
        return filled(config('clint.api_token'));
    }

    /**
     * Origem (funil) e estágio de entrada: sem eles o deal e a atividade são pulados.
     */
    public function hasFunnel(): bool
    {
        return filled(config('clint.origin_id')) && filled(config('clint.stage_id'));
    }

    public function originId(): string
    {
        return config()->string('clint.origin_id');
    }

    public function stageId(): string
    {
        return config()->string('clint.stage_id');
    }

    public function userId(): ?string
    {
        $userId = config('clint.user_id');

        return filled($userId) ? (string) $userId : null;
    }

    public function request(): PendingRequest
    {
        return Http::baseUrl(config()->string('clint.base_url'))
            ->withHeaders(['api-token' => config()->string('clint.api_token')])
            ->acceptJson()
            ->asJson()
            ->timeout(config()->integer('clint.timeout'));
    }
}
