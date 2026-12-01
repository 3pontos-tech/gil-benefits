---
type: adr
title: "stripe:plan:create brings back a soft-deleted plan instead of creating another row"
module: integration-stripe
status: accepted
date: 2026-11-28
supersedes: none
affects:
  - integration-stripe
  - billing
related:
  adr: integration-stripe/2026-11-27-stripe-prices-come-from-our-tables
---

# ADR: stripe:plan:create brings back a soft-deleted plan instead of creating another row

**Status:** accepted · **Date:** 2026-11-28 · **Decided by:** Richard (product/tech)

## Context

The Cashier era left Stripe plans in `billing_plans` that are now soft-deleted, with
their product and prices from the old Stripe catalog. The unique `(provider, slug)` index
still counts soft-deleted rows, so creating a Stripe plan with one of those slugs fails
at the database. Those rows cannot be hard deleted either: `company_plans` points to the
plan with `cascadeOnDelete`, and the access check finds a subscription's gateway through
the catalog, deleted rows included (see `billing/2026-11-27-retired-gateways-keep-their-data`).

## Decisions

**D1. The command reuses the soft-deleted row.** When a Stripe plan with the same slug
exists in the trash, `stripe:plan:create` restores it and fills it with the new data. The
plan keeps its internal id (`billing_plans.id`), so contracts and history that point to it
stay valid.

**D2. What the old row brought is retired, not reused.** Its prices are set to
`active = false` and its `provider_product_id` is cleared, so the command creates a new
product and a new price in Stripe. The old Stripe ids belong to a catalog we no longer
sell from, and may not exist at all in the Stripe account in use.

**D3. Old prices stay in the table.** A subscription that still points to an old price
keeps finding its row; only the storefront ignores it, because `PlanEntity` lists active
prices only.

## Consequences

* Running the command for an existing slug before the deploy is safe; it does not need a
  manual cleanup of the trash first.
* The old Stripe products remain in the Stripe account, unused.
* Hard deleting plans stays out of scope; it would need the gateway stored on the
  subscription itself and a migration of `company_plans`.
