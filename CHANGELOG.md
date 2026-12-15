# Changelog

All notable changes to `coinvoy/laravel`. The format follows [Keep a Changelog](https://keepachangelog.com/) and versions follow [SemVer](https://semver.org/).

## [1.1.0] - 2026-12-15

### Added
- Bitcoin: paid straight into your own wallet from its zpub / ypub / xpub or a single-key descriptor (Native SegWit, Taproot, Nested SegWit, Legacy). Each deposit address is re-derived on your server (BIP32) and refused if it is not one of your wallet's addresses.
- Dashboard "Bitcoin wallet" card with the first receive addresses for comparison; private keys are refused.
- `COINVOY_BTC_XPUB` / `COINVOY_BTC_ADDRESS_TYPE` for configuring Bitcoin from `.env`.
- BIP21 (`bitcoin:`) wallet links and QR codes.

### Changed
- Requires Laravel 12 or 13. Laravel 11 is end-of-life, and Composer blocks its releases over published security advisories.
- `COINVOY_API_URL` is optional: the built-in gateway address is used when it is not set.

## [1.0.0] - 2026-12-09

### Added
- First release: verified EVM payments (CREATE2 address check), Blade components, customer payment page, Blade dashboard, signed webhooks with events, payment emails, `coinvoy:install`, `coinvoy:status`, `coinvoy:sync`.
