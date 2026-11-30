<?php

declare(strict_types=1);

function plansPanel(string $html, string $tab): string
{
    $start = strpos($html, 'id="planos-panel-' . $tab . '"');
    $end = strpos($html, $tab === 'company' ? 'id="planos-panel-person"' : 'id="momentos"', (int) $start);

    return substr($html, (int) $start, (int) $end - (int) $start);
}

it('places the plans section right below the financial stress section', function (): void {
    $this->get(route('site.home'))
        ->assertOk()
        ->assertSeeInOrder([
            'id="challenge"',
            'O estresse financeiro',
            'id="planos"',
            'Planos Flamma',
            'id="momentos"',
        ], false);
});

it('shows the header and both tabs with the company tab selected first', function (): void {
    $this->get(route('site.home'))
        ->assertOk()
        ->assertSee('O plano acompanha o', false)
        ->assertSee('Soluções completas para pessoas e empresas. Escolha por onde começar.')
        ->assertSee('Para a minha empresa')
        ->assertSee('RH, lideranças e times')
        ->assertSee('Para mim')
        ->assertSee('Pessoa física')
        ->assertSee("tab: 'company'", false);
});

it('exposes the tabs to assistive technology', function (): void {
    $this->get(route('site.home'))
        ->assertOk()
        ->assertSee('role="tablist"', false)
        ->assertSee('role="tab"', false)
        ->assertSee('role="tabpanel"', false)
        ->assertSee('aria-controls="planos-panel-company"', false)
        ->assertSee('aria-controls="planos-panel-person"', false);
});

it('describes the Cuidado plan for companies without any price', function (): void {
    $html = $this->get(route('site.home'))->assertOk()->getContent();

    $panel = plansPanel($html, 'company');

    expect($panel)
        ->toContain('Plano')
        ->toContain('Cuidado')
        ->toContain('Educação + cuidado individual para um time mais tranquilo, produtivo e preparado para o futuro.')
        ->toContain('Campanhas do calendário padrão Flamma')
        ->toContain('Atendimento individual com planejador financeiro')
        ->toContain('2 palestras personalizadas por ano')
        ->toContain('Reunião mensal de indicadores')
        ->toContain('2 ativações personalizadas por semestre')
        ->toContain('Nossos consultores montam o escopo junto com o seu RH.')
        ->not->toContain('R$');
});

it('describes the Para Você plan with the four benefits', function (): void {
    $html = $this->get(route('site.home'))->assertOk()->getContent();

    $panel = plansPanel($html, 'person');

    expect($panel)
        ->toContain('Cuidado financeiro no seu ritmo, com o suporte de um especialista.')
        ->toContain('Atendimento individual com planejador financeiro')
        ->toContain('Relatórios personalizados')
        ->toContain('Conteúdos e Trilhas')
        ->toContain('Acesso ao Canal de Produtos')
        ->toContain('Fale com a gente para começar o seu acompanhamento.');
});

it('reads the Para Você price from the configuration', function (int $price, string $whole): void {
    config(['services.plans.personal.price' => $price]);

    $html = $this->get(route('site.home'))->assertOk()->getContent();

    expect(plansPanel($html, 'person'))
        ->toContain('A partir de')
        ->toContain('>' . $whole . '<')
        ->toContain(',00');
})->with([
    'default plan' => [204, '204'],
    'changed plan' => [250, '250'],
]);

it('sends the quote button to WhatsApp with a message about the Cuidado plan', function (): void {
    config(['services.whatsapp.url' => 'https://wa.me/5511999999999?text=Flamma']);

    $html = $this->get(route('site.home'))->assertOk()->getContent();

    expect(plansPanel($html, 'company'))
        ->toContain('https://wa.me/5511999999999?text=')
        ->toContain(rawurlencode('Quero uma cotação personalizada do Plano Cuidado'))
        ->not->toContain('text=Flamma');
});

it('sends the Para Você button to the sign up screen', function (): void {
    $html = $this->get(route('site.home'))->assertOk()->getContent();

    expect(plansPanel($html, 'person'))->toContain('href="' . route('filament.app.auth.register') . '"');
});

it('links the secrecy explanation to WhatsApp with its own message', function (): void {
    config(['services.whatsapp.url' => 'https://wa.me/5511999999999?text=Flamma']);

    $this->get(route('site.home'))
        ->assertOk()
        ->assertSee('Sigilo total: o que é conversado com o consultor fica entre vocês.')
        ->assertSee('Como cuidamos disso')
        ->assertSee('https://wa.me/5511999999999?text=', false)
        ->assertSee(rawurlencode('Quero entender como a Flamma cuida do sigilo'), false);
});
