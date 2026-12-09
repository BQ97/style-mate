# API response and bootstrap integration

Read this when integrating the source application's request, response or exception behavior. Assets referenced below are under the skill root `assets/`.

## Response behavior

`ApiResponseMiddleware.php` only transforms `JsonResponse` payloads that are lists of exactly two elements with an integer first element. For `[200, data]`, `ajax(200, 'ok', data)` returns `{"ret":200,"data":data,"msg":"ok"}`. For other codes, it uses the second element as `msg` if it is a string, otherwise its JSON encoding; `data` becomes `null`. Other responses and other JSON shapes pass through unchanged. `helper.php` contains the required helper; it returns a JSON response with HTTP 200 by default, regardless of `ret`.

The source catches several API exceptions in `bootstrap/app.php`: validation uses its first message; authentication and authorization use 401/403 in `ret`; HTTP exceptions use their status in `ret`; other `Exception` instances use 500. These JSON responses also default to HTTP 200. The callback applies only to `api/*`; non-API exceptions are left to Laravel. `shouldRenderJsonWhen` also covers requests that expect JSON. The handler is typed to `Exception`, not every `Throwable`; do not claim it handles all PHP errors.

The bundled `bootstrap-app.php` deliberately differs from the source: `ext` (message, class, file, line and trace) appears only when `config('app.debug')` is true; unexpected and HTTP 5xx exception messages become `Server Error` when it is false. Validation and intended 4xx messages remain part of the API contract. Do not enable debug on a publicly exposed production service; traces can contain sensitive data. This does not change Laravel's exception reporting configuration.

`BasicRequest.php` extends `FormRequest` and returns true from `authorize()`. It has no custom validation-failure handler and is not an authorization mechanism. Existing module request classes provide their own validation rules; use policies, gates or middleware for access checks.

## Integrate without replacing the target bootstrap

1. Inspect the target's existing `withRouting`, `withMiddleware`, `withExceptions`, API path, exception handlers and response helper. The bundled full bootstrap is an example, not a drop-in replacement; merge only the needed registration and handlers while retaining target settings.
2. Autoload the `ajax` function using the target's existing helper file or Composer `autoload.files`; avoid defining a conflicting global function. If the manifest changes, regenerate Composer autoload files following the target's workflow. Register `ApiResponseMiddleware` in the API middleware group once.
3. Register the attribute registrar once in the actual API route loading path. The source loads `routes/api.php` in the `then` callback and its group configuration includes the full API prefix and `api` middleware; other Laravel setups may already apply those. Avoid duplicating either one. Respect route caching.
4. The example registers Sanctum `abilities` and `ability` aliases and changes API guest redirects. Integrate them only if Sanctum is installed and the target uses those aliases; preserve non-API guest behavior and the target's existing login route. Do not install Sanctum without approval.
5. Merge exception callbacks in the appropriate order with existing handlers. Confirm the request path predicate covers the intended API prefix, and test that non-API requests retain their prior behavior. Preserve the existing status/JSON contract unless a change is agreed.
6. Only if the target uses the source project's `mobile` validation, register this rule in an existing provider's `boot()` method; ensure the validator facade is imported:

   ```php
   use Illuminate\Support\Facades\Validator;

   Validator::extend('mobile', function (string $_attribute, mixed $value): bool {
       return is_string($value) && preg_match('/^1[3-9]\d{9}$/', $value) === 1;
   }, '手机号格式错误');
   ```

   This is a source-specific Chinese mobile-number rule, not international phone validation. No rate limiter, paginator or ID generator is included.

## Verification

Exercise success and non-success two-element payloads, unrelated JSON and non-JSON passthrough, validation errors, missing authentication, authorization failures and API/non-API exceptions. Check both JSON shape and actual HTTP status. Test unexpected and HTTP 5xx exceptions with debug off and on: only debug-on responses may contain `ext` or internal failure messages. Verify the mobile rule only if installed. Run route cache checks in an isolated environment, then test a cached module route.
