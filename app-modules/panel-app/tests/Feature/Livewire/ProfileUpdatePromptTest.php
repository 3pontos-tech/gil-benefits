<?php

declare(strict_types=1);

use App\Filament\FilamentPanel;
use App\Models\Users\Detail;
use App\Models\Users\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use TresPontosTech\Company\Models\Company;
use TresPontosTech\PanelApp\Actions\CheckProfileCompletenessAction;
use TresPontosTech\PanelApp\Filament\Pages\EditUserProfile;
use TresPontosTech\PanelApp\Livewire\ProfileUpdatePrompt;
use TresPontosTech\User\Database\Factories\UserAnamneseFactory;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Livewire\livewire;

beforeEach(function (): void {
    $this->employee = actingAsEmployee();
    $this->company = filament()->getTenant();
    UserAnamneseFactory::new()->recycle($this->employee)->create();
});

function promptDetailFor(User $user, ?string $phone): Detail
{
    return Detail::factory()->recycle($user)->create(['phone_number' => $phone]);
}

function dashboardUrl(Company $company): string
{
    return route('filament.app.pages.user-dashboard', ['tenant' => $company->slug]);
}

describe('who sees it', function (): void {
    it('shows the prompt with the Figma copy when the phone is blank', function (): void {
        promptDetailFor($this->employee, null);

        livewire(ProfileUpdatePrompt::class)
            ->assertSet('visible', true)
            ->assertSee('Seu perfil precisa de uma')
            ->assertSee('atualização.')
            ->assertSee('Com seus dados em dia, a orientação acompanha o seu momento e os avisos das sessões chegam certinho para você.')
            ->assertSee('Seus dados ficam entre você e a Flamma. A sua empresa não tem acesso.')
            ->assertSee('Agora não')
            ->assertSee('Atualizar agora')
            ->assertSeeHtml('aria-label="Fechar"');
    });

    it('shows the prompt when the name is blank', function (): void {
        promptDetailFor($this->employee, '+5511987654321');
        $this->employee->update(['name' => '']);

        livewire(ProfileUpdatePrompt::class)->assertSet('visible', true);
    });

    it('shows the prompt when the email is blank', function (): void {
        promptDetailFor($this->employee, '+5511987654321');
        $this->employee->update(['email' => '']);

        livewire(ProfileUpdatePrompt::class)->assertSet('visible', true);
    });

    it('never shows the prompt to a complete profile', function (): void {
        promptDetailFor($this->employee, '+5511987654321');

        livewire(ProfileUpdatePrompt::class)
            ->assertSet('visible', false)
            ->assertDontSee('Seu perfil precisa de uma');
    });

    it('never shows the prompt to an account without details, which has nowhere to keep the phone', function (): void {
        livewire(ProfileUpdatePrompt::class)
            ->assertSet('visible', false)
            ->assertDontSee('Seu perfil precisa de uma');

        get(dashboardUrl($this->company))
            ->assertOk()
            ->assertDontSee('fi-ap-profile-prompt', escape: false);
    });

    it('shows the prompt without looking at the subscription', function (): void {
        $user = User::factory()->employee()->create();
        promptDetailFor($user, null);
        actingAs($user);

        livewire(ProfileUpdatePrompt::class)->assertSet('visible', true);
    });
});

describe('where it shows', function (): void {
    it('renders on the client home', function (): void {
        promptDetailFor($this->employee, null);

        get(dashboardUrl($this->company))
            ->assertOk()
            ->assertSee('fi-ap-profile-prompt', escape: false)
            ->assertSee('Seu perfil precisa de uma');
    });

    it('stays off the profile page', function (): void {
        promptDetailFor($this->employee, null);
        filament()->setTenant(null);

        get(EditUserProfile::getUrl())
            ->assertOk()
            ->assertDontSee('fi-ap-profile-prompt', escape: false);
    });

    it('keeps sending a subscriber with an unfinished anamnese to the anamnese', function (): void {
        promptDetailFor($this->employee, null);
        $this->employee->anamnese()->delete();

        $response = get(dashboardUrl($this->company));

        $response->assertRedirect();

        expect($response->headers->get('Location'))->toContain('anamnese');
    });
});

describe('dismissing', function (): void {
    it('closes on later or on the X without touching the profile', function (string $method): void {
        promptDetailFor($this->employee, null);
        $before = $this->employee->fresh()->only(['name', 'email', 'updated_at']);

        livewire(ProfileUpdatePrompt::class)
            ->call('dismiss', $method)
            ->assertSet('visible', false)
            ->assertDontSee('Seu perfil precisa de uma');

        expect($this->employee->fresh()->only(['name', 'email', 'updated_at']))->toEqual($before)
            ->and($this->employee->detail()->value('phone_number'))->toBeNull();
    })->with(['later', 'close']);

    it('stays closed for the rest of the session', function (): void {
        promptDetailFor($this->employee, null);

        livewire(ProfileUpdatePrompt::class)->call('dismiss', 'later');

        livewire(ProfileUpdatePrompt::class)->assertSet('visible', false);

        get(dashboardUrl($this->company))->assertDontSee('fi-ap-profile-prompt', escape: false);
    });

    it('comes back on the next login while the profile is incomplete', function (): void {
        promptDetailFor($this->employee, null);

        livewire(ProfileUpdatePrompt::class)->call('dismiss', 'close');
        post(route('filament.app.auth.logout'));

        filament()->setCurrentPanel(FilamentPanel::User->value);
        actingAs($this->employee);
        filament()->setTenant($this->company);

        livewire(ProfileUpdatePrompt::class)->assertSet('visible', true);
    });
});

describe('updating', function (): void {
    it('sends the person to the profile with the phone in focus', function (): void {
        promptDetailFor($this->employee, null);

        livewire(ProfileUpdatePrompt::class)
            ->call('update')
            ->assertRedirect(EditUserProfile::getUrl(['focus' => 'phone']));
    });

    it('does not come back in the same session after leaving the profile unsaved', function (): void {
        promptDetailFor($this->employee, null);

        livewire(ProfileUpdatePrompt::class)->call('update');

        livewire(ProfileUpdatePrompt::class)->assertSet('visible', false);
    });

    it('focuses the phone only when the prompt asks for it', function (?string $focus, bool $autofocused): void {
        promptDetailFor($this->employee, null);
        filament()->setTenant(null);

        $phone = Livewire::withQueryParams($focus === null ? [] : ['focus' => $focus])
            ->test(EditUserProfile::class)
            ->instance()
            ->getSchema('form')
            ?->getFlatFields(withHidden: true)['phone_number'] ?? null;

        expect($phone?->isAutofocused())->toBe($autofocused);
    })->with([
        'from the prompt' => ['phone', true],
        'plain visit' => [null, false],
    ]);

    it('stops showing once the phone is saved', function (): void {
        promptDetailFor($this->employee, null);
        filament()->setTenant(null);

        livewire(EditUserProfile::class)
            ->fillForm(['phone_number' => '+5511987654321'])
            ->call('save')
            ->assertHasNoFormErrors();

        actingAs($this->employee->fresh());

        expect(resolve(CheckProfileCompletenessAction::class)->handle($this->employee->fresh()))->toBeTrue();
        livewire(ProfileUpdatePrompt::class)->assertSet('visible', false);
    });
});

describe('tracking', function (): void {
    beforeEach(function (): void {
        config(['services.posthog.key' => 'phc_test']);
        Http::fake();
        promptDetailFor($this->employee, null);
    });

    it('tracks the view once per login', function (): void {
        livewire(ProfileUpdatePrompt::class);
        livewire(ProfileUpdatePrompt::class);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['event'] === 'profile_update_popup_viewed'
            && $request['distinct_id'] === $this->employee->getKey()
            && $request['properties'] === ['source' => 'flamma', '$geoip_disable' => true]);
    });

    it('tracks how the prompt was dismissed', function (string $method): void {
        livewire(ProfileUpdatePrompt::class)->call('dismiss', $method);

        Http::assertSent(fn (Request $request): bool => $request['event'] === 'profile_update_popup_dismissed'
            && $request['properties'] === ['method' => $method, 'source' => 'flamma', '$geoip_disable' => true]);
    })->with(['later', 'close']);

    it('tracks the update click before leaving for the profile', function (): void {
        livewire(ProfileUpdatePrompt::class)
            ->call('update')
            ->assertRedirect(EditUserProfile::getUrl(['focus' => 'phone']));

        Http::assertSent(fn (Request $request): bool => $request['event'] === 'profile_update_popup_cta_clicked'
            && $request['properties'] === ['source' => 'flamma', '$geoip_disable' => true]);
    });

    it('keeps working with PostHog off', function (): void {
        config(['services.posthog.key' => null]);

        livewire(ProfileUpdatePrompt::class)
            ->assertSet('visible', true)
            ->call('dismiss', 'later')
            ->assertSet('visible', false);

        Http::assertNothingSent();
    });
});
