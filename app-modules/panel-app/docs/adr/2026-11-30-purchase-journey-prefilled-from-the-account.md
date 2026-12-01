---
type: adr
title: "Purchase journey: the questions come prefilled from the account, e-mail and CPF are not changed there"
module: panel-app
status: proposed
date: 2026-11-30
supersedes: none
affects:
  - panel-app
related:
  adr: integration-stripe/2026-11-28-embedded-checkout-subscription-and-pix
---

# ADR: Purchase journey: the questions come prefilled from the account, e-mail and CPF are not changed there

**Status:** proposed · **Date:** 2026-11-30 · **Decided by:** Richard

## Context

The Figma of epic FLM-117 opens the purchase with a prologue, four questions (name, e-mail,
CPF, WhatsApp) and the commitment, before the payment. Today whoever reaches the plan list
is already logged in and registered, so the account already has these answers. The journey
for someone without an account (buying before registering) is still open with the PO.

## Decisions

**D1. The plan list sends the purchase to the journey (`/subscribe`), and the journey to
the payment (`/checkout`).** Plan and coupon travel as keys in the URL, as before; the step
is also in the URL, so "Voltar" on the payment returns to the commitment.

**D2. Every answer comes prefilled from the account.** The buyer only confirms with OK or
Enter.

**D3. The e-mail and an existing CPF are not changed in the journey.** They identify the
account (login, discount invites); changing them belongs to the profile, with its own
checks. Without a CPF the step says it is asked in the payment.

**D3b. "Seus dados" (story 661) adjusts the e-mail of the purchase, not of the account.**
The checkout opens with the four answers to confirm. An adjusted e-mail becomes the Pix
payer and the receipt address of this purchase (integration-stripe D6); the login stays.
An existing CPF stays read-only there too, and the server keeps the account's CPF whatever
the browser sends: it is the Pix payer and goes into the mandate.

**D4. The name and the WhatsApp are saved when the buyer goes to the payment.** The name
must have a surname, the WhatsApp must be a mobile with area code; it is stored as E.164
(`+55…`), the format the app API already requires. A person without account details keeps
the WhatsApp only for this visit.

**D5. The journey and the checkout open for whoever has no benefit in the current
company, by the same rule as the panel middleware (`ResolveBenefitAccess`).** A valid
subscription that does not count here (a subsidized price after the employer is gone) does
not send the buyer back to the dashboard: with a looser rule the two redirects loop and the
purchase never happens.

## Consequences

- The journey writes to the account before any payment: an abandoned purchase still keeps
  the corrected name and WhatsApp, which is the desired effect.
- When the purchase before registration is decided, the same screens can ask instead of
  confirm; the e-mail and CPF steps are the ones that change.
