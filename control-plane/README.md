# Control plane (optional stub)

This folder is a **job-queue stub**, not a live orchestrator.

Core 1.0.0 runs durable workflows **inside WordPress**. A future control plane may enqueue the same idempotent steps (`preflight`, `file_export`, `db_export`, …) with the same locks and checkpoints.

Do not treat this directory as a production GO, analytics warehouse, or remote cutover service.

Hosting Manager is a **separate** product. Do not rebuild it here.
