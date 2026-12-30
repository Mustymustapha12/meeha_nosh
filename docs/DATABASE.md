# Schema and data dictionary

The numbered SQL migrations define field lengths, indexes, checks and relationships. Use InnoDB with enforced constraints.

```mermaid
erDiagram
  parties ||--o{ docs : owns
  items ||--o{ docs : output
  docs ||--o{ entries : includes
  items ||--o{ entries : identifies
  docs ||--o{ moves : posts
  items ||--o{ moves : changes
  moves ||--o{ allocations : supplies
  moves ||--o{ allocations : consumes
  docs |o--o| docs : plan_id
  docs ||--o{ history : transitions
  docs ||--o{ cash : settles
  cash |o--o| cash : reverses
  docs ||--o{ credits : reduces
  admin ||--o{ audit : acts
  admin ||--o{ closings : counts
```

Admin links are logical. Party and output references are optional. Each table uses a numeric id except attempts.

| Table | Meaning |
| --- | --- |
| admin | Singleton email, password hash and JSON business preferences |
| attempts | Remote address and timestamp used for rate limiting |
| audit | Unique submission token, event, record detail and server time |
| parties | Customer or supplier, contact details and pricing tier or supplied goods |
| items | Ingredient or sellable variant, unit, prices, reorder point, running quantity and carrying value |
| docs | Reference, kind, business date, optional party or output, quantities, charges, total and cost |
| entries | Historical line name, category, quantity, extended amount and allocated cost |
| moves | Signed quantity and value by item and document with optional lot and expiry |
| allocations | Quantity issued from each incoming lot to an outgoing movement |
| history | Order status changes and invoice number at first fulfilment |
| cash | Signed amount, receipt number, payment method, reference and original entry for reversals |
| credits | Positive sale reduction, tax share, reason, date and original order |
| closings | Start, end, JSON snapshot of metrics and channel, notes |

Units and rounding are explained in FINANCIAL_RULES.md. Recipe versions are new documents. Products are separate sellable records for each size and preparation, with one current pricing set. Contact records are shared across transactions.

Migration 004 adds staff with unique email, hashed secret, additive grants, enabled state, session revision and creation time. Admin.epoch revokes all sessions on recovery. Audit.actor records the account identifier at posting. Migration 005 adds nullable parties.joined for new customer reporting. Existing contacts receive no invented signup date. Owner and staff identities are intentionally separate so role changes cannot remove the owner.
