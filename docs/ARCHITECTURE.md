# Request flow

Only public/ is served. index.php establishes the session, loads settings, authenticates and checks CSRF. Each accepted write locks the singleton administrator row, checks an unpredictable submission token, executes a domain operation and writes the audit token in the same transaction. A redirect follows commit.

app/db.php provides native PDO statements. operations.php posts stock, sales and cash. accounting.php computes totals and trend series. reports.php and analytics.php shape read models. export.php uses those rows for PDF, workbook and CSV. view.php, layout.php, dashboard.php and forms.php render HTML. Local CSS and JavaScript add responsive layouts, estimates and charts.

This implementation targets a small business with one owner and a team. Reports load filtered date ranges in memory before paging. A higher-volume version should page and aggregate in SQL and add a job queue for large exports. Keep public ordering and external accounts separate from administrator sessions.

## Internal accounts and restoration

access.php defines the page and command permissions for eight roles. Role combinations are additive. The controller checks credentials, session age, account revision, recovery epoch, document type, action and CSRF independently of menu visibility. A disabled account is excluded from identity lookup. All business writes serialize on the owner record. A revision check under that lock prevents a waiting write using revoked access.

recovery.php builds a same-installation snapshot of configuration, business tables and referenced images. Sodium authenticates the encrypted archive with an installation key and the encrypted payload with a passphrase-derived key. A restore verifies both, recovers missing files, creates a safety copy, then replaces business rows in dependency order inside a transaction. Existing files with different contents block restoration. Current staff, credentials and audit history remain intact. An epoch change revokes all sessions.
