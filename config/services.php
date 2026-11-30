<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'highlevel' => [
        'key' => env('HIGHLEVEL_ACCESS_KEY_ID'),
        'secret' => env('HIGHLEVEL_SECRET_ACCESS_KEY'),
        'location' => env('HIGHLEVEL_DEFAULT_LOCATION', 'EWmwbQiyuqttgLJ8CUMk'),
        'pipeline' => env('HIGHLEVEL_DEFAULT_PIPELINE', 'miSaf2ppCkOQd6icQu9e'),
        'version' => env('HIGHLEVEL_API_VERSION', '2021-07-28'),
        'calendar' => env('HIGHLEVEL_CALENDAR_ID', 'lAwKkZ3QFKKGSrFPTXNf'),
        'company' => env('HIGHLEVEL_COMPANY_ID', 'qaCJB3XmO2nXwz6GeQbk'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'barte' => [
        'base_url' => env('BARTE_BASE_URL', 'www.barte.com'),
        'api_key' => env('BARTE_API_KEY', '12381376189'),
        'webhook_secret' => env('BARTE_WEBHOOK_SECRET'),
    ],

    'plans' => [
        'personal' => [
            'price' => (float) env('SITE_PERSONAL_PLAN_PRICE', 204),
        ],
    ],

    'whatsapp' => [
        'url' => env('WHATSAPP_URL', 'https://wa.me/5511976205711?text=Flamma'),
        'support_phone' => env('WHATSAPP_SUPPORT_PHONE'),
    ],

    /*
     * Vídeo comercial do hero, no disco `site-assets`. Sem o bucket configurado (dev
     * local, testes) o hero mostra só o poster. Os nomes são versionados e nunca
     * sobrescritos: vídeo novo sobe com nome novo, e só esta lista muda.
     */
    'hero_video' => [
        'enabled' => filled(env('SITE_ASSETS_R2_BUCKET')),
        'renditions' => [
            'hd' => 'hero/flamma-comercial-v2-1080p.mp4',
            'sd' => 'hero/flamma-comercial-v2-720p.mp4',
        ],
    ],

    'posthog' => [
        'key' => env('POSTHOG_KEY'),
        'host' => env('POSTHOG_HOST', 'https://us.i.posthog.com'),
    ],

    'contact' => [
        'email' => env('CONTACT_EMAIL', 'contato@flammabeneficios.com.br'),
        'phone' => env('CONTACT_PHONE', '+55 11 97620-5711'),
        'legal_name' => env('CONTACT_LEGAL_NAME'),
        'cnpj' => env('CONTACT_CNPJ'),
    ],

];
