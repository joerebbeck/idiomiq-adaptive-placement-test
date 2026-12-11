<?php
if (!defined('ABSPATH')) {
    exit;
}

// ── REVIEW REQUEST NOTICE ─────────────────────────────────────────────────────
// Shown on the Dashboard and the plugin's settings page once the site has logged
// IIQAPT_REVIEW_THRESHOLD completed tests. Per-user: "Leave a review" and
// "I already did" hide it for good; "Maybe later" hides it for 30 days.

define( 'IIQAPT_REVIEW_THRESHOLD', 20 );
define( 'IIQAPT_REVIEW_URL', 'https://wordpress.org/support/plugin/idiomiq-adaptive-placement-test/reviews/#new-post' );

function iiqapt_review_notice() {
    if ( ! current_user_can( 'edit_others_posts' ) ) return;

    $screen = get_current_screen();
    if ( ! $screen || ! in_array( $screen->id, [ 'dashboard', 'settings_page_iiqapt' ], true ) ) return;

    $state = get_user_meta( get_current_user_id(), 'iiqapt_review_notice', true );
    if ( 'dismissed' === $state ) return;
    if ( $state && (int) $state > time() ) return;

    global $wpdb;
    $logs_table = $wpdb->prefix . 'iiqapt_attempt_logs';
    // MAX(id) rather than COUNT(*): the log-retention cleanup deletes old rows,
    // but the auto-increment id keeps counting every test ever completed.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name built from $wpdb->prefix; cheap indexed read
    $total = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$logs_table}" );
    if ( $total < IIQAPT_REVIEW_THRESHOLD ) return;

    $action_url = function( $choice ) {
        return wp_nonce_url( add_query_arg( 'iiqapt_review', $choice, admin_url( 'admin-post.php?action=iiqapt_review' ) ), 'iiqapt_review' );
    };
    ?>
    <div class="notice notice-info">
        <p><?php
            printf(
                /* translators: %d: number of completed placement tests */
                esc_html__( 'Your site has completed %d placement tests with IdiomIQ Adaptive Placement Test. If it\'s been useful, a quick review on WordPress.org would really help other schools find it.', 'idiomiq-adaptive-placement-test' ),
                absint( $total )
            );
        ?></p>
        <p>
            <a href="<?php echo esc_url( $action_url( 'review' ) ); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'idiomiq-adaptive-placement-test' ); ?></a>
            <a href="<?php echo esc_url( $action_url( 'later' ) ); ?>" class="button"><?php esc_html_e( 'Maybe later', 'idiomiq-adaptive-placement-test' ); ?></a>
            <a href="<?php echo esc_url( $action_url( 'done' ) ); ?>"><?php esc_html_e( 'I already did', 'idiomiq-adaptive-placement-test' ); ?></a>
        </p>
    </div>
    <?php
}
add_action( 'admin_notices', 'iiqapt_review_notice' );

function iiqapt_handle_review_choice() {
    if ( ! current_user_can( 'edit_others_posts' ) ) wp_die( esc_html__( 'You do not have permission to do this.', 'idiomiq-adaptive-placement-test' ) );
    check_admin_referer( 'iiqapt_review' );

    $choice = isset( $_GET['iiqapt_review'] ) ? sanitize_key( wp_unslash( $_GET['iiqapt_review'] ) ) : '';
    $uid    = get_current_user_id();

    if ( 'later' === $choice ) {
        update_user_meta( $uid, 'iiqapt_review_notice', time() + 30 * DAY_IN_SECONDS );
    } else {
        update_user_meta( $uid, 'iiqapt_review_notice', 'dismissed' );
    }

    if ( 'review' === $choice ) {
        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- fixed wordpress.org URL, not user input
        wp_redirect( IIQAPT_REVIEW_URL );
        exit;
    }

    wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
    exit;
}
add_action( 'admin_post_iiqapt_review', 'iiqapt_handle_review_choice' );
