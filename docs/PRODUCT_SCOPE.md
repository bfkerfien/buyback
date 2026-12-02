# Product scope

## Roles

- Customer: creates appraisals and submits items for buyback.
- Administrator: configures service policy, pricing, access, and reconciliations.

## Initial modules

1. Identity and EVE SSO
2. Character and corporation linking
3. Item parsing and EVE SDE type resolution
4. Price sourcing and appraisal calculation
5. Buyback quote lifecycle
9. Administration and public activity feed

LP Exchange is explicitly deferred.

## Core invariants

- A quote stores an immutable valuation snapshot: price source, timestamp, quantities, fees, and calculation version.
- A contract cannot be marked delivered solely from user input; ESI verification is required where ESI exposes the relevant data.
