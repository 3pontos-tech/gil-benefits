@use('App\Support\Mail\MailText')
@php($app = config('app.name'))
<x-email.layout :title="__('emails.billing.purchase_receipt.subject', ['app' => $app])" :preheader="__('emails.billing.purchase_receipt.preheader', ['plan' => $planName])" :closing="__('emails.layout.reply')">
    <x-email.heading :lines="[
        [__('emails.billing.purchase_receipt.heading_1'), 'bold'],
        [__('emails.billing.purchase_receipt.heading_2', ['app' => $app]), 'light'],
        [__('emails.billing.purchase_receipt.heading_3', ['name' => $firstName]), 'bold'],
    ]" />

    <x-email.text size="lg">{{ __('emails.billing.purchase_receipt.intro', ['plan' => $planName]) }}</x-email.text>
    @if ($paidWithPix)
        <x-email.text :top="14">{{ MailText::inline(__('emails.billing.purchase_receipt.pix_authorized')) }}</x-email.text>
    @endif

    <x-email.subheading :light="__('emails.billing.purchase_receipt.receipt_light')" :bold="__('emails.billing.purchase_receipt.receipt_bold')" />
    <x-email.details>
        @if (filled($number))
            <x-email.detail :label="__('emails.billing.purchase_receipt.order')">#{{ $number }}</x-email.detail>
        @endif
        <x-email.detail :label="__('emails.billing.purchase_receipt.plan')">{{ __('emails.billing.purchase_receipt.plan_monthly', ['plan' => $planName]) }}</x-email.detail>
        <x-email.detail :label="__('emails.billing.purchase_receipt.amount')" :highlight="true">{{ $amountPaid }}</x-email.detail>
        <x-email.detail :label="__('emails.billing.purchase_receipt.payment_method')">{{ $paymentMethod }}</x-email.detail>
        <x-email.detail :label="__('emails.billing.purchase_receipt.date')">{{ $paidAt }}</x-email.detail>
        @if (filled($nextCharge))
            <x-email.detail :label="__('emails.billing.purchase_receipt.next_charge')">{{ $nextCharge }}</x-email.detail>
        @endif
        <x-email.detail :label="__('emails.billing.purchase_receipt.holder')">{{ $holderName }}</x-email.detail>
    </x-email.details>

    @if (filled($receiptUrl))
        <x-email.button :url="$receiptUrl">{{ __('emails.billing.purchase_receipt.receipt_button') }}</x-email.button>
    @endif

    <x-email.subheading :light="__('emails.billing.purchase_receipt.next_light')" :bold="__('emails.billing.purchase_receipt.next_bold')" />
    <x-email.bullet>{{ __('emails.billing.purchase_receipt.next_whatsapp') }}</x-email.bullet>
    <x-email.bullet>{{ MailText::inline(__('emails.billing.purchase_receipt.next_trail')) }}</x-email.bullet>

    <x-email.cta :bold="__('emails.billing.purchase_receipt.cta_bold')" :light="__('emails.billing.purchase_receipt.cta_light')" :url="$loginUrl" :label="__('emails.billing.purchase_receipt.button', ['app' => $app])" />
</x-email.layout>
