# Verification record

## Executed

- PHP 8.4.11 syntax checks, local MariaDB 10.4 schema import and transactional tests. [GitHub run 52781317923](https://github.com/Mustymustapha12/meeha_nosh/actions/runs/52781317923) passed PHP lint, Composer and npm checks, MySQL 8.4 imports and ledger tests at 2c05200.
- tests/ledger.php uses a rolled-back dataset. Two lots totalling 4 kg at NGN 6,000 yield a weighted NGN 1,500/kg. Consuming 500 g plus NGN 250 direct cost yields ten pieces costing NGN 100 each. Four pieces at NGN 500, less NGN 100 plus NGN 50 delivery, give NGN 1,950 revenue. NGN 400 cost and NGN 200 expense leave NGN 1,350 profit. After a payment refund, NGN 1,900 receipts leave NGN 50 due. Final stock is NGN 5,850. Tests also cover payment limits, credit, repeated fulfilment, cancellation and insufficient stock.
- Google Chrome via Playwright created a fictional owner, ingredient, product, supplier, stock purchase, recipe, batch, customer, sale, pending order, expense, payment and closing. Subsequent runs checked login/logout, every report selection, status filtering, duplicate rejection, CSRF and unauthenticated download denial. Checked 390, 768 and 1440 widths.
- Browser sample revenue NGN 25,000, receipts NGN 22,000 and profit NGN 20,675 matched dashboard, CSV, workbook readback through PhpSpreadsheet and PDFKit text. Invoice due NGN 3,000 plus NGN 6,000 pending equals NGN 9,000 outstanding. The receipt showed NGN 2,000. PDF output now uses NGN to avoid missing currency glyphs.
- An encrypted CLI archive was restored into a separate migrated database. Restored profit agreed at NGN 20,675. No attachment recovery was exercised.
- Composer and npm audits reported no known advisories.

## Reproduce

Use a disposable, freshly migrated database. Run `php tests/ledger.php`. Rolled-back transactions may advance IDs. Start the local PHP server from INSTALLATION.md. With Chrome available, set MEEHA_DEMO to disposable and MEEHA_TEST_PASSWORD to a fresh test password. Run `node tests/browser.cjs seed` once, then omit seed for repeats. The script changes demo data and overwrites screenshots. Never point this at production.

## Outstanding

Verify concurrent writes, large exports and page breaks, tax edge cases, reversal sequences, backup attachments and failure recovery, timed session expiry, brute-force throttling, shared-host configuration and owner usability before release.

[GitHub run 52782191061](https://github.com/Mustymustapha12/meeha_nosh/actions/runs/52782191061) passed on MySQL 8.4 with the expanded Chrome workflow at f92999d. Local follow-up assertions check tax-inclusive partial concessions, plan completion, physical lot usage, closing method, and daily and product revenue after credits.

## Clean archive test

Reinstalling the staging ZIP against a blank database exposed a focus-change bug in manual production. Automatic recipe scaling modified quantities while entering expected output. Scaling now requires the recipe-specific button and never changes usable output. The browser test asserts the output of 96 usable pieces, 46 remaining, NGN 3,125 cost of sales, NGN 17,275 stock value and NGN 20,675 net profit.
The second clean ZIP installation passed these assertions and the complete Chrome workflow against a new 13-table database.
