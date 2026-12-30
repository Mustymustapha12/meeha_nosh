# Development progress

| Stage | Work and evidence |
| --- | --- |
| Foundation · e5d66fd | Inspected empty GitHub repository, added local logo, dependencies, build script, app/db.php and migration 001. Renamed a reserved SQL table during local import. |
| Access · 02ca659 | Added public entry point, common validators, branded login and setup. Confirmed local setup rendered. |
| Kitchen and ledger · d0a0b68 | Added operations and ledger assertions for movements, production, orders and payments. Local ledger passed. |
| Forms and reports · 411a831 | Added app views, dashboards, accounting, export and report models. Initial Chrome run exposed inaccessible table actions and a test attempting sign-out with the menu closed. |
| Corrections · 2e99412 | Added migration 002 for price credits, private archive command, analytics and responsive record cards. Fixed missing PDF currency glyph and exercised backup recovery. |
| Reconciliation · beb7160 | Added method-specific closing snapshots, recipe profitability, totals and invoice sequencing. Repeated Chrome and ledger checks. |
| Automation · 2c05200 and 9d9c41c | MySQL Actions checks passed at 2c05200. Added browser CI and locally exercised protected documents and report downloads. |
| Lot and tax work · b4ff643 and f92999d | Added migration 003, expiry-aware physical allocations, plan links and proportional credit tax. The expanded CI suite detected a JIT startup warning. Disabled incompatible JIT and coverage. Repeated local ledger, backup and browser checks. |

## Release gaps

This development branch remains untagged. The implementation groups similar documents into shared tables. It still needs further reporting detail and controls, settings-based recovery, and verification listed in TEST_REPORT.md. Some corrections require a new compensating entry. Closing revisions are append-only and do not lock periods. Customer performance ranking uses pre-credit amounts. Shared-host deployment and independent owner acceptance are outstanding.

## Packaging review

At bf7c7dc product group and period revenue reconciled after credits. The clean ZIP workflow caught manual entry being changed during automatic recipe scaling. The correction limits scaling to an explicit recipe button. tests/browser.cjs checks output, stock, cost and profit in the exported ledger.
