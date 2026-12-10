# User flows

These diagrams describe the implemented route flows. They are page/form flows, not a separate REST API design.

## Registration and login

```mermaid
flowchart TD
    A[Guest opens registration] --> B[Submit fields and CSRF token]
    B --> C{Validation and uniqueness pass?}
    C -- No --> D[Show escaped field errors]
    C -- Yes --> E[Hash password and insert user]
    E --> F[Regenerate session ID]
    F --> G[Set authenticated user]
    G --> H[Redirect to home]
    I[Member submits login] --> J{Rate limit allows request?}
    J -- No --> K[Show temporary lock message]
    J -- Yes --> L[Verify active account and password hash]
    L -- Invalid --> M[Record failed attempt and show generic error]
    L -- Valid --> N[Rehash if needed; regenerate session]
    N --> O[Redirect to safe local return path]
```

## Discussion creation

```mermaid
flowchart TD
    A[Signed-in member opens create route] --> B[Submit title, category, body, optional image and CSRF]
    B --> C[Validate lengths, active category and upload MIME/size]
    C --> D{Valid?}
    D -- No --> E[Render errors]
    D -- Yes --> F[Hash one-use submission token]
    F --> G[Insert with unique author/token key]
    G --> H{First submission?}
    H -- Yes --> I[Store optional attachment metadata]
    H -- Retry --> J[Return original discussion]
    I --> K[Redirect to thread]
    J --> K
```

## Replies and nested replies

```mermaid
flowchart TD
    A[Member opens a published, unlocked thread] --> B[Submit reply or parent reply ID with CSRF]
    B --> C[Validate body and parent belongs to the discussion]
    C --> D{Valid and account active?}
    D -- No --> E[Reject or redirect to sign in]
    D -- Yes --> F[Insert reply]
    F --> G[Notify discussion owner or parent author]
    G --> H[Render updated thread and reply count]
```

## Edit and delete

```mermaid
flowchart LR
    A[Open discussion/reply action] --> B[Load non-deleted record]
    B --> C{Own record or admin?}
    C -- No --> D[403]
    C -- Yes --> E[Validate POST and CSRF]
    E --> F[Update record or set deleted_at]
    F --> G[Write audit entry and redirect]
```

## Search and filtering

```mermaid
flowchart LR
    A[Enter search/category/sort/page] --> B[Validate and clamp query values]
    B --> C[Prepared search/count queries]
    C --> D[Render selected page and navigation]
    D --> E[Choose previous/next/numbered page]
    E --> B
```

Supported discussion views include latest, trending, popular and unanswered, along with category and text filtering. Search suggestions are served by `api/search.php`.

## Votes and bookmarks

```mermaid
flowchart TD
    A[Member chooses vote or bookmark state] --> B[POST action with CSRF]
    B --> C[Check session and published discussion]
    C --> D[Upsert/delete the requested state]
    D --> E[Unique key prevents duplicates]
    E --> F[Return current state and score]
```

## Reporting

```mermaid
flowchart LR
    A[Member reports one discussion or reply] --> B[Validate target, reason and description]
    B --> C{Open report already exists?}
    C -- Yes --> D[Return duplicate acknowledgement]
    C -- No --> E[Insert open report]
    E --> F[Admin reviews, dismisses or actions report]
    F --> G[Record reviewer, status and audit entry]
```

## Administrative moderation

```mermaid
flowchart TD
    A[Open admin route] --> B{Active admin session?}
    B -- No --> C[Login redirect or 403]
    B -- Yes --> D[Select users, categories, moderation or reports]
    D --> E[POST change with CSRF]
    E --> F[Validate target and update status/flags]
    F --> G[Write audit entry]
    G --> H[Redirect to admin list]
```
