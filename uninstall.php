<?php
/**
 * Uninstall juslintek-forms.
 *
 * Removes all plugin data: options, custom tables, form posts, and post meta.
 */

defined('WP_UNINSTALL_PLUGIN') || exit;
defined('ABSPATH') || exit;

global $wpdb;

// Remove plugin options and transients (including legacy keys).
// Use an explicit ESCAPE '!' clause so '_' matches literally on both SQLite and MariaDB.
foreach (
    [
        'juslintek_forms_',
        '_transient_juslintek_forms_',
        '_transient_timeout_juslintek_forms_',
        'gratis_forms_',
        '_transient_gratis_forms_',
        '_transient_timeout_gratis_forms_',
    ] as $juslintek_forms_prefix
) {
    $juslintek_forms_like = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $juslintek_forms_prefix) . '%';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s ESCAPE '!'", $juslintek_forms_like));
}

// Remove custom tables (including legacy table).
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'juslintek_form_submissions'));
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'gratis_form_submissions'));

// Remove custom post type data (SQLite-safe single-table deletes, no JOINs).
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$juslintek_forms_post_ids = $wpdb->get_col(
    $wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type IN (%s, %s)",
        'jltek_form',
        'gratis_form'
    )
);

if (is_array($juslintek_forms_post_ids)) {
    foreach ($juslintek_forms_post_ids as $juslintek_forms_post_id) {
        $juslintek_forms_post_id = (int) $juslintek_forms_post_id;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete($wpdb->postmeta, ['post_id' => $juslintek_forms_post_id], ['%d']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete($wpdb->posts, ['ID' => $juslintek_forms_post_id], ['%d']);
    }
}

foreach (
    [
        '_juslintek_form_fields',
        '_juslintek_form_notify',
        '_juslintek_form_recaptcha',
        '_gratis_form_fields',
        '_gratis_form_notify',
        '_gratis_form_recaptcha',
    ] as $juslintek_forms_meta_key
) {
    delete_post_meta_by_key($juslintek_forms_meta_key);
}
