# Bookking

Bookking is a PHP and MySQL library management system. Members can discover books and manage their loans; library staff can see what is due next and manage the catalog, borrowers, members, and branches.

![Bookking desktop staff dashboard with synthetic sample records](docs/images/bookking-desktop.webp)

*Desktop screenshot of the application running with fictional sample records.*

## Features

- **Staff workspace:** catalog and member totals, active and overdue loans, upcoming due dates, and branch navigation.
- **Member workspace:** current loans, return history, recommended books, and account settings.
- **Catalog and circulation:** search books, manage availability, borrow and return books, and track loan due dates.
- **Library administration:** manage books, branches, users, and administrators.
- **Responsive layout:** compact navigation and keyboard-accessible controls on phone and desktop.

## Stack

PHP · MySQL · HTML · CSS · JavaScript

## Run locally

1. Install PHP with the PDO MySQL extension, and start MySQL or MariaDB.
2. Create a fresh development database named `lims`. Review `SQL/lims.sql` before importing it; never import a demo dump into an existing library's database. Do not use bundled historical sample accounts for a deployment.
3. Set the `MYSQLHOST`, `MYSQLPORT`, `MYSQLDATABASE`, `MYSQLUSER`, and `MYSQLPASSWORD` environment variables for your development database. See [`.env.example`](.env.example) for server and optional mail settings; export variables to the PHP process.
4. From the repo root, run:

   ```bash
   php -d "auto_prepend_file=$(pwd)/helpers/request_guard.php" -S 127.0.0.1:8000
   ```

5. Open `http://127.0.0.1:8000` for member access or `/admin/admin-login.php` for staff access. Email verification and password reset require a configured mail provider.

Never publish a development database, session files, or live credentials.
