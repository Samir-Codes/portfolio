# Portfolio Website & Admin Panel

A responsive, database-driven one-page portfolio built with **HTML5, Tailwind CSS (CDN), Vanilla JavaScript, PHP (PDO), and MySQL**.

Designed to work **both locally on XAMPP/Laragon** (`localhost/portfolio/`) and on **Wasmer Edge via GitHub** (zero local filesystem writes — uploaded images and admin sessions are stored in MySQL).

---

## Deploying to Wasmer Edge via GitHub

### Step 1: Push this repository to GitHub
```bash
git add .
git commit -m "Prepare portfolio for Wasmer Edge deployment"
git push origin main
```

### Step 2: Create & Connect the App on Wasmer
1. Sign in to the [Wasmer Dashboard](https://wasmer.io) and click **Create App** → **Import from GitHub**.
2. Authorize Wasmer for GitHub and select your `portfolio` repository (`main` branch).
3. Wasmer automatically detects PHP and deploys the app. Every future `git push` to `main` will auto-redeploy.

### Step 3: Add a Managed MySQL Database on Wasmer
1. Open your new app in the Wasmer Dashboard and go to the **Databases** tab.
2. Click **Add database** → select **MySQL** → **Create database**.
3. Wasmer automatically injects `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USERNAME`, and `DB_PASSWORD` into your app environment (already supported by `config.php`).

### Step 4: Import the Database Schema
1. In your Wasmer App → **Databases**, open the built-in **Database Explorer (Adminer)**.
2. Open the **SQL command** / **Import** tool and run **`database/schema-wasmer.sql`**.
   *(Use `schema-wasmer.sql` instead of `schema.sql` because Wasmer already created your database and does not allow `CREATE DATABASE`.)*
3. *(Recommended)* Check MySQL's packet limit in Adminer SQL:
   ```sql
   SHOW VARIABLES LIKE 'max_allowed_packet';
   ```
   Make sure it is at least **4 MB** (`4194304` bytes) or **16 MB** (`16777216` bytes) so uploaded images (`MEDIUMBLOB`, max 2 MB) never fail to insert.

### Step 5: Create Your Admin Account & Remove `setup.php`
1. Visit `https://<your-wasmer-app>.wasmer.app/setup.php` once and choose your admin username and password.
2. **Important Security Step:** Because Wasmer redeploys from GitHub, delete `setup.php` locally and push to GitHub so `setup.php` is removed from the live site:
   ```bash
   git rm setup.php
   git commit -m "Remove setup.php after creating admin account"
   git push origin main
   ```
   *(Your admin account and all content stay safely stored in MySQL.)*

3. Open `https://<your-wasmer-app>.wasmer.app/admin` to edit your portfolio!

---

## Running Locally (XAMPP / Laragon)

1. Start **Apache** and **MySQL**.
2. Open `http://localhost/phpmyadmin` and import **`database/schema.sql`** (creates `portfolio_db` and starter data).
3. Visit `http://localhost/portfolio/setup.php` to create your admin login, then delete `setup.php`.
4. Open `http://localhost/portfolio/` and `http://localhost/portfolio/admin`.
