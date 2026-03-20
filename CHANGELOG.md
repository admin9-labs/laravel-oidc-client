# Changelog

All notable changes to `laravel-oidc-client` will be documented in this file.

## v2.1.1 - 2026-03-21

### Added

- Authentication flow diagram in README (EN + zh-CN)
- Events documentation section in README
- PHPStan badge in README
- `OIDC_HTTP_RETRY_DELAY` env var to make HTTP retry delay configurable
- Exception class docblocks

### Tests

- Expanded test suite from 41 to 53 tests (125 assertions)
- New coverage: callback flow, error code sanitization, custom `identifier_column`, null refresh token handling, throttle middleware validation

## v2.1.0 - 2026-03-11

### Breaking Changes

- **Config flattened**: `auth.authenticator` + `auth.guard` nested config replaced by top-level `authenticator`
- **Removed env var**: `OIDC_WEB_GUARD` removed; `SessionAuthenticator` now hardcodes `web` guard

### Migration Guide

1. Update `config/oidc-client.php`:
   ```php
   // Before
   'auth' => [
       'authenticator' => \Admin9\OidcClient\Auth\SessionAuthenticator::class,
       'guard' => env('OIDC_WEB_GUARD', 'web'),
   ],

   // After
   'authenticator' => \Admin9\OidcClient\Auth\SessionAuthenticator::class,
   ```
2. Remove `OIDC_WEB_GUARD` from `.env`
3. If you need a custom guard, implement a custom `OidcAuthenticator` instead

## v2.0.0 - 2026-03-11

### Breaking Changes

- **Pluggable authentication strategy**: The callback no longer hardcodes `Auth::guard()->login()`. Authentication is now delegated to an `OidcAuthenticator` interface, enabling SPA/JWT scenarios.
  - Default implementation: `SessionAuthenticator` (preserves existing web session behavior)
  - Implement `Admin9\OidcClient\Contracts\OidcAuthenticator` for custom strategies (JWT, API tokens, etc.)
- **Config restructured**: `web_guard`, `auth.guard`, and `OIDC_WEB_GUARD` removed; replaced by top-level `authenticator`
- **Removed legacy env fallbacks**: `AUTH_SERVER_HOST`, `AUTH_SERVER_CLIENT_ID`, `AUTH_SERVER_CLIENT_SECRET`, `AUTH_SERVER_REDIRECT` — use `OIDC_*` equivalents

### Added

- `Admin9\OidcClient\Contracts\OidcAuthenticator` interface
- `Admin9\OidcClient\Auth\SessionAuthenticator` default implementation
- `OidcService::buildUrl()` private helper — prevents double-slash when host has trailing `/`
- Authorization code validation in callback (abort 403 if missing)
- Code verifier validation in callback (abort 403 if missing)
- Protected attribute mapping — callable exceptions wrapped in `OidcException`
- Structured logging with `OIDC:` prefix at key points (token exchange, userinfo, user resolution, revocation)

### Migration Guide

1. Replace config `web_guard` with top-level `authenticator`:
   ```php
   'authenticator' => \Admin9\OidcClient\Auth\SessionAuthenticator::class,
   ```
2. Remove legacy env vars: `AUTH_SERVER_HOST`, `AUTH_SERVER_CLIENT_ID`, `AUTH_SERVER_CLIENT_SECRET`, `AUTH_SERVER_REDIRECT`, `OIDC_WEB_GUARD`
3. If you were using `config('oidc-client.web_guard')`, the default `SessionAuthenticator` now hardcodes the `web` guard. For a different guard, implement a custom `OidcAuthenticator`.

## v1.1.0 - 2026-02-09

### Breaking Changes

- **Removed SPA/JWT coupling**: The package no longer assumes a frontend SPA architecture
  - Removed `frontend_url` config — replaced by `redirect_url` and `post_logout_redirect_url`
  - Removed `exchange_code_ttl` config (one-time exchange codes no longer used)
  - Removed `jwt_guard` config (JWT guard no longer needed)
  - Removed `routes.api` config (no API routes)
  - Removed `rate_limits.exchange` config
  - Removed `POST /api/auth/exchange` endpoint
  - Removed `OidcTokenExchanged` event
- **Callback now creates a web session**: After successful OIDC authentication, the user is logged in via the web guard and redirected to `redirect_url` (default: `/dashboard`). Uses `redirect()->intended()` so any previously intended URL takes priority.
- **Errors use flash data**: Authentication errors are now flashed to the session (`oidc_error`, `oidc_error_description`) instead of being passed as URL query parameters.

### Migration Guide

1. Replace `.env` variables:
   - `OIDC_FRONTEND_URL` → `OIDC_REDIRECT_URL` (default: `/dashboard`)
   - Add `OIDC_POST_LOGOUT_REDIRECT_URL` (default: `/`)
2. Remove from `.env`: `OIDC_EXCHANGE_CODE_TTL`, `OIDC_JWT_GUARD`, `OIDC_RATE_LIMIT_EXCHANGE`
3. Remove any frontend code that calls `POST /api/auth/exchange`
4. Remove any listeners for `OidcTokenExchanged` event
5. Update error handling: check `session('oidc_error')` instead of URL query parameters
6. JWT package (`php-open-source-saver/jwt-auth`) is no longer required by this package

## v1.0.3 - 2026-02-08

### Changed

- **Migration field positioning**: Moved OIDC fields (`oidc_sub` and `auth_server_refresh_token`) to appear after `remember_token` instead of after `id` for better table structure organization

**Note**: This is a migration-only change. If you've already published and run the migration, this won't affect existing tables.

## v1.0.2 - 2026-02-08

### Documentation

- **Drastically simplified documentation structure**: Reduced from 8 files to 3 essential files
  - Removed verbose and unnecessary documentation (guide.md, advanced.md, api-reference.md, security.md, user-mapping.md)
  - Removed CONTRIBUTING.md and SECURITY.md (use GitHub issues instead)
  - Kept only essential docs: README.md, configuration.md, troubleshooting.md

- **Improved README.md**:
  - Removed limiting "designed for SPAs" language
  - Added complete frontend integration examples (login, callback, JWT usage)
  - Focused on quick start and practical usage
  - Streamlined to help developers get started quickly

- **Updated Chinese translations**: All Chinese docs updated to match simplified structure
- **Fixed cross-references**: Updated all documentation links to reference only existing files

**Note**: This is a documentation-only release. No code changes or breaking changes.

## v1.0.1 - Complete Chinese Documentation - 2026-02-07

### 📚 Documentation Improvements

This release focuses on comprehensive documentation enhancements, making the package accessible to Chinese-speaking developers and improving overall documentation quality.

#### ✨ What's New

##### Complete Chinese Translation (zh-CN)

- **Full bilingual support**: All 8 core documentation files now available in Chinese
- **Language switcher**: Easy navigation between English and Chinese versions
- **Organized structure**: All Chinese docs in `docs/zh-CN/` directory

**Chinese Documentation:**

- 📖 [完整指南](https://github.com/admin9-labs/laravel-oidc-client/blob/main/docs/zh-CN/guide.md) - Authentication flow and frontend integration
- ⚙️ [配置参考](https://github.com/admin9-labs/laravel-oidc-client/blob/main/docs/zh-CN/configuration.md) - All configuration options
- 🔧 [API 参考](https://github.com/admin9-labs/laravel-oidc-client/blob/main/docs/zh-CN/api-reference.md) - OidcService methods, events, exceptions
- 🗺️ [用户映射](https://github.com/admin9-labs/laravel-oidc-client/blob/main/docs/zh-CN/user-mapping.md) - Custom claim mapping
- 🔒 [安全特性](https://github.com/admin9-labs/laravel-oidc-client/blob/main/docs/zh-CN/security.md) - Security features and best practices
- 🚀 [高级主题](https://github.com/admin9-labs/laravel-oidc-client/blob/main/docs/zh-CN/advanced.md) - Routes, multi-tenant, testing
- 🔍 [故障排除](https://github.com/admin9-labs/laravel-oidc-client/blob/main/docs/zh-CN/troubleshooting.md) - Common issues and FAQ

##### Documentation Consolidation

- **Streamlined structure**: Reduced from 18 to 8 documentation files
- **Better organization**: Related topics merged for improved readability
- **Progressive disclosure**: Documentation follows a clear learning path from basics to advanced topics

#### 📦 Installation

```bash
composer require admin9/laravel-oidc-client:^1.0.1

```
#### 🔗 Quick Links

- [English Documentation](https://github.com/admin9-labs/laravel-oidc-client/blob/main/README.md)
- [中文文档](https://github.com/admin9-labs/laravel-oidc-client/blob/main/docs/zh-CN/README.md)
- [Complete Guide](https://github.com/admin9-labs/laravel-oidc-client/blob/main/docs/guide.md)
- [Configuration Reference](https://github.com/admin9-labs/laravel-oidc-client/blob/main/docs/configuration.md)

#### 📝 Full Changelog

See [CHANGELOG.md](https://github.com/admin9-labs/laravel-oidc-client/blob/main/CHANGELOG.md) for complete details.


---

**Note**: This is a documentation-only release. No code changes or breaking changes.

## v1.0.1 - 2026-02-08

### Documentation

- **Complete Chinese translation (zh-CN)**: Added full Chinese documentation for all 8 core docs
  - `docs/zh-CN/README.md` - Main README in Chinese
  - `docs/zh-CN/guide.md` - Authentication flow and frontend integration
  - `docs/zh-CN/configuration.md` - All configuration options
  - `docs/zh-CN/api-reference.md` - OidcService methods, events, exceptions
  - `docs/zh-CN/troubleshooting.md` - Common issues and FAQ
  - `docs/zh-CN/user-mapping.md` - Custom claim mapping
  - `docs/zh-CN/security.md` - Security features and best practices
  - `docs/zh-CN/advanced.md` - Routes, multi-tenant, testing
  
- **Documentation consolidation**: Reduced from 18 to 8 documentation files for better organization
  - Merged related topics (authentication-flow + frontend-integration → guide.md)
  - Merged API docs (oidc-service + events + exceptions → api-reference.md)
  - Merged advanced topics (routes + multi-tenant + testing → advanced.md)
  - Enhanced configuration.md with environment variables
  - Enhanced troubleshooting.md with FAQ content
  
- **Language switcher**: Added bilingual navigation in both English and Chinese READMEs
- All code examples preserved in English (standard practice)
- Improved documentation structure following progressive disclosure pattern

## v1.0.0 - 2026-02-07

### Initial Release

#### Features

- OIDC Authorization Code Flow with PKCE
- State parameter validation for CSRF protection
- One-time exchange codes for SPA JWT bridge
- `OidcService` for token exchange, user provisioning, revocation, and SSO logout
- Configurable `user_mapping` (identifier column, identifier claim, refresh token column, userinfo→attribute mapping)
- Configurable `web_guard` for web session guard
- Event system: `OidcUserAuthenticated`, `OidcTokenExchanged`, `OidcAuthFailed`
- Publishable config (`config/oidc-client.php`) and translations
- Configurable routes, middleware, and rate limiting

#### Requirements

- PHP 8.2+
- Laravel 11/12

