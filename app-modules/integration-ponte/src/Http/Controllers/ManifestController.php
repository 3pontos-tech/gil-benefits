<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationPonte\Http\Controllers;

use Illuminate\Http\JsonResponse;
use stdClass;

/**
 * What Ponte may ask this system: how a person is identified and which lookups exist. After a
 * change here, Ponte only sees it once somebody fetches the manifest again in its console.
 */
final class ManifestController
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            // Ponte asks for the whole CPF and checks it, but sends only its first 3 digits.
            'identifiers' => ['email', 'cpf_prefix'],
            'attributes' => ['type' => 'object'],
            'capabilities' => [
                [
                    'name' => 'empresas',
                    'description' => 'As empresas da pessoa na Flamma, para o chamado dizer de qual se trata.',
                    'level' => 'identified',
                    'input_schema' => ['type' => 'object'],
                    'output_schema' => [
                        'type' => 'object',
                        'required' => ['options'],
                        'properties' => [
                            'options' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'required' => ['value', 'label'],
                                    'properties' => [
                                        'value' => ['type' => 'string'],
                                        'label' => ['type' => 'string'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'agent_card' => [
                        'when_to_use' => 'O chamado precisa dizer de qual empresa da pessoa se trata.',
                    ],
                    // An object, not a list: [] would encode as a JSON array and be refused.
                    'example_input' => new stdClass,
                ],
            ],
        ]);
    }
}
