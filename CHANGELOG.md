# Changelog

All notable changes to this project will be documented in this file.  
Format based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
versioning follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [1.0.0] — 2026-03-17

### Added
- Initial release
- Auto-detection of `dev` / `prod` mode from `HTTP_HOST` / `SERVER_NAME
- Layered loading: `.env` base + `dev.env` / `prod.env` overlay
- Zero-dependency `.env` parser (quoted values, inline comments, `export` prefix)
- Value placeholder replacement via `setReplace()`
- Auto-definition of global constants (`MODE`, `ISDEV`, `ISPROD`, one per env key)
- `unsetENV` option to clear `$_ENV`, `$_SERVER`, and `putenv` after load
- Helper methods `isDev()`, `isProd()`, `getMode()`
