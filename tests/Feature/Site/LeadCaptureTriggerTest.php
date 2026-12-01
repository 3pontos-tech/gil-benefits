<?php

declare(strict_types=1);

beforeEach(function (): void {
    config([
        'services.whatsapp.url' => 'https://wa.me/5511999999999?text=Flamma',
        'services.whatsapp.support_phone' => '5511888888888',
    ]);
});

it('marks every WhatsApp contact button with the capture trigger', function (string $route, int $expected): void {
    $html = $this->get(route($route))->assertOk()->getContent();

    preg_match_all('#<a\b[^>]*href="https://wa\.me/5511999999999\?text=Flamma"[^>]*>#s', $html, $matches);

    // O link de dentro do modal é o destino final: ele não pode abrir o próprio modal.
    $buttons = array_values(array_filter(
        $matches[0],
        fn (string $tag): bool => ! str_contains($tag, 'data-lead-capture-destination'),
    ));

    expect($buttons)->toHaveCount($expected);

    foreach ($buttons as $tag) {
        expect($tag)->toContain('data-lead-capture');
    }
})->with([
    'home' => ['site.home', 4],
    'companies' => ['site.companies', 3],
    'collaborator' => ['site.collaborator', 1],
]);

it('renders the capture modal with an accessible dialog and the link fallback', function (string $route): void {
    $this->get(route($route))
        ->assertOk()
        ->assertSee('data-lead-capture-modal', false)
        ->assertSee('role="dialog"', false)
        ->assertSee('aria-modal="true"', false)
        ->assertSee('aria-labelledby="lead-capture-title"', false)
        ->assertSee('lead-capture:open.window', false);
})->with(['site.home', 'site.companies', 'site.collaborator', 'site.privacy']);

it('does not intercept the support WhatsApp link', function (): void {
    $html = $this->get(route('site.home'))->assertOk()->getContent();

    preg_match('#<a\b[^>]*data-support-whatsapp[^>]*>#s', $html, $support);

    expect($support)->not->toBeEmpty()
        ->and($support[0])->not->toContain('data-lead-capture');
});

it('does not intercept links that are not WhatsApp contact buttons', function (): void {
    $html = $this->get(route('site.home'))->assertOk()->getContent();

    preg_match_all('#<a\b[^>]*data-lead-capture[^>]*>#s', $html, $intercepted);

    foreach ($intercepted[0] as $tag) {
        expect($tag)->toContain('https://wa.me/5511999999999');
    }

    // O botão de dentro do modal segue o link: se fosse interceptado, o modal abriria a si mesmo.
    preg_match('#<a\b[^>]*data-lead-capture-destination[^>]*>#s', $html, $destination);

    expect($destination)->not->toBeEmpty()
        ->and($destination[0])->not->toMatch('#data-lead-capture(?![-\w])#');
});

it('also marks the buttons that carry their own whatsapp message', function (): void {
    $html = $this->get(route('site.home'))->assertOk()->getContent();

    preg_match_all('#<a\b[^>]*href="https://wa\.me/5511999999999\?text=[^"]*"[^>]*>#s', $html, $matches);

    // O link de dentro do modal e os canais do widget de atendimento não são botões de contato do site.
    $buttons = array_filter(
        $matches[0],
        fn (string $tag): bool => ! str_contains($tag, 'data-lead-capture-destination')
            && ! str_contains($tag, 'data-whatsapp-channel'),
    );

    // Os quatro botões do link padrão e os dois da seção de planos, cada um com o seu texto.
    expect($buttons)->toHaveCount(6);

    foreach ($buttons as $tag) {
        expect($tag)->toContain('data-lead-capture');
    }
});

it('does not intercept any channel of the attendance widget', function (): void {
    $html = $this->get(route('site.home'))->assertOk()->getContent();

    preg_match_all('#<a\b[^>]*data-whatsapp-channel[^>]*>#s', $html, $channels);

    // O widget leva direto ao WhatsApp: tanto o Suporte quanto o comercial.
    expect($channels[0])->not->toBeEmpty();

    foreach ($channels[0] as $tag) {
        expect($tag)->not->toMatch('#data-lead-capture(?![-\w])#');
    }
});
