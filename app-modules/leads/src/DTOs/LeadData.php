<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\DTOs;

use TresPontosTech\Leads\Enums\ContactWindowEnum;
use TresPontosTech\Leads\Enums\LeadProfileEnum;
use TresPontosTech\Leads\Enums\TeamSizeEnum;

final readonly class LeadData
{
    /**
     * @param  array<string, string>  $answers
     * @param  array<string, string>  $attribution
     */
    public function __construct(
        public string $submissionId,
        public string $name,
        public string $email,
        public string $ddi,
        public string $phone,
        public array $answers,
        public array $attribution,
        public ?string $originPage = null,
        public ?string $originLabel = null,
    ) {}

    public function profile(): ?LeadProfileEnum
    {
        return LeadProfileEnum::tryFrom($this->answers['profile'] ?? '');
    }

    public function teamSize(): ?TeamSizeEnum
    {
        return TeamSizeEnum::tryFrom($this->answers['team_size'] ?? '');
    }

    public function contactWindow(): ?ContactWindowEnum
    {
        return ContactWindowEnum::tryFrom($this->answers['contact_window'] ?? '');
    }

    /**
     * @return array<string, string|null>
     */
    public function logContext(): array
    {
        return [
            'submission_id' => $this->submissionId,
            'email' => self::maskEmail($this->email),
            'phone' => self::maskPhone($this->phone),
            'origin_page' => $this->originPage,
            'origin_label' => $this->originLabel,
        ];
    }

    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        if ($domain === '') {
            return '***';
        }

        return mb_substr($local, 0, 1) . '***@' . $domain;
    }

    public static function maskPhone(string $phone): string
    {
        return str_repeat('*', max(mb_strlen($phone) - 2, 0)) . mb_substr($phone, -2);
    }
}
