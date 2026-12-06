<?php declare(strict_types=1);

namespace Juslintek\Forms;

defined('ABSPATH') || exit;

/**
 * Renders forms on the front end via `[juslintek_form id="X"]` /
 * `[juslintek-form id="X"]` (and legacy `[gratis_form]` / `[gratis-form]`
 * aliases) and enqueues front-end assets with the REST nonce-refresh URL.
 */
final class Renderer {

    public const SHORTCODE = 'juslintek_form';

    /** Tracks whether assets have been enqueued this request. */
    private static bool $enqueued = false;

    /**
     * Register the shortcodes (plus hyphenated and legacy aliases).
     */
    public static function register(): void {
        add_shortcode(self::SHORTCODE, [__CLASS__, 'render']);
        add_shortcode('juslintek-form', [__CLASS__, 'render']);
        add_shortcode('gratis_form', [__CLASS__, 'render']);
        add_shortcode('gratis-form', [__CLASS__, 'render']);
    }

    /**
     * Enqueue (once) the front-end assets and localise the AJAX config.
     */
    public static function enqueue_assets(): void {
        if (self::$enqueued) {
            return;
        }
        self::$enqueued = true;

        wp_enqueue_style(
            'juslintek-forms',
            JUSLINTEK_FORMS_URL . 'assets/forms.css',
            [],
            JUSLINTEK_FORMS_VERSION
        );
        wp_enqueue_script(
            'juslintek-forms',
            JUSLINTEK_FORMS_URL . 'assets/forms.js',
            [],
            JUSLINTEK_FORMS_VERSION,
            true
        );

        $site_key = Settings::get_string('recaptcha_site_key');
        if ('' !== $site_key && Settings::recaptcha_ready()) {
            wp_enqueue_script(
                'juslintek-forms-recaptcha',
                'https://www.google.com/recaptcha/api.js?render=' . rawurlencode($site_key),
                [],
                null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google API URL is unversioned.
                true
            );
        }

        wp_localize_script(
            'juslintek-forms',
            'JuslintekForms',
            [
                'ajaxUrl'          => admin_url('admin-ajax.php'),
                'nonceUrl'         => esc_url_raw(rest_url('juslintek-forms/v1/nonce')),
                'action'           => Submission::ACTION,
                'nonceField'       => Submission::NONCE_FIELD,
                'recaptchaSiteKey' => Settings::recaptcha_ready() ? $site_key : '',
                'i18n'             => [
                    'sending' => __('Sending…', 'juslintek-forms'),
                    'error'   => __('Something went wrong. Please try again.', 'juslintek-forms'),
                ],
            ]
        );
    }

    /**
     * Render a form by ID.
     *
     * @param array<string,mixed>|string $atts Shortcode attributes.
     * @return string Form HTML, or empty string when the form does not exist.
     */
    public static function render($atts): string {
        $atts    = shortcode_atts(['id' => 0, 'submit_label' => ''], (array) $atts, self::SHORTCODE);
        $form_id = (int) $atts['id'];
        $form    = $form_id > 0 ? get_post($form_id) : null;

        if (!$form || FormPostType::POST_TYPE !== $form->post_type || 'publish' !== $form->post_status) {
            return '';
        }

        $fields = get_post_meta($form_id, FormPostType::META_FIELDS, true);
        $fields = is_array($fields) ? $fields : [];
        if (empty($fields)) {
            return '';
        }

        self::enqueue_assets();

        $use_recaptcha = (int) get_post_meta($form_id, FormPostType::META_RECAPTCHA, true) === 1
            && Settings::recaptcha_ready();

        $label = '' !== trim((string) $atts['submit_label'])
            ? (string) $atts['submit_label']
            : __('Submit', 'juslintek-forms');

        $out  = '<form class="juslintek-form" data-form-id="' . esc_attr((string) $form_id) . '"';
        $out .= $use_recaptcha ? ' data-recaptcha="1"' : '';
        $out .= ' method="post" novalidate>';

        $out .= wp_nonce_field(Submission::NONCE_ACTION, Submission::NONCE_FIELD, true, false);

        // Honeypot: hidden from humans, tempting to bots. Submissions with a
        // value here are silently dropped server-side.
        $out .= '<div class="juslintek-form-hp" aria-hidden="true" style="position:absolute;left:-5000px;" tabindex="-1">';
        $out .= '<label>' . esc_html__('Leave this field empty', 'juslintek-forms') . '<input type="text" name="juslintek_form_hp" tabindex="-1" autocomplete="off" value=""></label>';
        $out .= '</div>';

        foreach ($fields as $index => $field) {
            $out .= self::render_field((array) $field, (int) $index, $form_id);
        }

        $out .= '<input type="hidden" name="juslintek_form_recaptcha_token" value="">';
        $out .= '<div class="juslintek-form-feedback" role="status" aria-live="polite"></div>';
        $out .= '<button type="submit" class="juslintek-form-submit">' . esc_html($label) . '</button>';
        $out .= '</form>';

        return $out;
    }

    /**
     * Render a single field.
     *
     * @param array<string,mixed> $field   Field definition.
     * @param int                 $index   Field index (used for the input name).
     * @param int                 $form_id Form post ID (scopes element IDs).
     */
    private static function render_field(array $field, int $index, int $form_id): string {
        $type     = isset($field['type']) ? (string) $field['type'] : 'text';
        $type     = in_array($type, FormPostType::FIELD_TYPES, true) ? $type : 'text';
        $label    = isset($field['label']) ? (string) $field['label'] : '';
        $name     = 'field_' . $index;
        $id       = 'juslintek-form-' . $form_id . '-' . $index;
        $required = !empty($field['required']);
        $req_attr = $required ? ' required' : '';
        $req_mark = $required ? ' <span class="juslintek-form-required" aria-hidden="true">*</span>' : '';
        $place    = isset($field['placeholder']) ? (string) $field['placeholder'] : '';
        $options  = isset($field['options']) && is_array($field['options']) ? $field['options'] : [];

        // Stable key used by the conditional engine to locate this field; fall
        // back to the index for legacy forms saved before fields had ids.
        $key  = isset($field['id']) && '' !== (string) $field['id']
            ? sanitize_key((string) $field['id'])
            : 'jfk' . $index;
        $attr = ' data-juslintek-key="' . esc_attr($key) . '"';

        // Expose a conditional rule (if any) as data-* attributes consumed by
        // assets/forms.js. The target references another field's data-juslintek-key.
        $cond = isset($field['conditional']) && is_array($field['conditional']) ? $field['conditional'] : null;
        if (null !== $cond && isset($cond['action'], $cond['field'], $cond['operator'])) {
            $attr .= ' data-juslintek-cond-action="' . esc_attr((string) $cond['action']) . '"';
            $attr .= ' data-juslintek-cond-field="' . esc_attr((string) $cond['field']) . '"';
            $attr .= ' data-juslintek-cond-op="' . esc_attr((string) $cond['operator']) . '"';
            $attr .= ' data-juslintek-cond-value="' . esc_attr((string) ($cond['value'] ?? '')) . '"';
        }

        $out = '<div class="juslintek-form-field juslintek-form-field--' . esc_attr($type) . '"' . $attr . '>';

        if (in_array($type, ['checkbox', 'radio'], true) && !empty($options)) {
            $out .= '<fieldset><legend>' . esc_html($label) . wp_kses_post($req_mark) . '</legend>';
            $input_type = 'checkbox' === $type ? 'checkbox' : 'radio';
            $input_name = 'checkbox' === $type ? $name . '[]' : $name;
            foreach ($options as $opt_index => $option) {
                $opt_id = $id . '-' . (int) $opt_index;
                $out   .= '<label class="juslintek-form-choice" for="' . esc_attr($opt_id) . '">';
                $out   .= '<input type="' . esc_attr($input_type) . '" id="' . esc_attr($opt_id) . '" name="' . esc_attr($input_name) . '" value="' . esc_attr((string) $option) . '"' . $req_attr . '> ';
                $out   .= esc_html((string) $option) . '</label>';
            }
            $out .= '</fieldset>';
            $out .= '</div>';
            return $out;
        }

        $out .= '<label for="' . esc_attr($id) . '">' . esc_html($label) . wp_kses_post($req_mark) . '</label>';

        switch ($type) {
            case 'textarea':
                $out .= '<textarea id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" placeholder="' . esc_attr($place) . '"' . $req_attr . '></textarea>';
                break;
            case 'select':
                $out .= '<select id="' . esc_attr($id) . '" name="' . esc_attr($name) . '"' . $req_attr . '>';
                $out .= '<option value="">' . esc_html__('— Select —', 'juslintek-forms') . '</option>';
                foreach ($options as $option) {
                    $out .= '<option value="' . esc_attr((string) $option) . '">' . esc_html((string) $option) . '</option>';
                }
                $out .= '</select>';
                break;
            case 'email':
                $out .= '<input type="email" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" placeholder="' . esc_attr($place) . '"' . $req_attr . '>';
                break;
            case 'file':
                $out .= '<input type="file" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '"' . $req_attr . '>';
                break;
            default:
                $out .= '<input type="text" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" placeholder="' . esc_attr($place) . '"' . $req_attr . '>';
        }

        $out .= '</div>';
        return $out;
    }
}
