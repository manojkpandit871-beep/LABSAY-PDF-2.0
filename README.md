# LABSAY PDF 2.0

A production-quality, full-stack PDF management application.

## Tech Stack

- **Backend**: PHP 8.2, MySQL, JWT Authentication, MVC Architecture
- **Frontend**: HTML5, CSS3, Vanilla JavaScript, Font Awesome
- **Libraries**: FPDI/FPDF (PDF processing), firebase/php-jwt (JWT)
- **UI**: Glassmorphism dark theme, fully responsive

---

## Quick Setup (XAMPP)

### 1. Copy files

```
htdocs/
└── labsay-pdf-2.0/
    └── backend/
        ├── app/
        ├── public/       ← web root
        ├── uploads/
        ├── temp/
        ├── vendor/
        └── .env
```

### 2. Create database

```sql
CREATE DATABASE labsay_pdf CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Then import:
```
mysql -u root labsay_pdf < database/schema.sql
```

### 3. Configure `.env`

```env
MYSQL_HOST=localhost
MYSQL_DATABASE=labsay_pdf
MYSQL_USER=root
MYSQL_PASSWORD=

JWT_SECRET=your_long_random_secret_here
JWT_EXPIRY=86400
```

### 4. Enable Apache mod_rewrite

In `httpd.conf`:
```
<Directory "C:/xampp/htdocs">
    AllowOverride All
</Directory>
```

### 5. Install Composer dependencies

```bash
cd backend
composer install
```

### 6. Create writable directories

```bash
mkdir -p backend/uploads backend/temp backend/logs
chmod 755 backend/uploads backend/temp backend/logs
```

### 7. Open in browser

```
http://localhost/labsay-pdf-2.0/backend/public/index.html
```

---

## Default Admin Account

```
Email:    admin@labsay.com
Password: Admin@123
```

Change this immediately after first login.

---

## Features

### Core
- ✅ Register / Login with JWT
- ✅ Dashboard with stats, storage usage
- ✅ File management (upload, rename, duplicate, delete, download)
- ✅ Search, filter, sort files

### PDF Tools
- ✅ **Merge PDF** — drag & drop, reorder, custom output name
- ✅ **Split PDF** — by page, range, or extract specific pages → ZIP
- ✅ **Rotate PDF** — 90°, 180°, 270° applied to all pages
- ✅ **JPG to PDF** — multiple images, drag to reorder, page size settings
- ✅ **Watermark PDF** — text or image, position, opacity, rotation
- ✅ **Protect PDF** — password + permissions
- ✅ **Unlock PDF** — password removal (requires knowing the password)
- ✅ **Compress PDF** — stream re-optimization via FPDI
- ✅ **PDF to JPG** — requires Ghostscript on server

### Admin Panel
- ✅ System stats dashboard
- ✅ User management (view, deactivate)
- ✅ File management (view, delete)
- ✅ Activity logs

### UI
- ✅ Glassmorphism dark theme
- ✅ Responsive sidebar
- ✅ Animated stat cards
- ✅ Toast notifications
- ✅ Skeleton loaders
- ✅ Drag & drop everywhere
- ✅ Mobile menu

---

## Optional: Ghostscript (for PDF to JPG)

```bash
# Ubuntu/Debian
sudo apt install ghostscript

# CentOS/RHEL
sudo yum install ghostscript

# Windows (XAMPP)
# Download from https://www.ghostscript.com/download/
# Add to PATH
```

---

## Security Notes

1. Change `JWT_SECRET` to a long random string in production
2. Change default admin password immediately
3. Set `APP_ENV=production` in `.env`
4. Ensure `uploads/` directory is not web-accessible (add `.htaccess`)
5. Use HTTPS in production

---

## Project Structure

```
backend/
├── app/
│   ├── Controllers/
│   │   ├── AdminController.php
│   │   ├── FileController.php
│   │   ├── JpgToPdfController.php
│   │   ├── MergeController.php
│   │   ├── PdfToJpgController.php
│   │   ├── ProtectController.php
│   │   ├── RotateController.php
│   │   ├── SplitController.php
│   │   ├── UserController.php
│   │   └── WatermarkController.php
│   ├── Core/
│   │   ├── Database.php
│   │   ├── Env.php
│   │   ├── Request.php
│   │   ├── Response.php
│   │   └── Router.php
│   ├── Middleware/
│   │   └── AuthMiddleware.php
│   ├── Models/
│   │   ├── ActivityLog.php
│   │   ├── File.php
│   │   └── User.php
│   └── Services/
│       ├── AuthService.php
│       └── PdfService.php
├── public/
│   ├── assets/
│   │   ├── css/
│   │   │   ├── auth.css
│   │   │   ├── dashboard.css
│   │   │   └── main.css
│   │   └── js/
│   │       ├── app.js
│   │       └── dashboard.js
│   ├── admin.html
│   ├── compress.html
│   ├── dashboard.html
│   ├── index.html
│   ├── jpg-to-pdf.html
│   ├── login.html
│   ├── merge.html
│   ├── pdf-to-jpg.html
│   ├── profile.html
│   ├── protect.html
│   ├── register.html
│   ├── rotate.html
│   ├── split.html
│   ├── unlock.html
│   ├── watermark.html
│   └── index.php
├── uploads/
├── temp/
├── .env
└── composer.json
```

---

## API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/register` | Register new user |
| POST | `/login` | Login, get JWT token |
| GET | `/me` | Get current user |
| POST | `/change-password` | Update password |
| POST | `/upload-avatar` | Upload profile picture |
| GET | `/activity` | Recent activity log |
| POST | `/upload` | Upload PDF |
| GET | `/files` | List user's files |
| GET | `/download?id=X` | Download file |
| GET | `/delete?id=X` | Delete file |
| POST | `/rename` | Rename file |
| POST | `/duplicate` | Duplicate file |
| POST | `/merge` | Merge PDFs |
| POST | `/split` | Split PDF → ZIP |
| POST | `/rotate` | Rotate PDF |
| POST | `/jpg-to-pdf` | Images → PDF |
| POST | `/pdf-to-jpg` | PDF → JPG ZIP |
| POST | `/watermark` | Add watermark |
| POST | `/protect` | Password-protect |
| POST | `/unlock` | Remove password |
| GET | `/admin/stats` | System stats |
| GET | `/admin/users` | All users |
| GET | `/admin/files` | All files |
| GET | `/admin/logs` | Activity logs |

All protected endpoints require `Authorization: Bearer <token>` header.
