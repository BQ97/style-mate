---
name: laravel-sanctum-dual-token
description: "Build, adapt, or troubleshoot Laravel Sanctum access-token and refresh-token authentication. Use when implementing dual-token login, token abilities and expiration, refresh, revocation, or migrating password authentication to Laravel hashing, including modular Laravel APIs."
---

# Laravel Sanctum dual-token authentication

Implement a short-lived access token and a longer-lived refresh token using Sanctum personal access tokens. The source pattern is the corp login and refresh flow in this repository; adapt it to the target application rather than copying its controller, helper functions, route declarations, or response wrapper verbatim.

## Inspect and agree on the contract

1. Check the installed Laravel and Sanctum versions, token table and `expires_at` column, user model and provider, auth guards, API routes, middleware aliases, password storage, response format, and existing tests. Confirm version-specific APIs in Laravel documentation or the installed package. Reuse existing infrastructure; do not install dependencies without approval.
2. Determine the authenticatable model and login identifier, how disabled accounts are handled, token names and abilities, expiry times, response shape, and whether login replaces previous sessions. Preserve existing client contracts unless the user approves changes. Use target-specific names to isolate token types and application areas.
3. If an existing project uses non-Laravel password hashes, stop before switching authentication: `Hash::check()` cannot verify an unrelated legacy hash. Agree on a safe migration or password-reset process, check that the password column fits Laravel's hashes, and update every password creation/reset path. Do not copy or reimplement `create_pwd_hash` or silently lock out existing users.

## Passwords

For new passwords use `Hash::make($password)` or the model's `hashed` cast. Verify with `Hash::check($password, $user->password)` and use `Hash::needsRehash()` after successful verification when hash settings change. Laravel's hash includes its own salt; do not generate or compare a separate salt. Never log passwords, hashes, or plaintext tokens.

```php
use Illuminate\Support\Facades\Hash;

$user->password = Hash::make($validated['password']);
$user->save();

if (! Hash::check($validated['password'], $user->password)) {
    // Return the application's generic invalid-credentials response.
}
```

The creation and verification lines are examples for separate registration/reset and login paths, not a sequence to execute on login. Verify accounts and passwords before issuing tokens, and enforce the target's active-account and login rate-limiting policies.

## Token flow

The source corp flow uses `corp-access-token` with ability `corp` for 30 minutes and `corp-refresh-token` with ability `corp-refresh` for 7 days. Successful login deletes both prior corp token names for that user and returns `access_token`, `refresh_token`, and `expire_in` (1800 seconds). Refresh deletes only prior corp access tokens, issues a new access token, and returns its plaintext string; the refresh token remains valid until expiry or revocation. These are source defaults, not universal requirements. The employee flow differs on login revocation; do not assume it also deletes previous refresh tokens.

`corp` is the source submodule name, not a fixed prefix. For a new submodule, replace `module` in the example below with its actual name consistently across token names, abilities, middleware, refresh, and revocation. For example, `employee` uses `employee-access-token`, `employee-refresh-token`, `employee`, and `employee-refresh`. Inspect existing names first and preserve them when integrating an established module; renaming them can invalidate existing tokens.

For the corp-style single-session policy, after validating credentials and account status, the core issuance operations are (replace the `module` placeholder):

```php
$user->tokens()->whereIn('name', ['module-access-token', 'module-refresh-token'])->delete();

$accessToken = $user->createToken(
    name: 'module-access-token',
    abilities: ['module'],
    expiresAt: now()->addMinutes(30),
);
$refreshToken = $user->createToken(
    name: 'module-refresh-token',
    abilities: ['module-refresh'],
    expiresAt: now()->addDays(7),
);

return [
    'access_token' => $accessToken->plainTextToken,
    'refresh_token' => $refreshToken->plainTextToken,
    'expire_in' => 1800,
];
```

Treat these as integration snippets, not complete endpoints. Wrap them in the target's existing response contract; for this repository the controller returns `[200, $data]`. Scope deletions through the authenticated user's `tokens()` relationship and exact token names. When strict single-session behavior is required, serialize concurrent issuance and revocation per user and perform related database changes atomically; also revalidate the refresh token after acquiring the lock so a concurrent logout or login cannot revive a revoked session.

For refresh, authenticate the bearer token with `auth:sanctum`, require only the refresh ability, apply appropriate rate limiting, verify the account remains active, revoke that user's access tokens for this area, and create one replacement with the same access ability and lifetime. Preserve the source refresh response `[200, $token->plainTextToken]` only when that is the agreed target contract. Protected business endpoints require the access ability, not the refresh ability. A refresh token must never gain access to business endpoints and an access token must never refresh.

Sanctum may authenticate a stateful web session before a bearer token. Its transient session token can pass all ability checks, so `auth:sanctum` plus `abilities` alone does not enforce a bearer-only endpoint. If the contract requires personal access tokens, explicitly reject transient/session authentication and verify the current persisted token's expected type or name in addition to the ability. Ensure the same boundary applies to business endpoints where required.

Use the target's native route conventions and existing middleware aliases. In this repository, declare routes on controllers with attributes and use the registered `abilities` alias; do not add business routes to `routes/*.php`. Check Sanctum's global expiration setting as well as `expires_at`: the shorter effective lifetime wins. Return plaintext tokens only at creation, transmit them over HTTPS, and do not persist their plaintext. Define logout/revocation and refresh rotation or replay handling explicitly if required; source refresh does not rotate the refresh token.

## Verify

Add focused HTTP tests against the real routes and token store. Cover successful login and the agreed response shape and lifetimes; wrong credentials and disabled accounts; access versus refresh ability separation; missing, expired, revoked, and wrong-type tokens; successful refresh and revocation of the previous access token; and the chosen login/logout session policy. Where modules share users, verify tokens and revocation remain isolated by module. If bearer-only, test a stateful session is rejected. Test legacy-password migration or reset separately when applicable, and test concurrent requests when strict single-session guarantees are implemented.

Run the relevant tests and formatter. For controller or route changes, inspect the real route table and verify route caching in an isolated environment, preserving any shared cache. Report deviations from the source flow, including password migration, refresh rotation, response changes, and session policy.
