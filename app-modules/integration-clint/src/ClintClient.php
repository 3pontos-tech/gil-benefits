<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationClint;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use TresPontosTech\IntegrationClint\Enums\ClintActivityTypeEnum;

class ClintClient
{
    public function isConfigured(): bool
    {
        return filled(config('clint.api_token'));
    }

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

    public function activityType(): ClintActivityTypeEnum
    {
        $type = config('clint.activity.type');

        return filled($type) ? ClintActivityTypeEnum::from((string) $type) : ClintActivityTypeEnum::Task;
    }

    public function request(): PendingRequest
    {
        return Http::baseUrl(config()->string('clint.base_url'))
            ->withHeaders(['api-token' => config()->string('clint.api_token')])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(config()->integer('clint.connect_timeout'))
            ->timeout(config()->integer('clint.timeout'));
    }
}
