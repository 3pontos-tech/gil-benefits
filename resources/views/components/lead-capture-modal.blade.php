@verbatim
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('leadCapture', ({ steps, fallbackUrl, attribution, endpoint, tokenEndpoint }) => ({
            steps,
            attribution,
            endpoint,
            tokenEndpoint,
            submissionId: '',
            hp: '',
            isOpen: false,
            index: 0,
            answers: {},
            value: '',
            error: '',
            done: false,
            destination: fallbackUrl,
            origin: { label: null, page: null },

            get path() {
                return this.steps.filter((step) => !step.when || this.answers[step.when.key] === step.when.value);
            },
            get progress() {
                return this.answers.profile ? this.path : this.steps;
            },
            get step() {
                return this.path[Math.min(this.index, this.path.length - 1)];
            },
            get isChoice() {
                return this.step.type === 'choice';
            },
            get isPhone() {
                return this.step.type === 'tel';
            },
            get firstName() {
                return (this.answers.name || '').split(' ')[0];
            },

            open(detail) {
                this.destination = detail.destination || this.destination;
                this.origin = { label: detail.label ?? null, page: detail.page ?? null };
                this.index = 0;
                this.answers = {};
                this.value = '';
                this.error = '';
                this.done = false;
                this.hp = '';
                this.submissionId = window.crypto?.randomUUID
                    ? window.crypto.randomUUID()
                    : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
                        const r = Math.floor(Math.random() * 16);

                        return (c === 'x' ? r : (r & 3) | 8).toString(16);
                    });
                this.isOpen = true;
            },
            close() {
                this.isOpen = false;
            },

            choose(option) {
                this.answers[this.step.key] = option.value;
                this.advance();
            },
            submit() {
                const value = this.value.trim();
                const message = this.validate(this.step, value);

                if (message) {
                    this.error = message;

                    return;
                }

                this.answers[this.step.key] = this.isPhone ? this.normalizePhone(value).phone : value;
                this.advance();
            },
            advance() {
                this.error = '';

                if (this.index >= this.path.length - 1) {
                    this.finish();

                    return;
                }

                this.index++;
                this.value = this.isChoice ? '' : this.displayValue(this.answers[this.step.key] ?? '');
                this.$nextTick(() => this.$refs.field?.focus());
            },
            back() {
                if (this.index === 0) {
                    return;
                }

                this.index--;
                this.error = '';
                this.value = this.isChoice ? '' : this.displayValue(this.answers[this.step.key] ?? '');
                this.$nextTick(() => this.$refs.field?.focus());
            },
            finish() {
                this.done = true;

                const phone = this.normalizePhone(this.answers.phone);
                const answers = {};

                this.path.forEach((step) => {
                    answers[step.key] = this.answers[step.key];
                });

                const detail = {
                    answers,
                    phone,
                    attribution: this.attribution,
                    destination: this.destination,
                    origin: this.origin,
                };

                this.submitLead(detail);
                window.dispatchEvent(new CustomEvent('lead-capture:completed', { detail }));
            },

            submitLead(detail) {
                const payload = {
                    submission_id: this.submissionId,
                    name: detail.answers.name,
                    email: detail.answers.email,
                    phone: detail.answers.phone,
                    answers: detail.answers,
                    origin_page: detail.origin.page,
                    origin_label: detail.origin.label,
                    website: this.hp,
                };
                const retryable = [429, 500, 502, 503, 504];
                const delays = [2000, 5000, 15000];
                const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
                const csrfMeta = () => document.querySelector('meta[name="csrf-token"]');
                const post = () => fetch(this.endpoint, {
                    method: 'POST',
                    keepalive: true,
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfMeta()?.content ?? '',
                    },
                    body: JSON.stringify(payload),
                });
                const refreshToken = async () => {
                    const response = await fetch(this.tokenEndpoint, {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' },
                    });
                    const { token } = await response.json();

                    csrfMeta()?.setAttribute('content', token);
                };
                const send = async () => {
                    let tokenRefreshed = false;

                    for (let attempt = 0; attempt <= delays.length; attempt++) {
                        let response;

                        try {
                            response = await post();
                        } catch (error) {
                            response = null;
                        }

                        if (response?.ok) {
                            return;
                        }

                        if (response?.status === 419 && !tokenRefreshed) {
                            tokenRefreshed = true;
                            await refreshToken();
                            attempt--;

                            continue;
                        }

                        if (response && !retryable.includes(response.status)) {
                            return;
                        }

                        if (attempt < delays.length) {
                            await wait(delays[attempt]);
                        }
                    }
                };

                send().catch(() => {});
            },

            validate(step, value) {
                if (step.type === 'text' && value.length < 2) {
                    return 'Digite seu nome.';
                }

                if (step.type === 'email' && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(value)) {
                    return 'Digite um e-mail válido, como nome@empresa.com.';
                }

                if (step.type === 'tel' && !this.normalizePhone(value)) {
                    return 'Digite o DDD e o número, como (11) 91234-5678.';
                }

                return '';
            },

            normalizePhone(raw) {
                let digits = String(raw ?? '').replace(/\D/g, '');

                if ((digits.length === 12 || digits.length === 13) && digits.startsWith('55')) {
                    digits = digits.slice(2);
                }

                if (digits.length < 10 || digits.length > 11 || !/^[1-9][1-9]/.test(digits)) {
                    return null;
                }

                if (digits.length === 11 && digits[2] !== '9') {
                    return null;
                }

                return { ddi: '55', phone: digits };
            },
            maskPhone(raw) {
                let digits = String(raw).replace(/\D/g, '');

                if ((digits.length === 12 || digits.length === 13) && digits.startsWith('55')) {
                    digits = digits.slice(2);
                }

                digits = digits.slice(0, 11);

                if (digits.length > 7) {
                    return '(' + digits.slice(0, 2) + ') ' + digits.slice(2, 7) + '-' + digits.slice(7);
                }

                if (digits.length > 2) {
                    return '(' + digits.slice(0, 2) + ') ' + digits.slice(2);
                }

                return digits;
            },
            displayValue(stored) {
                return this.isPhone ? this.maskPhone(stored) : stored;
            },
            onInput() {
                this.error = '';

                if (this.isPhone) {
                    this.value = this.maskPhone(this.value);
                }
            },
        }));
    });
</script>
@endverbatim

<div
    x-data="leadCapture({
        steps: @js(\TresPontosTech\Leads\Support\LeadQuiz::steps()),
        fallbackUrl: @js(config('services.whatsapp.url')),
        attribution: @js(\TresPontosTech\Leads\Support\LeadAttribution::current(request())),
        endpoint: @js(route('leads.store', absolute: false)),
        tokenEndpoint: @js(route('leads.token', absolute: false)),
    })"
    x-on:lead-capture:open.window="open($event.detail)"
    x-on:keydown.escape.window="isOpen && close()"
    x-show="isOpen"
    x-cloak
    data-lead-capture-modal
    class="fixed inset-0 z-60 flex items-center justify-center p-4"
>
    <div
        x-show="isOpen"
        x-transition.opacity
        x-on:click="close()"
        class="absolute inset-0 bg-black/50"
        aria-hidden="true"
    ></div>

    <div
        x-show="isOpen"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-4"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 translate-y-4"
        x-trap.noscroll="isOpen"
        role="dialog"
        aria-modal="true"
        aria-labelledby="lead-capture-title"
        class="relative max-h-[calc(100dvh-2rem)] w-full max-w-[440px] overflow-y-auto overscroll-contain bg-white px-5 pt-10 pb-6 text-left text-dark shadow-xl sm:px-8 sm:pb-7"
    >
        <button
            type="button"
            x-on:click="close()"
            aria-label="Fechar"
            class="absolute top-1 right-1 flex size-11 cursor-pointer items-center justify-center text-medium transition-colors hover:text-dark focus-visible:outline-2 focus-visible:outline-brand-primary"
        >
            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
            </svg>
        </button>

        <input
            type="text"
            name="website"
            x-model="hp"
            tabindex="-1"
            autocomplete="off"
            aria-hidden="true"
            class="pointer-events-none absolute -left-[9999px] size-px opacity-0"
        >

        <div class="mb-6 flex gap-1" aria-hidden="true">
            <template x-for="(item, position) in progress" x-bind:key="item.key">
                <div
                    class="h-1 flex-1 transition-colors"
                    x-bind:class="done || position <= index ? 'bg-brand-primary' : 'bg-outline-light'"
                ></div>
            </template>
        </div>

        <div x-show="!done" data-lead-capture-steps>
            <h2 id="lead-capture-title" class="mb-2 text-2xl leading-[1.3] font-bold" x-text="step.question"></h2>
            <p class="mb-5 text-base leading-[1.5] text-medium" x-text="step.hint"></p>

            <div x-show="isChoice" class="flex flex-col gap-3">
                <template x-for="option in (step.options ?? [])" x-bind:key="option.value">
                    <button
                        type="button"
                        x-on:click="choose(option)"
                        class="min-h-[52px] cursor-pointer border border-outline-medium bg-white px-4 py-3 text-left text-base transition-colors hover:border-brand-primary focus-visible:outline-2 focus-visible:outline-brand-primary"
                        x-text="option.label"
                    ></button>
                </template>
            </div>

            <form x-show="!isChoice" x-on:submit.prevent="submit()" novalidate>
                <label for="lead-capture-field" class="mb-1.5 block text-sm font-medium" x-text="step.label"></label>

                <div class="flex gap-2">
                    <input
                        x-show="isPhone"
                        type="text"
                        value="+55"
                        readonly
                        aria-label="DDI"
                        tabindex="-1"
                        class="h-[52px] w-[72px] shrink-0 border border-outline-medium bg-icon-light px-3 text-base text-dark"
                    >

                    <input
                        id="lead-capture-field"
                        x-ref="field"
                        x-model="value"
                        x-on:input="onInput()"
                        x-bind:type="step.type === 'tel' ? 'tel' : step.type"
                        x-bind:inputmode="isPhone ? 'numeric' : (step.type === 'email' ? 'email' : 'text')"
                        x-bind:autocomplete="isPhone ? 'tel-national' : (step.type === 'email' ? 'email' : 'given-name')"
                        x-bind:placeholder="step.placeholder"
                        x-bind:aria-invalid="error !== ''"
                        aria-describedby="lead-capture-error"
                        class="h-[52px] min-w-0 flex-1 border border-outline-medium bg-white px-3 text-base text-dark placeholder:text-low focus:border-brand-primary focus:outline-2 focus:outline-brand-primary aria-invalid:border-red-800"
                    >
                </div>

                <p id="lead-capture-error" role="alert" class="mt-2 min-h-[22px] text-sm leading-[1.5] text-red-800" x-text="error"></p>

                <x-button type="submit" variant="flat" size="xl" block class="mt-2">
                    <span x-text="index >= path.length - 1 ? 'Concluir' : 'Continuar'"></span>
                </x-button>
            </form>

            <button
                type="button"
                x-show="index > 0"
                x-on:click="back()"
                class="mt-4 cursor-pointer py-3 text-sm text-medium transition-colors hover:text-dark focus-visible:outline-2 focus-visible:outline-brand-primary"
            >
                ← Voltar
            </button>
        </div>

        <div x-show="done" data-lead-capture-done>
            <h2 class="mb-2 text-2xl leading-[1.3] font-bold">
                Tudo certo<span x-show="firstName">, <span x-text="firstName"></span></span>!
            </h2>
            <p class="mb-5 text-base leading-[1.5] text-medium">Já avisamos o time. Agora é só abrir a conversa.</p>

            <x-button
                variant="flat"
                size="xl"
                block
                :href="config('services.whatsapp.url')"
                x-bind:href="destination"
                data-lead-capture-destination
                target="_blank"
                rel="noopener noreferrer"
            >
                Abrir conversa no WhatsApp
            </x-button>
        </div>
    </div>
</div>
