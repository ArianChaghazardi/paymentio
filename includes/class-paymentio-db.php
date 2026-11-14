<?php
/**
 * Paymentio Database and Transactions Manager
 *
 * @package Paymentio
 * @author Arian Chaghazardi
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Paymentio_DB {

    /**
     * Get table name with WordPress prefix
     *
     * @return string
     */
    public static function table_name() {
        global $wpdb;
        return $wpdb->prefix . 'paymentio_transactions';
    }

    /**
     * Get receipts table name with WordPress prefix
     *
     * @return string
     */
    public static function receipts_table_name() {
        global $wpdb;
        return $wpdb->prefix . 'paymentio_receipts';
    }

    /**
     * Create or update database tables
     */
    public static function create_tables() {
        global $wpdb;

        $table_name      = self::table_name();
        $receipts_table  = self::receipts_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql_tx = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            gateway varchar(50) NOT NULL DEFAULT '',
            gateway_title varchar(100) NOT NULL DEFAULT '',
            transaction_id varchar(191) NOT NULL DEFAULT '',
            reference_id varchar(191) NOT NULL DEFAULT '',
            amount decimal(15,2) NOT NULL DEFAULT 0.00,
            currency varchar(10) NOT NULL DEFAULT 'IRT',
            status varchar(30) NOT NULL DEFAULT 'pending',
            card_number varchar(50) NOT NULL DEFAULT '',
            customer_name varchar(191) NOT NULL DEFAULT '',
            customer_mobile varchar(50) NOT NULL DEFAULT '',
            customer_email varchar(191) NOT NULL DEFAULT '',
            customer_ip varchar(50) NOT NULL DEFAULT '',
            message text NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY order_id (order_id),
            KEY transaction_id (transaction_id),
            KEY reference_id (reference_id),
            KEY status (status),
            KEY created_at (created_at)
        ) $charset_collate;";

        $sql_receipts = "CREATE TABLE IF NOT EXISTS $receipts_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            amount decimal(15,2) NOT NULL DEFAULT 0.00,
            currency varchar(10) NOT NULL DEFAULT 'IRT',
            card_number varchar(50) NOT NULL DEFAULT '',
            card_holder varchar(191) NOT NULL DEFAULT '',
            bank_name varchar(100) NOT NULL DEFAULT '',
            payer_card varchar(50) NOT NULL DEFAULT '',
            tracking_code varchar(191) NOT NULL DEFAULT '',
            receipt_url text NOT NULL,
            receipt_path text NOT NULL,
            receipt_filename varchar(255) NOT NULL DEFAULT '',
            receipt_filesize int(11) NOT NULL DEFAULT 0,
            customer_name varchar(191) NOT NULL DEFAULT '',
            customer_mobile varchar(50) NOT NULL DEFAULT '',
            customer_email varchar(191) NOT NULL DEFAULT '',
            customer_note text NULL,
            status varchar(30) NOT NULL DEFAULT 'pending',
            rejection_reason text NULL,
            reviewed_by bigint(20) unsigned NOT NULL DEFAULT 0,
            reviewed_at datetime NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY order_id (order_id),
            KEY status (status),
            KEY tracking_code (tracking_code),
            KEY created_at (created_at)
        ) $charset_collate;";

        $wpdb->query( $sql_tx );
        $wpdb->query( $sql_receipts );
    }

    /**
     * Insert a new transaction record
     *
     * @param array $data
     * @return int|false
     */
    public static function insert( $data ) {
        global $wpdb;

        $defaults = array(
            'order_id'        => 0,
            'gateway'         => '',
            'gateway_title'   => '',
            'transaction_id'  => '',
            'reference_id'    => '',
            'amount'          => 0,
            'currency'        => 'IRT',
            'status'          => 'pending',
            'card_number'     => '',
            'customer_name'   => '',
            'customer_mobile' => '',
            'customer_email'  => '',
            'customer_ip'     => '',
            'message'         => '',
            'created_at'      => current_time( 'mysql' ),
            'updated_at'      => current_time( 'mysql' ),
        );

        $record = wp_parse_args( $data, $defaults );

        $result = $wpdb->insert( self::table_name(), $record );

        if ( false === $result ) {
            return false;
        }

        return $wpdb->insert_id;
    }

    /**
     * Update an existing transaction record by ID or transaction_id
     *
     * @param int|string $identifier ID (int) or transaction_id (string)
     * @param array $data
     * @return bool
     */
    public static function update( $identifier, $data ) {
        global $wpdb;

        $data['updated_at'] = current_time( 'mysql' );

        if ( is_numeric( $identifier ) ) {
            $where = array( 'id' => absint( $identifier ) );
        } else {
            $where = array( 'transaction_id' => sanitize_text_field( $identifier ) );
        }

        $result = $wpdb->update( self::table_name(), $data, $where );

        return false !== $result;
    }

    /**
     * Get transaction by transaction_id
     *
     * @param string $transaction_id
     * @return object|null
     */
    public static function get_by_transaction_id( $transaction_id ) {
        global $wpdb;
        $table = self::table_name();
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE transaction_id = %s ORDER BY id DESC LIMIT 1", $transaction_id ) );
    }

    /**
     * Get transaction by order_id
     *
     * @param int $order_id
     * @return object|null
     */
    public static function get_by_order_id( $order_id ) {
        global $wpdb;
        $table = self::table_name();
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE order_id = %d ORDER BY id DESC LIMIT 1", $order_id ) );
    }

    /**
     * Get transactions list with filters and pagination
     *
     * @param array $args
     * @return array
     */
    public static function get_transactions( $args = array() ) {
        global $wpdb;

        $defaults = array(
            'limit'   => 20,
            'offset'  => 0,
            'orderby' => 'id',
            'order'   => 'DESC',
            'status'  => '',
            'gateway' => '',
            'search'  => '',
        );

        $params = wp_parse_args( $args, $defaults );
        $table  = self::table_name();
        $where  = array( '1=1' );
        $values = array();

        if ( ! empty( $params['status'] ) ) {
            $where[]  = 'status = %s';
            $values[] = sanitize_text_field( $params['status'] );
        }

        if ( ! empty( $params['gateway'] ) ) {
            $where[]  = 'gateway = %s';
            $values[] = sanitize_text_field( $params['gateway'] );
        }

        if ( ! empty( $params['search'] ) ) {
            $search_like = '%' . $wpdb->esc_like( sanitize_text_field( $params['search'] ) ) . '%';
            $where[]     = '(order_id LIKE %s OR transaction_id LIKE %s OR reference_id LIKE %s OR customer_name LIKE %s OR customer_mobile LIKE %s)';
            $values[]    = $search_like;
            $values[]    = $search_like;
            $values[]    = $search_like;
            $values[]    = $search_like;
            $values[]    = $search_like;
        }

        $where_clause = implode( ' AND ', $where );
        $orderby      = in_array( strtolower( $params['orderby'] ), array( 'id', 'amount', 'created_at', 'status' ), true ) ? $params['orderby'] : 'id';
        $order        = strtoupper( $params['order'] ) === 'ASC' ? 'ASC' : 'DESC';
        $limit        = absint( $params['limit'] );
        $offset       = absint( $params['offset'] );

        $query = "SELECT * FROM $table WHERE $where_clause ORDER BY $orderby $order LIMIT $limit OFFSET $offset";

        if ( ! empty( $values ) ) {
            $query = $wpdb->prepare( $query, $values );
        }

        $items = $wpdb->get_results( $query );

        // Count total
        $count_query = "SELECT COUNT(*) FROM $table WHERE $where_clause";
        if ( ! empty( $values ) ) {
            $count_query = $wpdb->prepare( $count_query, $values );
        }
        $total = (int) $wpdb->get_var( $count_query );

        return array(
            'items' => $items,
            'total' => $total,
        );
    }

    /**
     * Get dashboard summary statistics
     *
     * @return array
     */
    public static function get_stats() {
        global $wpdb;
        $table = self::table_name();

        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) ) !== $table ) {
            return array(
                'total_count'    => 0,
                'success_count'  => 0,
                'failed_count'   => 0,
                'total_amount'   => 0,
            );
        }

        $success_data = $wpdb->get_row( "SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total_amount FROM $table WHERE status = 'completed'" );
        $failed_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE status IN ('failed', 'cancelled')" );
        $total_count  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" );

        return array(
            'total_count'   => $total_count,
            'success_count' => (int) ( $success_data->count ?? 0 ),
            'failed_count'  => $failed_count,
            'total_amount'  => (float) ( $success_data->total_amount ?? 0 ),
        );
    }

    /**
     * Insert a new card-to-card receipt record
     *
     * @param array $data
     * @return int|false
     */
    public static function insert_receipt( $data ) {
        global $wpdb;

        $defaults = array(
            'order_id'         => 0,
            'amount'           => 0,
            'currency'         => 'IRT',
            'card_number'      => '',
            'card_holder'      => '',
            'bank_name'        => '',
            'payer_card'       => '',
            'tracking_code'    => '',
            'receipt_url'      => '',
            'receipt_path'     => '',
            'receipt_filename' => '',
            'receipt_filesize' => 0,
            'customer_name'    => '',
            'customer_mobile'  => '',
            'customer_email'   => '',
            'customer_note'    => '',
            'status'           => 'pending',
            'rejection_reason' => '',
            'reviewed_by'      => 0,
            'reviewed_at'      => null,
            'created_at'       => current_time( 'mysql' ),
            'updated_at'       => current_time( 'mysql' ),
        );

        $record = wp_parse_args( $data, $defaults );
        $result = $wpdb->insert( self::receipts_table_name(), $record );

        if ( false === $result ) {
            return false;
        }

        return $wpdb->insert_id;
    }

    /**
     * Update an existing receipt record
     *
     * @param int $id
     * @param array $data
     * @return bool
     */
    public static function update_receipt( $id, $data ) {
        global $wpdb;

        $data['updated_at'] = current_time( 'mysql' );
        $where              = array( 'id' => absint( $id ) );
        $result             = $wpdb->update( self::receipts_table_name(), $data, $where );

        return false !== $result;
    }

    /**
     * Get receipt record by ID
     *
     * @param int $id
     * @return object|null
     */
    public static function get_receipt( $id ) {
        global $wpdb;
        $table = self::receipts_table_name();
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d LIMIT 1", absint( $id ) ) );
    }

    /**
     * Get receipt record by Order ID
     *
     * @param int $order_id
     * @return object|null
     */
    public static function get_receipt_by_order( $order_id ) {
        global $wpdb;
        $table = self::receipts_table_name();
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE order_id = %d ORDER BY id DESC LIMIT 1", absint( $order_id ) ) );
    }

    /**
     * Get count of pending receipts
     *
     * @return int
     */
    public static function get_pending_receipts_count() {
        global $wpdb;
        $table = self::receipts_table_name();

        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) ) !== $table ) {
            return 0;
        }

        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE status = 'pending'" );
    }

    /**
     * Get receipts summary statistics
     *
     * @return array
     */
    public static function get_receipts_stats() {
        global $wpdb;
        $table = self::receipts_table_name();

        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) ) !== $table ) {
            return array(
                'total_count'    => 0,
                'pending_count'  => 0,
                'approved_count' => 0,
                'rejected_count' => 0,
                'total_amount'   => 0,
            );
        }

        $pending_count  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE status = 'pending'" );
        $approved_data  = $wpdb->get_row( "SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total_amount FROM $table WHERE status = 'approved'" );
        $rejected_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE status = 'rejected'" );
        $total_count    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" );

        return array(
            'total_count'    => $total_count,
            'pending_count'  => $pending_count,
            'approved_count' => (int) ( $approved_data->count ?? 0 ),
            'rejected_count' => $rejected_count,
            'total_amount'   => (float) ( $approved_data->total_amount ?? 0 ),
        );
    }

    /**
     * Get receipts list with filters and pagination
     *
     * @param array $args
     * @return array
     */
    public static function get_receipts( $args = array() ) {
        global $wpdb;

        $defaults = array(
            'limit'   => 20,
            'offset'  => 0,
            'orderby' => 'id',
            'order'   => 'DESC',
            'status'  => '',
            'search'  => '',
        );

        $params = wp_parse_args( $args, $defaults );
        $table  = self::receipts_table_name();
        $where  = array( '1=1' );
        $values = array();

        if ( ! empty( $params['status'] ) ) {
            $where[]  = 'status = %s';
            $values[] = sanitize_text_field( $params['status'] );
        }

        if ( ! empty( $params['search'] ) ) {
            $search_like = '%' . $wpdb->esc_like( sanitize_text_field( $params['search'] ) ) . '%';
            $where[]     = '(order_id LIKE %s OR tracking_code LIKE %s OR payer_card LIKE %s OR card_number LIKE %s OR customer_name LIKE %s OR customer_mobile LIKE %s)';
            $values[]    = $search_like;
            $values[]    = $search_like;
            $values[]    = $search_like;
            $values[]    = $search_like;
            $values[]    = $search_like;
            $values[]    = $search_like;
        }

        $where_clause = implode( ' AND ', $where );
        $orderby      = in_array( strtolower( $params['orderby'] ), array( 'id', 'amount', 'created_at', 'status' ), true ) ? $params['orderby'] : 'id';
        $order        = strtoupper( $params['order'] ) === 'ASC' ? 'ASC' : 'DESC';
        $limit        = absint( $params['limit'] );
        $offset       = absint( $params['offset'] );

        $query = "SELECT * FROM $table WHERE $where_clause ORDER BY $orderby $order LIMIT $limit OFFSET $offset";

        if ( ! empty( $values ) ) {
            $query = $wpdb->prepare( $query, $values );
        }

        $items = $wpdb->get_results( $query );

        $count_query = "SELECT COUNT(*) FROM $table WHERE $where_clause";
        if ( ! empty( $values ) ) {
            $count_query = $wpdb->prepare( $count_query, $values );
        }
        $total = (int) $wpdb->get_var( $count_query );

        return array(
            'items' => $items,
            'total' => $total,
        );
    }

    /**
     * Approve a card-to-card receipt and complete order
     *
     * @param int $receipt_id
     * @param int $admin_user_id
     * @return true|WP_Error
     */
    public static function approve_receipt( $receipt_id, $admin_user_id = 0 ) {
        $receipt = self::get_receipt( $receipt_id );
        if ( ! $receipt ) {
            return new WP_Error( 'not_found', 'رسید مورد نظر یافت نشد.' );
        }

        $order = wc_get_order( $receipt->order_id );
        if ( ! $order ) {
            return new WP_Error( 'order_not_found', 'سفارش مربوط به این رسید یافت نشد.' );
        }

        $admin_user = $admin_user_id ? get_userdata( $admin_user_id ) : wp_get_current_user();
        $admin_name = $admin_user && ! empty( $admin_user->display_name ) ? $admin_user->display_name : 'مدیر سایت';

        // 1. Update receipt record
        self::update_receipt( $receipt_id, array(
            'status'           => 'approved',
            'rejection_reason' => '',
            'reviewed_by'      => $admin_user_id ?: get_current_user_id(),
            'reviewed_at'      => current_time( 'mysql' ),
        ) );

        // 2. Mark order payment complete in WooCommerce
        $tracking_code = ! empty( $receipt->tracking_code ) ? $receipt->tracking_code : ( 'CARD-' . $receipt->order_id );

        $note = sprintf(
            'رسید پرداخت کارت به کارت توسط %s تایید شد. مبلغ: %s | کد پیگیری: %s | کارت مبدا: %s',
            $admin_name,
            Paymentio_Helper::format_price( $receipt->amount, $receipt->currency ),
            $receipt->tracking_code ?: 'ثبت نشده',
            $receipt->payer_card ?: 'ثبت نشده'
        );
        $order->add_order_note( $note );

        // Get gateway success status setting
        $card_settings  = get_option( 'woocommerce_paymentio_card_settings', array() );
        $success_status = $card_settings['success_status'] ?? 'processing';

        // Trigger payment_complete to deliver downloads and reduce stock
        $order->payment_complete( $tracking_code );

        if ( ! empty( $success_status ) && 'processing' !== $success_status ) {
            $order->update_status( $success_status, 'تغییر وضعیت توسط تایید پرداخت پیمنتیو' );
        }

        // Save order metadata
        $order->update_meta_data( '_paymentio_receipt_status', 'approved' );
        $order->update_meta_data( '_paymentio_receipt_approved_by', $admin_name );
        $order->update_meta_data( '_paymentio_receipt_approved_at', current_time( 'mysql' ) );
        $order->save();

        // 3. Update transaction record in paymentio_transactions
        $tx = self::get_by_order_id( $receipt->order_id );
        if ( $tx ) {
            self::update( $tx->id, array(
                'status'       => 'completed',
                'reference_id' => $tracking_code,
                'card_number'  => $receipt->payer_card ?: $receipt->card_number,
                'message'      => 'رسید کارت به کارت با موفقیت تایید شد.',
            ) );
        }

        return true;
    }

    /**
     * Reject a card-to-card receipt
     *
     * @param int $receipt_id
     * @param string $reason
     * @param int $admin_user_id
     * @return true|WP_Error
     */
    public static function reject_receipt( $receipt_id, $reason = '', $admin_user_id = 0 ) {
        $receipt = self::get_receipt( $receipt_id );
        if ( ! $receipt ) {
            return new WP_Error( 'not_found', 'رسید مورد نظر یافت نشد.' );
        }

        $order = wc_get_order( $receipt->order_id );
        if ( ! $order ) {
            return new WP_Error( 'order_not_found', 'سفارش مربوط به این رسید یافت نشد.' );
        }

        $admin_user  = $admin_user_id ? get_userdata( $admin_user_id ) : wp_get_current_user();
        $admin_name  = $admin_user && ! empty( $admin_user->display_name ) ? $admin_user->display_name : 'مدیر سایت';
        $reason_text = ! empty( $reason ) ? sanitize_text_field( $reason ) : 'عدم تطابق اطلاعات یا ناخوانا بودن رسید';

        // 1. Update receipt record
        self::update_receipt( $receipt_id, array(
            'status'           => 'rejected',
            'rejection_reason' => $reason_text,
            'reviewed_by'      => $admin_user_id ?: get_current_user_id(),
            'reviewed_at'      => current_time( 'mysql' ),
        ) );

        // 2. Add order note and update status
        $note = sprintf(
            'رسید پرداخت کارت به کارت توسط %s رد شد. دلیل: %s',
            $admin_name,
            $reason_text
        );
        $order->add_order_note( $note );
        $order->update_status( 'on-hold', 'رسید پرداخت کارت به کارت تایید نشد: ' . $reason_text );

        // Save order metadata
        $order->update_meta_data( '_paymentio_receipt_status', 'rejected' );
        $order->update_meta_data( '_paymentio_rejection_reason', $reason_text );
        $order->update_meta_data( '_paymentio_receipt_rejected_by', $admin_name );
        $order->update_meta_data( '_paymentio_receipt_rejected_at', current_time( 'mysql' ) );
        $order->save();

        // 3. Update transaction record
        $tx = self::get_by_order_id( $receipt->order_id );
        if ( $tx ) {
            self::update( $tx->id, array(
                'status'  => 'failed',
                'message' => 'رسید کارت به کارت رد شد: ' . $reason_text,
            ) );
        }

        return true;
    }

    /**
     * Get aggregated statistics, chart trend and breakdown for WordPress Dashboard Widget
     *
     * @return array
     */
    public static function get_dashboard_widget_data() {
        global $wpdb;
        $table          = self::table_name();
        $receipts_table = self::receipts_table_name();

        $default_result = array(
            'today'               => array(
                'total_amount'  => 0.0,
                'success_count' => 0,
                'failed_count'  => 0,
                'total_count'   => 0,
            ),
            'all_time'            => array(
                'total_amount'  => 0.0,
                'success_count' => 0,
                'failed_count'  => 0,
                'total_count'   => 0,
                'success_rate'  => 0,
            ),
            'pending_receipts'    => 0,
            'receipts_stats'      => array(
                'total_count'    => 0,
                'pending_count'  => 0,
                'approved_count' => 0,
                'rejected_count' => 0,
                'total_amount'   => 0.0,
            ),
            'chart_7_days'        => array(),
            'chart_max_amount'    => 0.0,
            'week_total_amount'   => 0.0,
            'week_success_count'  => 0,
            'gateways_breakdown'  => array(),
            'online_vs_card'      => array(
                'online_count'  => 0,
                'online_amount' => 0.0,
                'card_count'    => 0,
                'card_amount'   => 0.0,
                'online_pct'    => 0,
                'card_pct'      => 0,
            ),
            'recent_transactions' => array(),
        );

        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) ) !== $table ) {
            return $default_result;
        }

        // 1. All-time stats
        $all_success = $wpdb->get_row( "SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total_amount FROM {$table} WHERE status = 'completed'" );
        $all_failed  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status IN ('failed', 'cancelled')" );
        $all_total   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
        $success_cnt = (int) ( $all_success->count ?? 0 );
        $success_amt = (float) ( $all_success->total_amount ?? 0 );
        $rate_denom  = $success_cnt + $all_failed;
        $success_rate = ( $rate_denom > 0 ) ? round( ( $success_cnt / $rate_denom ) * 100 ) : 0;

        $all_time = array(
            'total_amount'  => $success_amt,
            'success_count' => $success_cnt,
            'failed_count'  => $all_failed,
            'total_count'   => $all_total,
            'success_rate'  => $success_rate,
        );

        // 2. Today stats
        $today_date = current_time( 'Y-m-d' );
        $today_success = $wpdb->get_row( $wpdb->prepare(
            "SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total_amount FROM {$table} WHERE status = 'completed' AND DATE(created_at) = %s",
            $today_date
        ) );
        $today_failed = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE status IN ('failed', 'cancelled') AND DATE(created_at) = %s",
            $today_date
        ) );
        $today_total = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE DATE(created_at) = %s",
            $today_date
        ) );

        $today = array(
            'total_amount'  => (float) ( $today_success->total_amount ?? 0 ),
            'success_count' => (int) ( $today_success->count ?? 0 ),
            'failed_count'  => $today_failed,
            'total_count'   => $today_total,
        );

        // 3. Receipts stats
        $pending_receipts = self::get_pending_receipts_count();
        $receipts_stats   = self::get_receipts_stats();

        // 4. Last 7 Days trend
        $days_map = array();
        $persian_day_names = array(
            0 => 'یکشنبه',
            1 => 'دوشنبه',
            2 => 'سه شنبه',
            3 => 'چهارشنبه',
            4 => 'پنجشنبه',
            5 => 'جمعه',
            6 => 'شنبه',
        );

        $start_timestamp = strtotime( '-6 days', strtotime( $today_date ) );
        for ( $i = 0; $i < 7; $i++ ) {
            $ts = strtotime( "+{$i} days", $start_timestamp );
            $d_str = date( 'Y-m-d', $ts );
            $w = (int) date( 'w', $ts );
            $days_map[ $d_str ] = array(
                'date'           => $d_str,
                'day_name'       => $persian_day_names[ $w ] ?? '',
                'short_date'     => date( 'm/d', $ts ),
                'is_today'       => ( $d_str === $today_date ),
                'success_amount' => 0.0,
                'success_count'  => 0,
                'total_count'    => 0,
            );
        }

        $min_date = date( 'Y-m-d', $start_timestamp );
        $trend_rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT 
                DATE(created_at) as tx_date,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as success_count,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) as success_amount,
                COUNT(*) as total_count
            FROM {$table}
            WHERE DATE(created_at) >= %s
            GROUP BY DATE(created_at)",
            $min_date
        ), ARRAY_A );

        $chart_max_amount   = 0.0;
        $week_total_amount  = 0.0;
        $week_success_count = 0;
        if ( ! empty( $trend_rows ) ) {
            foreach ( $trend_rows as $row ) {
                $d = $row['tx_date'];
                if ( isset( $days_map[ $d ] ) ) {
                    $amt   = (float) $row['success_amount'];
                    $s_cnt = (int) $row['success_count'];
                    $days_map[ $d ]['success_amount'] = $amt;
                    $days_map[ $d ]['success_count']  = $s_cnt;
                    $days_map[ $d ]['total_count']    = (int) $row['total_count'];
                    $week_total_amount  += $amt;
                    $week_success_count += $s_cnt;
                    if ( $amt > $chart_max_amount ) {
                        $chart_max_amount = $amt;
                    }
                }
            }
        }

        // 5. Gateways breakdown & Online vs Card
        $gateway_titles = array(
            'zarinpal' => 'زرین پال',
            'zibal'    => 'زیبال',
            'payping'  => 'پی پینگ',
            'card'     => 'کارت به کارت',
        );

        $active_sub_gateways = class_exists( 'Paymentio' ) ? Paymentio::instance()->get_active_sub_gateways() : array();
        $card_settings       = get_option( 'woocommerce_paymentio_card_settings', array() );
        $card_enabled        = isset( $card_settings['enabled'] ) && 'yes' === $card_settings['enabled'];

        $gw_stats_rows = $wpdb->get_results(
            "SELECT 
                gateway,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as success_count,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) as success_amount,
                COUNT(*) as total_count
            FROM {$table}
            GROUP BY gateway",
            ARRAY_A
        );

        $gw_stats_indexed = array();
        if ( ! empty( $gw_stats_rows ) ) {
            foreach ( $gw_stats_rows as $gw_row ) {
                $gw_stats_indexed[ $gw_row['gateway'] ] = $gw_row;
            }
        }

        $gateways_breakdown = array();
        $total_success_all_gateways = 0;
        $online_count  = 0;
        $online_amount = 0.0;
        $card_count    = 0;
        $card_amount   = 0.0;

        foreach ( $gateway_titles as $gw_key => $gw_name ) {
            $is_active = false;
            if ( 'card' === $gw_key ) {
                $is_active = $card_enabled;
            } else {
                $is_active = isset( $active_sub_gateways[ $gw_key ] );
            }

            $cnt = isset( $gw_stats_indexed[ $gw_key ] ) ? (int) $gw_stats_indexed[ $gw_key ]['success_count'] : 0;
            $amt = isset( $gw_stats_indexed[ $gw_key ] ) ? (float) $gw_stats_indexed[ $gw_key ]['success_amount'] : 0;
            $tot = isset( $gw_stats_indexed[ $gw_key ] ) ? (int) $gw_stats_indexed[ $gw_key ]['total_count'] : 0;

            $total_success_all_gateways += $cnt;

            if ( 'card' === $gw_key ) {
                $card_count  += $tot;
                $card_amount += $amt;
            } else {
                $online_count  += $tot;
                $online_amount += $amt;
            }

            $gateways_breakdown[ $gw_key ] = array(
                'key'            => $gw_key,
                'title'          => $gw_name,
                'is_active'      => $is_active,
                'success_count'  => $cnt,
                'total_count'    => $tot,
                'success_amount' => $amt,
                'share_percent'  => 0,
            );
        }

        if ( $total_success_all_gateways > 0 ) {
            foreach ( $gateways_breakdown as $gw_key => &$gw_item ) {
                $gw_item['share_percent'] = round( ( $gw_item['success_count'] / $total_success_all_gateways ) * 100, 1 );
            }
            unset( $gw_item );
        }

        $all_channels_count = $online_count + $card_count;
        $online_pct = ( $all_channels_count > 0 ) ? round( ( $online_count / $all_channels_count ) * 100 ) : 50;
        $card_pct   = 100 - $online_pct;

        $online_vs_card = array(
            'online_count'  => $online_count,
            'online_amount' => $online_amount,
            'card_count'    => $card_count,
            'card_amount'   => $card_amount,
            'online_pct'    => $online_pct,
            'card_pct'      => $card_pct,
        );

        // 6. Recent transactions (last 4)
        $tx_res    = self::get_transactions( array( 'limit' => 4 ) );
        $recent_tx = ! empty( $tx_res['items'] ) && is_array( $tx_res['items'] ) ? $tx_res['items'] : array();

        return array(
            'today'               => $today,
            'all_time'            => $all_time,
            'pending_receipts'    => $pending_receipts,
            'receipts_stats'      => $receipts_stats,
            'chart_7_days'        => array_values( $days_map ),
            'chart_max_amount'    => $chart_max_amount,
            'week_total_amount'   => $week_total_amount,
            'week_success_count'  => $week_success_count,
            'gateways_breakdown'  => $gateways_breakdown,
            'online_vs_card'      => $online_vs_card,
            'recent_transactions' => $recent_tx,
        );
    }
}
