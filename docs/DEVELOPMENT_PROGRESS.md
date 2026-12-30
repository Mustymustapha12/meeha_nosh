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

## Version 1 scope update

| Commit | Result |
| --- | --- |
| d0d332e | Migration 004, eight role assignments, session revocation, Settings recovery, thermal invoices and protected file routes. Corrected an empty thermal PDF and checked both paper sizes. |
| 4f58206 | Migration 005, expanded report controls, contact edits, keyboard navigation, role matrix and browser tests. GitHub run 52786214132 passed on MySQL 8.4. |
| Recovery and statements | Added account running balances, comparative charts and a 195-response download check. An attachment-loss test exposed the restore order dependency. Recovery now recreates missing images before the safety snapshot. |

## Deployment checks

Use the installation guide, verify the real printer's available width, and test backup storage, HTTPS and account access on the selected host. No live business data or hosting credentials are included. Captured screenshots use fictional transactions only.

## Thermal documents and local testing

Shared invoice styling across receipts and summaries. Added browser checks for both paper widths, document switching and sales recalculation. Added a schema generator and a local ZIP with dependencies. Use a fresh database for local review.

## Staff account validation

Separated the staff credential from the signed-in operator’s authorization, added password-manager hints and clarified account, payment, upload and configuration errors. Authentication remains mandatory. Failed submissions retain ordinary form values and clear password fields.
