# SpreeMart

*Big sprees, small prices.* A storefront built with PHP and MySQL: catalog, search, cart, pay-on-delivery checkout, order tracking and an admin dashboard.

(This project was previously called "jumia".)

## Features

- **Store:** home page with hero, category rail, flash sales with a live countdown and stock meters. Catalog with search, category filters, sorting and pagination. Product pages with delivery info and related products.
- **Cart and checkout:** session cart with stock limits, free-delivery progress bar, door or pickup delivery, pay on delivery. Stock is reserved inside a database transaction.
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

## Design

The palette is white (primary), black (secondary) and `#e95c4b` (accent), with `#fd9989` for gradients, glows and highlights. The typeface is Plus Jakarta Sans. All styles live in `public/assets/css/app.css` as CSS variables, and the layout is responsive down to small phones.
