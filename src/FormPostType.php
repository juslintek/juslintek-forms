<?php declare(strict_types=1);

namespace Juslintek\Forms;

defined('ABSPATH') || exit;

/**
 * Registers the `jltek_form` custom post type. Each form stores its field
 * configuration as a JSON array in the `_juslintek_form_fields` post meta key,
 * edited through the drag-and-drop {@see FieldBuilder} meta box.
 */
final class FormPostType {

    public const POST_TYPE = 'jltek_form';

    /** Post meta key holding the field-config JSON. */
    public const META_FIELDS = '_juslintek_form_fields';

    /** Post meta key holding the notification recipient(s). */
    public const META_NOTIFY = '_juslintek_form_notify';

    /** Post meta key toggling reCAPTCHA for the individual form. */
    public const META_RECAPTCHA = '_juslintek_form_recaptcha';

    /** Supported field types. */
    public const FIELD_TYPES = ['text', 'email', 'textarea', 'select', 'checkbox', 'radio', 'file'];

    /** Allowed conditional-rule actions: show or hide the field when the rule matches. */
    public const COND_ACTIONS = ['show', 'hide'];

    /** Allowed conditional-rule comparison operators. */
    public const COND_OPERATORS = ['is', 'is_not', 'contains'];

    /**
     * Register the custom post type.
     */
    public static function register(): void {
        register_post_type(
            self::POST_TYPE,
            [
                'labels'       => [
                    'name'          => __('Forms', 'juslintek-forms'),
                    'singular_name' => __('Form', 'juslintek-forms'),
                    'add_new'       => __('Add Form', 'juslintek-forms'),
                    'add_new_item'  => __('Add New Form', 'juslintek-forms'),
                    'edit_item'     => __('Edit Form', 'juslintek-forms'),
                    'menu_name'     => __('Forms', 'juslintek-forms'),
                ],
                'public'       => false,
                'show_ui'      => true,
                'show_in_rest' => false,
                'menu_icon'    => 'dashicons-feedback',
                'supports'     => ['title'],
                'capability_type' => 'post',
            ]
        );
    }
}
