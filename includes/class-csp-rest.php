<?php
/**
 * REST API of the pinned post.
 *
 * The same choice the meta box makes, reachable from a script: read it, pin a
 * post, unpin. Capability is the plugin's own rule for the meta box —
 * manage_options — and the route is registered on rest_api_init.
 *
 * Namespace: custom-sticky/v1
 *   GET    /sticky            current pinned post (post_id 0 when there is none)
 *   POST   /sticky  {post_id} pins that post
 *   DELETE /sticky            unpins
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CSP_REST {

    public const NAMESPACE = 'custom-sticky/v1';

    public static function register(): void {
        add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
    }

    public static function routes(): void {
        register_rest_route(
            self::NAMESPACE,
            '/sticky',
            array(
                array(
                    'methods'             => 'GET',
                    'callback'            => array( __CLASS__, 'get_sticky' ),
                    'permission_callback' => array( __CLASS__, 'can' ),
                ),
                array(
                    'methods'             => 'POST',
                    'callback'            => array( __CLASS__, 'set_sticky' ),
                    'permission_callback' => array( __CLASS__, 'can' ),
                    'args'                => array(
                        'post_id' => array(
                            'type'              => 'integer',
                            'required'          => true,
                            'sanitize_callback' => 'absint',
                        ),
                    ),
                ),
                array(
                    'methods'             => 'DELETE',
                    'callback'            => array( __CLASS__, 'clear_sticky' ),
                    'permission_callback' => array( __CLASS__, 'can' ),
                ),
            )
        );
    }

    /**
     * Who may move the pinned post through the API: an editor.
     *
     * edit_others_posts is the editor's capability — it picks one post for the
     * whole site out of the posts of all authors, which is exactly the editor's
     * job. Administrators have it too; authors, contributors and subscribers do
     * not, and neither does anyone without the role.
     */
    public static function can(): bool {
        return current_user_can( 'edit_others_posts' );
    }

    /**
     * The current pinned post.
     *
     * @return WP_REST_Response
     */
    public static function get_sticky() {
        return rest_ensure_response( self::payload() );
    }

    /**
     * Pins a post.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public static function set_sticky( $request ) {
        $post_id = (int) $request->get_param( 'post_id' );

        if ( $post_id <= 0 ) {
            return new WP_Error( 'csp_invalid_post', __( 'Некорректный ID записи.', 'custom-sticky-post' ), array( 'status' => 400 ) );
        }

        $post = get_post( $post_id );

        if ( ! $post instanceof WP_Post ) {
            return new WP_Error( 'csp_not_found', __( 'Запись не найдена.', 'custom-sticky-post' ), array( 'status' => 404 ) );
        }

        if ( 'post' !== $post->post_type ) {
            return new WP_Error( 'csp_wrong_type', __( 'Закрепить можно только запись.', 'custom-sticky-post' ), array( 'status' => 400 ) );
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return new WP_Error( 'csp_forbidden', __( 'Нет права редактировать эту запись.', 'custom-sticky-post' ), array( 'status' => 403 ) );
        }

        if ( 'publish' !== $post->post_status ) {
            return new WP_Error( 'csp_not_published', __( 'Закрепить можно только опубликованную запись.', 'custom-sticky-post' ), array( 'status' => 409 ) );
        }

        $previous = (int) get_option( 'custom_sticky_post_id', 0 );

        if ( $previous !== $post_id ) {
            update_option( 'custom_sticky_post_id', $post_id );
            custom_sticky_update_post_modified( $post_id );

            if ( $previous > 0 ) {
                custom_sticky_update_post_modified( $previous );
            }

            /**
             * The pinned post changed.
             *
             * @param int $post_id  New pinned post.
             * @param int $previous Previous pinned post, 0 when there was none.
             */
            do_action( 'custom_sticky_changed', $post_id, $previous );
        }

        return rest_ensure_response( self::payload() );
    }

    /**
     * Unpins whatever is pinned.
     *
     * @return WP_REST_Response
     */
    public static function clear_sticky() {
        $previous = (int) get_option( 'custom_sticky_post_id', 0 );

        if ( $previous > 0 ) {
            delete_option( 'custom_sticky_post_id' );
            custom_sticky_update_post_modified( $previous );

            do_action( 'custom_sticky_changed', 0, $previous );
        }

        return rest_ensure_response( self::payload() );
    }

    /**
     * @return array<string,mixed>
     */
    private static function payload(): array {
        $post_id = (int) get_option( 'custom_sticky_post_id', 0 );
        $post    = $post_id > 0 ? get_post( $post_id ) : null;

        if ( ! $post instanceof WP_Post ) {
            return array( 'post_id' => 0 );
        }

        return array(
            'post_id' => (int) $post->ID,
            'title'   => get_the_title( $post ),
            'link'    => (string) get_permalink( $post ),
            'date'    => (string) $post->post_date,
        );
    }
}
