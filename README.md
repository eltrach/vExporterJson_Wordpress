# Export Posts and Users as JSON (with Meta/ACF)

A WordPress plugin that exports Posts or Users as pretty‑printed JSON, including custom fields and ACF data, via a simple Tools page with progress and a download link.

- Plugin directory: `export-posts-json`
- Minimum WordPress: 5.6
- Minimum PHP: 7.4

## Features

- Export Posts: choose post types and statuses, with batching and progress.
- Export Users: export basic profile data, roles, and optional meta/ACF.
- Include meta: add post meta or user meta to the payload.
- Include ACF: if Advanced Custom Fields is installed, include its values.
- Post extras: include `content`, `excerpt`, and `featured_image` when desired.
- Safe, resumable processing via REST endpoints and a progress loop.
- Download as a single JSON array file from `/wp-content/uploads/epj-exports/`.

## Installation

1. Copy the `export-posts-json` folder into `wp-content/plugins/`.
2. In wp‑admin, go to Plugins and activate “Export Posts as Pretty JSON (with Meta/ACF)”.

Alternatively, zip the folder and upload it via Plugins → Add New → Upload.

## Usage (Admin UI)

- Go to Tools → “Export Posts as JSON”.
- Choose Export Type: `Posts` or `Users`.
- For Posts: pick one or more post types and statuses; optionally include content, excerpt, and featured image.
- For both Posts and Users: toggle “Include Custom Fields (meta)” and “Include ACF fields” as needed.
- Adjust batch size if desired and click Start Export.
- Wait for progress to reach 100%, then Download JSON or Open in a new tab.

Exports are saved to: `/wp-content/uploads/epj-exports/{job_id}.json`.

## REST API

Namespace: `epj/v1`

- `POST /export/start`
  - Body:
    - `export_type`: `posts` (default) or `users`
    - Posts only: `post_types: string[]` (required when `export_type=posts`), `post_status: string[]`
    - Common flags: `include_meta: boolean`, `include_acf: boolean`, `include_content: boolean`, `include_excerpt: boolean`, `include_featured: boolean`, `per_page: number`
  - Returns: `{ job_id, status, processed, total, per_page, file_url: null }`

- `POST /export/process`
  - Body: `{ job_id: string, max_runtime?: number }`
  - Returns: `{ job_id, status, processed, total, percent, file_url }`

- `GET /export/status?job_id=...`
  - Returns: `{ job_id, status, processed, total, percent, file_url }`

- `POST /export/cancel`
  - Body: `{ job_id: string }`
  - Returns: `{ status: 'cancelled' }`

Permissions: all endpoints require the `export` capability and a valid wp‑nonce in admin.

## Output Shape

Posts (when enabled):

```json
{
  "id": 123,
  "type": "post",
  "status": "publish",
  "slug": "hello-world",
  "title": "Hello World",
  "date": "2024-01-01T12:00:00+00:00",
  "modified": "2024-01-02T12:00:00+00:00",
  "author": 1,
  "link": "https://example.com/hello-world/",
  "content": "<p>…</p>",
  "excerpt": "…",
  "featured_image": { "id": 456, "url": "https://…", "width": 1200, "height": 630 },
  "meta": { "_custom": "…" },
  "acf": { "field_name": "…" }
}
```

Users (when enabled):

```json
{
  "id": 2,
  "username": "editor",
  "email": "editor@example.com",
  "display_name": "Site Editor",
  "first_name": "Site",
  "last_name": "Editor",
  "roles": ["editor"],
  "registered": "2023-06-15T09:45:00+00:00",
  "url": "https://example.com",
  "meta": { "nickname": "…" },
  "acf": { "profile_field": "…" }
}
```

Notes:
- ACF user fields are read via `get_fields('user_{ID}')` when enabled.
- Meta values are unserialized when possible; multi‑value meta remains arrays.

## Security and Storage

- Requires `export` capability; only admins and users with export permissions can run it.
- Admin UI calls are nonce‑protected.
- Files are written under uploads: `/wp-content/uploads/epj-exports/` and are accessible via direct URL. If your exports include sensitive data (e.g., private posts or user emails), consider moving or restricting access to the directory after downloading.

## Development

- Source lives in `export-posts-json/`.
- No build step; vanilla PHP + small JS/CSS assets.
- Tested with large sites using paged processing and conservative backoff in the UI.

## Roadmap ideas

- User filters (by role, registration date).
- Taxonomy filters for posts.
- Option to split per post type or stream NDJSON.
