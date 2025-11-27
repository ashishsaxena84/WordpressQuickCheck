<?php 

/**
 * Plugin Name: WP Quick Check
 * Description: A secure plugin that adds a simple text form, saves the text in a custom database table, and shows the latest 5 entries for logged in user.
 * Version:     1.0.0
 * Author:      Ashish Saxena
 * Text Domain: wp-quickcheck
 */

// Restrict direct access to the file
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WP_QuickCheck {

    private $table_name;

    // Sets up hooks and initial values
    public function __construct() {

        global $wpdb;

        $this->table_name = $wpdb->prefix . 'qc_entries';

        register_activation_hook( __FILE__, array( $this, 'activate' ) );

        add_action( 'init', array( $this, 'handle_form' ) );
        
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_shortcode( 'qc_form', array( $this, 'render_form' ) );

        add_action( 'wp_ajax_qc_get_latest', array( $this, 'ajax_get_latest' ) );
    }
    
    //Create custom database table on activation
    public function activate() {

        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();
        $table_name = $this->table_name;

        $sql = "CREATE TABLE {$table_name} (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            content varchar(255) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id)
        ) {$charset_collate};";

        // Load DB upgrade tools
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }
    
    // Enqueue plugin scripts and styles
    public function enqueue_assets() {

        wp_register_style( 'qc-style', plugins_url( 'assets/qc-style.css', __FILE__ ), array(), '1.0' );
        wp_enqueue_style( 'qc-style' );

        wp_register_script( 'qc-script', plugins_url( 'assets/qc-script.js', __FILE__ ), array( 'jquery' ), '1.0', true );
        
        // Pass AJAX URL & nonce to JS for security
        wp_localize_script( 'qc-script', 'qc_vars', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'ajax_nonce' => wp_create_nonce( 'qc_ajax_nonce' ),
        ) );
        wp_enqueue_script( 'qc-script' );
    }

    // Showing HTML form
    public function render_form( $atts = array() ) {

        $atts = shortcode_atts( array(), $atts );

        $message = '';
        if ( isset( $_GET['qc_msg'] ) && sanitize_text_field( $_GET['qc_msg'] ) === '1' ) {
            $message = '<div class="qc-message">' . esc_html__( 'Thanks for submitting value.', 'wp-quickcheck' ) . '</div>';
        }

        ob_start();
        ?>
        <div class="qc-wrap"><!-- form wrapper -->
            <?php echo $message; ?> <!-- success message -->
            <form class="qc-form" method="post" action="<?php echo esc_url( remove_query_arg( array( 'qc_msg' ) ) ); ?>">
                <?php wp_nonce_field( 'qc_form_submit', 'qc_form_nonce' ); ?> <!-- security nonce -->
                <label for="qc_content" class="qc-label"><?php esc_html_e( 'Please enter text', 'wp-quickcheck' ); ?></label>
                <input id="qc_content" name="qc_content" type="text" maxlength="255" class="qc-input" required />
                <div class="qc-meta">
                    <span id="qc_counter">0</span><span class="qc-small"> / 255</span>
                </div>
                <button id="qc_submit" type="submit" name="qc_submit" class="qc-submit" disabled><?php esc_html_e( 'Submit', 'wp-quickcheck' ); ?></button>
            </form>
            
            <?php if (is_user_logged_in() ) {?><!-- Will show only for logged user -->
            <div class="qc-latest">
                <button id="qc_fetch_latest" class="qc-fetch"><?php esc_html_e( 'Click to view latest 5 entries', 'wp-quickcheck' ); ?></button>
                <ul id="qc_entries_list" class="qc-entries"></ul>
            </div>
            <?php }?>
        </div>
        <?php
        return ob_get_clean();
    }
    
    // Handles form submissions securely
    public function handle_form() {
        if ( isset( $_POST['qc_submit'] ) ) {
            // Validate nonce for security
            if ( ! isset( $_POST['qc_form_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['qc_form_nonce'] ), 'qc_form_submit' ) ) {
                wp_die( esc_html__( 'Security check failed', 'wp-quickcheck' ) );
            }

            if ( ! isset( $_POST['qc_content'] ) ) {
                return;
            }
            
            // Sanitize user input
            $raw = wp_unslash( $_POST['qc_content'] );
            $content = sanitize_text_field( $raw );
            if ( strlen( $content ) < 1 ) {
                return;
            }

            global $wpdb;
            $inserted = $wpdb->insert(
                $this->table_name,
                array(
                    'content' => $content,
                    'created_at' => current_time( 'mysql', 1 ),
                ),
                array( '%s', '%s' )
            );

            // Once insert successful, redirect on same page
            if ( $inserted ) {
                $redirect = add_query_arg( 'qc_msg', '1', get_permalink() ); // append success flag
                wp_safe_redirect( $redirect ); // safe redirect
                exit;
            }
        }
    }
    // Returns last 5 records in JSON
    public function ajax_get_latest() {
        if ( ! is_user_logged_in() ) {
            wp_send_json_error( array( 'message' => 'not_logged_in' ), 401 );
        }

        if ( ! current_user_can( 'read' ) ) {
            wp_send_json_error( array( 'message' => 'insufficient_capability' ), 403 );
        }

        check_ajax_referer( 'qc_ajax_nonce', 'security' );

        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, content, created_at FROM {$this->table_name} ORDER BY created_at DESC LIMIT %d", 5 ), ARRAY_A );

        foreach ( $rows as &$r ) {
            $r['content'] = wp_kses_post( $r['content'] );
        }

        wp_send_json_success( $rows );
    }
}

new WP_QuickCheck();



?>