<?php

declare(strict_types=1);

return [
    'api_token' => env('CLINT_API_TOKEN'),
    'base_url' => env('CLINT_BASE_URL', 'https://api.clint.digital'),
    'timeout' => (int) env('CLINT_TIMEOUT', 10),
    'connect_timeout' => (int) env('CLINT_CONNECT_TIMEOUT', 3),

    'origin_id' => env('CLINT_ORIGIN_ID'),
    'stage_id' => env('CLINT_STAGE_ID'),
    'user_id' => env('CLINT_USER_ID'),

    'activity' => [
        'type' => env('CLINT_ACTIVITY_TYPE', 'TASK'),
    ],

    'contact_fields' => [
        'profile' => 'perfil',
        'team_size' => 'tamanho_do_time',
        'contact_window' => 'melhor_momento',
        'origin_page' => 'pagina_de_origem',
        'origin_label' => 'botao_de_origem',
    ],

    'tags' => [
        'site' => 'site-flamma',
        'profile' => [
            'company' => 'empresa',
            'collaborator' => 'colaborador',
        ],
    ],
];
