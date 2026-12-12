-- Local offline schema (paridade FC sync_requests + cache visitas)
CREATE TABLE IF NOT EXISTS sync_requests (
    id TEXT PRIMARY KEY NOT NULL,
    kind TEXT,
    payload TEXT,
    status TEXT DEFAULT 'pending',
    op_id TEXT,
    file_upload_id TEXT,
    retried INTEGER DEFAULT 0,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS sync_request_files (
    id TEXT PRIMARY KEY NOT NULL,
    sync_request_id TEXT,
    path TEXT,
    mime_type TEXT,
    base64 TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS visits_cache (
    id TEXT PRIMARY KEY NOT NULL,
    payload TEXT NOT NULL,
    updated_at TEXT
);

CREATE TABLE IF NOT EXISTS service_orders_cache (
    id TEXT PRIMARY KEY NOT NULL,
    payload TEXT NOT NULL,
    updated_at TEXT
);

CREATE TABLE IF NOT EXISTS offline_errors (
    id TEXT PRIMARY KEY NOT NULL,
    message TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS preferences (
    key TEXT PRIMARY KEY NOT NULL,
    value TEXT
);
