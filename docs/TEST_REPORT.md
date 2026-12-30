# Verification record

## Executed

- PHP 8.4.11 syntax checks, local MariaDB 10.4 schema import and transactional tests. [GitHub run 52781317923](https://github.com/Mustymustapha12/meeha_nosh/actions/runs/52781317923) passed PHP lint, Composer and npm checks, MySQL 8.4 imports and ledger tests at 2c05200.
- tests/ledger.php uses a rolled-back dataset. Two lots totalling 4 kg at NGN 6,000 yield a weighted NGN 1,500/kg. Consuming 500 g plus NGN 250 direct cost yields ten pieces costing NGN 100 each. Four pieces at NGN 500, less NGN 100 plus NGN 50 delivery, give NGN 1,950 revenue. NGN 400 cost and NGN 200 expense leave NGN 1,350 profit. After a payment refund, NGN 1,900 receipts leave NGN 50 due. Final stock is NGN 5,850. Tests also cover payment limits, credit, repeated fulfilment, cancellation and insufficient stock.
- Google Chrome via Playwright created a fictional owner, ingredient, product, supplier, stock purchase, recipe, batch, customer, sale, pending order, expense, payment and closing. Subsequent runs checked login/logout, every report selection, status filtering, duplicate rejection, CSRF and unauthenticated download denial. Checked 390, 768 and 1440 widths.
- Browser sample revenue NGN 25,000, receipts NGN 22,000 and profit NGN 20,675 matched dashboard, CSV, workbook readback through PhpSpreadsheet and PDFKit text. Invoice due NGN 3,000 plus NGN 6,000 pending equals NGN 9,000 outstanding. The receipt showed NGN 2,000. PDF output now uses NGN to avoid missing currency glyphs.
- An encrypted CLI archive was restored into a separate migrated database. Restored profit agreed at NGN 20,675. This initial CLI check did not include attachments. Settings recovery has its own browser fixture.
- Composer and npm audits reported no known advisories.

## Reproduce

Use a disposable, freshly migrated database. Run `php tests/ledger.php`. Rolled-back transactions may advance IDs. Start the local PHP server from INSTALLATION.md. With Chrome available, set MEEHA_DEMO to disposable and MEEHA_TEST_PASSWORD to a fresh test password. Run `node tests/browser.cjs seed` once, then omit seed for repeats. The script changes demo data and overwrites screenshots. Never point this at production.

## Outstanding

Deployment-specific validation remains for production-volume datasets, concurrent load, physical printer margins, shared-host configuration and owner usability.

[GitHub run 52782191061](https://github.com/Mustymustapha12/meeha_nosh/actions/runs/52782191061) passed on MySQL 8.4 with the expanded Chrome workflow at f92999d. Local follow-up assertions check tax-inclusive partial concessions, plan completion, physical lot usage, closing method, and daily and product revenue after credits.

## Clean archive test

Reinstalling the staging ZIP against a blank database exposed a focus-change bug in manual production. Automatic recipe scaling modified quantities while entering expected output. Scaling now requires the recipe-specific button and never changes usable output. The browser test asserts the output of 96 usable pieces, 46 remaining, NGN 3,125 cost of sales, NGN 17,275 stock value and NGN 20,675 net profit.
The second clean ZIP installation passed these assertions and the complete Chrome workflow against a new 13-table database.

## Team, reporting and recovery checks

Run the commands below in a disposable checkout using only the fictional fixture. Start the local server on port 8765 and use a fresh migrated database and independent random setup and test passwords. Set MEEHA_DEMO to disposable and MEEHA_TEST_PASSWORD to the test password. The owner suite deliberately ends with a throttling test, so run it last.

```sh
php tests/ledger.php
php tests/permissions.php
php tests/session.php
node tests/browser.cjs seed
node tests/downloads.cjs
node tests/owner.cjs
```

Permission tests cover all eight role definitions and the separation of owner recovery privileges. Session tests check the exact expiry boundary and restore invalidation. The ledger test now includes cancellation after refund, opening and running statement balances, duplicate reversal denial and rollback after a partially posted batch. A local 400-row PDF pagination check found all 400 markers across ten pages. The download suite checks the response status and format of all 65 reports in three formats. These format checks complement the selected value comparisons above. They do not independently recalculate every report.

The full local run on schema 005 passed. The browser moved a newly generated test receipt out of storage and verified that Settings recovery re-created the exact original bytes. It also verified the earlier balance, a safety copy, disabled-account preservation and reauthentication after restore. Both 58 mm and 80 mm paid invoices were rendered as single-page PDF files. Physical printing remains a device check.

## Receipt and order regression coverage

The baseline sale saved. Clearing the product selection and dispatching input reproduced an undefined option error during recalculation. The original transient message was unavailable for comparison. The regression test resets customer and stock selections, changes delivery and discount, adds and removes items and checks overpayment validation. It captures browser errors and verifies single-page PDF dimensions on fictional records. Ledger assertions cover cancellations, reversals, refunds and mismatched payment references. Physical roll alignment requires a printer test.

Local Chrome passed both widths for incoming receipts, outgoing receipts and pending summaries. The sales selection, discount, delivery, row editing and overpayment checks passed with no captured JavaScript errors.

## Staff creation regression

Local Chrome passed repeated staff password, incorrect operator password, short password, missing role, owner and duplicate staff emails, long name, correction and retry. The new multi-role staff account signed in and lost access after deactivation. The full disposable suite passed including 195 exports, ledger, recovery, session and role checks.
