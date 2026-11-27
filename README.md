# 📦 Product Inventory System

A Laravel-based product inventory web application built with Bootstrap 5, AJAX form submission, and JSON file storage.

---

## ✅ Requirements

- PHP >= 8.1
- Composer
- Node.js (optional, only if rebuilding assets)
- A web server or `php artisan serve`

> **No database required** — data is stored in `storage/app/products.json`

---

## 🚀 Setup Instructions

### 1. Clone the Repository

```bash
git clone https://github.com/YOUR_USERNAME/inventory-system.git
cd inventory-system
```

> Or if you received a zip file, extract it and open a terminal inside the folder.

---

### 2. Install PHP Dependencies

```bash
composer install
```

---

### 3. Set Up Environment File

```bash
cp .env.example .env
php artisan key:generate
```

---

### 4. Set File Permissions (Linux/Mac only)

```bash
chmod -R 775 storage bootstrap/cache
```

> On **Windows** this step is not needed.

---

### 5. Run the App

```bash
php artisan serve
```

Then open your browser and go to:

```
http://localhost:8000
```

You will be redirected to the inventory page automatically.

---

## 📁 Project Structure

```
inventory-system/
├── app/
│   ├── Http/Controllers/
│   │   └── InventoryController.php   ← handles all CRUD
│   └── Services/
│       └── ProductStorage.php        ← reads/writes products.json
├── resources/views/
│   └── inventory/
│       └── index.blade.php           ← main page (Bootstrap + AJAX)
├── routes/
│   └── web.php                       ← all routes defined here
├── storage/
│   └── app/
│       └── products.json             ← JSON data file (auto-created)
└── .env                              ← environment config
```

---

## ⚙️ Features

| Feature | Description |
|---|---|
| Add Product | AJAX form — no page reload |
| Product Table | Shows all products ordered by date submitted |
| Total Value | Calculated as `Quantity × Price` per row |
| Grand Total | Sum of all total values shown in last row |
| Edit (inline) | Click Edit on any row to update it via AJAX |
| Delete | Remove a product with confirmation |
| JSON Storage | All data saved to `storage/app/products.json` |

---

## 🔧 Troubleshooting

### "Class not found" error
```bash
composer dump-autoload
php artisan optimize:clear
```

### Page not loading / blank screen
```bash
php artisan config:clear
php artisan cache:clear
php artisan view:clear
```

### Storage permission error (Linux/Mac)
```bash
chmod -R 775 storage
```

---

## 🌐 Git — Push to GitHub

If you want to push this project to your own GitHub repository:

```bash
# 1. Initialise git (if not already done)
git init

# 2. Add a .gitignore (Laravel already includes one)
# Make sure vendor/ and node_modules/ are listed in .gitignore

# 3. Stage all files
git add .

# 4. Commit
git commit -m "Initial commit - Product Inventory System"

# 5. Create a repo on GitHub, then link it
git remote add origin https://github.com/YOUR_USERNAME/inventory-system.git

# 6. Push
git branch -M main
git push -u origin main
```

> After cloning on another machine, just run `composer install` and `cp .env.example .env && php artisan key:generate` — no other setup needed.

---

## 📝 Notes

- The `vendor/` and `node_modules/` folders are excluded from the zip/git — run `composer install` after cloning.
- No database migrations are required. The JSON file is created automatically on first use.
- Session driver is set to `file` so no database is needed for sessions either.
