<?php
/**
 * Paymentio WordPress Dashboard Widget View
 *
 * @package Paymentio
 * @author Arian Chaghazardi
 * @developer HectorTM
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$widget_data        = Paymentio_DB::get_dashboard_widget_data();
$today              = $widget_data['today'];
$all_time           = $widget_data['all_time'];
$pending_receipts   = $widget_data['pending_receipts'];
$receipts_stats     = $widget_data['receipts_stats'];
$chart_7_days       = $widget_data['chart_7_days'];
$chart_max_amount   = $widget_data['chart_max_amount'];
$week_total_amount  = $widget_data['week_total_amount'];
$week_success_count = $widget_data['week_success_count'];
$gateways_breakdown = $widget_data['gateways_breakdown'];
$online_vs_card     = $widget_data['online_vs_card'];
$recent_tx          = $widget_data['recent_transactions'];

if ( is_array( $recent_tx ) && isset( $recent_tx['items'] ) ) {
    $recent_tx = $recent_tx['items'];
}
if ( ! is_array( $recent_tx ) ) {
    $recent_tx = array();
}

$active_gw_count = 0;
foreach ( $gateways_breakdown as $gw ) {
    if ( ! empty( $gw['is_active'] ) ) {
        $active_gw_count++;
    }
}
?>

<div class="paymentio-dw-widget" id="paymentio-dw-root" dir="rtl">
    <!-- Header Bar -->
    <div class="paymentio-dw-header">
        <div class="paymentio-dw-brand">
            <span class="paymentio-dw-icon-badge">
                <?php echo Paymentio_Helper::icon( 'cart', 16 ); ?>
            </span>
            <div class="paymentio-dw-title-wrap">
                <h4>
                    وضعیت پرداخت ها و تراکنش ها
                    <span class="paymentio-dw-status-pill">
                        <span class="paymentio-dw-pulse-dot"></span>
                        <?php echo esc_html( Paymentio_Helper::to_persian_digits( $active_gw_count ) ); ?> درگاه فعال
                    </span>
                </h4>
            </div>
        </div>

        <div class="paymentio-dw-filter-tabs">
            <button type="button" class="paymentio-dw-tab-btn active" data-period="all">کل دوره</button>
            <button type="button" class="paymentio-dw-tab-btn" data-period="today">امروز</button>
        </div>
    </div>

    <!-- Pending Receipts Alert Banner -->
    <?php if ( $pending_receipts > 0 ) : ?>
        <div class="paymentio-dw-alert paymentio-dw-alert-warning">
            <div class="paymentio-dw-alert-content">
                <?php echo Paymentio_Helper::icon( 'clock', 15 ); ?>
                <span>
                    تعداد <strong><?php echo esc_html( Paymentio_Helper::to_persian_digits( $pending_receipts ) ); ?></strong> فیش کارت به کارت در انتظار بررسی است.
                </span>
            </div>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=paymentio-receipts&status=pending' ) ); ?>" class="paymentio-dw-alert-btn">
                <?php echo Paymentio_Helper::icon( 'receipt', 12 ); ?>
                بررسی رسید ها
            </a>
        </div>
    <?php endif; ?>

    <!-- Primary KPI Stats Cards (2x2 Grid) -->
    <div class="paymentio-dw-stats-grid">
        <!-- 1. Revenue -->
        <div class="paymentio-dw-card">
            <div class="paymentio-dw-card-top">
                <span class="paymentio-dw-card-label">مجموع فروش موفق</span>
                <span class="paymentio-dw-card-icon emerald">
                    <?php echo Paymentio_Helper::icon( 'money', 15 ); ?>
                </span>
            </div>
            <div class="paymentio-dw-card-value paymentio-dw-val-revenue"
                 data-all="<?php echo esc_attr( Paymentio_Helper::format_price( $all_time['total_amount'] ) ); ?>"
                 data-today="<?php echo esc_attr( Paymentio_Helper::format_price( $today['total_amount'] ) ); ?>">
                <?php echo esc_html( Paymentio_Helper::format_price( $all_time['total_amount'] ) ); ?>
            </div>
            <div class="paymentio-dw-card-sub">
                <span class="paymentio-dw-label-revenue" data-all="گردش مالی تایید شده" data-today="فروش موفق امروز">گردش مالی تایید شده</span>
                <span class="paymentio-dw-tag-sub">امروز: <?php echo esc_html( Paymentio_Helper::format_price( $today['total_amount'] ) ); ?></span>
            </div>
        </div>

        <!-- 2. Successful Payments -->
        <div class="paymentio-dw-card">
            <div class="paymentio-dw-card-top">
                <span class="paymentio-dw-card-label">پرداخت های موفق</span>
                <span class="paymentio-dw-card-icon blue">
                    <?php echo Paymentio_Helper::icon( 'success', 15 ); ?>
                </span>
            </div>
            <div class="paymentio-dw-card-value paymentio-dw-val-success"
                 data-all="<?php echo esc_attr( Paymentio_Helper::to_persian_digits( $all_time['success_count'] ) ); ?>"
                 data-today="<?php echo esc_attr( Paymentio_Helper::to_persian_digits( $today['success_count'] ) ); ?>">
                <?php echo esc_html( Paymentio_Helper::to_persian_digits( $all_time['success_count'] ) ); ?>
                <small>تراکنش</small>
            </div>
            <div class="paymentio-dw-card-sub">
                <span class="paymentio-dw-label-success" data-all="پرداخت های موفق کل" data-today="پرداخت های امروز">پرداخت های موفق کل</span>
                <span class="paymentio-dw-rate-pill">
                    <?php echo esc_html( Paymentio_Helper::to_persian_digits( $all_time['success_rate'] ) ); ?>٪ موفقیت
                </span>
            </div>
        </div>

        <!-- 3. Failed Payments -->
        <div class="paymentio-dw-card">
            <div class="paymentio-dw-card-top">
                <span class="paymentio-dw-card-label">پرداخت های ناموفق</span>
                <span class="paymentio-dw-card-icon rose">
                    <?php echo Paymentio_Helper::icon( 'dismiss', 15 ); ?>
                </span>
            </div>
            <div class="paymentio-dw-card-value paymentio-dw-val-failed"
                 data-all="<?php echo esc_attr( Paymentio_Helper::to_persian_digits( $all_time['failed_count'] ) ); ?>"
                 data-today="<?php echo esc_attr( Paymentio_Helper::to_persian_digits( $today['failed_count'] ) ); ?>">
                <?php echo esc_html( Paymentio_Helper::to_persian_digits( $all_time['failed_count'] ) ); ?>
                <small>تراکنش</small>
            </div>
            <div class="paymentio-dw-card-sub">
                <span class="paymentio-dw-label-failed" data-all="لغو شده یا خطای اتصال" data-today="ناموفق های امروز">لغو شده یا خطای اتصال</span>
            </div>
        </div>

        <!-- 4. Card-to-Card Receipts -->
        <div class="paymentio-dw-card">
            <div class="paymentio-dw-card-top">
                <span class="paymentio-dw-card-label">رسید های کارت به کارت</span>
                <span class="paymentio-dw-card-icon amber">
                    <?php echo Paymentio_Helper::icon( 'card', 15 ); ?>
                </span>
            </div>
            <div class="paymentio-dw-card-value">
                <?php echo esc_html( Paymentio_Helper::to_persian_digits( $receipts_stats['total_count'] ) ); ?>
                <small>فیش دریافتی</small>
            </div>
            <div class="paymentio-dw-card-sub">
                <span><?php echo esc_html( Paymentio_Helper::to_persian_digits( $receipts_stats['approved_count'] ) ); ?> تایید شده</span>
                <span style="color: #d97706; font-weight: 700;"><?php echo esc_html( Paymentio_Helper::to_persian_digits( $pending_receipts ) ); ?> در انتظار</span>
            </div>
        </div>
    </div>

    <!-- 7-Day Trend Chart -->
    <div class="paymentio-dw-chart-box">
        <div class="paymentio-dw-chart-header">
            <div class="paymentio-dw-chart-title">
                <?php echo Paymentio_Helper::icon( 'health', 15 ); ?>
                روند فروش و پرداخت های ۷ روز اخیر
            </div>
            <div class="paymentio-dw-chart-meta">
                <span>مجموع ۷ روز: <strong><?php echo esc_html( Paymentio_Helper::format_price( $week_total_amount ) ); ?></strong></span>
                <span>(<strong><?php echo esc_html( Paymentio_Helper::to_persian_digits( $week_success_count ) ); ?></strong> پرداخت موفق)</span>
            </div>
        </div>

        <div class="paymentio-dw-chart-svg-wrap">
            <div class="paymentio-dw-tooltip" id="paymentio-dw-chart-tooltip"></div>
            <svg class="paymentio-dw-chart-svg" viewBox="0 0 460 115" preserveAspectRatio="xMidYMid meet">
                <defs>
                    <linearGradient id="paymentio-dw-grad-default" x1="0%" y1="0%" x2="0%" y2="100%">
                        <stop offset="0%" stop-color="#38bdf8" />
                        <stop offset="100%" stop-color="#0284c7" />
                    </linearGradient>
                    <linearGradient id="paymentio-dw-grad-today" x1="0%" y1="0%" x2="0%" y2="100%">
                        <stop offset="0%" stop-color="#818cf8" />
                        <stop offset="100%" stop-color="#4f46e5" />
                    </linearGradient>
                </defs>

                <?php
                $bar_w  = 32;
                $gap    = 28;
                $pad    = 20;
                $max_h  = 56;
                $base_y = 74;

                foreach ( $chart_7_days as $idx => $day ) :
                    $x = $pad + ( $idx * ( $bar_w + $gap ) );
                    $amt = (float) $day['success_amount'];
                    $cnt = (int) $day['success_count'];
                    $tot = (int) $day['total_count'];
                    $is_today = ! empty( $day['is_today'] );

                    if ( $chart_max_amount > 0 && $amt > 0 ) {
                        $bar_h = max( 7, (int) round( ( $amt / $chart_max_amount ) * $max_h ) );
                    } elseif ( $tot > 0 ) {
                        $bar_h = 5;
                    } else {
                        $bar_h = 4;
                    }

                    $bar_y = $base_y - $bar_h;
                    $fill  = $is_today ? 'url(#paymentio-dw-grad-today)' : 'url(#paymentio-dw-grad-default)';
                    $tooltip_text = sprintf(
                        '%s (%s): %s (%s پرداخت موفق)',
                        $day['day_name'],
                        Paymentio_Helper::to_persian_digits( $day['short_date'] ),
                        Paymentio_Helper::format_price( $amt ),
                        Paymentio_Helper::to_persian_digits( $cnt )
                    );
                    ?>
                    <g class="paymentio-dw-chart-bar-group"
                       data-tooltip="<?php echo esc_attr( $tooltip_text ); ?>"
                       data-x="<?php echo esc_attr( $x + ( $bar_w / 2 ) ); ?>">
                        <!-- Track Background -->
                        <rect x="<?php echo esc_attr( $x ); ?>" y="<?php echo esc_attr( $base_y - $max_h ); ?>" width="<?php echo esc_attr( $bar_w ); ?>" height="<?php echo esc_attr( $max_h ); ?>" rx="4" class="paymentio-dw-bar-track" />
                        <!-- Bar Fill -->
                        <rect x="<?php echo esc_attr( $x ); ?>" y="<?php echo esc_attr( $bar_y ); ?>" width="<?php echo esc_attr( $bar_w ); ?>" height="<?php echo esc_attr( $bar_h ); ?>" rx="4" fill="<?php echo esc_attr( $fill ); ?>" class="paymentio-dw-bar-fill" />
                        <!-- Day Name Label -->
                        <text x="<?php echo esc_attr( $x + ( $bar_w / 2 ) ); ?>" y="92" class="paymentio-dw-chart-label <?php echo $is_today ? 'paymentio-dw-chart-label-today' : ''; ?>">
                            <?php echo esc_html( $day['day_name'] ); ?>
                        </text>
                        <!-- Date Label -->
                        <text x="<?php echo esc_attr( $x + ( $bar_w / 2 ) ); ?>" y="105" class="paymentio-dw-chart-label-date">
                            <?php echo esc_html( Paymentio_Helper::to_persian_digits( $day['short_date'] ) ); ?>
                        </text>
                    </g>
                <?php endforeach; ?>
            </svg>
        </div>
    </div>

    <!-- Payment Channels Distribution -->
    <div class="paymentio-dw-section">
        <div class="paymentio-dw-section-header">
            <div class="paymentio-dw-section-title">
                <?php echo Paymentio_Helper::icon( 'layers', 15 ); ?>
                تفکیک روش های پرداخت و سهم درگاه ها
            </div>
        </div>

        <div class="paymentio-dw-progress-wrap">
            <div class="paymentio-dw-progress-online" style="width: <?php echo esc_attr( $online_vs_card['online_pct'] ); ?>%;"></div>
            <div class="paymentio-dw-progress-card" style="width: <?php echo esc_attr( $online_vs_card['card_pct'] ); ?>%;"></div>
        </div>

        <div class="paymentio-dw-ratio-labels">
            <span class="paymentio-dw-ratio-indicator">
                <span class="paymentio-dw-ratio-dot-online"></span>
                درگاه های آنلاین: <?php echo esc_html( Paymentio_Helper::to_persian_digits( $online_vs_card['online_pct'] ) ); ?>٪
                (<?php echo esc_html( Paymentio_Helper::to_persian_digits( $online_vs_card['online_count'] ) ); ?> تراکنش)
            </span>
            <span class="paymentio-dw-ratio-indicator">
                <span class="paymentio-dw-ratio-dot-card"></span>
                کارت به کارت: <?php echo esc_html( Paymentio_Helper::to_persian_digits( $online_vs_card['card_pct'] ) ); ?>٪
                (<?php echo esc_html( Paymentio_Helper::to_persian_digits( $online_vs_card['card_count'] ) ); ?> فیش)
            </span>
        </div>

        <!-- Gateways Status Chips (2x2 Grid) -->
        <div class="paymentio-dw-gw-grid">
            <?php foreach ( $gateways_breakdown as $gw ) : ?>
                <div class="paymentio-dw-gw-chip">
                    <span class="paymentio-dw-gw-name">
                        <?php echo esc_html( $gw['title'] ); ?>
                    </span>
                    <span class="paymentio-dw-gw-status <?php echo $gw['is_active'] ? 'active' : 'inactive'; ?>">
                        <?php if ( $gw['is_active'] ) : ?>
                            فعال (<?php echo esc_html( Paymentio_Helper::to_persian_digits( $gw['success_count'] ) ); ?>)
                        <?php else : ?>
                            غیرفعال
                        <?php endif; ?>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Recent Transactions Mini List -->
    <div class="paymentio-dw-section">
        <div class="paymentio-dw-section-header">
            <div class="paymentio-dw-section-title">
                <?php echo Paymentio_Helper::icon( 'transactions', 15 ); ?>
                آخرین تراکنش های سیستم
            </div>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=paymentio-transactions' ) ); ?>" style="font-size: 11px; color: #0284c7; text-decoration: none; font-weight: 600;">
                مشاهده همه
            </a>
        </div>

        <div class="paymentio-dw-tx-list">
            <?php if ( empty( $recent_tx ) ) : ?>
                <div class="paymentio-dw-tx-empty">
                    هنوز هیچ تراکنشی در سیستم ثبت نشده است.
                </div>
            <?php else : ?>
                <?php foreach ( $recent_tx as $tx ) :
                    if ( ! is_object( $tx ) ) {
                        continue;
                    }

                    $status_class = 'paymentio-dw-badge-pending';
                    $status_label = 'در انتظار';

                    if ( 'completed' === $tx->status ) {
                        $status_class = 'paymentio-dw-badge-completed';
                        $status_label = 'موفق';
                    } elseif ( 'cancelled' === $tx->status ) {
                        $status_class = 'paymentio-dw-badge-failed';
                        $status_label = 'لغو شده';
                    } elseif ( 'failed' === $tx->status ) {
                        $status_class = 'paymentio-dw-badge-failed';
                        $status_label = 'ناموفق';
                    }

                    $order_edit_url = admin_url( 'post.php?post=' . absint( $tx->order_id ) . '&action=edit' );
                    $tx_time = ! empty( $tx->created_at ) ? strtotime( $tx->created_at ) : 0;
                    if ( $tx_time > 0 ) {
                        $human_time = human_time_diff( $tx_time, current_time( 'timestamp' ) ) . ' پیش';
                    } else {
                        $human_time = 'به تازگی';
                    }
                    ?>
                    <div class="paymentio-dw-tx-row">
                        <div class="paymentio-dw-tx-left">
                            <a href="<?php echo esc_url( $order_edit_url ); ?>" class="paymentio-dw-tx-order">
                                #<?php echo esc_html( Paymentio_Helper::to_persian_digits( $tx->order_id ) ); ?>
                            </a>
                            <span class="paymentio-dw-tx-gw">
                                <?php echo esc_html( $tx->gateway_title ?: $tx->gateway ); ?>
                            </span>
                            <span class="paymentio-dw-tx-customer">
                                <?php echo esc_html( $tx->customer_name ?: ( $tx->customer_mobile ?: 'کاربر مهمان' ) ); ?>
                            </span>
                        </div>
                        <div class="paymentio-dw-tx-right">
                            <span class="paymentio-dw-tx-amount">
                                <?php echo esc_html( Paymentio_Helper::format_price( $tx->amount, $tx->currency ) ); ?>
                            </span>
                            <span class="paymentio-dw-badge <?php echo esc_attr( $status_class ); ?>">
                                <?php echo esc_html( $status_label ); ?>
                            </span>
                            <span class="paymentio-dw-tx-time">
                                <?php echo esc_html( Paymentio_Helper::to_persian_digits( $human_time ) ); ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Quick Action Shortcuts Footer (Clean 2x2 Grid) -->
    <div class="paymentio-dw-footer">
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=paymentio-transactions' ) ); ?>" class="paymentio-dw-btn paymentio-dw-btn-outline">
            <?php echo Paymentio_Helper::icon( 'transactions', 13 ); ?>
            گزارش تراکنش ها
        </a>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=paymentio-receipts' ) ); ?>" class="paymentio-dw-btn paymentio-dw-btn-outline">
            <?php echo Paymentio_Helper::icon( 'receipt', 13 ); ?>
            فیش های کارت به کارت
            <?php if ( $pending_receipts > 0 ) : ?>
                <span class="paymentio-dw-btn-badge"><?php echo esc_html( Paymentio_Helper::to_persian_digits( $pending_receipts ) ); ?></span>
            <?php endif; ?>
        </a>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=paymentio-gateways' ) ); ?>" class="paymentio-dw-btn paymentio-dw-btn-outline">
            <?php echo Paymentio_Helper::icon( 'gateways', 13 ); ?>
            تنظیمات درگاه ها
        </a>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=paymentio' ) ); ?>" class="paymentio-dw-btn paymentio-dw-btn-primary">
            <?php echo Paymentio_Helper::icon( 'dashboard', 13 ); ?>
            پیشخوان پیمنتیو
        </a>
    </div>
</div>

<script>
(function() {
    var root = document.getElementById('paymentio-dw-root');
    if (!root) return;

    // Period switcher tabs
    var tabBtns = root.querySelectorAll('.paymentio-dw-tab-btn');
    var valRevenue = root.querySelector('.paymentio-dw-val-revenue');
    var lblRevenue = root.querySelector('.paymentio-dw-label-revenue');
    var valSuccess = root.querySelector('.paymentio-dw-val-success');
    var lblSuccess = root.querySelector('.paymentio-dw-label-success');
    var valFailed  = root.querySelector('.paymentio-dw-val-failed');
    var lblFailed  = root.querySelector('.paymentio-dw-label-failed');

    tabBtns.forEach(function(btn) {
        btn.addEventListener('click', function() {
            var period = this.getAttribute('data-period');
            tabBtns.forEach(function(b) { b.classList.remove('active'); });
            this.classList.add('active');

            if (period === 'today') {
                if (valRevenue) valRevenue.textContent = valRevenue.getAttribute('data-today');
                if (lblRevenue) lblRevenue.textContent = lblRevenue.getAttribute('data-today');
                if (valSuccess) valSuccess.innerHTML = valSuccess.getAttribute('data-today') + ' <small>تراکنش</small>';
                if (lblSuccess) lblSuccess.textContent = lblSuccess.getAttribute('data-today');
                if (valFailed)  valFailed.innerHTML  = valFailed.getAttribute('data-today') + ' <small>تراکنش</small>';
                if (lblFailed)  lblFailed.textContent  = lblFailed.getAttribute('data-today');
            } else {
                if (valRevenue) valRevenue.textContent = valRevenue.getAttribute('data-all');
                if (lblRevenue) lblRevenue.textContent = lblRevenue.getAttribute('data-all');
                if (valSuccess) valSuccess.innerHTML = valSuccess.getAttribute('data-all') + ' <small>تراکنش</small>';
                if (lblSuccess) lblSuccess.textContent = lblSuccess.getAttribute('data-all');
                if (valFailed)  valFailed.innerHTML  = valFailed.getAttribute('data-all') + ' <small>تراکنش</small>';
                if (lblFailed)  lblFailed.textContent  = lblFailed.getAttribute('data-all');
            }
        });
    });

    // Chart hover tooltip
    var tooltip = document.getElementById('paymentio-dw-chart-tooltip');
    var barGroups = root.querySelectorAll('.paymentio-dw-chart-bar-group');

    barGroups.forEach(function(group) {
        group.addEventListener('mouseenter', function() {
            var text = this.getAttribute('data-tooltip');
            if (!tooltip || !text) return;
            tooltip.textContent = text;
            tooltip.style.display = 'block';

            var groupX = parseFloat(this.getAttribute('data-x')) || 0;
            var svg = root.querySelector('.paymentio-dw-chart-svg');
            var svgRect = svg.getBoundingClientRect();
            var pct = groupX / 460;
            var leftPx = pct * svgRect.width;

            tooltip.style.left = leftPx + 'px';
            tooltip.style.top = '10px';
        });

        group.addEventListener('mouseleave', function() {
            if (tooltip) tooltip.style.display = 'none';
        });
    });
})();
</script>
