<?php
/**
 * Plugin Name: WPDrive Web Uploads (Extension)
 * Description: Adds authenticated and share-link (password) folder uploads to WPDrive without modifying the core plugin.
 * Version: 1.0.0
 * Author: WPDrive
 * License: GPLv2 or later
 */

if (!defined('ABSPATH')) { exit; }

define('WPDRIVE_WEB_UPLOADS_VERSION', '1.0.0');

add_action('plugins_loaded', function () {
    // Require WPDrive core plugin classes.
    if (!class_exists('WPDrive_DB') || !class_exists('WPDrive_Helpers') || !class_exists('WPDrive_Share')) {
        add_action('admin_notices', function () {
            echo '<div class="notice notice-error"><p><strong>WPDrive Web Uploads</strong> requires the <strong>WPDrive Sync</strong> plugin to be active.</p></div>';
        });
        return;
    }

    require_once __DIR__ . '/includes/class-wpdrive-web-uploads.php';
    WPDrive_Web_Uploads::init();
});
