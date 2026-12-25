# Birgunj All Stars Fan Club

One city. One passion. One family.

An independent, multilingual supporter community for Birgunj — built with
HTML, CSS, vanilla JavaScript, Core PHP and MySQL/MariaDB.

**Live public page:** https://brishab7.github.io/Bfc/

## Two ways this site runs

1. **Public page (GitHub Pages)** — `index.html` + `assets/style.css` +
   `assets/site.js`. GitHub Pages is static hosting, so this version shows
   the community noticeboard, match centre, meetup guide, a fan poll and a
   supporter-card preview. Poll votes and join-form details stay in the
   visitor's own browser; nothing is sent to a server.
2. **Full fan-club app (PHP/MySQL hosting)** — `index.php` with registration,
   login, member dashboard, membership applications, news/events, matches,
   score predictions, polls and an admin panel. Run this on XAMPP locally or
   on PHP hosting. GitHub Pages cannot run PHP or MySQL.

## Features (PHP/MySQL app)

- Installation wizard (`install.php`) and database schema (`database/schema.sql`)
- Four interface languages: English, Nepali, Bhojpuri and Maithili
  (editable files in `languages/`)
- Registration, login, logout, password hashing, login throttling
- Member dashboard and membership application with admin review
- News, events and matches; fan polls (one vote per member) and score predictions
- Admin dashboard for news / events / matches / polls and member review
- PDO prepared statements, CSRF protection, output escaping, role checks,
  secure session cookie flags

## Install on XAMPP

1. Extract this folder into `htdocs/birgunj-fan-club`.
2. Start Apache and MySQL. Create a MySQL database (or let the installer
   create tables in an existing database).
3. Open `http://localhost/birgunj-fan-club/install.php`.
4. Enter DB host, port, database, username and password.
   For a local MySQL service on port `3308`, enter `3308`.
5. Create the first administrator account.
6. After successful installation, **delete `install.php`** from the server.
   (The installer also locks itself once `config/database.php` exists.)
7. Sign in at `/login`; the admin area is `/admin`.

## How to open the admin panel

The admin panel belongs to the PHP/MySQL app — GitHub Pages cannot run it,
so there is no admin login on the static public page.

1. Install the app (XAMPP locally, or PHP hosting — see `INSTALL.txt`).
2. Open `/login` and sign in with the administrator account you created in
   the installer (example: `http://localhost/birgunj-fan-club/login`).
3. You are taken straight to `/admin`. Any time later, open `/admin`
   while signed in as an admin or editor account.
4. From `/admin` you can publish news, events, matches and polls, and
   approve or reject membership applications. Approving generates the
   premium black/orange/gold member card (photo, member ID, QR) and
   emails the card PNG to the member's email. If mail fails, fix hosting
   mail/SMTP and use **Resend card email** in the Approved members list;
   members can also download the card from their dashboard.

Members who register normally land on `/dashboard` and cannot open `/admin`.

## Production notes

- Configure HTTPS before accepting real accounts.
- Use a strong database password; never commit `config/database.php`
  (it is covered by `.gitignore`).
- Back up the database and `uploads/`.
- Approval card email uses PHP `mail()` with the card PNG attached (needs
  the GD extension and working hosting mail; configure SMTP/host mail for
  reliable delivery and check spam). Password-reset email is not wired yet.
- Review privacy, child-safety, moderation and local legal requirements.
- Only use club name, logo, player photos, official statements or
  "official fan club" wording with written authorisation. This is an
  independent supporter community; official affiliation has not been confirmed.

## Current boundaries

This is a working foundation. It does not include a payment gateway, live
sports data feeds, real email/SMS OTP, group chat, QR membership-card
issuance or automated standings. Add and test those before launch.
