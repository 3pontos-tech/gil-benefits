<div>
    @if ($visible)
        <div
            x-data="{ open: true }"
            x-show="open"
            x-on:keydown.escape.window="if (open) { open = false; $wire.dismiss('close') }"
            class="fi-ap-profile-prompt"
        >
            <div
                x-trap.noscroll="open"
                role="dialog"
                aria-modal="true"
                aria-labelledby="fi-ap-profile-prompt-title"
                aria-describedby="fi-ap-profile-prompt-description"
                class="fi-ap-profile-prompt-panel"
            >
                <button
                    type="button"
                    x-on:click="open = false; $wire.dismiss('close')"
                    class="fi-ap-profile-prompt-close"
                    aria-label="{{ __('panel-app::profile.update_prompt.close') }}"
                >
                    <img src="{{ asset('svg/profile-update/close.svg') }}" width="24" height="24" alt="">
                </button>

                <div class="fi-ap-profile-prompt-body">
                    <img src="{{ asset('svg/profile-update/user-circle-gear.svg') }}" width="54" height="54" alt="">

                    <div class="fi-ap-profile-prompt-texts">
                        <h2 id="fi-ap-profile-prompt-title" class="fi-ap-profile-prompt-title">
                            {{ __('panel-app::profile.update_prompt.title') }}
                            <span class="fi-ap-profile-prompt-highlight">{{ __('panel-app::profile.update_prompt.title_highlight') }}</span>
                        </h2>

                        <p id="fi-ap-profile-prompt-description" class="fi-ap-profile-prompt-description">
                            {{ __('panel-app::profile.update_prompt.description') }}
                        </p>

                        <div class="fi-ap-profile-prompt-privacy">
                            <img src="{{ asset('svg/profile-update/lock.svg') }}" width="24" height="24" alt="">
                            <p>{{ __('panel-app::profile.update_prompt.privacy') }}</p>
                        </div>
                    </div>
                </div>

                <div class="fi-ap-profile-prompt-actions">
                    <button
                        type="button"
                        x-on:click="open = false; $wire.dismiss('later')"
                        class="fi-ap-profile-prompt-later"
                    >
                        {{ __('panel-app::profile.update_prompt.later') }}
                    </button>

                    <button
                        type="button"
                        wire:click="update"
                        wire:loading.attr="disabled"
                        class="fi-ap-profile-prompt-update"
                    >
                        {{ __('panel-app::profile.update_prompt.update') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
