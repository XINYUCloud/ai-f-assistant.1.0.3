<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// wp aca test-connection / wp aca clear-logs，服务器上排查问题比登后台方便
class ACA_CLI {

	public static function register() {
		if ( class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'aca', __CLASS__ );
		}
	}

	/**
	 * 测试与 AI 服务商的连接
	 *
	 * ## EXAMPLES
	 *
	 *     wp aca test-connection
	 */
	public function test_connection( $args, $assoc_args ) {
		$result = ACA_AI_Client::instance()->test_connection();

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		WP_CLI::success( 'AI 回复: ' . $result );
	}

	/**
	 * 清理过期使用日志
	 *
	 * ## OPTIONS
	 *
	 * [--days=<days>]
	 * : 清理多少天之前的日志，默认使用设置中的保留天数
	 *
	 * ## EXAMPLES
	 *
	 *     wp aca clear-logs --days=30
	 */
	public function clear_logs( $args, $assoc_args ) {
		global $wpdb;
		$table = ACA_Logger::table_name();
		$days  = isset( $assoc_args['days'] ) ? (int) $assoc_args['days'] : (int) ACA_Settings::get_settings()['log_retention_days'];

		if ( $days <= 0 ) {
			WP_CLI::warning( '未指定有效天数，跳过清理。' );
			return;
		}

		$deleted = $wpdb->query(
			$wpdb->prepare( "DELETE FROM {$table} WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)", $days )
		);

		WP_CLI::success( sprintf( '已清理 %d 条超过 %d 天的日志。', (int) $deleted, $days ) );
	}

	/**
	 * 对比本地版本与仓库最新 Release
	 *
	 * ## EXAMPLES
	 *
	 *     wp aca check-update
	 */
	public function check_update( $args, $assoc_args ) {
		delete_transient( ACA_Updater::CACHE_KEY );
		$release = ACA_Updater::instance()->get_latest_release( true );

		if ( is_wp_error( $release ) ) {
			WP_CLI::error( $release->get_error_message() );
			return;
		}

		WP_CLI::log( '当前版本：' . ACA_VERSION );
		WP_CLI::log( '最新版本：' . $release['version'] . '（' . $release['tag'] . '）' );
		if ( ! empty( $release['published_at'] ) ) {
			WP_CLI::log( '发布时间：' . $release['published_at'] );
		}

		if ( version_compare( $release['version'], ACA_VERSION, '>' ) ) {
			WP_CLI::success( '有新版本可用，执行 wp aca update 即可升级。' );
			return;
		}

		WP_CLI::success( '已是最新版本。' );
	}

	/**
	 * 直接从仓库最新 Release 升级本插件
	 *
	 * ## EXAMPLES
	 *
	 *     wp aca update
	 */
	public function update( $args, $assoc_args ) {
		if ( ! ACA_Updater::instance()->is_update_available() ) {
			WP_CLI::success( '已是最新版本，无需升级。' );
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';

		wp_update_plugins();
		update_site_option( 'auto_updater.lock', time() + 600 ); // 防止同时被定时任务更新

		$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
		$result   = $upgrader->upgrade( ACA_Updater::get_plugin_basename() );

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
			return;
		}
		if ( empty( $result ) ) {
			WP_CLI::error( '升级没有完成，可能是文件权限不足或者更新包下载失败。' );
			return;
		}

		ACA_Logger::maybe_upgrade();

		// 当前进程里的 ACA_VERSION 还是升级前的，得重新读一遍文件头
		$plugin_file = WP_PLUGIN_DIR . '/' . ACA_Updater::get_plugin_basename();
		$new_version = ACA_VERSION;
		if ( function_exists( 'get_plugin_data' ) && file_exists( $plugin_file ) ) {
			$data        = get_plugin_data( $plugin_file, false, false );
			$new_version = isset( $data['Version'] ) ? $data['Version'] : ACA_VERSION;
		}

		WP_CLI::success( '升级完成，当前版本：' . $new_version );
	}

	/**
	 * 环境与配置自检（等同设置页的"系统状态"）
	 *
	 * ## EXAMPLES
	 *
	 *     wp aca health
	 */
	public function health( $args, $assoc_args ) {
		$checks = ACA_Health::run_checks();
		$rows   = array();

		foreach ( $checks as $check ) {
			$rows[] = array(
				'item'   => $check['label'],
				'value'  => $check['value'],
				'status' => strtoupper( $check['status'] ),
				'note'   => $check['hint'],
			);
		}

		WP_CLI\Utils\format_items( 'table', $rows, array( 'item', 'value', 'status', 'note' ) );

		if ( 'ok' === ACA_Health::overall_status( $checks ) ) {
			WP_CLI::success( '全部检查通过。' );
			return;
		}

		WP_CLI::warning( '有需要处理的项，见上面的 status 与 note 列。执行 wp aca repair 可自动修复常见问题。' );
	}

	/**
	 * 修复常见问题：重建表、重挂计划任务、清缓存与熔断、补齐功能开关
	 *
	 * ## EXAMPLES
	 *
	 *     wp aca repair
	 */
	public function repair( $args, $assoc_args ) {
		ACA_Logger::create_table();
		update_option( 'aca_db_version', ACA_VERSION );

		wp_clear_scheduled_hook( 'aca_daily_cleanup' );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'aca_daily_cleanup' );

		ACA_AI_Client::reset_breaker();
		delete_transient( ACA_Updater::CACHE_KEY );
		delete_site_transient( 'update_plugins' );
		ACA_Health::clear_locks();
		ACA_Settings::maybe_sync_features();

		WP_CLI::success( '已重建数据表、重挂计划任务、清理缓存与熔断状态。' );
	}

	/**
	 * 查看或开关功能
	 *
	 * ## OPTIONS
	 *
	 * [--list]
	 * : 列出全部内置功能与当前开关状态
	 *
	 * [--enable=<keys>]
	 * : 启用功能，逗号分隔
	 *
	 * [--disable=<keys>]
	 * : 关闭功能，逗号分隔
	 *
	 * ## EXAMPLES
	 *
	 *     wp aca features --list
	 *     wp aca features --enable=seo_check,slug
	 */
	public function features( $args, $assoc_args ) {
		$settings = ACA_Settings::get_settings();
		$enabled  = (array) $settings['enabled_features'];
		$builtin  = ACA_Prompts::get_builtin_prompts();
		$changed  = false;

		if ( ! empty( $assoc_args['enable'] ) ) {
			foreach ( explode( ',', $assoc_args['enable'] ) as $key ) {
				$key = sanitize_key( trim( $key ) );
				if ( isset( $builtin[ $key ] ) && ! in_array( $key, $enabled, true ) ) {
					$enabled[] = $key;
					$changed   = true;
				}
			}
		}

		if ( ! empty( $assoc_args['disable'] ) ) {
			foreach ( explode( ',', $assoc_args['disable'] ) as $key ) {
				$key = sanitize_key( trim( $key ) );
				$pos = array_search( $key, $enabled, true );
				if ( false !== $pos ) {
					unset( $enabled[ $pos ] );
					$changed = true;
				}
			}
		}

		if ( $changed ) {
			$settings['enabled_features'] = array_values( array_unique( $enabled ) );
			update_option( ACA_OPTION_KEY, $settings );
			WP_CLI::success( '功能开关已更新。' );
			return;
		}

		$rows = array();
		foreach ( $builtin as $key => $item ) {
			$rows[] = array(
				'key'    => $key,
				'label'  => $item['label'],
				'status' => in_array( $key, $enabled, true ) ? 'on' : 'off',
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'key', 'label', 'status' ) );
	}
}
