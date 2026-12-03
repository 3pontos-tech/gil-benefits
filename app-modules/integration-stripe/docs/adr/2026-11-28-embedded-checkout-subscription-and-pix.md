---
type: adr
title: "Embedded checkout: one unpaid subscription per purchase, card in Stripe.js fields, Pix confirmed on the server"
module: integration-stripe
status: proposed
date: 2026-11-28
supersedes: none
amended_by:
  - integration-stripe/2026-12-03-subscription-pix-off-until-mandates-are-accepted
affects:
  - integration-stripe
  - billing
  - panel-app
related:
  adr: integration-stripe/2026-11-27-stripe-payments-and-activation
---

# ADR: Embedded checkout: one unpaid subscription per purchase, card in Stripe.js fields, Pix confirmed on the server

**Status:** proposed · **Date:** 2026-11-28 · **Decided by:** pending (Richard, PO of epic FLM-117)

## Context

Epic FLM-117 moves the purchase from the hosted Stripe Checkout to a page of ours: the
individual card fields of Stripe.js (number, expiry, CVC) and a Pix screen we draw. The
epic left open whether an unpaid subscription can be confirmed through those fields (S7)
and whether Pix Automático works on the account (S1). The proof of concept (story 657)
checked both in test mode:

- a subscription created with `payment_behavior=default_incomplete` and
  `save_default_payment_method=on_subscription` is paid by `confirmCardPayment` with the
  individual fields; it becomes `active` with the card saved for the renewals;
- the same subscription, offering `card` and `pix` with a monthly mandate, confirmed as
  Pix returns `next_action.pix_display_qr_code` (copy-and-paste code, SVG and PNG, expiry),
  with the expiry set per payment (30 minutes here);
- Stripe refuses that Pix without `mandate_data`, because the payment saves the mandate.

## Decisions

**D1. One subscription offers card and Pix.** It is created when the buyer pays, not when
the page opens, with both methods and the Pix Automático mandate capped at the full price
(the cap rule of `stripe-payments-and-activation`). Switching between Cartão and Pix does
not create another subscription. *Superseded in part:* Pix on the subscription now sits
behind a flag, off by default
(`integration-stripe/2026-12-03-subscription-pix-off-until-mandates-are-accepted`).

**D2. Only the payment this purchase opened is reused.** Paying again or switching to Pix
returns that subscription while it is still `incomplete`. The reference is kept in the
session under the plan and the coupon, so a page reloaded after a dropped connection asks
Stripe where the payment stands: still open, it is reused (no second charge); paid or being
processed, the page goes straight to the wait; expired, it is forgotten. A purchase with
another plan or coupon opens a new one, and Stripe expires the old one
(`incomplete_expired`, after 23 hours), which the webhook turns into `inactive`.

**D2b. It is the default checkout, coupons included.** The plan list sends every purchase
to this page when the gateway supports it, with the chosen coupon. The page lists the
offers again, reserves the coupon when it opens the subscription and passes it to Stripe as
the single-use coupon of `stripe-payments-and-activation`. The hosted checkout stays only
for a gateway that cannot pay inside our page.

**D3. The pending row is keyed by the `sub_…` id from the start.** The subscription
exists before payment, so there is no checkout reference to move later; the webhook finds
the row by id and activates it, as before. The page never grants access.

**D4. Pix is confirmed on the server, not with `confirmPixPayment` in the browser.** The
server already has what the mandate needs (the request's IP address and user agent) and
the buyer's name, e-mail and CPF; the answer is the same `pix_display_qr_code`. The Pix
screen then needs no Stripe.js at all, and generating it twice returns the same code.
Story 665 described `confirmPixPayment` with `handleActions: false`; this replaces it.

**D5. Credits use the same screen, as a one-off Payment Intent.** No subscription,
no saved card, no Pix Automático mandate (the Pix confirmation leaves out `mandate_data`,
checked in test mode). The credit order is keyed by the `pi_…` id and settled on
`payment_intent.succeeded`, re-reading the intent; settling twice is a no-op. The company
buys for itself in the company panel; a person buys for themself, in the current company,
in the user panel.

**D6. The receipt e-mail chosen on the checkout travels in the subscription metadata**
(`receipt_email`), so the webhook-side e-mail reaches it without a table of ours. The login
e-mail of the account does not change. Going back to the login e-mail clears the key on the
open payment, so a mistyped address does not keep the receipt.

**D7. A Pix that expires or is refused is retried on the same payment.** Stripe moves the
intent back to `requires_payment_method` with `last_payment_error` (checked in test mode
with `expire_immediately@`), and confirming it again returns a new code. While a Pix is on
screen the page asks Stripe every fourth poll, and always once the code expired; on failure
(or when the code expired and Stripe says nothing is being paid) it offers "Gerar outro
código". The order stays pending on our side and nothing is
cancelled: only the webhook confirms a payment, so a Pix paid right at the deadline still
goes through. Refusing the Pix Automático authorization in the bank app ends the same way
(the first payment fails), with no mandate saved.

**D8. Credits bought inside our page get Stripe's receipt.** The payment carries the
buyer's e-mail as `receipt_email`; our screen shows the confirmation, and no receipt e-mail
of ours is sent for credits (only test mode skips Stripe's e-mail).

**D9. A payment already taken is never replaced by a new one.** Between Stripe charging
and the webhook arriving, a click on "Pagar" or "Gerar outro código" (a dropped connection,
an old tab, another device, a Pix paid right at the deadline) used to open a second
subscription at the full price. Before opening a payment, the page asks Stripe where the
open one stands (a tab opened before the payment reads it from the session): paid or being
processed, it waits for the webhook; closed, it is dropped and the next one starts from
scratch, coupon included. Before creating a subscription, the adapter also asks about the
billable's `pending` rows younger than 23 hours (Stripe expires an unpaid one after that),
which covers a payment made on another device. The refusal is
`PaymentAlreadyMadeException` (billing), carrying the reference of the paid payment: the
page follows that one and waits, without reporting an error. "Gerar outro código" shows
only when Stripe says nothing was paid. Credits follow the same rule for the payment the
page knows; a second credit purchase from another device is a legitimate new order.

**D10. Every create call carries an idempotency key.** The SDK retries network failures
(two retries) with the same key, so a request Stripe accepted before the timeout is
answered again instead of creating a second subscription, payment or coupon.

## Consequences

- The card data only touches Stripe's iframes; our code reads the client secret, never
  the card. That is what keeps the purchase in SAQ A (question S9 still stands for the
  PCI DSS 4.0 script controls).
- The fields are created inside our Blade view; if Stripe retires the individual fields,
  only that view changes to the Payment Element (the epic's plan B).
- A subscription abandoned before payment stays `pending` on our side until Stripe
  expires it and the webhook marks it `inactive`.
- The Stripe webhook endpoint must also send `payment_intent.succeeded`
  (`stripe:create-webhook` registers it; the local `stripe listen --events` needs it too).
