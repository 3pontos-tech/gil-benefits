---
type: adr
title: "Purchase receipt: read from the gateway when the e-mail goes out, never stored"
module: billing
status: proposed
date: 2026-11-29
supersedes: integration-stripe/2026-11-27-stripe-payments-and-activation (D7, in part)
affects:
  - billing
  - integration-stripe
  - panel-app
related:
  adr: integration-stripe/2026-11-28-embedded-checkout-subscription-and-pix
---

# ADR: Purchase receipt: read from the gateway when the e-mail goes out, never stored

**Status:** proposed · **Date:** 2026-11-29 · **Decided by:** Richard

## Context

Story 668 (epic FLM-117) asks for the receipt on the welcome screen and in an e-mail "with
the same data as the screen": order number, plan, amount paid, payment method (card ending
or Pix, saying the monthly charge was authorized), date, next charge and holder. Nothing on
our side stores a receipt or an order: the welcome screen already reads it from the gateway
through `SupportsEmbeddedCheckout::paymentReceipt`. Stripe can also send its own receipt,
but with its layout, without the Pix authorization text, and not in test mode.

## Decisions

**D1. The receipt is not stored.** The e-mail reads it from the gateway when it goes out,
the same way the screen does. Stripe keeps the paid invoice; its page
(`hosted_invoice_url`) goes in the e-mail as "Ver o comprovante", so the receipt is still
there months later without a table of ours.

**D2. The e-mail follows the activation, not the screen.** It is sent when the gateway
confirms the payment, so it also reaches who closed the page before paying a Pix. If the
gateway does not answer, the queue tries again later.

**D3. Billing announces the purchase with `SubscriptionStarted`.** `SubscriptionActivated`
also comes on every renewal and on the return from default, so it cannot tell a purchase.
`UpsertSubscription` fires `SubscriptionStarted` the first time the row gets its quota
anchor, which is filled only once. Rows made by console commands or factories do not fire
it: only a gateway write is a purchase.

**D4. Only people get it.** A company buys through the hosted checkout, and the gateway
sends its receipts.

## Consequences

- The e-mail depends on the gateway answering; while it does not, the e-mail waits in the
  queue instead of going out without the data.
- A purchase that changes gateway needs that gateway to implement `paymentReceipt`;
  without it, no e-mail is sent.
- The e-mail texts beyond the story (the Pix line, the next steps) still need the PO.
