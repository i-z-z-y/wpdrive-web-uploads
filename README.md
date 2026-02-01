# WPDrive Web Uploads

WPDrive Web Uploads is an extension for the WPDrive Sync plugin. It adds a drag-and-drop uploader to WPDrive browser pages for logged-in users and to password-protected folder share pages.

## What it does
- Adds upload UI to pages that render the WPDrive browser output.
- Adds upload UI to folder share pages after the share password is entered.
- Uploads files into the currently viewed folder.
- If a filename already exists, the upload is saved as a conflict copy.
- Writes WPDrive database entries and change logs so sync clients pull the new files.

## Requirements
- WordPress 6.0+
- WPDrive Sync plugin active
- PHP file uploads enabled (upload_max_filesize/post_max_size)
- Folder share links for share uploads (file shares are not supported)

## Installation
1) Copy this folder to `/wp-content/plugins/wpdrive-web-uploads/`.
2) Activate **WPDrive Sync** first.
3) Activate **WPDrive Web Uploads**.

## Usage
### Logged-in WPDrive browser pages
1) Visit a page that includes the WPDrive browser shortcode.
2) Drag files into the drop zone or click **Upload** after selecting files.

The uploader only appears for users with one of these capabilities:
- `wpdrive_browse`
- `wpdrive_manage`
- `wpdrive_sync`

### Password-protected folder shares
1) Open a folder share link and enter the password.
2) The uploader appears near the top of the share page.
3) Uploads are limited to the share scope and current folder.

## How uploads are handled
- Filenames are sanitized before storage.
- Files are stored in WPDrive private storage.
- Entries are upserted in the WPDrive database and a change log entry is created.
- The device_id is set to `web` for logged-in uploads and `web-share:<token>` for share uploads.

## Conflicts
If a file already exists, the upload is saved as a conflict-renamed copy using the WPDrive conflict naming rules. This preserves the existing file and syncs the new copy as a separate entry.

## Upload limits
Uploads are constrained by PHP limits:
- `upload_max_filesize`
- `post_max_size`
- `memory_limit`

The UI reports current server limits after each upload attempt.

## Notes
- Uploads are not chunked. Use the WPDrive client for large files.
- Only folder shares are supported (single-file shares are ignored).

## License
Proprietary. Internal use only. Not licensed for public redistribution.
