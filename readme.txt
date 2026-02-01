=== WPDrive Web Uploads (Extension) ===
Contributors: wpdrive
Tags: file upload, share link upload, wpdrive
Requires at least: 6.0
Tested up to: 6.6
Stable tag: 1.0.0
License: GPLv2 or later

This is an extension plugin for WPDrive Sync.

Features:
- Adds drag/drop upload UI to the WPDrive browser shortcode page for logged-in users (wpdrive_browse/wpdrive_manage/wpdrive_sync).
- Adds drag/drop upload UI to password-protected WPDrive share pages (folder shares only).
- Uploads go into the currently viewed folder.
- If a file already exists, uploads are saved as a conflict-renamed copy.
- Writes proper WPDrive entries + change log rows, so Python clients download the new file on next sync.

Install:
1) Activate WPDrive Sync first.
2) Upload and activate this plugin.
3) Visit a page with [wpdrive_browser] (logged-in) or a folder share link (password), and use the uploader.

Notes:
- Upload size depends on PHP limits (upload_max_filesize, post_max_size, memory_limit). The UI reports these limits after uploads.
