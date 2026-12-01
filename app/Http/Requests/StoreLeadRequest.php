<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\Leads\BrazilianPhone;
use App\Support\Leads\LeadAttribution;
use App\Support\Leads\LeadData;
use App\Support\Leads\LeadQuiz;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeadRequest extends FormRequest
{
    /**
     * Campo-armadilha do modal: invisível para gente, preenchido por robô.
     */
    public const string HONEYPOT = 'website';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'submission_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => [
                'required',
                'string',
                'max:32',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (BrazilianPhone::normalize((string) $value) === null) {
                        $fail('Informe um telefone brasileiro válido, com DDD.');
                    }
                },
            ],
            'answers' => ['nullable', 'array'],
            'origin_page' => ['nullable', 'string', 'max:200'],
            'origin_label' => ['nullable', 'string', 'max:120'],
            self::HONEYPOT => ['nullable', 'string'],
        ];

        // Só as respostas de múltipla escolha do quiz, e só com valores que ele oferece.
        foreach (LeadQuiz::steps() as $step) {
            if (isset($step['options'])) {
                $rules['answers.' . $step['key']] = [
                    'nullable',
                    Rule::in(array_column($step['options'], 'value')),
                ];
            }
        }

        return $rules;
    }

    public function isFromBot(): bool
    {
        return filled($this->input(self::HONEYPOT));
    }

    public function toLeadData(): LeadData
    {
        $phone = BrazilianPhone::normalize($this->string('phone')->toString());

        $choiceKeys = array_column(
            array_filter(LeadQuiz::steps(), fn (array $step): bool => isset($step['options'])),
            'key',
        );

        $answers = array_filter(
            array_intersect_key($this->array('answers'), array_flip($choiceKeys)),
            fn (mixed $value): bool => is_string($value) && $value !== '',
        );

        return new LeadData(
            submissionId: $this->string('submission_id')->toString(),
            name: $this->string('name')->trim()->toString(),
            email: $this->string('email')->trim()->lower()->toString(),
            ddi: $phone['ddi'] ?? BrazilianPhone::DDI,
            phone: $phone['phone'] ?? '',
            answers: $answers,
            // A campanha vem da sessão do servidor, nunca do corpo da requisição.
            attribution: LeadAttribution::current($this),
            originPage: $this->input('origin_page'),
            originLabel: $this->input('origin_label'),
        );
    }
}
