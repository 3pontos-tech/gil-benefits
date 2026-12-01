<?php

declare(strict_types=1);

namespace TresPontosTech\Credits\Contracts;

use App\Models\Users\User;
use TresPontosTech\Billing\Core\DTOs\EmbeddedPayment;
use TresPontosTech\Billing\Core\Exceptions\PaymentAlreadyMadeException;
use TresPontosTech\Company\Models\Company;

/**
 * One-off credit purchase paid inside our page, with the same card fields and Pix screen as
 * the subscription. The credits are issued only when the gateway's webhook confirms the
 * payment, through the same credit order of {@see SupportsCreditPurchase}.
 */
interface SupportsEmbeddedCreditPurchase
{
    /**
     * Given the reference of a payment this page already opened for the same quantity, returns
     * it while unpaid, so paying again or switching to Pix never charges twice. The gateway
     * sends its own receipt to `receiptEmail`.
     *
     * @throws PaymentAlreadyMadeException when that payment was already made
     */
    public function startCreditPayment(Company|User $billable, Company $company, int $quantity, ?string $openPaymentReference = null, ?string $receiptEmail = null): EmbeddedPayment;
}
