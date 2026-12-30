# Test Meeha Nosh on your computer

Use a new database for your own testing. The supplied SQL creates 14 empty tables, including the owner and staff tables. No sign-in, products, orders or balances are preloaded.

1. Start a local MySQL 8.4 server. Use PHP 8.4 with PDO MySQL, BCMath, GD, Sodium, mbstring, XML and ZIP. The local ZIP includes the PHP dependencies and front-end assets. For a Git checkout, follow the build step in docs/INSTALLATION.md first.
2. In phpMyAdmin, create a database called `meeha_local` using utf8mb4. Select it, open Import and choose `database/meeha-empty.sql`. This already includes migrations 001 through 005. Do not import those again. With the MySQL command line, the equivalent after creating the database is `mysql -u YOUR_USER -p meeha_local < database/meeha-empty.sql`.
3. Open a terminal in the extracted folder. Copy `.env.example` to `.env` with `cp .env.example .env` on macOS or Linux, or `Copy-Item .env.example .env` in PowerShell. Set DSN to `"mysql:host=127.0.0.1;port=3306;dbname=meeha_local;charset=utf8mb4"`, adjusting the port if needed. Set DB_USER and DB_PASSWORD to the local MySQL account for that database.
4. Run `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` and paste its result between the quotes for SETUP_KEY. Keep .env private.
5. Run `php -S 127.0.0.1:8780 -t public` and open http://127.0.0.1:8780/ in a private browser window. Enter the setup key, choose an owner email and password, and sign in. Clear SETUP_KEY after creating the owner. Stop the server with Ctrl+C.
6. For a quick test add a product, give it opening stock in Inventory, then create a pending order. Open View to print its summary. Record a payment and open Receipt under Payments. Mark the order Completed to see the invoice and switch back to Order summary. Try 58 mm and 80 mm on each.

Only serve the public directory. Keep the local test site off the internet. The automated browser tests create fictional records and modify access settings, so use a separate disposable database for those. For upgrades and hosting, read docs/INSTALLATION.md.
