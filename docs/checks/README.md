# Checks

Generated from the check metadata with `composer docs`. Do not edit by hand.

## Security

| Check | Severity | Runs | What passes |
|---|---|---|---|
| [app-key-set](app-key-set.md) | critical | always | Application key is set and valid |
| [debug-mode-off](debug-mode-off.md) | critical | production profile | Debug mode is off |
| [public-secrets-exposed](public-secrets-exposed.md) | critical | always | No .env or .git files in the public directory |
| [command-injection](command-injection.md) | high | always, also in package mode | Shell commands escape their arguments |
| [cookie-encryption](cookie-encryption.md) | high | always | Cookies are encrypted |
| [cors-credentials-wildcard](cors-credentials-wildcard.md) | high | always | CORS does not allow credentials from any origin |
| [csrf-protection](csrf-protection.md) | high | always | CSRF protection is on for web routes |
| [debug-tools-production](debug-tools-production.md) | high | production profile | Debug tools are off in production |
| [framework-eol](framework-eol.md) | high | always | Laravel still gets security fixes |
| [php-eol](php-eol.md) | high | always | PHP still gets security fixes |
| [public-sensitive-files](public-sensitive-files.md) | high | always | No backups, dumps or debug scripts in the public directory |
| [session-cookie-http-only](session-cookie-http-only.md) | high | always | Session cookie is HttpOnly |
| [sql-injection-raw](sql-injection-raw.md) | high | always, also in package mode | Raw SQL takes values as bindings |
| [unguarded-mass-assignment](unguarded-mass-assignment.md) | high | always, also in package mode | Mass assignment protection is not switched off for user input |
| [vulnerable-dependencies](vulnerable-dependencies.md) | high, critical with a critical advisory | always, also in package mode, needs the network (skipped with --offline) | No installed package has a known vulnerability |
| [blade-unescaped-output](blade-unescaped-output.md) | medium | always, also in package mode | Blade escapes the values it prints |
| [hashing-strength](hashing-strength.md) | medium | production profile | Password hashing is strong enough |
| [mass-assignment-request-all](mass-assignment-request-all.md) | medium | always, also in package mode | Models are filled with validated fields only |
| [session-cookie-secure](session-cookie-secure.md) | medium | production profile | Session cookie is sent over HTTPS only |
| [unsafe-unserialize](unsafe-unserialize.md) | medium | always, also in package mode | unserialize() limits which classes it creates |
| [session-same-site](session-same-site.md) | low | always | Session cookie has a SameSite policy |

## Performance

| Check | Severity | Runs | What passes |
|---|---|---|---|
| [autoloader-optimized](autoloader-optimized.md) | medium | production profile | Composer autoloader is optimized |
| [cache-driver](cache-driver.md) | medium | production profile | The cache keeps data between requests |
| [config-cached](config-cached.md) | medium | production profile | Configuration is cached |
| [no-dev-dependencies](no-dev-dependencies.md) | medium | production profile | Dev dependencies are not installed |
| [queue-driver](queue-driver.md) | medium | production profile | Queued work runs outside the web request |
| [routes-cached](routes-cached.md) | medium | production profile | Routes are cached |
| [events-cached](events-cached.md) | low | production profile | Events are cached |
| [log-level](log-level.md) | low | production profile | Production logs skip debug messages |
| [lazy-loading-prevention](lazy-loading-prevention.md) | suggestion | always | Lazy loading is reported during development |

## Reliability

| Check | Severity | Runs | What passes |
|---|---|---|---|
| [env-call-outside-config](env-call-outside-config.md) | high | always, also in package mode | env() is called only in config files |
| [route-actions-exist](route-actions-exist.md) | high | always | Every route points to an existing controller method |
| [session-driver](session-driver.md) | high | production profile | Sessions are stored between requests |
| [writable-storage](writable-storage.md) | high | always | Storage and cache directories are writable |
| [debug-calls-left](debug-calls-left.md) | medium | always, also in package mode | No debug calls are left in the code |
| [pending-migrations](pending-migrations.md) | medium | always, needs a database (skipped with --ci) | All migrations have run |
| [queue-retry-after](queue-retry-after.md) | medium | always | Queue jobs time out before they are retried |
| [abandoned-dependencies](abandoned-dependencies.md) | low | always, also in package mode, needs the network (skipped with --offline) | No required package is abandoned |
| [cache-prefix](cache-prefix.md) | low | production profile | Cache keys have a prefix unique to the app |
| [storage-link](storage-link.md) | low | always | Storage links exist |
