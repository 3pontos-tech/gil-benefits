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
];
