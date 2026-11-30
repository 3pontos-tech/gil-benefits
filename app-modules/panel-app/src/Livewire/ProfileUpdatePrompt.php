<?php

declare(strict_types=1);

namespace TresPontosTech\PanelApp\Livewire;

use App\Models\Users\User;
use App\Support\PostHog\PostHog;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use TresPontosTech\PanelApp\Actions\CheckProfileCompletenessAction;
use TresPontosTech\PanelApp\Filament\Pages\EditUserProfile;

class ProfileUpdatePrompt extends Component
{
    public const string DISMISSED_SESSION_KEY = 'panel-app.profile_update_prompt.dismissed';

    public const string VIEWED_SESSION_KEY = 'panel-app.profile_update_prompt.viewed';

    public const string FOCUS_PHONE_QUERY = 'phone';

    public bool $visible = false;

    public function mount(CheckProfileCompletenessAction $checkProfileCompleteness): void
    {
        $user = $this->user();

        $this->visible = $user instanceof User
            && $user->detail !== null
            && ! $checkProfileCompleteness->handle($user)
            && ! session()->get(self::DISMISSED_SESSION_KEY, false);

        if ($this->visible && ! session()->get(self::VIEWED_SESSION_KEY, false)) {
            session()->put(self::VIEWED_SESSION_KEY, true);
            $this->track('profile_update_popup_viewed');
        }
    }

    public function dismiss(string $method): void
    {
        if (! $this->visible) {
            return;
        }

        $this->close();
        $this->track('profile_update_popup_dismissed', [
            'method' => $method === 'later' ? 'later' : 'close',
        ]);
    }

    public function update(): void
    {
        if ($this->visible) {
            $this->close();
            $this->track('profile_update_popup_cta_clicked');
        }

        $this->redirect(EditUserProfile::getUrl(['focus' => self::FOCUS_PHONE_QUERY]));
    }

    public function render(): View
    {
        return view('filament.app.profile-update-prompt');
    }

    private function close(): void
    {
        session()->put(self::DISMISSED_SESSION_KEY, true);
        $this->visible = false;
    }

    /**
     * @param  array<string, string>  $properties
     */
    private function track(string $event, array $properties = []): void
    {
        $user = $this->user();

        if ($user instanceof User) {
            resolve(PostHog::class)->capture((string) $user->getKey(), $event, $properties);
        }
    }

    private function user(): ?User
    {
        $user = Filament::auth()->user();

        return $user instanceof User ? $user : null;
    }
}
