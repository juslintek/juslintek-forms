<?php
/**
 * Plugin Name: Juslintek Forms
 * Plugin URI: https://github.com/juslintek/juslintek-forms
 * Description: Drag-and-drop form builder with conditional fields, anti-spam (honeypot and optional reCAPTCHA v3) and submission storage.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: Linas Jusys
 * Author URI: https://github.com/juslintek
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: juslintek-forms
 */

defined('ABSPATH') || exit;

define('JUSLINTEK_FORMS_VERSION', '1.0.0');
define('JUSLINTEK_FORMS_FILE', __FILE__);
define('JUSLINTEK_FORMS_DIR', plugin_dir_path(__FILE__));
define('JUSLINTEK_FORMS_URL', plugin_dir_url(__FILE__));

require_once __DIR__ . '/autoload.php';

// Activation: create the submissions table.
register_activation_hook(__FILE__, [\Juslintek\Forms\Storage\Submissions::class, 'install']);

// Post type + builder.
add_action('init', [\Juslintek\Forms\FormPostType::class, 'register']);
add_action('init', [\Juslintek\Forms\Renderer::class, 'register']);
add_action('add_meta_boxes', [\Juslintek\Forms\FieldBuilder::class, 'register']);
add_action('save_post_' . \Juslintek\Forms\FormPostType::POST_TYPE, [\Juslintek\Forms\FieldBuilder::class, 'save'], 10, 2);
add_action('admin_enqueue_scripts', [\Juslintek\Forms\FieldBuilder::class, 'enqueue']);

// Submission handling (AJAX) + REST.
add_action('init', [\Juslintek\Forms\Submission::class, 'register']);
add_action('rest_api_init', [\Juslintek\Forms\API::class, 'register']);

// Admin: settings + submissions list.
add_action('admin_menu', [\Juslintek\Forms\Settings::class, 'register_menu']);
add_action('admin_init', [\Juslintek\Forms\Settings::class, 'register_settings']);
add_action('admin_menu', [\Juslintek\Forms\Admin\SubmissionsPage::class, 'register_menu']);

// Upgrade the schema if the plugin was updated without re-activation.
add_action('admin_init', [\Juslintek\Forms\Storage\Submissions::class, 'install']);

// WP-CLI.
add_action('plugins_loaded', function () {
    if (defined('WP_CLI') && WP_CLI) {
        \WP_CLI::add_command('juslintek-forms', \Juslintek\Forms\CLI\FormsCommand::class);
    }
});
