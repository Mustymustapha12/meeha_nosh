# Interface review

Chrome exercised desktop 1440, tablet 768 and phone 390 CSS pixel widths using fictional records. The review identified distant row actions, table scrolling and an initially hidden mobile sign-out button. Mobile records now display labelled fields, and the automated workflow opens the menu before signing out. Desktop tables can scroll internally. The tested screens reported no document-level horizontal overflow.

[Sign in](screens/login1440.png) · [Desktop dashboard](screens/dashboard1440.png) · [Tablet](screens/dashboard768.png) · [Phone](screens/dashboard390.png) · [New order](screens/order390.png) · [Analytics](screens/analytics390.png) · [Stock](screens/inventory1440.png) · [Production](screens/production1440.png) · [Settings](screens/settings1440.png)

A real owner has not yet validated the workflows. Physical devices, keyboard-only navigation, screen readers, magnification, high-contrast mode and long localized labels still need review.

## Team and recovery review

Additional Chrome checks at 390, 768 and 1440 pixels cover Users, role assignment, Recovery, Settings, cash reconciliation, product comparisons and order entry. Escape closes the menu and returns focus to its button. On-screen invoice width follows the selected roll. PDF page width and extracted text were checked separately.

[Roles on mobile](screens/roles390.png) · [Recovery on mobile](screens/backup390.png) · [Team access](screens/team.png) · [Thermal example](screens/invoice58.png)

## Thermal invoice refresh

Both sizes use labelled order details, item and amount columns, a ruled balance and a prominent payment stamp. Screen previews use the brand palette. Printed values and status stay readable in monochrome. A 390-pixel Chrome check confirmed the page fits and print mode hides the controls. PDFKit verified single-page 58 mm and 80 mm examples for partial and full payment. Physical margins depend on the printer.
