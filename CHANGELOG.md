# Changelog

Follows [Semantic Versioning](https://semver.org/).

## 2.3.0 - 2026-12-11

Security release: all 62 findings of a source audit of 2.2.0 are fixed.
Some behaviour changes, see "Security fixes" in the README.

### Security
- Only administrators can change users, settings, theme, sections, plugins, tag settings, code editors, or make backups.
- Installer asks for an install key (`ndxzsite/config/install-key.php`); the first user gets a random password, shown once.
- `<plugin:...>` tags in page text only call plugins.
- Uploads are checked by the extension of the saved file name.
- SQL injection (3) and stored/DOM XSS (about 25 places) fixed.
- Failed logins, resets, page and site passwords are rate-limited on the server; sessions end on logout and after 2 days.
- Protected pages, drafts and password pages no longer leak through the cache, AJAX media, RSS or the sitemap.
- Password cookies no longer hold the password or a hash of it; a section password no longer replaces a page password.
- Password reset mails use `SITE_URL`; the answer no longer shows which addresses exist.

### Changed
- New installations do not accept md5 passwords (`NDXZ_ALLOW_LEGACY_MD5`).
- Page cache is stored as `.html`.
- Statistics count a page under its own address and ignore unknown addresses.
- Adds table `login_attempts` and column `users.user_hash_time` (created when needed); run the upgrade in the admin.

## 2.2.0

PHP 8.2 - 8.5 support, `password_hash()`, CSRF protection, `eval()` removed, import of 0.7x sites.
