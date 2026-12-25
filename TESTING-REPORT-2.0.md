# Birgunj All Stars Fan Club 2.0 — Audit & Testing Report

## Audit of existing project
Core PHP single-router app (index.php), app/bootstrap.php (PDO MySQL), app/helpers.php,
app/card.php (GD member card + email), app/mail.php (Gmail SMTP + OTP), app/players.php.
Existing: auth + admin OTP, membership approval + QR verify, squad spotlight, news/events/
matches/polls/predictions, 4-language switch, admin pages, static GitHub Pages mirror.

## 2.0 implemented
- Roles: Super Admin, Administrator, Editor, Membership Manager, Match Manager, Moderator,
  Member — server-side permission checks (app/v2.php can()/require_can()).
- Membership: General/Premium/VIP/Lifetime types, searchable directory, renewal (+1 year),
  card statuses active/expired/suspended/revoked enforced on QR verify, history + payment records,
  profile editing, notifications.
- Football: player bio/goals/assists/appearances/starting flag columns, standings table + admin
  entry + public table, match timeline events admin entry.
- Community: forum topics/replies, news comments, event registration with check-in code +
  admin check-in, fan points + leaderboard, Fan of the Month setting, moderation hide.
- Admin: real DB stats + membership-type chart, football/moderation/shop/logs pages,
  sponsor + merchandise catalogue, SEO settings, database backup SQL download, activity logs.
- Security: PDO prepared statements, CSRF, password hashing, OTP MFA for privileged accounts,
  OTP password recovery, login attempt logging, upload validation, .htaccess protection.
- SEO: dynamic meta description, canonical, Open Graph, JSON-LD, /sitemap.xml, /robots.txt.
- Migration: database/migration-v2.sql, also auto-applied additively on first load; existing
  users/memberships/players preserved. First existing admin promoted to Super Admin.

## Tested
- PHP syntax check (php-parser) on index.php, app/v2.php, helpers, card, mail, install: PASS.
- Static pages + logo/QR verified live on GitHub Pages in earlier checks.
- NOT runtime-tested here: no PHP/MySQL in this workspace. Live server test needed for
  install/overwrite, OTP email, forum post, renewal, backup download, role change.

## Honest limits / next phase
- Formation builder, photo/video submission gallery, donation payment gateway, merchandise
  checkout, WebP conversion pipeline and full admin-panel translation are NOT in this build;
  catalogue/settings foundations are in place for them.
- InfinityFree: upload ZIP contents to htdocs/subdomain folder, create MySQL DB in control
  panel, open site, run setup wizard, delete install.php. Gmail SMTP needs App Password;
  some free hosts block outbound SMTP ports — test email in Admin > Settings first.
