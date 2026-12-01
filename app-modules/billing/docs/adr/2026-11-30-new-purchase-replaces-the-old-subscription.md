---
type: adr
title: "A person's new purchase cancels, at the end of the paid period, the subscription it replaces"
module: billing
status: proposed
date: 2026-11-30
supersedes: none
affects:
  - billing
  - integration-stripe
  - panel-app
related:
  adr: panel-app/2026-11-30-purchase-journey-prefilled-from-the-account
---

# ADR: A person's new purchase cancels, at the end of the paid period, the subscription it replaces

**Status:** proposed · **Date:** 2026-11-30 · **Decided by:** Richard

## Context

The journey and the checkout open for whoever has no benefit in the current company
(panel-app D5). That includes a person whose subscription is still valid but gives no
access where they are now: a subsidized price bought at an employer they left. Before D5
the two redirects looped and the purchase never happened; with D5 the person buys the full
price, and the subsidized subscription keeps being charged every month at the gateway while
giving no access.

## Decisions

**D1. The new purchase replaces the old one.** When a person's subscription starts
(`SubscriptionStarted`), every other current subscription of that person is cancelled at
the end of the period already paid. The listener lives in billing and asks the gateway
through `SupportsSubscriptionCancellation::cancelSubscriptionsExcept`.

**D2. Only people.** A company keeps one subscription and changes it through the gateway's
portal.

**D3. At the end of the paid period, never right away.** The month already paid is not
refunded nor cut short; the old subscription simply does not renew.

## Consequences

- No double charge after the person leaves the employer and buys again.
- Nothing asks the person: whoever buys again is understood to want the new plan in place
  of the old one. If the PO wants a warning in the journey, it adds to this, it does not
  replace it.
- A gateway without cancellation from our side leaves the old subscription to the person,
  as before.
