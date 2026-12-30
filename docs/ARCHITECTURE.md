# Request flow

Only public/ is served. index.php establishes the session, loads settings, authenticates and checks CSRF. Each accepted write locks the singleton administrator row, checks an unpredictable submission token, executes a domain operation and writes the audit token in the same transaction. A redirect follows commit.

app/db.php provides native PDO statements. operations.php posts stock, sales and cash. accounting.php computes totals and trend series. reports.php and analytics.php shape read models. export.php uses those rows for PDF, workbook and CSV. view.php, layout.php, dashboard.php and forms.php render HTML. Local CSS and JavaScript add responsive layouts, estimates and charts.

This implementation targets a small single-owner dataset. Reports load filtered date ranges in memory before paging. A higher-volume version should page and aggregate in SQL and add a job queue for large exports. Keep public ordering and external accounts separate from administrator sessions.
