---
type: adr
title: "Renewal that fails: one notice when the subscription goes into default"
module: billing
status: proposed
date: 2026-11-30
supersedes: integration-stripe/2026-11-27-stripe-payments-and-activation (D7, in part)
affects:
  - billing
  - integration-stripe
related:
  adr: billing/2026-11-27-delinquency-keeps-access-until-cancellation
---

# ADR: Renewal that fails: one notice when the subscription goes into default

**Status:** proposed · **Date:** 2026-11-30 · **Decided by:** Richard

## Context

Story 670 (epic FLM-117) asks that a renewal the gateway cannot charge marks the
subscription in default and tells the person how to fix it. The webhook already maps
`past_due` and `unpaid` to `defaulter`, and access continues until the gateway gives up
(`delinquency-keeps-access-until-cancellation`). The gateway reports the same default on
every retry, so the status alone would send the notice many times.

## Decisions

**D1. `UpsertSubscription` fires `SubscriptionPaymentFailed` when a started subscription
goes into default.** Once per default: a retry that keeps it in default does not fire again,
and a purchase that was never paid (no quota anchor) does not count as a renewal.

**D2. The notice goes to people only, by e-mail, from the billing queue.** It says the
payment did not go through, that access continues for now, how to fix it (card in
"Assinatura" on the profile; Pix Automático authorization in the bank app) and that the
subscription is cancelled if no retry works. A company's billing contact keeps the
gateway's own e-mails.

## Consequences

- Recovering (the next retry or a new card pays the invoice) brings the row back to
  `active` through the same webhook; a later default sends a new notice.
- Checked in the Stripe sandbox with a test clock: card renewal paid, then a failing card
  moved the subscription to `defaulter` with one notice, and paying the open invoice
  brought it back to `active`.
