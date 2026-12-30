# Running the kitchen

Start under Settings. Check your contact line, currency, time zone, delivery fee, tax and payment methods. Separate choices with commas. Enter the current password to save. Changing currency only changes labels.

1. Add one product per flavour, size and pack. Enter its price per sale unit. Use zero to disable the promotional or wholesale override. Archive products you no longer sell.
2. Add ingredients in the units you usually buy. On Inventory choose Adjust for opening quantities and total value. Record initial cash and bank balances individually under Payments. Enter each opening balance once.
3. Add a supplier, then a purchase. Line cost means the full amount for that ingredient. Record what you paid. Pay the rest from Purchases.
4. Create a recipe for an expected number of pieces. Use Produce on the recipe, adjust expected output and review the suggested quantities. Enter actual consumption, accepted pieces, rejects and direct costs before saving. A production plan has no stock effect. Select the open plan when recording the batch to mark it completed.
5. Add a customer or choose Walk-in. New order records a booking. Record sale immediately completes it. Add products, choose pricing and pickup or delivery, and check the discount, total and deposit. For existing orders use Update to complete them. Never enter a second sale for the same booking.
6. Select Pay on an order to record the next instalment. Use View for invoices and Receipt on Payments for proof of payment. A payment refund reopens debt. A credit reduces a fulfilled sale, including the proportional tax. Refund deposits before cancelling an unfulfilled order. Reverse an erroneous expense from Payments and record its replacement.
7. Use Expenses for running costs. Use Capital for durable purchases. Avoid re-entering raw materials or direct production costs as expenses.
8. Use Reports, pick a report and dates, then Apply. Review before exporting. Open Closings, select a payment method and daily, weekly or monthly dates, enter the actual count and notes. Check the saved difference. To correct a count save a new revision for the same range with the reason and prior revision number.

Sign out from the bottom of the menu. The mobile menu opens from the top-left button.

## Add team members

Open Settings → Users & roles → Create user. Enter their name, a unique email and a password of 12–72 bytes. Select one or more roles. Permissions combine. Enter your own password to confirm. Share the initial password securely and have the new user change it in Profile. Use Edit access to replace a password, change roles or disable access. Each change ends the user's existing sessions.

| Role | What the person can do |
| --- | --- |
| Administrator | Manage operations, reports, activity and non-administrator team accounts |
| Manager | Manage all operating modules, view reports and review activity |
| Sales | Manage customers, bookings and immediate sales, including initial payments |
| Cashier | Handle sales and record subsequent payments and payment refunds |
| Finance | Record payments, credits, reversals, opening balances, expenses and closings. View reports, suppliers and purchases |
| Inventory | Maintain items, stock, suppliers and purchases, including payment at purchase |
| Production | Manage plans, recipes and batches. View ingredients, products and stock |
| Analyst | Read and export business reports and underlying records |

The original owner alone controls Settings, recovery and assignment of administrators. Reports include financial and customer information. Assign access accordingly. Disable departed users to preserve audit history.

## Print a thermal invoice

Open Sales and select View on a fulfilled order. Pick 58 mm or 80 mm. For a thermal printer select the matching roll in the printer driver, no headers, no margins and actual size. PDF produces a roll-width file with a length based on the content. For physical margins, use the printer driver's printable-area setting if needed.

The stamp follows the live balance. A fully paid sale shows PAID. Partial payments, zero-charge sales and fully credited invoices have separate labels. Payment refunds can reopen the balance. An unfulfilled booking has an order summary until it is completed. See the [58 mm](screens/invoice58.png) and [80 mm](screens/invoice80.png) samples.

## Protect and restore the business

1. Open Settings → Backup & recovery. Enter your owner password and a separate backup passphrase of at least 20 characters twice. Download the encrypted file. Store a secure copy of the installation key separately as described in INSTALLATION.md.
2. To restore, stop recording transactions, make a fresh backup and confirm the desired file date. Select the encrypted file or choose a safety copy in the restore form. Enter the owner password, the passphrase for that file and the word RESTORE. Confirm the prompt.
3. Sign in again and compare inventory, recent orders, payment balances, reports and receipt images. Recovery restores business records and configuration. Current passwords, staff access and audit records are retained. All existing sessions expire.
4. To undo a restore, select the timestamped safety copy created immediately before it and use the same passphrase supplied for that restore. Keep enough private disk space for both copies.

## Printing orders and payments

Open a pending order to see its summary. On a fulfilled order, choose **Order summary** or **Invoice**. Open a payment to print its receipt. Choose **58 mm** or **80 mm** before printing or saving the PDF. Match the printer roll, use actual size and turn off browser headers and footers.

The receipt amount is for that payment alone. **Due now** reflects the current balance when you open the receipt. Reversed payments and refunds have separate stamps. Check the reference and stamp before handing over a copy.

## Creating a staff account

In Users, choose Create user. Use a separate email for each team member. Enter the new staff password in the first box and select the roles they need. Under Authorize this change, check the displayed email and type the password you use to sign in to this site. A password manager may have filled the other account’s password. If an error appears, fix the highlighted issue and re-enter both passwords. When editing a user, leave the staff password blank to keep it unchanged.
