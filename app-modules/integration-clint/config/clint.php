<?php

declare(strict_types=1);

return [
    // Credencial só do servidor: nunca vai para o navegador nem para o front.
    'api_token' => env('CLINT_API_TOKEN'),
    'base_url' => env('CLINT_BASE_URL', 'https://api.clint.digital'),
    'timeout' => (int) env('CLINT_TIMEOUT', 10),

    // Origem (funil) "Site" e estágio de entrada "Base" onde os leads do modal caem.
    'origin_id' => env('CLINT_ORIGIN_ID'),
    'stage_id' => env('CLINT_STAGE_ID'),
    // Opcional: sem dono, o deal fica para distribuição posterior no Clint.
    'user_id' => env('CLINT_USER_ID'),

    // Tipo da atividade de pedido de contato no deal: TASK, SCHEDULE ou WHATSAPP (a decidir com o comercial).
    'activity' => [
        'type' => env('CLINT_ACTIVITY_TYPE', 'TASK'),
    ],

    /*
     * Campos do contato no Clint, pela chave (slug) que GET /v1/account/fields devolve.
     * Os oito parâmetros de campanha (utm_*, gclid, gbraid, wbraid) já existem na conta e
     * usam a própria chave. Os abaixo precisam ser criados no Clint: o Clint descarta em
     * silêncio um campo que não existe, e `php artisan clint:check-fields` aponta o que falta.
     */
    'contact_fields' => [
        'profile' => 'perfil',
        'team_size' => 'tamanho_do_time',
        'contact_window' => 'melhor_momento',
        'origin_page' => 'pagina_de_origem',
        'origin_label' => 'botao_de_origem',
    ],

    // O Clint cria a tag pelo nome na primeira vez que ela é aplicada.
    'tags' => [
        'site' => 'site-flamma',
        'profile' => [
            'company' => 'empresa',
            'collaborator' => 'colaborador',
        ],
    ],
];
