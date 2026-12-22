PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS pageviews (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  path TEXT NOT NULL,
  referrer TEXT NOT NULL DEFAULT '',
  ua TEXT NOT NULL DEFAULT '',
  device TEXT NOT NULL DEFAULT 'desktop' CHECK (device IN ('mobile', 'desktop')),
  ip_hash TEXT NOT NULL,
  session_id TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_pageviews_created_at ON pageviews (created_at);
CREATE INDEX IF NOT EXISTS idx_pageviews_path ON pageviews (path);
CREATE INDEX IF NOT EXISTS idx_pageviews_session_id ON pageviews (session_id);
CREATE INDEX IF NOT EXISTS idx_pageviews_referrer ON pageviews (referrer);

CREATE TABLE IF NOT EXISTS admin_users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  username TEXT NOT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS media (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  storage_key TEXT NOT NULL UNIQUE,
  original_name TEXT NOT NULL,
  mime_type TEXT NOT NULL,
  file_size INTEGER NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS gallery_moments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  title TEXT NOT NULL,
  gallery_url TEXT NOT NULL,
  cover_media_id INTEGER NOT NULL,
  sort_order INTEGER NOT NULL DEFAULT 0,
  is_published INTEGER NOT NULL DEFAULT 1 CHECK (is_published IN (0, 1)),
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (cover_media_id) REFERENCES media(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_gallery_moments_sort_order ON gallery_moments (sort_order);
CREATE INDEX IF NOT EXISTS idx_gallery_moments_published ON gallery_moments (is_published);
CREATE INDEX IF NOT EXISTS idx_gallery_moments_cover_media_id ON gallery_moments (cover_media_id);

CREATE TABLE IF NOT EXISTS portfolio_images (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  category_key TEXT NOT NULL,
  media_id INTEGER NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (media_id) REFERENCES media(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_portfolio_images_category_key ON portfolio_images (category_key);
CREATE INDEX IF NOT EXISTS idx_portfolio_images_media_id ON portfolio_images (media_id);

CREATE TABLE IF NOT EXISTS page_contents (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  page_key TEXT NOT NULL UNIQUE,
  content_json TEXT NOT NULL,
  draft_json TEXT NULL,
  draft_updated_at TEXT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
