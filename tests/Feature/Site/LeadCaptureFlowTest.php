<?php

declare(strict_types=1);

it('hands the quiz steps and the whatsapp fallback to the modal', function (): void {
    $html = $this->get(route('site.home'))->assertOk()->getContent();

    expect($html)
        ->toContain("Alpine.data('leadCapture'")
        ->toContain('x-data="leadCapture(')
        ->toContain('fallbackUrl:')
        ->toContain('x-trap.noscroll="isOpen"')
        // @js escapa aspas e acentos; estas keys só existem vindas de LeadQuiz::steps().
        ->toContain('team_size')
        ->toContain('contact_window');
});

it('registers the component before livewire starts alpine', function (): void {
    $html = $this->get(route('site.home'))->assertOk()->getContent();

    $registration = strpos($html, "Alpine.data('leadCapture'");
    $livewire = strpos($html, 'livewire.js');

    expect($registration)->toBeInt()
        ->and($livewire)->toBeInt()
        ->and($registration)->toBeLessThan($livewire);
});

it('prepares the phone field for numeric keyboards and announces errors', function (): void {
    $this->get(route('site.home'))
        ->assertOk()
        ->assertSee('x-bind:inputmode="isPhone ? \'numeric\'', false)
        ->assertSee('aria-label="DDI"', false)
        ->assertSee('id="lead-capture-error"', false)
        ->assertSee('role="alert"', false);
});

it('mirrors the server phone rules in the modal', function (): void {
    $this->get(route('site.home'))
        ->assertOk()
        ->assertSee("digits.startsWith('55')", false)
        ->assertSee('/^[1-9][1-9]/', false)
        ->assertSee("digits[2] !== '9'", false);
});

it('ends on the whatsapp link and reports the completed lead', function (): void {
    $this->get(route('site.collaborator'))
        ->assertOk()
        ->assertSee('data-lead-capture-done', false)
        ->assertSee('Abrir conversa no WhatsApp')
        ->assertSee('lead-capture:completed', false);
});

it('shows the longest path in the progress bar until the profile is chosen', function (): void {
    $this->get(route('site.home'))
        ->assertOk()
        ->assertSee('get progress()', false)
        ->assertSee('this.answers.profile ? this.path : this.steps', false)
        ->assertSee('in progress"', false);
});
