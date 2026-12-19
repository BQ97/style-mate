# API contracts for issues #170–#172

The API uses the existing JSON envelope: `ret`, `data`, and `msg`. The business result is in `ret`; authentication and customer/employee middleware follow the existing API behavior.

## Outfit generation and results (#170)

`POST /api/customer/outfit-generations` creates an outfit planning task. The request accepts the existing outfit generation fields and an optional `idempotency_key` (8–100 characters). Reuse the same key only when retrying the same user action. A replay returns the original task; using that key with different generation inputs returns `ret: 409`. Requests without a key are deduplicated while an identical task is pending or processing; callers should send a key when they need retries to remain idempotent after a task finishes.

`GET /api/customer/outfit-generations/{taskId}` returns the task `status`, `outfit_id`, and `summary`. On success, `result` contains the same outfit ID and summary, the explanation, and the ordered selected garments. Successful customer generation also saves the outfit and its garment snapshots. A failed task has no saved outfit; older tasks without a summary return an empty string.

`GET /api/customer/outfits/{outfitId}` and `GET /api/customer/outfits` return `summary` with the outfit ID and existing outfit fields. The customer and employee `POST /api/{customer|employee}/outfits/{outfitId}/save` routes return the saved outfit ID and summary.

`GET /api/customer/outfits/{outfitId}/results?per_page=20&current_page=1` returns a paginated, creation-ordered collection of mannequin and try-on task results associated with that outfit. Each entry contains `task_id`, `operation`, `status`, `image_ref` (null until success), `position`, and `created_at`. Results are scoped to the signed-in customer.

Employees can query results for their own outfits through `GET /api/employee/outfits/{outfitId}/results` with the same pagination parameters and response fields; employee outfits (drafts and saved plans) remain private to their creator within the current store. A successful employee plan is persisted as a draft with its snapshots and task response ID; employees continue to use the existing store save flow to mark it saved.

## Customer phone change (#171)

`POST /api/customer/system/profile/phone` requires customer authentication and a WeChat phone authorization `phone_code`. The server resolves the number from WeChat, checks that it is not bound to another customer, and allows at most three successful changes in the rolling year before the current time. Failed attempts and submitting the current number do not consume a change. Success returns `data.customer.id`, a masked `data.customer.mobile`, and `data.changes_remaining`.

Stable business errors include `ret: 401` for an invalid or expired authorization, `ret: 409` when another customer owns the number, and `ret: 429` when the annual limit is reached. The authorization code and full phone number are not returned.

## Set the profile's default subject (#172)

After a customer's uploaded subject finishes analysis, `POST /api/customer/subjects/{subjectId}/profile-default` may set it as the account's default. The request must include `expected_default_subject_id`, using `null` when the profile currently has no default. The server accepts only an analyzed, customer-owned subject with an available image. Success returns `subject_id`, `status`, and `image_url`; stale expected state returns `ret: 409`, while an unfinished or failed analysis returns `ret: 422`. This profile action does not replace the existing rule that a new subject used for try-on is only offered for replacement after a successful try-on.

`POST /api/customer/subjects` also accepts an optional `apply_as_default_subject` boolean. Multipart clients may send it as the string `"true"` or `"false"`; when omitted or false, the uploaded subject does not change the account's default. When true, the subject replaces the account's default after its analysis succeeds.
