<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use TresPontosTech\Leads\DTOs\LeadData;
use TresPontosTech\Leads\Support\BrazilianPhone;
use TresPontosTech\Leads\Support\LeadAttribution;
use TresPontosTech\Leads\Support\LeadQuiz;

class StoreLeadRequest extends FormRequest
{
    public const string HONEYPOT = 'website';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'submission_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc,filter', 'max:190'],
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

        foreach (LeadQuiz::choiceValues() as $key => $values) {
            $rules['answers.' . $key] = ['nullable', Rule::in($values)];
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

        $answers = array_filter(
            array_intersect_key($this->array('answers'), LeadQuiz::choiceValues()),
            fn (mixed $value): bool => is_string($value) && $value !== '',
        );

        return new LeadData(
            submissionId: $this->string('submission_id')->toString(),
            name: $this->string('name')->trim()->toString(),
            email: $this->string('email')->trim()->lower()->toString(),
            ddi: $phone['ddi'] ?? BrazilianPhone::DDI,
            phone: $phone['phone'] ?? '',
            answers: $answers,
            attribution: LeadAttribution::current($this),
            originPage: $this->input('origin_page'),
            originLabel: $this->input('origin_label'),
        );
    }
}
