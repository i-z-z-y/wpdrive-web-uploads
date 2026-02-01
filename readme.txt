=== WPDrive Web Uploads (Extension) ===
Contributors: wpdrive
Tags: file upload, share link upload, wpdrive
Requires at least: 6.0
Tested up to: 6.6
Stable tag: 1.0.0
License: Proprietary (internal use only)

WPDrive Web Uploads is an extension for the WPDrive Sync plugin. It adds a drag-and-drop uploader to WPDrive browser pages for logged-in users and to password-protected folder share pages.

Features:
- Drag-and-drop uploads on pages that render the WPDrive browser shortcode.
- Drag-and-drop uploads on folder share pages after the share password is entered.
- Uploads go into the currently viewed folder.
- Conflicting filenames are saved as conflict copies.
- Writes WPDrive database entries and change logs so sync clients pick up new files.

Install:
1) Activate the WPDrive Sync plugin.
2) Upload and activate this plugin.
3) Visit a page with [wpdrive_browser] (logged-in) or open a folder share link.

Permissions:
- Logged-in uploads require a user with wpdrive_browse, wpdrive_manage, or wpdrive_sync capability.
- Share uploads require a valid share token and password.

Notes:
- Upload size depends on PHP limits (upload_max_filesize, post_max_size, memory_limit).
- This plugin is proprietary and not licensed for public redistribution.
