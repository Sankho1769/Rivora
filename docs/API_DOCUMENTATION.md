# API routes

Rivora has three small HTTP API routes; most create/edit/delete operations are regular HTML form posts to the corresponding PHP page. These are application routes, not a versioned public API.

## `GET /health.php`

Unauthenticated readiness check. It opens the configured database and executes `SELECT 1`.

**Responses**

- `200`: `{"status":"ok","request_id":"<32 lowercase hex characters>"}`
- `405`: non-GET method; includes `Allow: GET` and `status: method_not_allowed`
- `503`: database connection/query unavailable; includes `status: unavailable`

The `X-Request-ID` response header matches the JSON `request_id`. The response is `application/json`, `Cache-Control: no-store` and contains no credentials or internal file paths.

## `GET /api/search.php?q=...`

Public search suggestions for discussions, active categories and active members.

| Input | Behavior |
| --- | --- |
| `q` | Trimmed and limited to 80 characters |
| Fewer than 2 characters | Returns `{"results":[]}` |
| 2–80 characters | Returns at most 4 discussion, 3 category and 3 member suggestions |

Successful responses use `200 application/json` with `results`, an array of `{kind,label,detail,url}` objects. SQL values are parameters; result URLs are generated from local slugs/usernames. Database bootstrap failures use the shared setup response (`503`); the route does not define a separate error envelope for that case.

## `POST /api/action.php`

Accepts form data (`application/x-www-form-urlencoded` or browser `FormData`) and returns JSON. It requires a valid session CSRF token in `csrf_token` or `X-CSRF-Token`. Mutations require a signed-in member; unauthenticated callers are sent through the shared login redirect.

| `action` | Additional fields | Behavior |
| --- | --- | --- |
| `vote` | `id`, `vote` (`-1`, `0`, `1`) | Set downvote/upvote or remove the vote; response includes current `score` and `vote` |
| `bookmark` | `id`, `saved` (`0` or `1`) | Set or remove bookmark; response includes `saved` |
| `report` | Exactly one of `discussion_id` / `reply_id`, `reason`, optional `description` | Submit a report; reason is `spam`, `harassment`, `misinformation`, `inappropriate` or `other`; description max 1,000 characters |
| `notification-read` | `id`, `notification_id` | Mark the current user's notification read |
| `notifications-read-all` | `id` | Mark the current user's notifications read |

**Status behavior**

- `200`: action accepted; a duplicate open report also returns `200` with an explanatory message.
- `405`: method is not POST.
- `419`: CSRF token is absent or invalid.
- `404`: referenced published discussion or visible reply is unavailable.
- `422`: invalid action or fields.
- `500`: vote persistence failed; the JSON message is generic and the exception is logged.

An invalid/missing discussion ID is rejected with `422`. The database unique keys prevent duplicate votes/bookmarks; authorization checks bind notification changes to the current user. No endpoint accepts arbitrary SQL, file paths or role changes.

For both notification API actions, the current handler also requires `id` to refer to a published discussion before dispatch, even though the update itself is scoped to the current user's notifications. The notifications page currently uses its own CSRF-protected HTML POST (`profile/notifications.php`) for “mark all as read”; it does not call these API branches.
