---
type: adr
title: "One person plan on sale, “Para você”, sold only at the standalone price"
module: billing
status: accepted
date: 2026-12-01
supersedes: none
affects:
  - billing
  - integration-stripe
  - panel-app
  - panel-admin
related:
  adr:
    - integration-stripe/2026-11-27-stripe-prices-come-from-our-tables
    - integration-stripe/2026-11-28-plan-create-revives-soft-deleted-plan
    - billing/2026-08-10-monthly-quota-renewal-anchor
---

# ADR: One person plan on sale, “Para você”, sold only at the standalone price

**Status:** accepted · **Date:** 2026-12-01 · **Decided by:** Richard (product/tech)

## Context

Epic FLM-119 replaces the person plans with a single one, “Para você”, whose name,
description, price and four benefits must come from one place and be read by every
screen. Each plan has a price per audience: `subsidized` (an employer pays part of it)
and `standalone` (full price, nobody behind the person). The plan list in the person
panel picked the audience from the tenant: any company other than the default bucket
got the subsidized price.

A copy of the production database has no paid person subscription in any gateway. The
Stripe and Barte person plans are soft-deleted; the Virtu ones are still `active`, but
Virtu is a retired gateway (`retired-gateways-keep-their-data`), so they are neither sold
nor checked for access.

## Decisions

**D1. One person plan on sale: “Para você”, R$ 204,00 a month.** Every Flamma plan is
monthly (integration-stripe D2). It is created with
`stripe:plan:create para-voce "Para você" 20400 --audience=standalone`, plus the
description and the benefits (D3).

**D2. B2B without a contractual plan is off for now, so the person panel sells only the
standalone price, in any tenant.** There is no partially subsidized plan to sell, so the
purchase “at the subsidised price” of `billing/2026-08-10-monthly-quota-renewal-anchor`
(§1.2, company plan row) is off while this decision holds. The `subsidized` audience is
not removed: it stays in `PriceAudienceEnum`, in the admin and in `stripe:plan:create`,
and access rules that read it (`ResolveBenefitAccess`) are not changed.
`PriceAudienceEnum::soldToPeople()` names the audience the panel sells and
`PlanRepository::getPlansOnSaleToPeople()` lists the plans on sale with it; turning B2B
without a contract back on starts there.

**D3. The description holds the subtitle and the benefits, one per line.** The first
line of `billing_plans.description` is the subtitle; each following line is a benefit
(`PlanDescription`). The benefits drive no rule (quota, WhatsApp and materials stay on the
price), so they do not get a column of their own. The column becomes `text` and the admin
edits it. `stripe:plan:create` writes it from `--description` and `--benefit`; benefits
without a description are refused, and a run without either keeps the text edited in the
admin. A soft-deleted plan brought back by the command starts again from its name.

**D4. The old person plans are cleaned by hand; the panel refuses a plan that is not on
sale.** No routine deactivates them: none is sold by the current gateway and none has a
paying subscriber, and turning `active` off is what removes access from subscribers. In
production they are deactivated or soft-deleted by hand, the plan itself and not only its
prices: a plan without an active price is left out of the sale, but the access checks
still read it. A purchase opened with the slug of a plan that is not on sale stops with a
message and creates no charge.

**D5. Story 685 (migrating subscribers of the old plans) is dropped.** There is nobody to
migrate.

**D6. The price amount is read-only in the admin.** A Stripe price cannot change: editing
the amount in our table would show the new value on the screens and keep charging the old
one. A new amount goes through `stripe:plan:create`, which creates a new price and
retires the old row (integration-stripe D3); the screens read our tables, so they follow.

## Consequences

- The full price is what the default bucket and any company with an active company
  subscription see. An employee of a company with neither a contractual plan nor a
  company subscription stays on the “company plan inactive” page, as before.
- List, journey and payment read the same plans on sale, so the plan and the amount are
  the same on the three screens.
- Changing a benefit is a text edit in the admin; changing the amount is a command.
- The plan list is cached for a few seconds with the plan entity in it: the deploy that
  ships this runs `php artisan cache:clear`, so no entity cached by the previous version
  is read without its description.
