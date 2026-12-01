# H8 Hotel Management

Native Android app (Kotlin + Jetpack Compose, **no Flutter**) + PHP/MySQL backend.
Admin and Agent logins in one app, language: English / हिंदी / Hinglish.

```
android/   -> Android Studio project (build APK with GitHub Actions)
backend/   -> upload to your hosting (cPanel File Manager). Website + /api/ for the app
```

## 1. Backend (website + API)
1. Zip is `H8_Hotel_Backend_upload.zip` — upload & extract in `public_html` (or a sub-folder) via File Manager.
2. Open `https://yourdomain.com/install.php` → enter MySQL details + admin username/password → Install.
3. Open `/login.php` to use the website. Create Agents + Rooms from the Admin panel.
4. Delete/rename `install.php` afterwards.
5. API test: `https://yourdomain.com/api/index.php?r=ping` must show `{"ok":true,...}`.
   Needs PHP 8.1+, MySQL/MariaDB, `ZipArchive` (for Excel export).

## 2. Android APK via GitHub
1. Create a **private** GitHub repo, upload this whole folder (keep `.github/` at the root).
2. Actions tab → "Build H8 Hotel APK" → Run workflow (also runs on every push).
3. Download artifact `H8-Hotel-APK` → install `app-debug.apk`.
4. First screen: enter website address (e.g. `https://yourdomain.com/`), choose Admin/Agent, login.

## App features
Admin & Agent: dashboard (12 clickable cards -> detail lists), guests (search, check-in with
returning-guest autofill, edit), guest profile (payments, extra bills, room transfer, continue stay,
checkout blocked while balance is pending), rooms, payments, guest bills, expenses, Excel + PDF export.
Admin only: agents, reports (date range), activity log, hotel settings, delete payments/bills/expenses/rooms.
