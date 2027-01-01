<?php
/**
 * کلاینت مستقل لایسنس و آپدیت لایسنسیو برای پیمنتیو
 * سازگار با Licensio v2.0 — بدون هیچ کتابخانه خارجی و بدون تداخل نام
 *
 * @package Paymentio_Licensio_Client
 * @author آرین چقازردی
 * @developer هکتورتیم
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'Paymentio_Licensio_Client' ) ) :

class Paymentio_Licensio_Client {

    const SLUG            = 'paymentio';
    const PLUGIN_BASENAME = 'paymentio/paymentio.php';
    const PLUGIN_NAME     = 'پیمنتیو';
    const SERVER_URL      = 'https://sourcio.ir';
    const UPDATE_HOST     = 'sourcio.ir';
    const OPTION_KEY      = 'paymentio_licensio_license_key';
    const STATUS_OPTION   = 'paymentio_licensio_state';
    const CACHE_KEY       = 'paymentio_licensio_update_cache';
    const DEFAULT_MODE    = 'updates_only';
    const DEFAULT_GRACE   = 7;
    const CACHE_TTL       = 43200;  // 12 hours
    const ERROR_BACKOFF   = 1800;   // 30 minutes backoff on network/server failure
    const NETWORK_GRACE   = 604800; // 7 days offline grace on temporary outage
    const SETTINGS_URL    = 'admin.php?page=paymentio-settings#paymentio-licensio-box';

    /** @var string */
    private $plugin_file;

    /** @var string */
    private $version;

    /** @var self|null */
    private static $instance = null;

    /**
     * Initialize singleton updater & license client
     *
     * @param string $plugin_file Full path to main plugin file
     * @param string $version     Current plugin version
     * @return self
     */
    public static function init( $plugin_file, $version ) {
        if ( null === self::$instance ) {
            self::$instance = new self( $plugin_file, $version );
        }
        return self::$instance;
    }

    /**
     * Get singleton instance if initialized
     *
     * @return self|null
     */
    public static function instance() {
        return self::$instance;
    }

    /**
     * Register WordPress updater, checksum verification, and admin hooks
     *
     * @param string $plugin_file Full path to main plugin file
     * @param string $version     Current plugin version
     */
    private function __construct( $plugin_file, $version ) {
        $this->plugin_file = (string) $plugin_file;
        $this->version     = (string) $version;

        // WP 5.8+ native Update URI filter (prevents wordpress.org slug conflicts)
        add_filter( 'update_plugins_' . self::UPDATE_HOST, array( $this, 'filter_update_plugins' ), 10, 4 );

        // Fallback only for WordPress < 5.8
        if ( version_compare( get_bloginfo( 'version' ), '5.8', '<' ) ) {
            add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'filter_legacy_transient' ) );
        }

        // Plugin details popup modal ("مشاهده جزئیات نسخه")
        add_filter( 'plugins_api', array( $this, 'filter_plugins_api' ), 20, 3 );

        // Server-controlled auto-update flag (strictly when server allows updates + auto_update)
        add_filter( 'auto_update_plugin', array( $this, 'filter_auto_update' ), 10, 2 );

        // Download & verify SHA-256 checksum via WordPress core download_url() before extraction
        add_filter( 'upgrader_pre_download', array( $this, 'verify_package_checksum' ), 10, 3 );

        // Ensure extracted folder matches "paymentio/"
        add_filter( 'upgrader_source_selection', array( $this, 'fix_source_folder' ), 10, 4 );

        // Clear cache and report upgrade outcome back to server
        add_action( 'upgrader_process_complete', array( $this, 'on_upgrade_complete' ), 10, 2 );

        // Admin UX actions & notices
        if ( is_admin() ) {
            add_filter( 'plugin_action_links_' . $this->get_basename(), array( $this, 'add_action_links' ) );
            add_action( 'admin_post_' . self::SLUG . '_licensio_check', array( $this, 'handle_manual_check' ) );
            add_action( 'admin_post_' . self::SLUG . '_licensio_save_key', array( $this, 'handle_save_key' ) );
            add_action( 'admin_post_' . self::SLUG . '_licensio_deactivate', array( $this, 'handle_deactivate' ) );
            add_action( 'admin_notices', array( $this, 'render_admin_notices' ) );
        }
    }

    /**
     * Resolve plugin basename
     *
     * @return string
     */
    private function get_basename() {
        return '' !== self::PLUGIN_BASENAME ? self::PLUGIN_BASENAME : plugin_basename( $this->plugin_file );
    }

    /**
     * Resolve current site domain dynamically without hardcoding
     *
     * @return string
     */
    private function get_site_domain() {
        $host = wp_parse_url( home_url(), PHP_URL_HOST );
        return is_string( $host ) ? $host : '';
    }

    /**
     * Get stored license key
     *
     * @return string
     */
    public function get_license_key() {
        return trim( (string) get_option( self::OPTION_KEY, '' ) );
    }

    /**
     * Save sanitized license key and clear cached update response
     *
     * @param string $key License key
     * @return string
     */
    public function set_license_key( $key ) {
        $key = trim( sanitize_text_field( (string) $key ) );
        update_option( self::OPTION_KEY, $key, false );
        delete_transient( self::CACHE_KEY );
        return $key;
    }

    /**
     * Get last stored verification state
     *
     * @return array
     */
    public function get_state() {
        $state = get_option( self::STATUS_OPTION, array() );
        return is_array( $state ) ? $state : array();
    }

    /**
     * Dispatch action via zero-loopback internal filter first, then HTTPS POST JSON
     *
     * @param string $action  One of: updates_check, updates_info, updates_report, check, activate, deactivate
     * @param array  $payload Request payload
     * @return array|WP_Error
     */
    private function dispatch( $action, $payload ) {
        // Zero-loopback in-process path when co-located with Licensio Origin server
        $internal = apply_filters( 'licensio_internal_dispatch', null, $action, $payload );
        if ( is_array( $internal ) ) {
            return $internal;
        }

        $endpoint_map = array(
            'updates_check'  => '/wp-json/licensio/v1/updates/check',
            'updates_info'   => '/wp-json/licensio/v1/updates/info',
            'updates_report' => '/wp-json/licensio/v1/updates/report',
            'check'          => '/wp-json/licensio/v1/check',
            'activate'       => '/wp-json/licensio/v1/activate',
            'deactivate'     => '/wp-json/licensio/v1/deactivate',
        );

        if ( ! isset( $endpoint_map[ $action ] ) ) {
            return new WP_Error( 'invalid_action', 'Invalid Licensio client action.' );
        }

        $url = rtrim( self::SERVER_URL, '/' ) . $endpoint_map[ $action ];

        $response = wp_remote_post( $url, array(
            'timeout'   => 6,
            'sslverify' => true,
            'headers'   => array(
                'Content-Type' => 'application/json; charset=utf-8',
                'Accept'       => 'application/json',
                'User-Agent'   => 'Licensio-WP-Client/2.0 (' . self::SLUG . '/' . $this->version . '; WP/' . get_bloginfo( 'version' ) . ')',
            ),
            'body'      => wp_json_encode( $payload ),
        ) );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
            return new WP_Error( 'licensio_bad_response', 'HTTP ' . $code );
        }

        return $data;
    }

    /**
     * Build standard payload for update checks and plugin info queries
     *
     * @return array
     */
    private function build_payload() {
        return array(
            'slug'        => self::SLUG,
            'version'     => $this->version,
            'license_key' => $this->get_license_key(),
            'site_url'    => home_url(),
            'domain'      => $this->get_site_domain(),
            'wp_version'  => get_bloginfo( 'version' ),
            'php_version' => PHP_VERSION,
            'locale'      => get_locale(),
        );
    }

    /**
     * Check for updates using 12-hour transient cache unless forced
     *
     * @param bool $force Bypass transient cache when true
     * @return array|null
     */
    public function check_for_updates( $force = false ) {
        if ( ! $force ) {
            $cached = get_transient( self::CACHE_KEY );
            if ( is_array( $cached ) ) {
                return isset( $cached['_error'] ) ? null : $cached;
            }
        }

        $res = $this->dispatch( 'updates_check', $this->build_payload() );
        if ( is_wp_error( $res ) || ! is_array( $res ) || empty( $res['success'] ) ) {
            // Short backoff cache on network failure so admin reloads stay fast
            set_transient( self::CACHE_KEY, array( '_error' => true ), self::ERROR_BACKOFF );
            return null;
        }

        $enforcement_mode = isset( $res['enforcement_mode'] ) ? (string) $res['enforcement_mode'] : self::DEFAULT_MODE;
        $action           = isset( $res['action'] ) ? (string) $res['action'] : '';
        if ( '' === $action ) {
            if ( ! empty( $res['license_valid'] ) ) {
                $action = 'allow';
            } elseif ( 'lock' === $enforcement_mode ) {
                $action = 'lock';
            } else {
                $action = 'updates_blocked';
            }
        }

        $allow_run = array_key_exists( 'allow_run', $res )
            ? (bool) $res['allow_run']
            : ( 'lock' !== $action && 'lock' !== $enforcement_mode );

        $state = array(
            'license_valid'    => ! empty( $res['license_valid'] ),
            'license_status'   => isset( $res['license_status'] ) ? (string) $res['license_status'] : 'unknown',
            'license_message'  => isset( $res['license_message'] ) ? (string) $res['license_message'] : '',
            'enforcement_mode' => $enforcement_mode,
            'grace_days'       => isset( $res['grace_days'] ) ? (int) $res['grace_days'] : self::DEFAULT_GRACE,
            'grace_until'      => isset( $res['grace_until'] ) ? $res['grace_until'] : null,
            'allow_run'        => $allow_run,
            'allow_updates'    => ! empty( $res['allow_updates'] ),
            'action'           => $action,
            'channel'          => isset( $res['channel'] ) ? (string) $res['channel'] : 'stable',
            'auto_update'      => ! empty( $res['auto_update'] ),
            'sale_mode'        => isset( $res['sale_mode'] ) ? (string) $res['sale_mode'] : 'private',
            'renew_url'        => isset( $res['renew_url'] ) ? (string) $res['renew_url'] : '',
            'last_verified_at' => time(),
        );

        update_option( self::STATUS_OPTION, $state, false );
        set_transient( self::CACHE_KEY, $res, self::CACHE_TTL );

        return $res;
    }

    /**
     * Save and activate license key against Licensio server
     *
     * @param string $key License key
     * @return array|WP_Error
     */
    public function activate( $key ) {
        $clean_key = $this->set_license_key( $key );
        if ( '' === $clean_key ) {
            return $this->deactivate();
        }

        $payload = array(
            'key'          => $clean_key,
            'product_slug' => self::SLUG,
            'site_url'     => home_url(),
            'domain'       => $this->get_site_domain(),
            'version'      => $this->version,
            'wp_version'   => get_bloginfo( 'version' ),
            'php_version'  => PHP_VERSION,
            'locale'       => get_locale(),
        );

        $res = $this->dispatch( 'activate', $payload );
        if ( ! is_wp_error( $res ) ) {
            $this->check_for_updates( true );
        }
        return $res;
    }

    /**
     * Deactivate/release domain binding on server and clear local state
     *
     * @return array|WP_Error
     */
    public function deactivate() {
        $key = $this->get_license_key();
        $res = array( 'deactivated' => true );

        if ( '' !== $key ) {
            $payload = array(
                'key'          => $key,
                'product_slug' => self::SLUG,
                'site_url'     => home_url(),
                'domain'       => $this->get_site_domain(),
            );
            $res = $this->dispatch( 'deactivate', $payload );
        }

        delete_option( self::OPTION_KEY );
        delete_option( self::STATUS_OPTION );
        delete_transient( self::CACHE_KEY );

        return $res;
    }

    /**
     * Determine if plugin runtime is allowed under server enforcement mode
     * Respects updates_only (always allowed) and 7-day temporary network outage grace
     *
     * @return bool
     */
    public function is_allowed_to_run() {
        $state = $this->get_state();
        if ( empty( $state ) ) {
            return 'lock' !== self::DEFAULT_MODE;
        }

        $action = isset( $state['action'] ) ? (string) $state['action'] : '';
        $mode   = isset( $state['enforcement_mode'] ) ? (string) $state['enforcement_mode'] : self::DEFAULT_MODE;

        if ( 'lock' === $action || 'lock' === $mode ) {
            return false;
        }

        if ( 'updates_only' === $mode ) {
            return true;
        }

        if ( ! empty( $state['allow_run'] ) ) {
            return true;
        }

        $last_ok = isset( $state['last_verified_at'] ) ? (int) $state['last_verified_at'] : 0;
        if ( $last_ok > 0 && ( time() - $last_ok ) > self::NETWORK_GRACE ) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether update package downloads are allowed
     *
     * @return bool
     */
    public function is_updates_allowed() {
        $state = $this->get_state();
        return ! empty( $state['allow_updates'] );
    }

    /**
     * WP 5.8+ update_plugins_{$hostname} hook
     *
     * @param array|false $update      Existing update response
     * @param array       $plugin_data Plugin header data
     * @param string      $plugin_file Plugin basename
     * @param string[]    $locales     Requested locales
     * @return array|false
     */
    public function filter_update_plugins( $update, $plugin_data, $plugin_file, $locales ) {
        if ( $plugin_file !== $this->get_basename() ) {
            return $update;
        }

        $res = $this->check_for_updates( false );
        if ( ! is_array( $res ) || empty( $res['update_available'] ) || empty( $res['new_version'] ) ) {
            return $update;
        }

        if ( ! version_compare( (string) $res['new_version'], $this->version, '>' ) ) {
            return $update;
        }

        $offer = array(
            'id'           => self::UPDATE_HOST . '/' . self::SLUG,
            'slug'         => self::SLUG,
            'plugin'       => $this->get_basename(),
            'version'      => (string) $res['new_version'],
            'url'          => isset( $res['url'] ) ? (string) $res['url'] : '',
            'package'      => isset( $res['package'] ) ? (string) $res['package'] : '',
            'icons'        => isset( $res['icons'] ) && is_array( $res['icons'] ) ? $res['icons'] : array(),
            'banners'      => isset( $res['banners'] ) && is_array( $res['banners'] ) ? $res['banners'] : array(),
            'tested'       => isset( $res['tested'] ) ? (string) $res['tested'] : '',
            'requires_php' => isset( $res['requires_php'] ) ? (string) $res['requires_php'] : '',
            'requires'     => isset( $res['requires'] ) ? (string) $res['requires'] : '',
        );

        if ( ! empty( $res['upgrade_notice'] ) ) {
            $offer['upgrade_notice'] = (string) $res['upgrade_notice'];
        }

        return $offer;
    }

    /**
     * Fallback update hook for WordPress < 5.8
     *
     * @param object $transient Update plugins transient object
     * @return object
     */
    public function filter_legacy_transient( $transient ) {
        if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
            return $transient;
        }

        $res = $this->check_for_updates( false );
        if ( ! is_array( $res ) || empty( $res['update_available'] ) || empty( $res['new_version'] ) ) {
            return $transient;
        }

        if ( ! version_compare( (string) $res['new_version'], $this->version, '>' ) ) {
            return $transient;
        }

        $item               = new stdClass();
        $item->slug         = self::SLUG;
        $item->plugin       = $this->get_basename();
        $item->new_version  = (string) $res['new_version'];
        $item->url          = isset( $res['url'] ) ? (string) $res['url'] : '';
        $item->package      = isset( $res['package'] ) ? (string) $res['package'] : '';
        $item->tested       = isset( $res['tested'] ) ? (string) $res['tested'] : '';
        $item->requires_php = isset( $res['requires_php'] ) ? (string) $res['requires_php'] : '';
        $item->requires     = isset( $res['requires'] ) ? (string) $res['requires'] : '';
        $item->icons        = isset( $res['icons'] ) ? (array) $res['icons'] : array();
        $item->banners      = isset( $res['banners'] ) ? (array) $res['banners'] : array();

        if ( ! empty( $res['upgrade_notice'] ) ) {
            $item->upgrade_notice = (string) $res['upgrade_notice'];
        }

        $transient->response[ $this->get_basename() ] = $item;
        return $transient;
    }

    /**
     * Populate WordPress plugin details modal via plugins_api
     *
     * @param false|object|array $result Existing result
     * @param string             $action Requested API action
     * @param object             $args   Request arguments
     * @return false|object|array
     */
    public function filter_plugins_api( $result, $action, $args ) {
        if ( 'plugin_information' !== $action || ! isset( $args->slug ) || self::SLUG !== $args->slug ) {
            return $result;
        }

        $info = $this->dispatch( 'updates_info', $this->build_payload() );
        if ( is_wp_error( $info ) || ! is_array( $info ) || empty( $info['success'] ) ) {
            return $result;
        }

        $obj               = new stdClass();
        $obj->name         = isset( $info['name'] ) ? (string) $info['name'] : self::PLUGIN_NAME;
        $obj->slug         = isset( $info['slug'] ) ? (string) $info['slug'] : self::SLUG;
        $obj->version      = isset( $info['version'] ) ? (string) $info['version'] : $this->version;
        $obj->author       = isset( $info['author'] ) ? (string) $info['author'] : 'آرین چقازردی | هکتورتیم';
        $obj->homepage     = isset( $info['homepage'] ) ? (string) $info['homepage'] : '';
        $obj->requires     = isset( $info['requires'] ) ? (string) $info['requires'] : '';
        $obj->tested       = isset( $info['tested'] ) ? (string) $info['tested'] : '';
        $obj->requires_php = isset( $info['requires_php'] ) ? (string) $info['requires_php'] : '';
        $obj->last_updated = isset( $info['last_updated'] ) ? (string) $info['last_updated'] : '';
        $obj->sections     = isset( $info['sections'] ) && is_array( $info['sections'] ) ? $info['sections'] : array();
        $obj->banners      = isset( $info['banners'] ) && is_array( $info['banners'] ) ? $info['banners'] : array();
        $obj->icons        = isset( $info['icons'] ) && is_array( $info['icons'] ) ? $info['icons'] : array();

        $cached = get_transient( self::CACHE_KEY );
        if ( is_array( $cached ) && ! empty( $cached['package'] ) ) {
            $obj->download_link = (string) $cached['package'];
        }

        return $obj;
    }

    /**
     * Allow WordPress auto-update strictly when server enables auto_update and allow_updates
     *
     * @param bool|null $update Current decision
     * @param object    $item   Plugin update item
     * @return bool|null
     */
    public function filter_auto_update( $update, $item ) {
        if ( is_object( $item ) && isset( $item->plugin ) && $item->plugin === $this->get_basename() ) {
            $state = $this->get_state();
            if ( ! empty( $state['auto_update'] ) && ! empty( $state['allow_updates'] ) ) {
                return true;
            }
        }
        return $update;
    }

    /**
     * Download ZIP via core download_url() and verify SHA-256 checksum before extraction
     *
     * @param bool|string|WP_Error $reply    Pre-download reply
     * @param string               $package  Package download URL
     * @param object               $upgrader WP_Upgrader instance
     * @return bool|string|WP_Error
     */
    public function verify_package_checksum( $reply, $package, $upgrader ) {
        if ( ! is_string( $package ) ) {
            return $reply;
        }
        if ( false === strpos( $package, '/licensio/v1/updates/download/' ) && false === strpos( $package, 'licensio%2Fv1%2Fupdates%2Fdownload%2F' ) ) {
            return $reply;
        }

        $cached = get_transient( self::CACHE_KEY );
        if ( ! is_array( $cached ) || empty( $cached['package'] ) || $cached['package'] !== $package || empty( $cached['sha256'] ) ) {
            return $reply;
        }

        if ( ! function_exists( 'download_url' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $tmp_file = download_url( $package, 120 );
        if ( is_wp_error( $tmp_file ) ) {
            return $tmp_file;
        }

        $expected_sha256 = strtolower( trim( (string) $cached['sha256'] ) );
        $actual_sha256   = strtolower( (string) hash_file( 'sha256', $tmp_file ) );

        if ( '' === $expected_sha256 || ! hash_equals( $expected_sha256, $actual_sha256 ) ) {
            @unlink( $tmp_file );
            return new WP_Error( 'licensio_checksum_mismatch', 'اعتبارسنجی امنیتی فایل آپدیت (SHA-256) ناموفق بود. نصب لغو شد.' );
        }

        return $tmp_file;
    }

    /**
     * Ensure extracted ZIP directory name matches "paymentio/"
     *
     * @param string       $source        Extracted folder path
     * @param string       $remote_source Temporary remote source dir
     * @param object       $upgrader      WP_Upgrader instance
     * @param array|string $hook_extra    Extra context
     * @return string
     */
    public function fix_source_folder( $source, $remote_source, $upgrader, $hook_extra = array() ) {
        if ( ! is_array( $hook_extra ) || empty( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== $this->get_basename() ) {
            return $source;
        }

        $desired_dir = dirname( $this->get_basename() );
        if ( '.' === $desired_dir || '' === $desired_dir ) {
            return $source;
        }

        $corrected = trailingslashit( $remote_source ) . $desired_dir . '/';
        if ( trailingslashit( $source ) === $corrected ) {
            return $source;
        }

        global $wp_filesystem;
        if ( $wp_filesystem && $wp_filesystem->move( $source, $corrected, true ) ) {
            return $corrected;
        }

        return $source;
    }

    /**
     * Clear update cache and send telemetry report after update completion
     *
     * @param object $upgrader WP_Upgrader instance
     * @param array  $options  Upgrader options
     */
    public function on_upgrade_complete( $upgrader, $options ) {
        if ( empty( $options['action'] ) || 'update' !== $options['action'] || empty( $options['type'] ) || 'plugin' !== $options['type'] ) {
            return;
        }

        $plugins = isset( $options['plugins'] ) && is_array( $options['plugins'] ) ? $options['plugins'] : array();
        if ( ! empty( $options['plugin'] ) ) {
            $plugins[] = $options['plugin'];
        }

        if ( ! in_array( $this->get_basename(), $plugins, true ) ) {
            return;
        }

        $cached     = get_transient( self::CACHE_KEY );
        $to_version = ( is_array( $cached ) && ! empty( $cached['new_version'] ) ) ? (string) $cached['new_version'] : $this->version;

        delete_transient( self::CACHE_KEY );

        $report = array(
            'slug'        => self::SLUG,
            'license_key' => $this->get_license_key(),
            'site_url'    => home_url(),
            'domain'      => $this->get_site_domain(),
            'to_version'  => $to_version,
            'status'      => 'success',
            'wp_version'  => get_bloginfo( 'version' ),
            'php_version' => PHP_VERSION,
            'error'       => '',
        );

        $this->dispatch( 'updates_report', $report );
    }

    /**
     * Add manual "بررسی آپدیت" action link in Plugins list
     *
     * @param array $links Existing links
     * @return array
     */
    public function add_action_links( $links ) {
        $check_url = wp_nonce_url(
            admin_url( 'admin-post.php?action=' . self::SLUG . '_licensio_check' ),
            self::SLUG . '_licensio_check'
        );
        $links[] = '<a href="' . esc_url( $check_url ) . '">بررسی آپدیت</a>';
        return $links;
    }

    /**
     * Handle manual update check action
     */
    public function handle_manual_check() {
        if ( ! current_user_can( 'update_plugins' ) ) {
            wp_die( 'عدم دسترسی.' );
        }
        check_admin_referer( self::SLUG . '_licensio_check' );

        delete_site_transient( 'update_plugins' );
        $res = $this->check_for_updates( true );

        $msg = 'up_to_date';
        if ( is_array( $res ) && ! empty( $res['update_available'] ) ) {
            $msg = ! empty( $res['allow_updates'] ) ? 'update_found' : 'update_locked';
        } elseif ( ! is_array( $res ) ) {
            $msg = 'error';
        }

        $from     = isset( $_GET['from'] ) ? sanitize_key( wp_unslash( $_GET['from'] ) ) : '';
        $redirect = ( 'settings' === $from ) ? admin_url( self::SETTINGS_URL ) : admin_url( 'plugins.php' );
        $redirect = remove_query_arg( array( self::SLUG . '_lic_notice', self::SLUG . '_upd_notice' ), $redirect );

        wp_safe_redirect( add_query_arg( array( self::SLUG . '_upd_notice' => $msg ), $redirect ) );
        exit;
    }

    /**
     * Handle saving and activating license key
     */
    public function handle_save_key() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'عدم دسترسی.' );
        }
        check_admin_referer( self::SLUG . '_licensio_save_key' );

        $key = isset( $_POST['licensio_license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['licensio_license_key'] ) ) : '';
        if ( '' === trim( $key ) ) {
            $this->deactivate();
            $notice = 'deactivated';
        } else {
            $res = $this->activate( $key );
            if ( is_wp_error( $res ) ) {
                $notice = 'error';
            } elseif ( ! empty( $res['activated'] ) || ! empty( $res['valid'] ) ) {
                $notice = 'activated';
            } else {
                $notice = 'invalid';
            }
        }

        $redirect = wp_get_referer() ? wp_get_referer() : admin_url( self::SETTINGS_URL );
        $redirect = remove_query_arg( array( self::SLUG . '_lic_notice', self::SLUG . '_upd_notice' ), $redirect );
        wp_safe_redirect( add_query_arg( array( self::SLUG . '_lic_notice' => $notice ), $redirect ) );
        exit;
    }

    /**
     * Handle explicit license disconnect and domain release
     */
    public function handle_deactivate() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'عدم دسترسی.' );
        }
        check_admin_referer( self::SLUG . '_licensio_deactivate' );

        $this->deactivate();

        $redirect = wp_get_referer() ? wp_get_referer() : admin_url( self::SETTINGS_URL );
        $redirect = remove_query_arg( array( self::SLUG . '_lic_notice', self::SLUG . '_upd_notice' ), $redirect );
        wp_safe_redirect( add_query_arg( array( self::SLUG . '_lic_notice' => 'deactivated' ), $redirect ) );
        exit;
    }

    /**
     * Resolve status/update feedback notice data from query string
     *
     * @return array|null Array with type and text, or null
     */
    private static function get_query_feedback() {
        if ( isset( $_GET[ self::SLUG . '_lic_notice' ] ) ) {
            $lic_type = sanitize_key( wp_unslash( $_GET[ self::SLUG . '_lic_notice' ] ) );
            $lic_map  = array(
                'activated'   => array( 'success', self::PLUGIN_NAME . ': کلید لایسنس با موفقیت ذخیره و فعال شد.' ),
                'deactivated' => array( 'info', self::PLUGIN_NAME . ': اتصال لایسنس قطع و این دامنه آزادسازی شد.' ),
                'invalid'     => array( 'warning', self::PLUGIN_NAME . ': کلید ذخیره شد اما سرور لایسنس آن را تایید نکرد. وضعیت را در باکس لایسنس بررسی کنید.' ),
                'error'       => array( 'error', self::PLUGIN_NAME . ': خطا در ارتباط با سرور لایسنس.' ),
                'saved'       => array( 'info', self::PLUGIN_NAME . ': تنظیمات لایسنس ذخیره شد.' ),
            );
            if ( isset( $lic_map[ $lic_type ] ) ) {
                return $lic_map[ $lic_type ];
            }
        }

        if ( isset( $_GET[ self::SLUG . '_upd_notice' ] ) ) {
            $upd_type = sanitize_key( wp_unslash( $_GET[ self::SLUG . '_upd_notice' ] ) );
            $upd_map  = array(
                'update_found'  => array( 'success', self::PLUGIN_NAME . ': نسخه جدید یافت شد و آماده آپدیت است.' ),
                'update_locked' => array( 'warning', self::PLUGIN_NAME . ': نسخه جدید منتشر شده است؛ برای دریافت آپدیت کلید لایسنس معتبر لازم است.' ),
                'up_to_date'    => array( 'info', self::PLUGIN_NAME . ': افزونه در آخرین نسخه قرار دارد.' ),
                'error'         => array( 'error', self::PLUGIN_NAME . ': خطا در ارتباط با سرور لایسنس و آپدیت.' ),
            );
            if ( isset( $upd_map[ $upd_type ] ) ) {
                return $upd_map[ $upd_type ];
            }
        }

        return null;
    }

    /**
     * Render compact admin notices on WordPress Admin screens
     */
    public function render_admin_notices() {
        if ( ! current_user_can( 'update_plugins' ) ) {
            return;
        }

        // Settings screen displays query feedback natively inside the license box
        $is_settings_page = isset( $_GET['page'] ) && 'paymentio-settings' === sanitize_key( wp_unslash( $_GET['page'] ) );
        if ( ! $is_settings_page ) {
            $feedback = self::get_query_feedback();
            if ( is_array( $feedback ) ) {
                echo '<div class="notice notice-' . esc_attr( $feedback[0] ) . ' is-dismissible"><p>' . esc_html( $feedback[1] ) . '</p></div>';
            }
        }

        $state = $this->get_state();
        if ( empty( $state ) || ! empty( $state['license_valid'] ) ) {
            return;
        }

        $action = isset( $state['action'] ) ? (string) $state['action'] : '';
        if ( 'lock' === $action || 'grace_warning' === $action ) {
            $class = 'lock' === $action ? 'error' : 'warning';
            $text  = 'lock' === $action
                ? 'لایسنس ' . self::PLUGIN_NAME . ' معتبر نیست یا منقضی شده است و این محصول در حالت قفل قرار دارد.'
                : 'لایسنس ' . self::PLUGIN_NAME . ' منقضی شده و در دوره تنفس موقت قرار دارد.';
            if ( 'public' === ( $state['sale_mode'] ?? 'private' ) && ! empty( $state['renew_url'] ) ) {
                $text .= ' <a href="' . esc_url( $state['renew_url'] ) . '" target="_blank" rel="noopener noreferrer">تمدید لایسنس</a>';
                echo '<div class="notice notice-' . esc_attr( $class ) . '"><p>' . wp_kses_post( $text ) . '</p></div>';
            } else {
                echo '<div class="notice notice-' . esc_attr( $class ) . '"><p>' . esc_html( $text ) . '</p></div>';
            }
        }
    }

    /**
     * Format ISO date cleanly for display without external dependencies
     *
     * @param mixed $raw Raw timestamp/date string
     * @return string
     */
    private static function format_grace_date( $raw ) {
        if ( empty( $raw ) ) {
            return '';
        }
        $ts = is_numeric( $raw ) ? (int) $raw : strtotime( (string) $raw );
        if ( ! $ts ) {
            return (string) $raw;
        }
        return date_i18n( 'Y-m-d H:i', $ts );
    }

    /**
     * Render native local inline SVG icons with Paymentio_Helper integration
     *
     * @param string $name Icon identifier
     * @param int    $size Pixel dimensions
     * @return string
     */
    private static function render_icon( $name, $size = 16 ) {
        if ( class_exists( 'Paymentio_Helper' ) && in_array( $name, array( 'shield', 'refresh', 'check', 'external', 'info', 'dismiss' ), true ) ) {
            $icon = Paymentio_Helper::icon( $name, $size );
            if ( '' !== $icon ) {
                return $icon;
            }
        }

        $s = (int) $size;
        switch ( $name ) {
            case 'key':
                return '<svg viewBox="0 0 24 24" width="' . $s . '" height="' . $s . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"></path></svg>';
            case 'unlock':
                return '<svg viewBox="0 0 24 24" width="' . $s . '" height="' . $s . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 9.9-1"></path></svg>';
            case 'shield':
                return '<svg viewBox="0 0 24 24" width="' . $s . '" height="' . $s . '" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><polyline points="9 12 11 14 15 10"></polyline></svg>';
            case 'refresh':
                return '<svg viewBox="0 0 24 24" width="' . $s . '" height="' . $s . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg>';
            case 'external':
                return '<svg viewBox="0 0 24 24" width="' . $s . '" height="' . $s . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>';
            default:
                return '';
        }
    }

    /**
     * Render reusable RTL license & auto-update settings card inside Paymentio Settings
     */
    public static function render_settings_box() {
        $inst = self::instance();
        if ( ! $inst ) {
            return;
        }

        $key        = $inst->get_license_key();
        $state      = $inst->get_state();
        $is_ok      = ! empty( $state['license_valid'] );
        $status     = isset( $state['license_status'] ) ? (string) $state['license_status'] : 'not_checked';
        $action     = isset( $state['action'] ) ? (string) $state['action'] : '';
        $mode       = isset( $state['enforcement_mode'] ) ? (string) $state['enforcement_mode'] : self::DEFAULT_MODE;
        $auto_upd   = ! empty( $state['auto_update'] );
        $sale_mode  = isset( $state['sale_mode'] ) ? (string) $state['sale_mode'] : 'private';
        $renew_url  = isset( $state['renew_url'] ) ? (string) $state['renew_url'] : '';
        $message    = isset( $state['license_message'] ) ? (string) $state['license_message'] : '';
        $grace_date = self::format_grace_date( isset( $state['grace_until'] ) ? $state['grace_until'] : '' );
        $can_manage = current_user_can( 'manage_options' );
        $can_check  = current_user_can( 'update_plugins' );
        $feedback   = self::get_query_feedback();

        $check_url = wp_nonce_url(
            admin_url( 'admin-post.php?action=' . self::SLUG . '_licensio_check&from=settings' ),
            self::SLUG . '_licensio_check'
        );

        $shield_icon  = self::render_icon( 'shield', 20 );
        $key_icon     = self::render_icon( 'key', 16 );
        $refresh_icon = self::render_icon( 'refresh', 16 );
        $unlock_icon  = self::render_icon( 'unlock', 16 );
        $ext_icon     = self::render_icon( 'external', 15 );
        ?>
        <style>
            #paymentio-licensio-box {
                margin-top: 24px;
                border-right: 4px solid <?php echo $is_ok ? '#10b981' : '#f59e0b'; ?>;
            }
            .pmt-lic-head {
                display: flex;
                justify-content: space-between;
                align-items: center;
                flex-wrap: wrap;
                gap: 12px;
                padding-bottom: 18px;
                margin-bottom: 18px;
                border-bottom: 1px solid var(--paymentio-slate-100, #f1f5f9);
            }
            .pmt-lic-title-group {
                display: flex;
                align-items: center;
                gap: 12px;
                min-width: 0;
            }
            .pmt-lic-icon {
                width: 44px;
                height: 44px;
                border-radius: 12px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
                background: <?php echo $is_ok ? '#ecfdf5' : '#fffbeb'; ?>;
                color: <?php echo $is_ok ? '#059669' : '#d97706'; ?>;
                border: 1px solid <?php echo $is_ok ? 'rgba(16, 185, 129, 0.25)' : 'rgba(245, 158, 11, 0.25)'; ?>;
            }
            .pmt-lic-title-text h4 {
                margin: 0 0 4px 0;
                font-size: 16px;
                font-weight: 800;
                color: var(--paymentio-slate-900, #0f172a);
            }
            .pmt-lic-title-text p {
                margin: 0;
                font-size: 12.5px;
                color: #64748b;
                line-height: 1.5;
            }
            .pmt-lic-pill {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 5px 12px;
                border-radius: 999px;
                font-size: 12px;
                font-weight: 700;
                white-space: nowrap;
                background: <?php echo $is_ok ? '#dcfce7' : '#fef3c7'; ?>;
                color: <?php echo $is_ok ? '#166534' : '#92400e'; ?>;
            }
            .pmt-lic-feedback {
                display: flex;
                align-items: center;
                gap: 8px;
                padding: 10px 14px;
                border-radius: 10px;
                margin-bottom: 16px;
                font-size: 13px;
                font-weight: 600;
                background: #f0f9ff;
                color: #0369a1;
                border: 1px solid #bae6fd;
            }
            .pmt-lic-feedback.is-success {
                background: #ecfdf5;
                color: #065f46;
                border-color: rgba(16, 185, 129, 0.35);
            }
            .pmt-lic-feedback.is-warning {
                background: #fffbeb;
                color: #92400e;
                border-color: #fde68a;
            }
            .pmt-lic-feedback.is-error {
                background: #fff1f2;
                color: #9f1239;
                border-color: #fecdd3;
            }
            .pmt-lic-controls {
                display: flex;
                align-items: center;
                flex-wrap: wrap;
                gap: 10px;
            }
            .pmt-lic-save-form {
                display: flex;
                align-items: center;
                flex-wrap: wrap;
                gap: 10px;
                flex: 1 1 420px;
                margin: 0;
            }
            .pmt-lic-key-input {
                flex: 1 1 250px;
                min-width: 220px;
                max-width: 420px;
                direction: ltr;
                text-align: left;
                font-family: 'Courier New', Courier, monospace !important;
                letter-spacing: 0.6px;
            }
            .pmt-lic-deact-form {
                margin: 0;
            }
            .pmt-lic-btn-danger-soft {
                background: #fff1f2;
                color: #be123c;
                border: 1px solid #fecdd3;
            }
            .pmt-lic-btn-danger-soft:hover {
                background: #ffe4e6;
                color: #9f1239;
                border-color: #fda4af;
            }
            .pmt-lic-meta {
                display: flex;
                flex-wrap: wrap;
                gap: 8px;
                margin-top: 16px;
                padding-top: 14px;
                border-top: 1px solid var(--paymentio-slate-100, #f1f5f9);
                font-size: 12px;
                color: var(--paymentio-slate-600, #475569);
            }
            .pmt-lic-chip {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 5px 10px;
                border-radius: 8px;
                background: var(--paymentio-slate-50, #f8fafc);
                border: 1px solid var(--paymentio-slate-200, #e2e8f0);
            }
            .pmt-lic-chip code {
                background: transparent;
                padding: 0;
                font-size: 11.5px;
                color: var(--paymentio-slate-900, #0f172a);
                font-weight: 700;
                direction: ltr;
                unicode-bidi: embed;
            }
            .pmt-lic-chip.is-auto {
                background: #ecfdf5;
                border-color: #a7f3d0;
                color: #065f46;
                font-weight: 700;
            }
            .pmt-lic-msg {
                margin: 12px 0 0 0;
                padding: 10px 14px;
                border-radius: 8px;
                font-size: 12.5px;
                background: <?php echo $is_ok ? '#f8fafc' : '#fffbeb'; ?>;
                border: 1px solid <?php echo $is_ok ? '#e2e8f0' : '#fde68a'; ?>;
                color: <?php echo $is_ok ? '#475569' : '#92400e'; ?>;
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 8px;
            }
            @media (max-width: 782px) {
                .pmt-lic-controls,
                .pmt-lic-save-form,
                .pmt-lic-deact-form {
                    flex-direction: column;
                    align-items: stretch;
                    width: 100%;
                }
                .pmt-lic-key-input,
                .pmt-lic-controls .paymentio-btn {
                    width: 100% !important;
                    max-width: 100% !important;
                }
            }
        </style>

        <section class="paymentio-card" id="paymentio-licensio-box" dir="rtl">
            <div class="pmt-lic-head">
                <div class="pmt-lic-title-group">
                    <span class="pmt-lic-icon">
                        <?php echo $shield_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </span>
                    <div class="pmt-lic-title-text">
                        <h4>لایسنس و دریافت آپدیت خودکار <?php echo esc_html( self::PLUGIN_NAME ); ?> (لایسنسیو)</h4>
                        <p>اتصال امن به سامانه لایسنسیو برای بررسی و نصب نسخه های جدید افزونه با تایید امضای SHA-256</p>
                    </div>
                </div>
                <span class="pmt-lic-pill">
                    <?php echo $is_ok ? 'فعال و متصل' : esc_html( 'وضعیت: ' . $status ); ?>
                </span>
            </div>

            <?php if ( is_array( $feedback ) ) : ?>
                <div class="pmt-lic-feedback is-<?php echo esc_attr( $feedback[0] ); ?>">
                    <span><?php echo esc_html( $feedback[1] ); ?></span>
                </div>
            <?php endif; ?>

            <div class="pmt-lic-controls">
                <?php if ( $can_manage ) : ?>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pmt-lic-save-form">
                        <input type="hidden" name="action" value="<?php echo esc_attr( self::SLUG . '_licensio_save_key' ); ?>" />
                        <?php wp_nonce_field( self::SLUG . '_licensio_save_key' ); ?>
                        <input type="text" name="licensio_license_key" value="<?php echo esc_attr( $key ); ?>" placeholder="SOURCIO-XXXX-XXXX-XXXX-XXXX" dir="ltr" class="paymentio-input pmt-lic-key-input" autocomplete="off" />
                        <button type="submit" class="paymentio-btn paymentio-btn-primary">
                            <?php echo $key_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <span>فعال سازی / ذخیره</span>
                        </button>
                    </form>

                    <?php if ( '' !== $key ) : ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pmt-lic-deact-form">
                            <input type="hidden" name="action" value="<?php echo esc_attr( self::SLUG . '_licensio_deactivate' ); ?>" />
                            <?php wp_nonce_field( self::SLUG . '_licensio_deactivate' ); ?>
                            <button type="submit" class="paymentio-btn pmt-lic-btn-danger-soft" onclick="return confirm('آیا از قطع اتصال لایسنس و آزادسازی این دامنه اطمینان دارید؟');">
                                <?php echo $unlock_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <span>قطع اتصال / آزادسازی</span>
                            </button>
                        </form>
                    <?php endif; ?>
                <?php else : ?>
                    <span style="font-size: 13px; color: #64748b;">مدیریت کلید لایسنس تنها در دسترس مدیر کل سایت است.</span>
                <?php endif; ?>

                <?php if ( $can_check ) : ?>
                    <a href="<?php echo esc_url( $check_url ); ?>" class="paymentio-btn paymentio-btn-outline">
                        <?php echo $refresh_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <span>بررسی دستی آپدیت</span>
                    </a>
                <?php endif; ?>

                <?php if ( 'public' === $sale_mode && '' !== $renew_url ) : ?>
                    <a href="<?php echo esc_url( $renew_url ); ?>" target="_blank" rel="noopener noreferrer" class="paymentio-btn paymentio-btn-outline">
                        <?php echo $ext_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <span><?php echo $is_ok ? 'تمدید لایسنس' : 'خرید / تمدید لایسنس'; ?></span>
                    </a>
                <?php endif; ?>
            </div>

            <div class="pmt-lic-meta">
                <span class="pmt-lic-chip">
                    <span>رفتار انقضا (enforcement_mode):</span>
                    <code><?php echo esc_html( $mode ); ?></code>
                </span>
                <span class="pmt-lic-chip">
                    <span>وضعیت لایسنس (license_status):</span>
                    <code><?php echo esc_html( $status ); ?></code>
                </span>
                <?php if ( '' !== $action ) : ?>
                    <span class="pmt-lic-chip">
                        <span>سیاست فعلی:</span>
                        <code><?php echo esc_html( $action ); ?></code>
                    </span>
                <?php endif; ?>
                <?php if ( '' !== $grace_date ) : ?>
                    <span class="pmt-lic-chip">
                        <span>مهلت دوره تنفس:</span>
                        <code dir="ltr"><?php echo esc_html( $grace_date ); ?></code>
                    </span>
                <?php endif; ?>
                <?php if ( $auto_upd ) : ?>
                    <span class="pmt-lic-chip is-auto">آپدیت خودکار فعال</span>
                <?php else : ?>
                    <span class="pmt-lic-chip">آپدیت خودکار: غیرفعال</span>
                <?php endif; ?>
            </div>

            <?php if ( '' !== $message ) : ?>
                <div class="pmt-lic-msg">
                    <span><?php echo esc_html( $message ); ?></span>
                    <?php if ( ! $is_ok && 'public' === $sale_mode && '' !== $renew_url ) : ?>
                        <a href="<?php echo esc_url( $renew_url ); ?>" target="_blank" rel="noopener noreferrer" class="paymentio-link">خرید یا تمدید لایسنس</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php
    }
}

endif;
