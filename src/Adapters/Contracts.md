# Provider adapter contracts (Core 1.0.0)

Core ships `ProviderAdapter`, `GenericConnector` (this plugin), and `MockAdapter` (tests only).

The following are **contracts only**. They are not production adapters and must not be treated as live host integrations.

## SFTP (not implemented)

- Auth: key or password stored encrypted; never logged.
- Ops: `ping`, `put_chunk` (resume by offset), `put_table_batch` as file parts.
- Jail: remote path prefix allowlist. Reject `..` and symlinks.

## S3-compatible (not implemented)

- Auth: short-lived keys. Multipart upload with per-part SHA-256.
- Ops: create multipart, upload part, complete, abort.
- No public ACLs on migration artifacts.

## cPanel / hosting API (not implemented)

- Auth: token. Allowlisted verbs only (create backup, list accounts).
- Do not rebuild Hosting Manager. If Hosting Manager is present, call it; do not duplicate restore/ops.

Hosting Manager remains a **separate** product. This studio reuses its ideas (allowlisted ops, checksums, `restore_verified`) only.
