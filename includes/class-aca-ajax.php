<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// 编辑器面板发过来的请求都走这一个入口
class ACA_Ajax {

	private static $instance = null;

	const LOCK_TTL = 45; // 单次请求最长占用秒数，超时自动释放

	private $lock_key = '';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_aca_process_text', array( $this, 'handle_process_text' ) );
		add_action( 'wp_ajax_aca_apply_meta', array( $this, 'handle_apply_meta' ) );
		add_action( 'wp_ajax_aca_refresh_nonce', array( $this, 'handle_refresh_nonce' ) );
	}

	/**
	 * nonce 过期是编辑器里最常见的一种"突然不能用了"。
	 * 这里不直接 die，返回一个带 code 的 JSON，前端拿到后刷新 nonce 重试一次。
	 */
	private function verify_nonce() {
		if ( check_ajax_referer( 'aca_editor_nonce', 'nonce', false ) ) {
			return true;
		}
		wp_send_json_error(
			array(
				'message' => __( '页面停留太久，安全校验已过期。点一次"重试"即可（会自动换新校验码），还不行就刷新编辑页。', 'ai-content-assistant' ),
				'code'    => 'aca_bad_nonce',
			),
			403
		);
		return false;
	}

	/**
	 * 同一个用户同一篇文章同时只允许一个请求，避免连点导致重复扣费
	 *
	 * @param int $user_id
	 * @param int $post_id
	 * @return bool
	 */
	private function acquire_lock( $user_id, $post_id ) {
		$key = 'aca_lock_' . (int) $user_id . '_' . (int) $post_id;

		if ( get_transient( $key ) ) {
			return false;
		}

		set_transient( $key, time(), self::LOCK_TTL );
		$this->lock_key = $key;

		return true;
	}

	private function release_lock() {
		if ( '' !== $this->lock_key ) {
			delete_transient( $this->lock_key );
			$this->lock_key = '';
		}
	}

	/**
	 * 统一的失败出口，保证锁一定被释放
	 *
	 * @param string $message
	 * @param string $code
	 * @param int    $status
	 */
	private function fail( $message, $code = '', $status = 200 ) {
		$this->release_lock();
		wp_send_json_error(
			array(
				'message' => $message,
				'code'    => $code,
			),
			$status
		);
	}

	public function handle_process_text() {
		if ( ! $this->verify_nonce() ) {
			return;
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			$this->fail( __( '权限不足。', 'ai-content-assistant' ), 'aca_forbidden', 403 );
		}

		$feature = isset( $_POST['feature'] ) ? sanitize_text_field( wp_unslash( $_POST['feature'] ) ) : '';
		$content = isset( $_POST['content'] ) ? wp_unslash( $_POST['content'] ) : '';
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$lang    = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
		$style   = isset( $_POST['style'] ) ? sanitize_key( $_POST['style'] ) : 'default';

		if ( empty( $feature ) || '' === trim( (string) $content ) ) {
			$this->fail( __( '缺少必要参数：功能类型或文本内容为空。', 'ai-content-assistant' ), 'aca_bad_request' );
		}

		// 只允许内置功能或已存在的自定义模板，防止拿这个接口乱发指令
		$allowed = array_keys( ACA_Prompts::get_builtin_prompts() );
		if ( 0 === strpos( $feature, 'custom_' ) ) {
			$customs = ACA_Prompts::get_custom_prompts();
			if ( ! is_array( $customs ) || ! isset( $customs[ substr( $feature, 7 ) ] ) ) {
				$this->fail( __( '自定义模板不存在。', 'ai-content-assistant' ), 'aca_bad_feature' );
			}
		} elseif ( ! in_array( $feature, $allowed, true ) ) {
			$this->fail( __( '不支持的功能类型。', 'ai-content-assistant' ), 'aca_bad_feature' );
		}

		$settings = ACA_Settings::get_settings();

		// 被管理员关掉的功能就别让前端绕过开关直接调
		if ( 0 !== strpos( $feature, 'custom_' ) && ! in_array( $feature, (array) $settings['enabled_features'], true ) ) {
			$this->fail( __( '该功能已在设置中被关闭。', 'ai-content-assistant' ), 'aca_feature_disabled' );
		}

		// 有 post_id 时校验一下文章是否真的存在、用户能否编辑
		if ( $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post ) {
				$post_id = 0;
			} elseif ( ! current_user_can( 'edit_post', $post_id ) ) {
				$this->fail( __( '你没有编辑这篇文章的权限。', 'ai-content-assistant' ), 'aca_forbidden', 403 );
			}
		}

		// 内容长度保护（防止超大文章一次性提交导致超时/超额），上限可在设置里调
		$content = wp_strip_all_tags( (string) $content );
		$content = trim( $content );
		if ( '' === $content ) {
			$this->fail( __( '提交的内容是空的，可能选区只包含图片或格式符号。', 'ai-content-assistant' ), 'aca_empty_input' );
		}

		$max_input = isset( $settings['max_input_chars'] ) ? (int) $settings['max_input_chars'] : 8000;
		$max_input = max( 1000, min( 30000, $max_input ) );
		$truncated_input = false;
		if ( ACA_Text::length( $content ) > $max_input ) {
			$content         = ACA_Text::truncate( $content, $max_input );
			$truncated_input = true;
		}

		$user_id = get_current_user_id();

		// 连点保护：同一用户同一篇文章同时只能跑一个请求
		if ( ! $this->acquire_lock( $user_id, $post_id ) ) {
			$this->fail( __( '上一次请求还在处理中，等它出结果再点，别连点（连点会重复扣费）。', 'ai-content-assistant' ), 'aca_busy', 429 );
		}

		// 最小调用间隔，防止脚本刷接口
		$min_interval = isset( $settings['min_interval'] ) ? (int) $settings['min_interval'] : 0;
		if ( $min_interval > 0 ) {
			$last_key = 'aca_last_call_' . (int) $user_id;
			$last     = (int) get_transient( $last_key );
			if ( $last && ( time() - $last ) < $min_interval ) {
				$this->fail(
					sprintf(
						/* translators: %d: 秒 */
						__( '操作太快了，%d 秒内只能提交一次，稍等一下再试。', 'ai-content-assistant' ),
						$min_interval
					),
					'aca_too_fast',
					429
				);
			}
		}

		// 每日额度检查
		if ( ! empty( $settings['daily_quota'] ) ) {
			$used = ACA_Logger::get_today_count_for_user( $user_id );
			if ( $used >= (int) $settings['daily_quota'] ) {
				$this->fail(
					sprintf(
						/* translators: %d: 上限次数 */
						__( '今日调用次数已达上限（%d 次），请明天再试。', 'ai-content-assistant' ),
						(int) $settings['daily_quota']
					),
					'quota_exceeded'
				);
			}
		}

		$styles = array_keys( ACA_Prompts::get_styles() );
		if ( ! in_array( $style, $styles, true ) ) {
			$style = 'default';
		}

		$title = $post_id ? get_the_title( $post_id ) : '';
		if ( '' === trim( (string) $title ) ) {
			$title = __( '（无标题）', 'ai-content-assistant' );
		}

		$extra = array(
			'style' => $style,
			'title' => $title,
		);
		if ( 'translate' === $feature && '' !== $lang ) {
			$extra['lang'] = $lang;
		}

		$messages = ACA_Prompts::build_messages( $feature, $content, $extra );

		if ( is_wp_error( $messages ) ) {
			ACA_Logger::log( $user_id, $post_id, $feature, array(), 'failed', $messages->get_error_message() );
			$this->fail( $messages->get_error_message(), $messages->get_error_code() );
		}

		set_transient( 'aca_last_call_' . (int) $user_id, time(), MINUTE_IN_SECONDS );

		$result = ACA_AI_Client::instance()->chat( $messages );

		if ( is_wp_error( $result ) ) {
			ACA_Logger::log(
				$user_id,
				$post_id,
				$feature,
				array(),
				'failed',
				$result->get_error_message(),
				array( 'model' => $settings['model'] )
			);
			$this->fail( $result->get_error_message(), $result->get_error_code() );
		}

		$cost = ACA_Settings::calc_cost( $result['usage'], $settings );

		ACA_Logger::log(
			$user_id,
			$post_id,
			$feature,
			$result['usage'],
			'success',
			'',
			array(
				'model' => $settings['model'],
				'cost'  => $cost,
				'style' => $style,
			)
		);

		$this->release_lock();

		// 返回结果的同时带上用量与结果统计，前端可展示 token 消耗 / 字数
		wp_send_json_success( array(
			'result'      => $result['content'],
			'usage'       => $result['usage'],
			'char_count'  => ACA_Text::length( $result['content'] ),
			'apply'       => ACA_Prompts::get_apply_mode( $feature ),
			'feature'     => $feature,
			'truncated'   => ! empty( $result['truncated'] ),
			'input_cut'   => $truncated_input,
			'meta'        => array(
				'total_tokens' => isset( $result['usage']['total_tokens'] ) ? (int) $result['usage']['total_tokens'] : 0,
				'cost'         => $cost,
				'cost_text'    => $cost > 0 ? ACA_Settings::format_cost( $cost ) : '',
				'model'        => $settings['model'],
			),
		) );
	}

	/**
	 * 把生成结果直接写进文章的服务端字段：SEO 描述 / 标签 / URL 别名 / 摘要
	 *
	 * 这些字段前端不一定有对应输入框（比如没装 SEO 插件、屏幕选项里关了摘要），
	 * 服务端写一次最稳。
	 */
	public function handle_apply_meta() {
		if ( ! $this->verify_nonce() ) {
			return;
		}

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$field   = isset( $_POST['field'] ) ? sanitize_key( $_POST['field'] ) : '';
		$value   = isset( $_POST['value'] ) ? trim( wp_unslash( $_POST['value'] ) ) : '';

		if ( ! $post_id || ! in_array( $field, array( 'meta', 'tags', 'slug', 'excerpt' ), true ) ) {
			$this->fail( __( '参数不完整。', 'ai-content-assistant' ), 'aca_bad_request' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			$this->fail( __( '权限不足。', 'ai-content-assistant' ), 'aca_forbidden', 403 );
		}
		if ( '' === $value ) {
			$this->fail( __( '内容为空，没什么可保存的。', 'ai-content-assistant' ), 'aca_empty_input' );
		}

		if ( 'tags' === $field ) {
			$tags = ACA_Text::split_list( $value, 12 );

			if ( empty( $tags ) ) {
				$this->fail( __( '没解析出有效标签。', 'ai-content-assistant' ), 'aca_bad_tags' );
			}

			$result = wp_set_post_tags( $post_id, $tags, true );
			if ( is_wp_error( $result ) ) {
				$this->fail( $result->get_error_message(), 'aca_save_failed' );
			}

			wp_send_json_success( array(
				'message' => sprintf(
					/* translators: %s: 标签列表 */
					__( '已添加标签：%s', 'ai-content-assistant' ),
					implode( '、', $tags )
				),
				'tags'    => $tags,
			) );
		}

		if ( 'slug' === $field ) {
			$slug = ACA_Text::slugify( $value );
			if ( '' === $slug ) {
				$this->fail( __( '这段内容没法生成有效的别名，手动填一下或换个说法重试。', 'ai-content-assistant' ), 'aca_bad_slug' );
			}

			// 别名重复时 WordPress 会自动加 -2，这里先看一眼有没有被占
			$existing = get_page_by_path( $slug, OBJECT, get_post_type( $post_id ) );
			$notice   = '';
			if ( $existing && (int) $existing->ID !== (int) $post_id ) {
				$slug  .= '-' . $post_id;
				$notice = __( '（该别名已被占用，已自动加上文章 ID 区分）', 'ai-content-assistant' );
			}

			$updated = wp_update_post(
				array(
					'ID'        => $post_id,
					'post_name' => $slug,
				),
				true
			);
			if ( is_wp_error( $updated ) ) {
				$this->fail( $updated->get_error_message(), 'aca_save_failed' );
			}

			wp_send_json_success( array(
				'message' => sprintf(
					/* translators: %s: 别名 */
					__( 'URL 别名已设为 %s', 'ai-content-assistant' ),
					$slug
				) . $notice,
				'slug'    => $slug,
			) );
		}

		if ( 'excerpt' === $field ) {
			$excerpt = wp_kses_post( $value );
			$updated = wp_update_post(
				array(
					'ID'           => $post_id,
					'post_excerpt' => $excerpt,
				),
				true
			);
			if ( is_wp_error( $updated ) ) {
				$this->fail( $updated->get_error_message(), 'aca_save_failed' );
			}
			wp_send_json_success( array( 'message' => __( '已写入文章摘要。', 'ai-content-assistant' ) ) );
		}

		// meta description：哪个 SEO 插件在用就写哪个，都没有就存自己的字段
		$value = sanitize_text_field( $value );
		$saved = array();

		if ( defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' ) ) {
			update_post_meta( $post_id, '_yoast_wpseo_metadesc', $value );
			$saved[] = 'Yoast SEO';
		}
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			update_post_meta( $post_id, 'rank_math_description', $value );
			$saved[] = 'Rank Math';
		}
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			update_post_meta( $post_id, '_aioseo_description', $value );
			$saved[] = 'All in One SEO';
		}

		update_post_meta( $post_id, '_aca_meta_description', $value );

		// 顺手同步到 WordPress 原生摘要，未装 SEO 插件时也有地方可用
		$post = get_post( $post_id );
		if ( $post && '' === trim( (string) $post->post_excerpt ) ) {
			wp_update_post( array(
				'ID'           => $post_id,
				'post_excerpt' => $value,
			) );
		}

		wp_send_json_success( array(
			'message' => $saved
				? sprintf(
					/* translators: %s: SEO 插件名 */
					__( '已写入 %s 的描述字段。', 'ai-content-assistant' ),
					implode( ' / ', $saved )
				)
				: __( '未检测到 SEO 插件，已存为插件自定义字段并同步到摘要。', 'ai-content-assistant' ),
			'targets' => $saved,
		) );
	}

	/**
	 * 前端 nonce 过期后换一个新的，不用刷新整页
	 */
	public function handle_refresh_nonce() {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( '登录状态已失效，请重新登录。', 'ai-content-assistant' ), 'code' => 'aca_forbidden' ), 403 );
		}
		wp_send_json_success( array( 'nonce' => wp_create_nonce( 'aca_editor_nonce' ) ) );
	}
}
