<?php
if (!defined('ABSPATH')) { exit; }

final class WPDrive_Web_Uploads {

    public static function init() {
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));

        // Logged-in uploads endpoint
        add_action('wp_ajax_wpdrive_web_upload', array(__CLASS__, 'handle_ajax_upload'));
        add_action('wp_ajax_nopriv_wpdrive_web_upload', array(__CLASS__, 'handle_ajax_upload'));

        // Share link upload endpoint (password-auth cookie from WPDrive_Share)
        add_action('wp_ajax_wpdrive_share_upload', array(__CLASS__, 'handle_share_ajax_upload'));
        add_action('wp_ajax_nopriv_wpdrive_share_upload', array(__CLASS__, 'handle_share_ajax_upload'));

        // Inject uploader UI into normal WPDrive browser pages
        add_filter('the_content', array(__CLASS__, 'inject_uploader_into_wpdrive_browser'), 20);

        // IMPORTANT: start output buffering BEFORE WPDrive_Share renders+exits
        add_action('template_redirect', array(__CLASS__, 'share_buffer_start'), 0);
    }

    public static function enqueue_assets() {
        $js  = plugins_url('assets/wpdrive-web-uploads.js', dirname(__FILE__));
        $css = plugins_url('assets/wpdrive-web-uploads.css', dirname(__FILE__));

        wp_register_script('wpdrive-web-uploads', $js, array(), WPDRIVE_WEB_UPLOADS_VERSION, true);
        wp_register_style('wpdrive-web-uploads', $css, array(), WPDRIVE_WEB_UPLOADS_VERSION);

        wp_enqueue_script('wpdrive-web-uploads');
        wp_enqueue_style('wpdrive-web-uploads');

        wp_localize_script('wpdrive-web-uploads', 'WPDriveWebUploads', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('wpdrive_web_uploads'),
        ));
    }

    private static function current_wpdrive_path_from_query() {
        $p = isset($_GET['wpdrive_path']) ? (string)$_GET['wpdrive_path'] : '';
        $p = $p ? WPDrive_Helpers::normalize_rel_path($p) : '';
        return $p === '' ? '' : $p;
    }

    private static function user_can_upload() {
        return is_user_logged_in() && (current_user_can('wpdrive_browse') || current_user_can('wpdrive_manage') || current_user_can('wpdrive_sync'));
    }

    public static function inject_uploader_into_wpdrive_browser($content) {
        // Only inject if page contains the browser shortcode output.
        if (strpos($content, 'wpdrive-browser') === false) {
            return $content;
        }

        if (!self::user_can_upload()) {
            return $content;
        }

        $cur = self::current_wpdrive_path_from_query();

        $ui = self::render_uploader_ui(array(
            'mode'  => 'logged_in',
            'path'  => $cur,
            'token' => '',
        ));

        // Insert uploader before the first table
        $pos = strpos($content, '<table');
        if ($pos !== false) {
            return substr($content, 0, $pos) . $ui . substr($content, $pos);
        }
        return $ui . $content;
    }

    public static function share_buffer_start() {
        $token = get_query_var('wpdrive_share');
        if (!$token) { return; }

        $token = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$token);
        if ($token === '') { return; }

        // Start buffering early. WPDrive core will render then exit; our callback can inject.
        ob_start(function($html) use ($token) {
            // Only inject into authed share browser pages (it contains the "Shared:" header)
            if (strpos($html, 'Shared:') === false) { return $html; }

            if (!WPDrive_Share::is_token_authorized($token)) { return $html; }

            $share = WPDrive_DB::get_share_by_token($token);
            if (!$share) { return $html; }
            if ((int)$share['is_dir'] !== 1) { return $html; }

            $scope = WPDrive_Helpers::normalize_rel_path($share['scope_path']);
            if ($scope === '') { return $html; }

            $path_q = isset($_GET['path']) ? (string)$_GET['path'] : '';
            $path_q = $path_q ? WPDrive_Helpers::normalize_rel_path($path_q) : '';

            $current = $scope;
            if ($path_q !== '' && WPDrive_Share::path_within_scope($path_q, $scope, 1)) {
                $current = $path_q;
            }

            $ui = self::render_uploader_ui(array(
                'mode'  => 'share',
                'path'  => $current,
                'token' => $token,
            ));

            // Inject after </h2> (title)
            $h2pos = strpos($html, '</h2>');
            if ($h2pos !== false) {
                $insert_at = $h2pos + 5;
                return substr($html, 0, $insert_at) . $ui . substr($html, $insert_at);
            }

            return $ui . $html;
        });
    }

    private static function render_uploader_ui($args) {
        $mode  = esc_attr($args['mode']);
        $path  = esc_attr($args['path']);
        $token = esc_attr($args['token']);

        $title = ($mode === 'share') ? 'Upload to this shared folder' : 'Upload to this folder';
        $note  = 'Uploads sync to all connected devices. If a file exists, it will be renamed as a conflict copy.';

        $html = '';
        $html .= '<div class="wpdrive-upload-box" data-wpdrive-upload-mode="'.$mode.'" data-wpdrive-upload-path="'.$path.'" data-wpdrive-upload-token="'.$token.'">';
        $html .= '<div class="wpdrive-upload-header">';
        $html .= '<strong>'.esc_html($title).'</strong>';
        $html .= '<div class="wpdrive-upload-sub">'.esc_html($note).'</div>';
        $html .= '</div>';
        $html .= '<div class="wpdrive-upload-drop">';
        $html .= '<input type="file" multiple class="wpdrive-upload-input" />';
        $html .= '<button type="button" class="wpdrive-upload-btn">Upload</button>';
        $html .= '<div class="wpdrive-upload-hint">Drop files here or choose files.</div>';
        $html .= '</div>';
        $html .= '<div class="wpdrive-upload-progress" style="display:none;"></div>';
        $html .= '</div>';
        return $html;
    }

    public static function handle_ajax_upload() {
        if (!check_ajax_referer('wpdrive_web_uploads', 'nonce', false)) {
            wp_send_json_error(array('message' => 'Bad nonce'), 403);
        }
        if (!self::user_can_upload()) {
            wp_send_json_error(array('message' => 'Not allowed'), 403);
        }
        self::handle_upload_common(array(
            'mode' => 'logged_in',
            'token' => '',
        ));
    }

    public static function handle_share_ajax_upload() {
        if (!check_ajax_referer('wpdrive_web_uploads', 'nonce', false)) {
            wp_send_json_error(array('message' => 'Bad nonce'), 403);
        }

        $token = isset($_POST['token']) ? (string)$_POST['token'] : '';
        $token = preg_replace('/[^A-Za-z0-9_-]/', '', $token);
        if ($token === '') {
            wp_send_json_error(array('message' => 'Missing token'), 400);
        }

        $share = WPDrive_DB::get_share_by_token($token);
        if (!$share) { wp_send_json_error(array('message' => 'Invalid token'), 404); }
        if ((int)$share['is_dir'] !== 1) { wp_send_json_error(array('message' => 'Share is not a folder'), 403); }

        if (!WPDrive_Share::is_token_authorized($token)) {
            wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }

        self::handle_upload_common(array(
            'mode' => 'share',
            'token' => $token,
            'share' => $share,
        ));
    }

    private static function handle_upload_common($ctx) {
        $path = isset($_POST['path']) ? (string)$_POST['path'] : '';
        $path = $path ? WPDrive_Helpers::normalize_rel_path($path) : '';
        if ($path === false) { $path = ''; }

        // Share scope enforcement
        if ($ctx['mode'] === 'share') {
            $share = $ctx['share'];
            $scope = WPDrive_Helpers::normalize_rel_path($share['scope_path']);
            if ($scope === '') { wp_send_json_error(array('message' => 'Bad scope'), 500); }

            if ($path === '') { $path = $scope; }
            if (!WPDrive_Share::path_within_scope($path, $scope, 1)) {
                wp_send_json_error(array('message' => 'Out of scope'), 403);
            }
        }

        if (!isset($_FILES['files'])) {
            wp_send_json_error(array('message' => 'No files uploaded'), 400);
        }

        $dirs = WPDrive_Helpers::ensure_storage_dirs();
        if (is_wp_error($dirs)) { wp_send_json_error(array('message' => $dirs->get_error_message()), 500); }

        $out = array();
        $files = $_FILES['files'];

        $count = is_array($files['name']) ? count($files['name']) : 0;
        if ($count <= 0) { wp_send_json_error(array('message' => 'No files'), 400); }

        $max_single_bytes = self::max_effective_upload_bytes();

        for ($i = 0; $i < $count; $i++) {
            $name = (string)$files['name'][$i];
            $tmp  = (string)$files['tmp_name'][$i];
            $err  = (int)$files['error'][$i];
            $size = (int)$files['size'][$i];

            if ($err !== UPLOAD_ERR_OK) {
                $out[] = array('name'=>$name, 'ok'=>false, 'error'=>self::upload_err_message($err));
                continue;
            }
            if (!is_uploaded_file($tmp)) {
                $out[] = array('name'=>$name, 'ok'=>false, 'error'=>'Upload validation failed');
                continue;
            }
            if ($max_single_bytes > 0 && $size > $max_single_bytes) {
                $out[] = array('name'=>$name, 'ok'=>false, 'error'=>'File too large for current PHP limits', 'max_bytes'=>$max_single_bytes);
                continue;
            }

            $safe_name = self::sanitize_filename_component($name);
            if ($safe_name === '') {
                $out[] = array('name'=>$name, 'ok'=>false, 'error'=>'Invalid filename');
                continue;
            }

            $dest_rel = ($path === '') ? $safe_name : (rtrim($path, '/') . '/' . $safe_name);
            $dest_rel = WPDrive_Helpers::normalize_rel_path($dest_rel);
            if ($dest_rel === '') {
                $out[] = array('name'=>$name, 'ok'=>false, 'error'=>'Invalid destination path');
                continue;
            }

            // Conflict rule for web: always rename if exists
            $existing = WPDrive_DB::get_entry($dest_rel);
            if ($existing && (int)$existing['deleted'] === 0) {
                $device_label = ($ctx['mode'] === 'share') ? 'web-share' : 'web';
                $dest_rel = WPDrive_Helpers::make_conflict_path($dest_rel, $device_label);
            }

            $dest_full = WPDrive_Helpers::join_private_path($dirs['files'], $dest_rel);
            if ($dest_full === '') {
                $out[] = array('name'=>$name, 'ok'=>false, 'error'=>'Invalid storage destination');
                continue;
            }

            @wp_mkdir_p(dirname($dest_full));

            $temp_final = $dest_full . '.tmp.' . wp_generate_password(8, false, false);

            if (!@move_uploaded_file($tmp, $temp_final)) {
                if (!@copy($tmp, $temp_final)) {
                    $out[] = array('name'=>$name, 'ok'=>false, 'error'=>'Failed to write file');
                    continue;
                }
                @unlink($tmp);
            }

            if (file_exists($dest_full)) { @unlink($dest_full); }
            if (!@rename($temp_final, $dest_full)) {
                @unlink($temp_final);
                $out[] = array('name'=>$name, 'ok'=>false, 'error'=>'Failed to finalize file');
                continue;
            }

            $crc = WPDrive_Helpers::crc32_of_file($dest_full);
            if ($crc === null) {
                @unlink($dest_full);
                $out[] = array('name'=>$name, 'ok'=>false, 'error'=>'CRC32 failed');
                continue;
            }
            $mtime = filemtime($dest_full);
            if ($mtime === false) { $mtime = time(); }

            $entry = WPDrive_DB::get_entry($dest_rel);
            $new_rev = $entry ? ((int)$entry['rev'] + 1) : 1;

            WPDrive_DB::upsert_entry(array(
                'rel_path' => $dest_rel,
                'is_dir' => 0,
                'rev' => $new_rev,
                'size' => filesize($dest_full),
                'mtime' => (int)$mtime,
                'crc32' => (string)$crc,
                'storage_path' => $dest_full,
                'deleted' => 0,
                'deleted_rev' => null,
                'deleted_size' => null,
                'deleted_crc32' => null,
                'updated_at' => current_time('mysql'),
            ));

            $change_id = WPDrive_DB::add_change(array(
                'rel_path' => $dest_rel,
                'action' => 'upsert',
                'is_dir' => 0,
                'rev' => $new_rev,
                'size' => filesize($dest_full),
                'mtime' => (int)$mtime,
                'crc32' => (string)$crc,
                'deleted_size' => null,
                'deleted_crc32' => null,
                'device_id' => ($ctx['mode'] === 'share') ? ('web-share:' . $ctx['token']) : 'web',
                'created_at' => current_time('mysql'),
            ));

            $out[] = array(
                'name' => $name,
                'ok' => true,
                'saved_as' => $dest_rel,
                'rev' => $new_rev,
                'change_id' => $change_id,
            );
        }

        wp_send_json_success(array(
            'ok' => true,
            'path' => $path,
            'results' => $out,
            'php_limits' => self::php_upload_limits_info(),
        ));
    }

    private static function sanitize_filename_component($name) {
        $name = (string)$name;
        $name = str_replace("\\", "/", $name);
        $name = basename($name);
        $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name);
        $name = str_replace(array('/', '\\'), '_', $name);
        $name = trim($name);
        if ($name === '' || $name === '.' || $name === '..') { return ''; }
        $name = sanitize_file_name($name);
        $name = trim($name);
        if ($name === '') { return ''; }
        if (strlen($name) > 255) { $name = substr($name, 0, 255); }
        return $name;
    }

    private static function upload_err_message($err) {
        switch ($err) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return 'File exceeds server upload limit';
            case UPLOAD_ERR_PARTIAL:
                return 'Partial upload';
            case UPLOAD_ERR_NO_FILE:
                return 'No file';
            case UPLOAD_ERR_NO_TMP_DIR:
                return 'Missing temp dir';
            case UPLOAD_ERR_CANT_WRITE:
                return 'Failed to write';
            case UPLOAD_ERR_EXTENSION:
                return 'Upload blocked by extension';
            default:
                return 'Upload error';
        }
    }

    private static function parse_size($val) {
        $val = trim((string)$val);
        if ($val === '') { return 0; }
        $last = strtolower(substr($val, -1));
        $num = (float)$val;
        switch ($last) {
            case 'g': $num *= 1024;
            case 'm': $num *= 1024;
            case 'k': $num *= 1024;
        }
        return (int)$num;
    }

    private static function max_effective_upload_bytes() {
        $u = self::parse_size(ini_get('upload_max_filesize'));
        $p = self::parse_size(ini_get('post_max_size'));
        if ($u <= 0 && $p <= 0) { return 0; }
        if ($u <= 0) { return $p; }
        if ($p <= 0) { return $u; }
        return min($u, $p);
    }

    private static function php_upload_limits_info() {
        return array(
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
        );
    }
}
