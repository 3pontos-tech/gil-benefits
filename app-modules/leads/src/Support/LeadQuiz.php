<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Support;

use TresPontosTech\Leads\Enums\ContactWindowEnum;
use TresPontosTech\Leads\Enums\LeadProfileEnum;
use TresPontosTech\Leads\Enums\TeamSizeEnum;

final class LeadQuiz
{
    /**
     * @return list<array{
     *     key: string,
     *     type: string,
     *     label: string,
     *     question: string,
     *     hint: string,
     *     placeholder?: string,
     *     options?: list<array{value: string, label: string}>,
     *     when?: array{key: string, value: string},
     * }>
     */
    public static function steps(): array
    {
        return [
            [
                'key' => 'profile',
                'type' => 'choice',
                'label' => 'Perfil',
                'question' => 'Olá! Você está falando como quem?',
                'hint' => 'Assim o consultor já sabe como te atender.',
                'options' => self::options(LeadProfileEnum::cases()),
            ],
            [
                'key' => 'team_size',
                'type' => 'choice',
                'label' => 'Tamanho do time',
                'question' => 'Quantas pessoas tem o time?',
                'hint' => 'Isso nos ajuda a preparar a proposta.',
                'options' => self::options(TeamSizeEnum::cases()),
                'when' => ['key' => 'profile', 'value' => LeadProfileEnum::Company->value],
            ],
            [
                'key' => 'contact_window',
                'type' => 'choice',
                'label' => 'Melhor momento para contato',
                'question' => 'Qual o melhor momento para falarmos?',
                'hint' => 'Usamos isso para marcar o primeiro contato.',
                'options' => self::options(ContactWindowEnum::cases()),
            ],
            [
                'key' => 'name',
                'type' => 'text',
                'label' => 'Nome',
                'question' => 'Como podemos te chamar?',
                'hint' => 'Só o primeiro nome já ajuda.',
                'placeholder' => 'Seu primeiro nome',
            ],
            [
                'key' => 'email',
                'type' => 'email',
                'label' => 'E-mail',
                'question' => 'Qual o seu e-mail?',
                'hint' => 'Enviamos o resumo da conversa para ele.',
                'placeholder' => 'nome@empresa.com',
            ],
            [
                'key' => 'phone',
                'type' => 'tel',
                'label' => 'Telefone',
                'question' => 'Qual o seu telefone com DDD?',
                'hint' => 'Caso a gente precise retomar o contato.',
                'placeholder' => '(11) 91234-5678',
            ],
        ];
    }

    /**
     * @param  array<string, string>  $answers
     * @return list<array<string, mixed>>
     */
    public static function path(array $answers): array
    {
        return array_values(array_filter(
            self::steps(),
            fn (array $step): bool => ! isset($step['when'])
                || ($answers[$step['when']['key']] ?? null) === $step['when']['value'],
        ));
    }

    /**
     * @return array<string, list<string>>
     */
    public static function choiceValues(): array
    {
        $values = [];

        foreach (self::steps() as $step) {
            if (isset($step['options'])) {
                $values[$step['key']] = array_column($step['options'], 'value');
            }
        }

        return $values;
    }

    /**
     * @param  list<LeadProfileEnum|TeamSizeEnum|ContactWindowEnum>  $cases
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $cases): array
    {
        return array_map(
            fn (LeadProfileEnum|TeamSizeEnum|ContactWindowEnum $case): array => ['value' => $case->value, 'label' => $case->getLabel()],
            $cases,
        );
    }
}
