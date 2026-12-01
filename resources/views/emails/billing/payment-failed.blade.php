@use('App\Support\Mail\MailText')
@php($app = config('app.name'))
<x-email.layout :title="__('emails.billing.payment_failed.subject', ['plan' => $planName])" :preheader="__('emails.billing.payment_failed.preheader')" :closing="__('emails.layout.reply')">
    <x-email.heading :lines="[
        [__('emails.billing.payment_failed.heading_1'), 'bold'],
        [__('emails.billing.payment_failed.heading_2'), 'light'],
    ]" />

    <x-email.text size="lg">{{ __('emails.billing.payment_failed.greeting', ['name' => $firstName]) }}</x-email.text>
    <x-email.text :top="14">{{ MailText::inline(__('emails.billing.payment_failed.intro', ['plan' => $planName])) }}</x-email.text>

    <x-email.subheading :light="__('emails.billing.payment_failed.fix_light')" :bold="__('emails.billing.payment_failed.fix_bold')" />
    <x-email.bullet>{{ MailText::inline(__('emails.billing.payment_failed.fix_card')) }}</x-email.bullet>
    <x-email.bullet>{{ MailText::inline(__('emails.billing.payment_failed.fix_pix')) }}</x-email.bullet>

    <x-email.text size="sm" :top="24">{{ __('emails.billing.payment_failed.retries') }}</x-email.text>

    <x-email.cta :bold="__('emails.billing.payment_failed.cta_bold')" :light="__('emails.billing.payment_failed.cta_light')" :url="$loginUrl" :label="__('emails.billing.payment_failed.button', ['app' => $app])" />
</x-email.layout>
