<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available:

```sh
php -v
composer -V
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.
</laravel-boost-guidelines>

## Database Portability Rules (MySQL 8+ & PostgreSQL 16+)
- **Dual-Database Compatibility:** Local development and test suites run on MySQL 8+ / SQLite, while production targets PostgreSQL 16+ (`DB_CONNECTION=pgsql`). Every migration, query, and service MUST work identically on both MySQL and PostgreSQL.
- **Migrations:**
  - Use standard Laravel Blueprint methods (`$table->json(...)`, `$table->unique(...)`, `$table->string(...)`).
  - For new status/type columns, prefer `$table->string(...)` validated via PHP Enums rather than database-level `ENUM` alterations that require `Doctrine\DBAL` or raw DDL.
  - Never run raw PostgreSQL-only DDL (`CREATE EXTENSION`, partial `WHERE ... IS NOT NULL` indexes, `::vector` casts) or MySQL-only DDL unconditionally; guard any driver-specific DDL behind `DB::getDriverName() === 'pgsql'` / `'mysql'`.
  - For `note_chunks.embedding` (Module F AI Tutor), store as `$table->json('embedding')->nullable()` when `DB::getDriverName() !== 'pgsql'` (computing cosine similarity in PHP) and native `vector(1536)` + `<=>` cosine distance when `DB::getDriverName() === 'pgsql'`.
- **Queries & Case Sensitivity:**
  - Never use DB-specific SQL (`ILIKE`, `REGEXP`, `DATE_FORMAT`, `IFNULL`, `GROUP_CONCAT`, `ON DUPLICATE KEY`). Use cross-database Laravel Query Builder equivalents (`LOWER(column) LIKE ?`, `COALESCE`, `upsert`).
  - Always normalize `email`, `subdomain`, and `custom_domain` to `strtolower(trim(...))` on write (model mutators) and lookup so authentication and tenant resolution behave identically on case-insensitive MySQL and case-sensitive PostgreSQL.
