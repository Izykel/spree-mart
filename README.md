# SpreeMart

*Big sprees, small prices.* A storefront built with PHP and MySQL: catalog, search, cart, pay-on-delivery checkout, order tracking and an admin dashboard.

(This project was previously called "jumia".)

## Features

- **Store:** home page with hero, category rail, flash sales with a live countdown and stock meters. Catalog with search, category filters, sorting and pagination. Product pages with delivery info and related products.
- **Cart and checkout:** session cart with stock limits, free-delivery progress bar, door or pickup delivery, payment by card (Paystack) or bank transfer. Stock is reserved inside a database transaction.
- **Accounts:** register and sign in by email, with hashed passwords. Order history with a status timeline.
- **Admin:** stats, product create/edit/delete with image upload, and an order status workflow.
- **Security:** prepared statements everywhere (no SQL injection), `password_hash`, CSRF tokens on every form, escaped output, session-fixation protection, safe uploads (type sniffed from the file, random names, PHP disabled in `uploads/`).

## Project layout

```
app/          config, bootstrap, helpers, auth, cart (not web-accessible)
database/     schema.sql, setup.php, make-admin.php
public/       web root: pages, partials, admin/, assets/, uploads/
```

## Run it

**Requirements:** PHP 8.0+ with `pdo_mysql` and `fileinfo`, and MySQL or MariaDB (XAMPP works).

1. Start MySQL (XAMPP Control Panel → MySQL → Start).
2. Create the database with demo products:
   ```
   php database/setup.php
   ```
   (Or import `database/schema.sql` in phpMyAdmin.)
3. Serve the site:
   ```
   php -S localhost:8000 -t public
   ```
   Then open http://localhost:8000. Alternatively, put the folder in `C:\xampp\htdocs\` and open http://localhost/spreemart/.
4. Register an account on the site, then make it an admin:
   ```
   php database/make-admin.php you@example.com
   ```

Prices are stored in US cents (`1499` = $14.99) and shown as USD.

Database credentials default to XAMPP's (`root`, no password). Change them in `app/config.php` or with the `DB_HOST`, `DB_NAME`, `DB_USER` and `DB_PASSWORD` environment variables.

## Payments

Customers choose how to pay at checkout. Only methods that are set up are offered.

**Bank transfer.** Go to **Admin > Bank accounts** and add the accounts customers should pay into.
Every active account is shown on the order page with the order number (`SM-000123`) as the reference.
The customer taps "I've made the transfer", and you confirm with **Mark paid** under **Admin > Orders**
once the money arrives. Pause an account to hide it without deleting it.

**Card (Paystack).** Customers pay on Paystack's secure page, so card numbers never reach this server.
1. Create a Paystack account and copy your secret key from Settings > API Keys & Webhooks
   (use the `sk_test_...` key while testing).
2. Give the web server the key as an environment variable: `PAYSTACK_SECRET_KEY=sk_test_...`
   (and `PAYSTACK_CURRENCY=USD`, the default; charging in USD must be enabled on your Paystack account).
3. In Paystack, set the webhook URL to `https://your-domain/paystack-webhook.php`, so payments are
   recorded even if a customer closes the tab before returning.

Card orders are marked paid automatically after SpreeMart re-checks the amount with Paystack.

## Design

The palette is white (primary), black (secondary) and `#e95c4b` (accent), with `#fd9989` for gradients, glows and highlights. The typeface is Plus Jakarta Sans. All styles live in `public/assets/css/app.css` as CSS variables, and the layout is responsive down to small phones.
