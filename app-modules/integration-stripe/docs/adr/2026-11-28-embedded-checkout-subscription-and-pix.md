---
type: adr
title: "Embedded checkout: one unpaid subscription per purchase, card in Stripe.js fields, Pix confirmed on the server"
module: integration-stripe
status: proposed
date: 2026-11-28
supersedes: none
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
not create another subscription.

**D2. Only the payment this page opened is reused.** Paying again or switching to Pix on
the same page returns that subscription while it is still `incomplete`. A new visit opens a
new one: the earlier subscription may carry another coupon, and Stripe expires it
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

## Consequences

- The card data only touches Stripe's iframes; our code reads the client secret, never
  the card. That is what keeps the purchase in SAQ A (question S9 still stands for the
  PCI DSS 4.0 script controls).
- The fields are created inside our Blade view; if Stripe retires the individual fields,
  only that view changes to the Payment Element (the epic's plan B).
- A subscription abandoned before payment stays `pending` on our side until Stripe
  expires it and the webhook marks it `inactive`.
