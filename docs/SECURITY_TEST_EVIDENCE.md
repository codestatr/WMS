# Security Test Evidence

## Execution record

| Item | Result |
|---|---|
| Date | 2026-11-19 |
| Command | `C:\wamp64\bin\php\php8.4.15\php.exe vendor/bin/phpunit --filter "AuthTest|ApiAuthTest" --testdox` |
| Runtime | PHP 8.4.15; PHPUnit 11.5.56 |
| Outcome | **PASS** — 10 tests, 67 assertions |
| Test database | `wms_test` (configured by `phpunit.xml`) |

## PHPUnit test execution evidence

```text
Command:
C:\wamp64\bin\php\php8.4.15\php.exe vendor/bin/phpunit --filter "AuthTest|ApiAuthTest" --testdox

PHPUnit 11.5.56
Runtime: PHP 8.4.15

Api Auth (Tests\Feature\ApiAuth)
  PASS Token hash stored not raw
  PASS Expired token query excluded
  PASS Revoked token excluded
  PASS Active token with valid scope found
  PASS All defined scopes are strings

Auth (Tests\Feature\Auth)
  PASS User record created
  PASS Password hash is valid bcrypt
  PASS Login attempt logged on wrong password
  PASS Password reset token stored as hash
  PASS Session created on login

Result: OK (10 tests, 67 assertions)
```

## Results

### API token security (`tests/Feature/ApiAuthTest.php`)

- Raw API tokens are not stored as token hashes.
- Expired tokens are excluded by the authentication query.
- Revoked tokens are excluded by the authentication query.
- Active, unexpired tokens are found and retain their configured scopes.
- Defined API scope keys and descriptions use the expected string format.

### Authentication security (`tests/Feature/AuthTest.php`)

- Password hashes verify against the submitted password.
- Failed login attempts are recorded.
- Password reset tokens are stored as SHA-256 hashes; the raw token is not found.
- Authenticated session records are associated with the expected user.

## Scope and limitations

This is evidence for the existing automated feature tests only. In particular, the API token tests exercise token-storage and authentication-query behavior; they do not make live HTTP requests through every API route. This run does not establish coverage for CSRF enforcement, role authorization, cross-tenant isolation, OTP expiry/replay, brute-force throttling, injection, XSS, dependency vulnerabilities, or production configuration. Those checks remain to be executed and recorded before claiming comprehensive security testing.
