<?php declare(strict_types=1);

namespace Juslintek\Forms;

defined('ABSPATH') || exit;

/**
 * Drag-and-drop field builder meta box for the form edit screen.
 *
 * The builder is a small vanilla-JS UI (see assets/builder.js) that maintains
 * a JSON model of the form fields in a hidden textarea. On save the JSON is
 * decoded, every field is validated/sanitised against the supported field
 * types, and the normalised array is stored in post meta.
 */
final class FieldBuilder {

    private const NONCE_ACTION = 'juslintek_forms_save_fields';
    private const NONCE_FIELD  = 'juslintek_forms_fields_nonce';

    /**
     * Register the meta boxes on the form edit screen.
     */
    public static function register(): void {
        add_meta_box(
            'juslintek-forms-builder',
            __('Form Builder', 'juslintek-forms'),
            [__CLASS__, 'render_builder'],
            FormPostType::POST_TYPE,
            'normal',
            'high'
        );

        add_meta_box(
            'juslintek-forms-settings',
            __('Form Settings', 'juslintek-forms'),
            [__CLASS__, 'render_settings'],
            FormPostType::POST_TYPE,
            'side',
            'default'
        );
    }

    /**
     * Enqueue the builder assets only on the form edit screen.
     *
     * @param mixed $hook Current admin page hook suffix.
     */
    public static function enqueue($hook = ''): void {
        if (!is_string($hook) || ('post.php' !== $hook && 'post-new.php' !== $hook)) {
            return;
        }
        if (get_post_type() !== FormPostType::POST_TYPE) {
            return;
        }

        wp_enqueue_style(
            'juslintek-forms-builder',
            JUSLINTEK_FORMS_URL . 'assets/builder.css',
            [],
            JUSLINTEK_FORMS_VERSION
        );
        wp_enqueue_script(
            'juslintek-forms-builder',
            JUSLINTEK_FORMS_URL . 'assets/builder.js',
            [],
            JUSLINTEK_FORMS_VERSION,
            true
        );
        wp_localize_script(
            'juslintek-forms-builder',
            'JuslintekFormsBuilder',
            [
                'types' => FormPostType::FIELD_TYPES,
                'i18n'  => [
                    'addField'     => __('Add field', 'juslintek-forms'),
                    'label'        => __('Label', 'juslintek-forms'),
                    'placeholder'  => __('Placeholder', 'juslintek-forms'),
                    'options'      => __('Options (one per line)', 'juslintek-forms'),
                    'required'     => __('Required', 'juslintek-forms'),
                    'remove'       => __('Remove', 'juslintek-forms'),
                    'drag'         => __('Drag to reorder', 'juslintek-forms'),
                    'empty'        => __('No fields yet. Add your first field below.', 'juslintek-forms'),
                    'conditional'  => __('Conditional logic', 'juslintek-forms'),
                    'condShow'     => __('Show', 'juslintek-forms'),
                    'condHide'     => __('Hide', 'juslintek-forms'),
                    'condWhen'     => __('this field when', 'juslintek-forms'),
                    'condIs'       => __('is', 'juslintek-forms'),
                    'condIsNot'    => __('is not', 'juslintek-forms'),
                    'condContains' => __('contains', 'juslintek-forms'),
                    'condValue'    => __('Value', 'juslintek-forms'),
                    'condSelect'   => __('— Select a field —', 'juslintek-forms'),
                    'condNoFields' => __('Add another field first to use it as a condition.', 'juslintek-forms'),
                ],
            ]
        );
    }

    /**
     * Render the builder meta box.
     *
     * @param \WP_Post $post Current form post.
     */
    public static function render_builder(\WP_Post $post): void {
        wp_nonce_field(self::NONCE_ACTION, self::NONCE_FIELD);

        $fields = get_post_meta($post->ID, FormPostType::META_FIELDS, true);
        $fields = is_array($fields) ? $fields : [];
        $json   = wp_json_encode(array_values($fields));

        echo '<p class="description">' . esc_html__('Add, configure and drag to reorder your form fields. Embed the form with the shortcode shown in the sidebar.', 'juslintek-forms') . '</p>';
        echo '<div id="juslintek-forms-builder-root" data-types="' . esc_attr((string) wp_json_encode(FormPostType::FIELD_TYPES)) . '"></div>';

        // Hidden model consumed/updated by builder.js; decoded on save.
        echo '<textarea id="juslintek-forms-fields" name="juslintek_forms_fields" class="juslintek-forms-fields-json" hidden>' . esc_textarea((string) $json) . '</textarea>';

        // Progressive-enhancement fallback for when JS is disabled.
        echo '<noscript><p>' . esc_html__('The visual form builder requires JavaScript. Field configuration is stored as JSON.', 'juslintek-forms') . '</p></noscript>';
    }

    /**
     * Render the per-form settings meta box (notification + reCAPTCHA + shortcode).
     *
     * @param \WP_Post $post Current form post.
     */
    public static function render_settings(\WP_Post $post): void {
        $notify    = (string) get_post_meta($post->ID, FormPostType::META_NOTIFY, true);
        $recaptcha = (int) get_post_meta($post->ID, FormPostType::META_RECAPTCHA, true);
        $shortcode = '[juslintek_form id="' . (int) $post->ID . '"]';

        echo '<p><label for="juslintek_forms_notify"><strong>' . esc_html__('Notification email', 'juslintek-forms') . '</strong></label><br>';
        echo '<input type="text" id="juslintek_forms_notify" name="juslintek_forms_notify" class="widefat" value="' . esc_attr($notify) . '" placeholder="' . esc_attr(get_option('admin_email')) . '">';
        echo '<span class="description">' . esc_html__('Comma-separate multiple addresses. Defaults to the site admin email.', 'juslintek-forms') . '</span></p>';

        echo '<p><label><input type="checkbox" name="juslintek_forms_recaptcha" value="1"' . checked($recaptcha, 1, false) . '> ';
        echo esc_html__('Protect this form with reCAPTCHA v3', 'juslintek-forms') . '</label><br>';
        echo '<span class="description">' . esc_html__('Requires site/secret keys under Forms → Settings.', 'juslintek-forms') . '</span></p>';

        echo '<p><strong>' . esc_html__('Shortcode', 'juslintek-forms') . '</strong><br>';
        echo '<input type="text" class="widefat" readonly onfocus="this.select()" value="' . esc_attr($shortcode) . '"></p>';
    }

    /**
     * Persist the builder fields and per-form settings.
     *
     * @param mixed $post_id Saved post ID.
     * @param mixed $post    Saved post object.
     */
    public static function save($post_id, $post): void {
        if (!is_numeric($post_id) || !($post instanceof \WP_Post)) {
            return;
        }
        $post_id = (int) $post_id;

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        $nonce = isset($_POST[self::NONCE_FIELD])
            ? sanitize_text_field(wp_unslash($_POST[self::NONCE_FIELD]))
            : '';
        if ('' === $nonce || !wp_verify_nonce($nonce, self::NONCE_ACTION)) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        if (FormPostType::POST_TYPE !== $post->post_type) {
            return;
        }

        // Decode and normalise the field model. Raw JSON is decoded then each
        // field is individually sanitised in sanitize_fields().
        $raw_json = isset($_POST['juslintek_forms_fields'])
            ? wp_unslash($_POST['juslintek_forms_fields']) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            : '[]';
        $decoded  = json_decode(is_string($raw_json) ? $raw_json : '[]', true);
        $fields   = self::sanitize_fields(is_array($decoded) ? $decoded : []);
        update_post_meta($post_id, FormPostType::META_FIELDS, $fields);

        // Notification recipients.
        $notify = isset($_POST['juslintek_forms_notify'])
            ? sanitize_text_field(wp_unslash($_POST['juslintek_forms_notify']))
            : '';
        update_post_meta($post_id, FormPostType::META_NOTIFY, $notify);

        // Per-form reCAPTCHA toggle.
        update_post_meta($post_id, FormPostType::META_RECAPTCHA, isset($_POST['juslintek_forms_recaptcha']) ? 1 : 0);
    }

    /**
     * Validate and sanitise a decoded field array.
     *
     * Each field is assigned a stable `id` (referenced by conditional rules so
     * that reordering or relabelling fields never breaks a rule). A second
     * pass drops any conditional rule whose target field id is unknown or is
     * the field itself, after every id is known (so forward references to
     * fields defined later in the form still resolve).
     *
     * @param array<int,mixed> $input Raw decoded field definitions.
     * @return array<int,array<string,mixed>> Clean field definitions.
     */
    public static function sanitize_fields(array $input): array {
        $clean = [];
        $ids   = [];

        foreach ($input as $field) {
            if (!is_array($field)) {
                continue;
            }

            $type  = isset($field['type']) ? sanitize_key((string) $field['type']) : 'text';
            $type  = in_array($type, FormPostType::FIELD_TYPES, true) ? $type : 'text';
            $label = isset($field['label']) ? sanitize_text_field((string) $field['label']) : '';

            if ('' === $label) {
                continue;
            }

            // Stable field id. Preserve a valid client-provided id; generate a
            // new one when missing or duplicated.
            $id = isset($field['id']) ? sanitize_key((string) $field['id']) : '';
            if ('' === $id || isset($ids[$id])) {
                $id = self::generate_field_id($ids);
            }
            $ids[$id] = true;

            $entry = [
                'id'          => $id,
                'type'        => $type,
                'label'       => $label,
                'placeholder' => isset($field['placeholder']) ? sanitize_text_field((string) $field['placeholder']) : '',
                'required'    => !empty($field['required']),
            ];

            if (in_array($type, ['select', 'radio', 'checkbox'], true)) {
                $options = [];
                foreach ((array) ($field['options'] ?? []) as $option) {
                    $option = sanitize_text_field((string) $option);
                    if ('' !== $option) {
                        $options[] = $option;
                    }
                }
                $entry['options'] = $options;
            }

            $conditional = self::sanitize_conditional($field['conditional'] ?? null);
            if (null !== $conditional) {
                $entry['conditional'] = $conditional;
            }

            $clean[] = $entry;
        }

        // Second pass: drop rules pointing at an unknown field id or at self.
        foreach ($clean as $i => $entry) {
            if (!isset($entry['conditional'])) {
                continue;
            }
            $target = $entry['conditional']['field'];
            if ('' === $target || $target === $entry['id'] || !isset($ids[$target])) {
                unset($clean[$i]['conditional']);
            }
        }

        return $clean;
    }

    /**
     * Validate and sanitise a single conditional rule.
     *
     * @param mixed $raw Raw rule (expected shape: action/field/operator/value).
     * @return array{action:string,field:string,operator:string,value:string}|null
     *               Clean rule, or null when the rule is absent/invalid. The
     *               `field` target is resolved against known ids by the caller.
     */
    private static function sanitize_conditional($raw): ?array {
        if (!is_array($raw)) {
            return null;
        }

        $action   = isset($raw['action']) ? sanitize_key((string) $raw['action']) : '';
        $operator = isset($raw['operator']) ? sanitize_key((string) $raw['operator']) : '';
        $target   = isset($raw['field']) ? sanitize_key((string) $raw['field']) : '';

        if (!in_array($action, FormPostType::COND_ACTIONS, true)) {
            return null;
        }
        if (!in_array($operator, FormPostType::COND_OPERATORS, true)) {
            return null;
        }
        if ('' === $target) {
            return null;
        }

        return [
            'action'   => $action,
            'field'    => $target,
            'operator' => $operator,
            'value'    => isset($raw['value']) ? sanitize_text_field((string) $raw['value']) : '',
        ];
    }

    /**
     * Generate a unique, sanitise-safe field id.
     *
     * @param array<string,bool> $used Map of already-used ids.
     * @return string New unique id.
     */
    private static function generate_field_id(array $used): string {
        do {
            $id = 'f' . substr(md5(uniqid('', true)), 0, 8);
        } while (isset($used[$id]));

        return $id;
    }
}
