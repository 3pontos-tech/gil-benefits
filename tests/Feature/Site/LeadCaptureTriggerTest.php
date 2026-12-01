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

    $links = preg_match_all(
        '#<a\b[^>]*href="https://wa\.me/5511999999999\?text=Flamma"[^>]*>#s',
        $html,
        $matches,
    );

    expect($links)->toBe($expected);

    foreach ($matches[0] as $tag) {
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
});
