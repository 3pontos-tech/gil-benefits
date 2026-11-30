<?php

declare(strict_types=1);

namespace App\Support\Whatsapp;

use Illuminate\Support\Str;

/**
 * Regras do widget flutuante de atendimento pelo WhatsApp (Suporte + Fale com o Flamma).
 *
 * Os números vêm do mesmo lugar de sempre: WHATSAPP_SUPPORT_PHONE para o suporte e
 * WHATSAPP_URL (o link dos CTAs comerciais) para o comercial.
 */
final class WhatsappWidget
{
    /**
     * Rotas em que o widget não aparece: login dos painéis e checkout (escolha de plano).
     *
     * @var list<string>
     */
    public const array HIDDEN_ROUTES = [
        'filament.*.auth.login',
        'filament.*.pages.available-subscriptions',
    ];

    public static function supportPhone(): string
    {
        return self::digits((string) config('services.whatsapp.support_phone'));
    }

    /**
     * Extrai o número do link comercial (ex.: https://wa.me/5511976205711?text=Flamma).
     */
    public static function commercialPhone(): string
    {
        $url = Str::before((string) config('services.whatsapp.url'), '?');

        return self::digits(Str::afterLast($url, '/'));
    }

    public static function link(string $phone, string $message): string
    {
        return 'https://wa.me/' . $phone . '?text=' . rawurlencode($message);
    }

    public static function hiddenOnRoute(?string $routeName): bool
    {
        return filled($routeName) && Str::is(self::HIDDEN_ROUTES, $routeName);
    }

    private static function digits(string $value): string
    {
        return (string) preg_replace('/\D/', '', $value);
    }
}
