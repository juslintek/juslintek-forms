<?php declare(strict_types=1);

namespace Juslintek\Forms;

use Juslintek\Forms\Storage\Submissions;

defined('ABSPATH') || exit;

/**
 * REST API endpoints for Juslintek Forms:
 * - Public non-cacheable nonce endpoint so forms embedded on cached pages
 *   can refresh their AJAX submission nonce before posting.
 * - Admin-only read endpoint for retrieving submissions of a form.
 */
final class API {

    /**
     * Register REST routes.
     */
    public static function register(): void {
        register_rest_route(
            'juslintek-forms/v1',
            '/nonce',
            [
                'methods'             => 'GET',
                'callback'            => [__CLASS__, 'get_nonce'],
                'permission_callback' => '__return_true',
            ]
        );

        register_rest_route(
            'juslintek-forms/v1',
            '/entries/(?P<form_id>\d+)',
            [
                'methods'             => 'GET',
                'callback'            => [__CLASS__, 'get_entries'],
                'permission_callback' => static fn() => current_user_can('manage_options'),
                'args'                => [
                    'form_id' => [
                        'validate_callback' => static fn($value) => is_numeric($value),
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ]
        );
    }

    /**
     * Issue a fresh form submission nonce with no-store cache headers.
     */
    public static function get_nonce(): \WP_REST_Response {
        $response = new \WP_REST_Response(
            ['nonce' => wp_create_nonce(Submission::NONCE_ACTION)],
            200
        );
        $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->header('Pragma', 'no-cache');
        $response->header('Expires', '0');

        return $response;
    }

    /**
     * Return submissions for the requested form.
     */
    public static function get_entries(\WP_REST_Request $request): \WP_REST_Response {
        $form_id = (int) $request['form_id'];
        $rows    = Submissions::query($form_id, 100, 0);

        $data = array_map(
            static fn(array $row): array => [
                'id'   => (int) $row['id'],
                'date' => (string) $row['created_at'],
                'data' => $row['data'],
            ],
            $rows
        );

        return new \WP_REST_Response($data);
    }
}
