# DEO Tools — User Management (Laravel 12)

A small user management system. **No public registration**: only an admin creates users.

## Features
- Login / logout (with "remember me" and 5 attempts per minute throttle)
- Roles: `admin` and `user`
- Admin: list, search, add, edit, delete users; set role and Active/Inactive
- Inactive users cannot log in; if deactivated while logged in, they are logged out on the next request
- An admin cannot delete, deactivate or demote themselves
- Every user can change their own password

## Setup (XAMPP MySQL)
1. Start **MySQL** in the XAMPP Control Panel.
2. Create the database (or use phpMyAdmin):
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE deo_tools CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   ```
3. Install and configure:
   ```powershell
   composer install
   copy .env.example .env
   php artisan key:generate
   ```
4. In `.env`, check the database settings and set `ADMIN_PASSWORD`:
   ```
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=deo_tools
   DB_USERNAME=root
   DB_PASSWORD=
   ```
5. Create the tables and the first admin:
   ```powershell
   php artisan migrate --seed
   ```

## Run it
```powershell
php artisan serve
```
Open http://localhost:8000. Or with XAMPP Apache: http://localhost/deo%20tools/public

## First admin
`php artisan db:seed` creates the admin from these `.env` values:
```
ADMIN_NAME="Admin"
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=...
```
If `ADMIN_PASSWORD` is empty, the seeder generates one and prints it.

## Tests
```powershell
php artisan test
```
Tests use an in-memory SQLite database (see `phpunit.xml`), so they never touch the MySQL data.

## Main files
- `routes/web.php` — routes
- `app/Http/Controllers/Admin/UserController.php` — user CRUD
- `app/Http/Controllers/Auth/LoginController.php` — login / logout
- `app/Http/Middleware/EnsureUserIsAdmin.php`, `EnsureUserIsActive.php`
- `resources/views/` — Blade views, `public/css/app.css` — styles
