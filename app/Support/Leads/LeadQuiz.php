<?php

declare(strict_types=1);

namespace App\Support\Leads;

/**
 * Passos do modal de captura em um lugar só: o front monta o fluxo a partir daqui e
 * o envio ao CRM usa as mesmas keys e labels. O passo com `when` só aparece quando a
 * resposta de outro passo bate (o tamanho do time é só para empresa).
 */
final class LeadQuiz
{
    public const string PROFILE_COMPANY = 'company';

    public const string PROFILE_COLLABORATOR = 'collaborator';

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
                'options' => [
                    ['value' => self::PROFILE_COMPANY, 'label' => 'RH ou gestor de uma empresa'],
                    ['value' => self::PROFILE_COLLABORATOR, 'label' => 'Colaborador, quero indicar minha empresa'],
                ],
            ],
            [
                'key' => 'team_size',
                'type' => 'choice',
                'label' => 'Tamanho do time',
                'question' => 'Quantas pessoas tem o time?',
                'hint' => 'Isso nos ajuda a preparar a proposta.',
                'options' => [
                    ['value' => '5-15', 'label' => 'De 5 a 15 pessoas'],
                    ['value' => '16-30', 'label' => 'De 16 a 30 pessoas'],
                    ['value' => '31-70', 'label' => 'De 31 a 70 pessoas'],
                    ['value' => '71-150', 'label' => 'De 71 a 150 pessoas'],
                    ['value' => '150+', 'label' => 'Mais de 150 pessoas'],
                ],
                'when' => ['key' => 'profile', 'value' => self::PROFILE_COMPANY],
            ],
            [
                'key' => 'contact_window',
                'type' => 'choice',
                'label' => 'Melhor momento para contato',
                'question' => 'Qual o melhor momento para falarmos?',
                'hint' => 'Usamos isso para marcar o primeiro contato.',
                'options' => [
                    ['value' => 'morning', 'label' => 'Manhã'],
                    ['value' => 'afternoon', 'label' => 'Tarde'],
                    ['value' => 'evening', 'label' => 'Noite'],
                ],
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
     * Passos que a pessoa de fato percorre, dadas as respostas até aqui.
     *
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
}
