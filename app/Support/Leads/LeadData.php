<?php

declare(strict_types=1);

namespace App\Support\Leads;

/**
 * O lead como o backend recebe do modal, já validado: é o que a fila carrega até o CRM.
 */
final readonly class LeadData
{
    /**
     * @param  array<string, string>  $answers  respostas do quiz por key (LeadQuiz)
     * @param  array<string, string>  $attribution  campanha da entrada (LeadAttribution)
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

    /**
     * Contexto de log sem dado pessoal em claro: e-mail e telefone saem mascarados.
     *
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
        return str_repeat('*', max(strlen($phone) - 2, 0)) . substr($phone, -2);
    }
}
