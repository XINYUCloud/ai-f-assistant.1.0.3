<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// 设置页那点事：服务商配置、功能开关、Prompt 模板入口都从这里挂进去
class ACA_Settings {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_aca_save_settings', array( $this, 'handle_save' ) );
		add_action( 'admin_post_aca_test_connection', array( $this, 'handle_test_connection' ) );
	}

	/**
	 * 默认开启的功能 = 全部内置功能。
	 * 1.2.0 起不再手写一份 key 列表，加了新功能忘了同步这种情况直接消失。
	 *
	 * @return array
	 */
	public static function get_all_feature_keys() {
		if ( ! class_exists( 'ACA_Prompts' ) ) {
			return array();
		}
		return array_keys( ACA_Prompts::get_builtin_prompts() );
	}

	public static function get_defaults() {
		return array(
			'api_base_url'       => '',
			'api_key_encrypted'  => '',
			'model'              => 'gpt-3.5-turbo',
			'temperature'        => 0.7,
			'max_tokens'         => 2000,
			'timeout'            => 60,
			'enabled_features'   => self::get_all_feature_keys(),
			'daily_quota'        => 0, // 0 = 不限制
			'log_retention_days' => 30,
			'purge_on_uninstall' => false,

			// 写作风格：编辑器面板里默认选中的那一项
			'default_style'      => 'default',

			// 成本估算，填的是"每 100 万 token 的单价"，0 表示不估算
			'price_input'        => 0,
			'price_output'       => 0,
			'currency'           => 'CNY',

			// 自动更新
			'auto_update'        => false,

			// 稳定性相关
			'max_input_chars'    => 8000, // 单次提交的正文字符上限
			'retry_count'        => 1,    // 网络抖动/限流时的重试次数
			'min_interval'       => 1,    // 同一用户两次调用的最小间隔（秒）
			'strip_markdown'     => true, // 自动清洗模型输出里的 Markdown 标记
		);
	}

	public static function get_settings() {
		$saved = get_option( ACA_OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$settings = wp_parse_args( $saved, self::get_defaults() );

		// 老版本可能存着已下线的 key（仓库/Token），顺手剔掉，别一直躺在 options 里
		unset( $settings['github_repo'], $settings['github_token_encrypted'] );

		return $settings;
	}

	// 只在真正要发请求的时候才解密，别的地方不要碰这个方法
	public static function get_decrypted_api_key() {
		$settings = self::get_settings();
		if ( empty( $settings['api_key_encrypted'] ) ) {
			return '';
		}
		$decrypted = ACA_Crypto::decrypt( $settings['api_key_encrypted'] );
		return is_string( $decrypted ) ? $decrypted : '';
	}

	/**
	 * 升级后把新增的功能自动补进"已启用"列表，同时不覆盖用户手动关掉的老功能。
	 *
	 * 做法：记录一份"曾经出现过的功能"清单，新版本里出现但清单里没有的，
	 * 才算新功能，自动勾上；用户手动取消的不会因为升级又被打开。
	 *
	 * @return bool 是否有改动
	 */
	public static function maybe_sync_features() {
		$all = self::get_all_feature_keys();
		if ( empty( $all ) ) {
			return false;
		}

		$saved_option = get_option( ACA_OPTION_KEY, false );
		if ( false === $saved_option ) {
			return false; // 还没安装配置过，激活流程会写默认值
		}
		$saved = is_array( $saved_option ) ? $saved_option : array();

		$known = get_option( 'aca_known_features', array() );
		$known = is_array( $known ) ? $known : array();

		// 从 1.1.x 升上来的站点没有这份清单，用当年的 13 个功能当基线，
		// 这样"用户手动关掉的老功能"不会被重新打开，只有真正新增的才会补上
		if ( empty( $known ) ) {
			$known = array( 'polish', 'expand', 'shrink', 'continue', 'proofread', 'outline', 'summary', 'meta_desc', 'seo_title', 'tags', 'audit', 'translate', 'bullet' );
		}

		$brand_new = array_values( array_diff( $all, $known ) );
		$enabled   = isset( $saved['enabled_features'] ) && is_array( $saved['enabled_features'] )
			? $saved['enabled_features']
			: array();

		$changed = false;
		if ( ! empty( $brand_new ) ) {
			$merged = array_values( array_unique( array_merge( $enabled, $brand_new ) ) );
			if ( $merged !== $enabled ) {
				$saved['enabled_features'] = $merged;
				update_option( ACA_OPTION_KEY, $saved );
				$changed = true;
			}
		}

		if ( array_diff( $all, $known ) || array_diff( $known, $all ) ) {
			update_option( 'aca_known_features', $all );
		}

		return $changed;
	}

	public static function get_currency_symbol() {
		$settings = self::get_settings();
		return 'USD' === $settings['currency'] ? '$' : '¥';
	}

	/**
	 * 按设置的单价估算一次调用的花费（单位：货币元）
	 *
	 * @param array $usage prompt_tokens / completion_tokens / total_tokens
	 * @param array $settings 可传外部覆盖值，默认读库
	 * @return float
	 */
	public static function calc_cost( $usage, $settings = null ) {
		if ( null === $settings ) {
			$settings = self::get_settings();
		}

		$price_in  = isset( $settings['price_input'] ) ? (float) $settings['price_input'] : 0;
		$price_out = isset( $settings['price_output'] ) ? (float) $settings['price_output'] : 0;

		if ( $price_in <= 0 && $price_out <= 0 ) {
			return 0.0;
		}

		$prompt_tokens     = isset( $usage['prompt_tokens'] ) ? (float) $usage['prompt_tokens'] : 0;
		$completion_tokens = isset( $usage['completion_tokens'] ) ? (float) $usage['completion_tokens'] : 0;

		return ( $prompt_tokens / 1000000 * $price_in ) + ( $completion_tokens / 1000000 * $price_out );
	}

	/**
	 * 格式化金额。小额保留 4 位，免得全显示成 0.00
	 *
	 * @param float $amount
	 * @return string
	 */
	public static function format_cost( $amount ) {
		$amount = (float) $amount;
		$symbol = self::get_currency_symbol();

		if ( $amount > 0 && $amount < 0.01 ) {
			return $symbol . number_format_i18n( $amount, 4 );
		}
		return $symbol . number_format_i18n( $amount, 2 );
	}

	public function register_menu() {
		add_options_page(
			__( 'AI 文章润色助手设置', 'ai-content-assistant' ),
			__( 'AI 润色助手', 'ai-content-assistant' ),
			'manage_options',
			'aca-settings',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings() {
		register_setting( 'aca_settings_group', ACA_OPTION_KEY );
	}

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '权限不足', 'ai-content-assistant' ) );
		}
		check_admin_referer( 'aca_save_settings_action', 'aca_nonce' );

		$existing = self::get_settings();

		$base_url  = isset( $_POST['api_base_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['api_base_url'] ) ) ) : '';
		// 1.2.1 安全修复：只接受 http/https，挡掉 file:// / gopher:// 等协议
		if ( '' !== $base_url && '' === ACA_Text::safe_http_url( $base_url ) ) {
			$base_url = '';
		}
		$model     = isset( $_POST['model'] ) ? sanitize_text_field( wp_unslash( $_POST['model'] ) ) : 'gpt-3.5-turbo';
		$temp      = isset( $_POST['temperature'] ) ? (float) $_POST['temperature'] : 0.7;
		$maxtok    = isset( $_POST['max_tokens'] ) ? absint( $_POST['max_tokens'] ) : 2000;
		$timeout   = isset( $_POST['timeout'] ) ? absint( $_POST['timeout'] ) : 60;
		$quota     = isset( $_POST['daily_quota'] ) ? absint( $_POST['daily_quota'] ) : 0;
		$retention = isset( $_POST['log_retention_days'] ) ? absint( $_POST['log_retention_days'] ) : 30;
		$purge_on_uninstall = isset( $_POST['purge_on_uninstall'] ) && '1' === $_POST['purge_on_uninstall'];

		// 功能白名单直接从内置功能表里取，以后加功能不用再改这里
		$features_all = self::get_all_feature_keys();
		$features     = array();
		if ( isset( $_POST['enabled_features'] ) && is_array( $_POST['enabled_features'] ) ) {
			foreach ( wp_unslash( $_POST['enabled_features'] ) as $f ) {
				$f = sanitize_key( $f );
				if ( in_array( $f, $features_all, true ) ) {
					$features[] = $f;
				}
			}
		}

		$styles = array_keys( ACA_Prompts::get_styles() );
		$style  = isset( $_POST['default_style'] ) ? sanitize_key( $_POST['default_style'] ) : 'default';
		if ( ! in_array( $style, $styles, true ) ) {
			$style = 'default';
		}

		$price_in  = isset( $_POST['price_input'] ) ? (float) $_POST['price_input'] : 0;
		$price_out = isset( $_POST['price_output'] ) ? (float) $_POST['price_output'] : 0;
		$currency  = isset( $_POST['currency'] ) && 'USD' === $_POST['currency'] ? 'USD' : 'CNY';

		$max_input   = isset( $_POST['max_input_chars'] ) ? absint( $_POST['max_input_chars'] ) : 8000;
		$retry_count = isset( $_POST['retry_count'] ) ? absint( $_POST['retry_count'] ) : 1;
		$min_int     = isset( $_POST['min_interval'] ) ? absint( $_POST['min_interval'] ) : 0;

		$new_settings = array(
			'api_base_url'       => $base_url,
			'model'              => $model,
			'temperature'        => max( 0, min( 2, $temp ) ),
			'max_tokens'         => max( 1, min( 32000, $maxtok ) ),
			'timeout'            => max( 5, min( 300, $timeout ) ),
			'enabled_features'   => $features,
			'daily_quota'        => $quota,
			'log_retention_days' => max( 0, min( 365, $retention ) ),
			'purge_on_uninstall' => $purge_on_uninstall,
			'api_key_encrypted'  => $existing['api_key_encrypted'],

			'default_style'      => $style,
			'price_input'        => max( 0, $price_in ),
			'price_output'       => max( 0, $price_out ),
			'currency'           => $currency,
			'auto_update'        => isset( $_POST['auto_update'] ) && '1' === $_POST['auto_update'],

			'max_input_chars'    => max( 1000, min( 30000, $max_input ) ),
			'retry_count'        => max( 0, min( 3, $retry_count ) ),
			'min_interval'       => max( 0, min( 60, $min_int ) ),
			'strip_markdown'     => isset( $_POST['strip_markdown'] ) && '1' === $_POST['strip_markdown'],
		);

		// 仅当用户填写了新密钥时才更新加密值；留空则保留原有密钥（避免每次保存都要求重新输入）
		if ( isset( $_POST['api_key'] ) ) {
			$raw_key = trim( wp_unslash( $_POST['api_key'] ) );
			if ( '' !== $raw_key && '********' !== $raw_key ) {
				$encrypted = ACA_Crypto::encrypt( $raw_key );
				if ( false !== $encrypted ) {
					$new_settings['api_key_encrypted'] = $encrypted;
				}
			}
		}

		// 支持一键清除密钥
		if ( isset( $_POST['clear_api_key'] ) && '1' === $_POST['clear_api_key'] ) {
			$new_settings['api_key_encrypted'] = '';
		}

		update_option( ACA_OPTION_KEY, $new_settings );
		update_option( 'aca_known_features', $features_all );

		// 接口配置变了，缓存的 Release 信息就过期了；顺手把熔断和并发锁也清掉
		delete_transient( ACA_Updater::CACHE_KEY );
		delete_transient( 'aca_api_breaker' );
		delete_transient( 'aca_api_fail_count' );
		delete_site_transient( 'update_plugins' );

		wp_safe_redirect( add_query_arg( array( 'page' => 'aca-settings', 'aca_updated' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	// 走 admin-post 而不是纯 ajax，图个能直接跳转回设置页带 nonce 的方便；
	// 前端用 $.post 调这个 URL，返回还是标准 JSON。
	// 这里刻意不去读数据库里已保存的设置——用户填完表单还没点保存就点"测试连接"
	// 是很常见的操作，直接用表单里当前的值测，别逼着人先保存一次。
	public function handle_test_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( '权限不足', 'ai-content-assistant' ) ), 403 );
		}
		check_admin_referer( 'aca_test_connection_action', 'aca_nonce' );

		$overrides = array();

		if ( isset( $_POST['api_base_url'] ) && '' !== trim( wp_unslash( $_POST['api_base_url'] ) ) ) {
			$candidate = esc_url_raw( trim( wp_unslash( $_POST['api_base_url'] ) ) );
			// 1.2.1 安全修复：测试连接同样只允许 http/https
			if ( '' !== ACA_Text::safe_http_url( $candidate ) ) {
				$overrides['base_url'] = $candidate;
			}
		}

		if ( isset( $_POST['model'] ) && '' !== trim( wp_unslash( $_POST['model'] ) ) ) {
			$overrides['model'] = sanitize_text_field( wp_unslash( $_POST['model'] ) );
		}

		// 密钥框里显示的是掩码占位符，真填了新密钥才覆盖，否则用库里已保存的（如果有的话）
		if ( isset( $_POST['api_key'] ) ) {
			$raw_key = trim( wp_unslash( $_POST['api_key'] ) );
			if ( '' !== $raw_key ) {
				$overrides['api_key'] = $raw_key;
			}
		}

		$result = ACA_AI_Client::instance()->test_connection( $overrides );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array(
				'message' => $result->get_error_message(),
				'code'    => $result->get_error_code(),
			) );
		}

		wp_send_json_success( array( 'message' => __( '连接成功！', 'ai-content-assistant' ), 'reply' => $result ) );
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings     = self::get_settings();
		$has_key      = ! empty( $settings['api_key_encrypted'] );
		$masked       = '';
		if ( $has_key ) {
			$decrypted = self::get_decrypted_api_key();
			$masked    = $decrypted ? ACA_Crypto::mask( $decrypted ) : __( '（无法解密，请重新填写）', 'ai-content-assistant' );
		}

		include ACA_PLUGIN_DIR . 'includes/views/settings-page.php';
	}
}
