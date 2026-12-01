<?php
/**
 * 卸载脚本
 *
 * 默认情况下，仅在用户于设置中明确勾选"卸载时删除全部数据"时才清空数据；
 * 否则保留设置和日志，避免用户误删插件导致数据丢失。
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$settings = get_option( 'aca_settings', array() );

$should_purge = ! empty( $settings['purge_on_uninstall'] );

if ( $should_purge ) {
	delete_option( 'aca_settings' );
	delete_option( 'aca_custom_prompts' );
	delete_option( 'aca_db_version' );
	delete_option( 'aca_known_features' );

	// 1.1.0 起缓存的 Release 信息与检查结果
	delete_transient( 'aca_latest_release' );
	delete_transient( 'aca_update_check_result' );
	// 熔断 / 并发锁 / 调用间隔这些运行态标记
	delete_transient( 'aca_api_breaker' );
	delete_transient( 'aca_api_fail_count' );

	global $wpdb;
	$table = $wpdb->prefix . 'aca_usage_log';
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL

	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_aca_lock_%' OR option_name LIKE '_transient_timeout_aca_lock_%' OR option_name LIKE '_transient_aca_last_call_%' OR option_name LIKE '_transient_timeout_aca_last_call_%'" );

	// Meta 描述功能的副本
	delete_post_meta_by_key( '_aca_meta_description' );

	wp_clear_scheduled_hook( 'aca_daily_cleanup' );
	wp_clear_scheduled_hook( 'aca_daily_update_check' );
}
