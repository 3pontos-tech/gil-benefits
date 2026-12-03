---
type: adr
title: "Subscriptions are card only until Pix Automático mandates are accepted on the account"
module: integration-stripe
status: accepted
date: 2026-12-03
supersedes: none
affects:
  - integration-stripe
  - billing
  - panel-app
related:
  adr: integration-stripe/2026-11-28-embedded-checkout-subscription-and-pix
---

# ADR: Subscriptions are card only until Pix Automático mandates are accepted on the account

**Status:** accepted · **Date:** 2026-12-03 · **Decided by:** Richard (product/tech)

## Context

`2026-11-28-embedded-checkout-subscription-and-pix` (D1) offers card and Pix on every
subscription, and a subscription paid by Pix creates a Pix Automático mandate. In
production every mandate is declined by Stripe's partner (`payment_method_provider_decline`
/ `partner_generic_decline`), for different payers and banks, while the one-off Pix of
the credit purchase goes through on the same account.

The decline is not ours: a subscription created only with the parameters of Stripe's
"Set up a subscription with Pix" guide and confirmed with `stripe.confirmPixPayment`
is declined the same way. The case is open with Stripe support. Until it is solved, a
buyer who picks Pix on the subscription only sees "Não foi possível gerar o Pix".

## Decisions

**D1. Pix Automático is behind a flag, off by default.** `STRIPE_PIX_RECURRING_ENABLED`
(`stripe.pix_recurring_enabled`, default `false`). While off, the subscription is opened
card only (embedded checkout and Stripe Checkout alike) and our checkout page hides the
Pix tab. Default off so a deploy without the variable never offers a Pix that fails.

**D2. Credits keep the one-off Pix.** The flag only touches subscriptions; credits still
follow `STRIPE_PIX_MAX_AMOUNT_CENTS` alone. That is why the contract has
`offersPixOnSubscription()` beside `offersPix()`: the page needs to know which kind of
Pix it is offering.

**D3. Turning it on needs no code.** Once Stripe confirms mandates are accepted, setting
the variable to `true` brings back D1 of the embedded checkout ADR as it was.

## Consequences

- A subscription opened while the flag was off stays card only even after the flag is
  turned on; the next purchase gets Pix.
- The receipt copy about Pix Automático stays: it only shows when the subscription was
  actually paid by Pix.
