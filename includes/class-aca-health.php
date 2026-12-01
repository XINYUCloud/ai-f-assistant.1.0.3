<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 系统状态自检。
 *
 * 装插件的人大多不是开发者，"功能没反应"这种问题靠猜很浪费时间。
 * 这里把常见的环境依赖一次性列出来：PHP 版本、mbstring、openssl、出网能力、
 * 数据表、计划任务、密钥能否解密、熔断状态，每项给出可执行的建议。
 *
 * 顺带提供"一键修复"：重建数据表、重挂计划任务、清缓存和熔断、补新功能开关。
 */
class ACA_Health {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_post_aca_repair', array( $this, 'handle_repair' ) );
	}

	/**
	 * 跑一遍全部检查
	 *
	 * @return array[] 每项 ['key','label','status','value','hint']
	 */
	public static function run_checks() {
		$checks  = array();
		$settings = ACA_Settings::get_settings();

		// 1. PHP
		$checks[] = array(
			'label'  => __( 'PHP 版本', 'ai-content-assistant' ),
			'status' => version_compare( PHP_VERSION, '7.4', '>=' ) ? 'ok' : 'fail',
			'value'  => PHP_VERSION,
			'hint'   => version_compare( PHP_VERSION, '7.4', '>=' ) ? '' : __( '插件要求 PHP 7.4 及以上，请让主机商升级。', 'ai-content-assistant' ),
		);

		// 2. WordPress
		$checks[] = array(
			'label'  => __( 'WordPress 版本', 'ai-content-assistant' ),
			'status' => version_compare( get_bloginfo( 'version' ), '5.8', '>=' ) ? 'ok' : 'warn',
			'value'  => get_bloginfo( 'version' ),
			'hint'   => version_compare( get_bloginfo( 'version' ), '5.8', '>=' ) ? '' : __( '低于 5.8 时区块编辑器面板可能不显示，建议升级。', 'ai-content-assistant' ),
		);

		// 3. mbstring
		$checks[] = array(
			'label'  => __( 'mbstring 扩展', 'ai-content-assistant' ),
			'status' => ACA_Text::has_mb() ? 'ok' : 'warn',
			'value'  => ACA_Text::has_mb() ? __( '已安装', 'ai-content-assistant' ) : __( '缺失', 'ai-content-assistant' ),
			'hint'   => ACA_Text::has_mb() ? '' : __( '没装也能用（已内置兜底实现），但长文截断可能切在半个汉字上，建议装上。', 'ai-content-assistant' ),
		);

		// 4. openssl（密钥加解密依赖它）
		$has_openssl = function_exists( 'openssl_encrypt' );
		$checks[]    = array(
			'label'  => __( 'OpenSSL 扩展', 'ai-content-assistant' ),
			'status' => $has_openssl ? 'ok' : 'fail',
			'value'  => $has_openssl ? __( '已安装', 'ai-content-assistant' ) : __( '缺失', 'ai-content-assistant' ),
			'hint'   => $has_openssl ? '' : __( 'API 密钥用 AES-256 加密存储，没有 OpenSSL 就没法保存密钥。', 'ai-content-assistant' ),
		);

		// 5. 出网能力
		$has_http = function_exists( 'wp_remote_post' ) && ( function_exists( 'curl_init' ) || ini_get( 'allow_url_fopen' ) );
		$checks[] = array(
			'label'  => __( 'HTTP 请求能力', 'ai-content-assistant' ),
			'status' => $has_http ? 'ok' : 'fail',
			'value'  => $has_http
				? ( function_exists( 'curl_init' ) ? 'cURL' : 'allow_url_fopen' )
				: __( '不可用', 'ai-content-assistant' ),
			'hint'   => $has_http ? '' : __( '服务器既没有 cURL 也禁用了 allow_url_fopen，无法请求 AI 接口。', 'ai-content-assistant' ),
		);

		// 6. 数据表
		$table_ok = ACA_Logger::table_exists();
		$checks[] = array(
			'label'  => __( '使用记录表', 'ai-content-assistant' ),
			'status' => $table_ok ? 'ok' : 'fail',
			'value'  => $table_ok ? ACA_Logger::table_name() : __( '不存在', 'ai-content-assistant' ),
			'hint'   => $table_ok ? '' : __( '点下面的"一键修复"重建，或检查数据库用户是否有 CREATE 权限。', 'ai-content-assistant' ),
		);

		// 7. 计划任务
		$cron_ok = (bool) wp_next_scheduled( 'aca_daily_cleanup' );
		$checks[] = array(
			'label'  => __( '日志清理计划任务', 'ai-content-assistant' ),
			'status' => $cron_ok ? 'ok' : 'warn',
			'value'  => $cron_ok
				? wp_date( 'Y-m-d H:i', (int) wp_next_scheduled( 'aca_daily_cleanup' ) )
				: __( '未挂载', 'ai-content-assistant' ),
			'hint'   => $cron_ok ? '' : __( '不影响写作功能，只是过期日志不会自动清理。点"一键修复"重新挂上。', 'ai-content-assistant' ),
		);

		// 8. 接口配置
		$configured = ! empty( $settings['api_base_url'] ) && ! empty( $settings['api_key_encrypted'] );
		$checks[]   = array(
			'label'  => __( 'AI 服务商配置', 'ai-content-assistant' ),
			'status' => $configured ? 'ok' : 'fail',
			'value'  => $configured ? $settings['model'] : __( '未配置', 'ai-content-assistant' ),
			'hint'   => $configured ? '' : __( '到"AI 服务商"页签填接口地址和密钥，然后点"测试连接"。', 'ai-content-assistant' ),
		);

		// 9. 密钥可解密（换过 wp-config.php 的 salts 就会解不开）
		$key_ok = false;
		if ( ! empty( $settings['api_key_encrypted'] ) ) {
			$key_ok = '' !== ACA_Settings::get_decrypted_api_key();
		}
		if ( ! empty( $settings['api_key_encrypted'] ) ) {
			$checks[] = array(
				'label'  => __( 'API 密钥解密', 'ai-content-assistant' ),
				'status' => $key_ok ? 'ok' : 'fail',
				'value'  => $key_ok ? __( '正常', 'ai-content-assistant' ) : __( '解密失败', 'ai-content-assistant' ),
				'hint'   => $key_ok ? '' : __( '多半是 wp-config.php 里的 AUTH_KEY / AUTH_SALT 被改过或换过主机，重新填一次密钥即可。', 'ai-content-assistant' ),
			);
		}

		// 10. 熔断状态
		$breaker = ACA_AI_Client::get_breaker_remaining();
		$checks[] = array(
			'label'  => __( '接口熔断状态', 'ai-content-assistant' ),
			'status' => $breaker ? 'warn' : 'ok',
			'value'  => $breaker
				? sprintf(
					/* translators: %d: 秒 */
					__( '已暂停 %d 秒', 'ai-content-assistant' ),
					$breaker
				)
				: __( '正常', 'ai-content-assistant' ),
			'hint'   => $breaker ? __( '连续失败触发的自我保护。先确认服务商是否可用，再点"一键修复"立即恢复。', 'ai-content-assistant' ) : '',
		);

		// 11. 最近失败次数
		$failed = ACA_Logger::count_recent_failures( 24 );
		$checks[] = array(
			'label'  => __( '近 24 小时失败次数', 'ai-content-assistant' ),
			'status' => $failed > 10 ? 'warn' : 'ok',
			'value'  => (string) $failed,
			'hint'   => $failed > 10 ? __( '失败偏多，去"使用记录"按失败状态筛选，看具体报错。', 'ai-content-assistant' ) : '',
		);

		// 12. 内存与执行时间
		$memory = defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : ini_get( 'memory_limit' );
		$checks[] = array(
			'label'  => __( 'PHP 内存上限', 'ai-content-assistant' ),
			'status' => 'ok',
			'value'  => $memory ? $memory : __( '未知', 'ai-content-assistant' ),
			'hint'   => '',
		);

		$max_exec = (int) ini_get( 'max_execution_time' );
		$timeout  = (int) $settings['timeout'];
		$checks[] = array(
			'label'  => __( '执行时间 vs 请求超时', 'ai-content-assistant' ),
			'status' => ( $max_exec > 0 && $max_exec < $timeout + 10 ) ? 'warn' : 'ok',
			'value'  => $max_exec > 0 ? $max_exec . 's / ' . $timeout . 's' : sprintf(
				/* translators: %d: 请求超时秒数 */
				__( '不限 / %ds', 'ai-content-assistant' ),
				$timeout
			),
			'hint'   => ( $max_exec > 0 && $max_exec < $timeout + 10 )
				? __( 'PHP 最大执行时间比接口超时还短，长文处理容易中途被掐断。把超时调小，或让主机放宽 max_execution_time。', 'ai-content-assistant' )
				: '',
		);

		// 13. 计数与单价是否合理
		if ( (float) $settings['price_input'] <= 0 && (float) $settings['price_output'] <= 0 ) {
			$checks[] = array(
				'label'  => __( '费用估算', 'ai-content-assistant' ),
				'status' => 'warn',
				'value'  => __( '未开启', 'ai-content-assistant' ),
				'hint'   => __( '不影响使用。想要看到每次调用的花费，去"高级选项"填一下每百万 token 的单价。', 'ai-content-assistant' ),
			);
		}

		return $checks;
	}

	/**
	 * 汇总状态：任意 fail → fail；有 warn → warn；否则 ok
	 *
	 * @param array $checks
	 * @return string
	 */
	public static function overall_status( $checks ) {
		$status = 'ok';
		foreach ( $checks as $c ) {
			if ( 'fail' === $c['status'] ) {
				return 'fail';
			}
			if ( 'warn' === $c['status'] ) {
				$status = 'warn';
			}
		}
		return $status;
	}

	public function render_admin_ui() {
		$checks  = self::run_checks();
		$overall = self::overall_status( $checks );

		$labels = array(
			'ok'   => __( '正常', 'ai-content-assistant' ),
			'warn' => __( '需要注意', 'ai-content-assistant' ),
			'fail' => __( '有问题', 'ai-content-assistant' ),
		);
		?>
		<h3><?php esc_html_e( '系统状态', 'ai-content-assistant' ); ?></h3>
		<p>
			<?php esc_html_e( '当前体检结果：', 'ai-content-assistant' ); ?>
			<span class="aca-badge aca-badge-<?php echo 'ok' === $overall ? 'ok' : ( 'fail' === $overall ? 'error' : 'warn' ); ?>">
				<?php echo esc_html( $labels[ $overall ] ); ?>
			</span>
			<span class="description">
				<?php
				printf(
					/* translators: %s: 插件版本号 */
					esc_html__( '插件版本 %s', 'ai-content-assistant' ),
					esc_html( ACA_VERSION )
				);
				?>
			</span>
		</p>

		<table class="widefat striped aca-health-table">
			<thead>
				<tr>
					<th><?php esc_html_e( '检查项', 'ai-content-assistant' ); ?></th>
					<th><?php esc_html_e( '当前值', 'ai-content-assistant' ); ?></th>
					<th><?php esc_html_e( '状态', 'ai-content-assistant' ); ?></th>
					<th><?php esc_html_e( '说明', 'ai-content-assistant' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $checks as $check ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $check['label'] ); ?></strong></td>
						<td><code><?php echo esc_html( $check['value'] ); ?></code></td>
						<td>
							<span class="aca-health-dot aca-health-<?php echo esc_attr( $check['status'] ); ?>"></span>
							<?php echo esc_html( $labels[ $check['status'] ] ); ?>
						</td>
						<td class="aca-health-hint"><?php echo '' !== $check['hint'] ? esc_html( $check['hint'] ) : '—'; ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<h3><?php esc_html_e( '维护操作', 'ai-content-assistant' ); ?></h3>
		<p class="description">
			<?php esc_html_e( '"一键修复"会：重建使用记录表、重新挂载日志清理任务、清空更新缓存与接口熔断状态、把新版本新增的功能补进开关列表。不会动你的密钥和已有记录。', 'ai-content-assistant' ); ?>
		</p>
		<p>
			<a class="button button-primary"
				href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=aca_repair' ), 'aca_repair_action', 'aca_nonce' ) ); ?>">
				<?php esc_html_e( '一键修复', 'ai-content-assistant' ); ?>
			</a>
			<a class="button" href="<?php echo esc_url( admin_url( 'options-general.php?page=aca-settings' ) ); ?>">
				<?php esc_html_e( '刷新体检结果', 'ai-content-assistant' ); ?>
			</a>
		</p>

		<?php if ( isset( $_GET['aca_repaired'] ) ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( '修复完成，上面的状态已刷新。', 'ai-content-assistant' ); ?></p></div>
		<?php endif; ?>

		<h3><?php esc_html_e( '调试信息', 'ai-content-assistant' ); ?></h3>
		<p class="description"><?php esc_html_e( '遇到问题可以把下面这段贴给技术支持。里面不含密钥。', 'ai-content-assistant' ); ?></p>
		<textarea class="large-text code" rows="6" readonly onclick="this.select();"><?php
			echo esc_textarea( self::get_debug_info() );
		?></textarea>
		<?php
	}

	/**
	 * @return string
	 */
	public static function get_debug_info() {
		$settings = ACA_Settings::get_settings();
		$lines    = array(
			'plugin=' . ACA_VERSION,
			'wp=' . get_bloginfo( 'version' ),
			'php=' . PHP_VERSION,
			'mbstring=' . ( ACA_Text::has_mb() ? '1' : '0' ),
			'openssl=' . ( function_exists( 'openssl_encrypt' ) ? '1' : '0' ),
			'model=' . $settings['model'],
			'base_host=' . wp_parse_url( $settings['api_base_url'], PHP_URL_HOST ),
			'features=' . count( (array) $settings['enabled_features'] ) . '/' . count( ACA_Settings::get_all_feature_keys() ),
			'table=' . ( ACA_Logger::table_exists() ? 'ok' : 'missing' ),
			'cron=' . ( wp_next_scheduled( 'aca_daily_cleanup' ) ? 'ok' : 'missing' ),
			'breaker=' . ACA_AI_Client::get_breaker_remaining(),
			'home=' . home_url(),
		);
		return implode( "\n", $lines );
	}

	public function handle_repair() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '权限不足', 'ai-content-assistant' ) );
		}
		check_admin_referer( 'aca_repair_action', 'aca_nonce' );

		// 1. 数据表
		ACA_Logger::create_table();
		update_option( 'aca_db_version', ACA_VERSION );

		// 2. 计划任务
		wp_clear_scheduled_hook( 'aca_daily_cleanup' );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'aca_daily_cleanup' );

		// 3. 各种缓存 / 锁 / 熔断
		ACA_AI_Client::reset_breaker();
		delete_transient( ACA_Updater::CACHE_KEY );
		delete_transient( 'aca_update_check_result' );
		delete_site_transient( 'update_plugins' );
		self::clear_locks();

		// 4. 功能开关补齐
		ACA_Settings::maybe_sync_features();

		wp_safe_redirect( add_query_arg( array( 'page' => 'aca-settings', 'aca_tab' => 'health', 'aca_repaired' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	/**
	 * 清掉所有并发锁（用户手动点修复时用）
	 */
	public static function clear_locks() {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_aca_lock_%' OR option_name LIKE '_transient_timeout_aca_lock_%'" );
	}
}
