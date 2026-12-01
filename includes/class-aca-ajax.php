<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// 编辑器面板发过来的请求都走这一个入口
class ACA_Ajax {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_aca_process_text', array( $this, 'handle_process_text' ) );
		add_action( 'wp_ajax_aca_apply_meta', array( $this, 'handle_apply_meta' ) );
	}

	public function handle_process_text() {
		check_ajax_referer( 'aca_editor_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( '权限不足。', 'ai-content-assistant' ) ), 403 );
		}

		$feature = isset( $_POST['feature'] ) ? sanitize_text_field( wp_unslash( $_POST['feature'] ) ) : '';
		$content = isset( $_POST['content'] ) ? wp_unslash( $_POST['content'] ) : '';
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$lang    = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
		$style   = isset( $_POST['style'] ) ? sanitize_key( $_POST['style'] ) : 'default';

		if ( empty( $feature ) || '' === trim( $content ) ) {
			wp_send_json_error( array( 'message' => __( '缺少必要参数：功能类型或文本内容为空。', 'ai-content-assistant' ) ) );
		}

		// 只允许内置功能或已存在的自定义模板，防止拿这个接口乱发指令
		$allowed = array_keys( ACA_Prompts::get_builtin_prompts() );
		if ( 0 === strpos( $feature, 'custom_' ) ) {
			$customs = ACA_Prompts::get_custom_prompts();
			if ( ! isset( $customs[ substr( $feature, 7 ) ] ) ) {
				wp_send_json_error( array( 'message' => __( '自定义模板不存在。', 'ai-content-assistant' ) ) );
			}
		} elseif ( ! in_array( $feature, $allowed, true ) ) {
			wp_send_json_error( array( 'message' => __( '不支持的功能类型。', 'ai-content-assistant' ) ) );
		}

		$settings = ACA_Settings::get_settings();

		// 被管理员关掉的功能就别让前端绕过开关直接调
		if ( 0 !== strpos( $feature, 'custom_' ) && ! in_array( $feature, (array) $settings['enabled_features'], true ) ) {
			wp_send_json_error( array( 'message' => __( '该功能已在设置中被关闭。', 'ai-content-assistant' ) ) );
		}

		// 内容长度保护（防止超大文章一次性提交导致超时/超额）
		$content = wp_strip_all_tags( $content );
		if ( mb_strlen( $content ) > 12000 ) {
			$content = mb_substr( $content, 0, 12000 );
		}

		// 每日额度检查
		$user_id = get_current_user_id();

		if ( ! empty( $settings['daily_quota'] ) ) {
			$used = ACA_Logger::get_today_count_for_user( $user_id );
			if ( $used >= (int) $settings['daily_quota'] ) {
				wp_send_json_error( array( 'message' => __( '今日调用次数已达上限，请明天再试。', 'ai-content-assistant' ), 'code' => 'quota_exceeded' ) );
			}
		}

		$styles = array_keys( ACA_Prompts::get_styles() );
		if ( ! in_array( $style, $styles, true ) ) {
			$style = 'default';
		}

		$extra = array( 'style' => $style );
		if ( 'translate' === $feature && $lang ) {
			$extra['lang'] = $lang;
		}

		// 支持在 Prompt 模板里用 {TITLE} 占位符引用当前文章标题，让指令更贴合上下文
		$messages = ACA_Prompts::build_messages( $feature, $content, $extra );

		if ( is_wp_error( $messages ) ) {
			ACA_Logger::log( $user_id, $post_id, $feature, array(), 'failed', $messages->get_error_message() );
			wp_send_json_error( array( 'message' => $messages->get_error_message() ) );
		}

		// 全文处理时把 {TITLE} 替换成文章当前标题；没有标题就用"（无标题）"兜底
		if ( strpos( wp_json_encode( $messages ), '{TITLE}' ) !== false ) {
			$title = get_the_title( $post_id );
			if ( '' === trim( (string) $title ) ) {
				$title = __( '（无标题）', 'ai-content-assistant' );
			}
			foreach ( $messages as &$m ) {
				if ( is_array( $m ) && isset( $m['content'] ) ) {
					$m['content'] = str_replace( '{TITLE}', $title, (string) $m['content'] );
				}
			}
			unset( $m );
		}

		$result = ACA_AI_Client::instance()->chat( $messages );

		if ( is_wp_error( $result ) ) {
			ACA_Logger::log( $user_id, $post_id, $feature, array(), 'failed', $result->get_error_message() );
			wp_send_json_error( array(
				'message' => $result->get_error_message(),
				'code'    => $result->get_error_code(),
			) );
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

		// 返回结果的同时带上用量与结果统计，前端可展示 token 消耗 / 字数
		wp_send_json_success( array(
			'result'     => $result['content'],
			'usage'      => $result['usage'],
			'char_count' => mb_strlen( $result['content'] ),
			'apply'      => ACA_Prompts::get_apply_mode( $feature ),
			'feature'    => $feature,
			'meta'       => array(
				'total_tokens' => isset( $result['usage']['total_tokens'] ) ? (int) $result['usage']['total_tokens'] : 0,
				'cost'         => $cost,
				'cost_text'    => $cost > 0 ? ACA_Settings::format_cost( $cost ) : '',
				'model'        => $settings['model'],
			),
		) );
	}

	/**
	 * 把生成结果直接写进文章的 SEO 描述字段或标签
	 *
	 * 只处理"服务端才有办法写"的字段：SEO 插件用自己的 meta key，
	 * 标签要调 wp_set_post_tags。摘要和标题前端就能填，不走这里。
	 */
	public function handle_apply_meta() {
		check_ajax_referer( 'aca_editor_nonce', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$field   = isset( $_POST['field'] ) ? sanitize_key( $_POST['field'] ) : '';
		$value   = isset( $_POST['value'] ) ? trim( wp_unslash( $_POST['value'] ) ) : '';

		if ( ! $post_id || ! in_array( $field, array( 'meta', 'tags' ), true ) ) {
			wp_send_json_error( array( 'message' => __( '参数不完整。', 'ai-content-assistant' ) ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( '权限不足。', 'ai-content-assistant' ) ), 403 );
		}
		if ( '' === $value ) {
			wp_send_json_error( array( 'message' => __( '内容为空，没什么可保存的。', 'ai-content-assistant' ) ) );
		}

		if ( 'tags' === $field ) {
			// 逗号可能是中文的，统一一下再拆
			$value = str_replace( array( '，', '、', ';', '；' ), ',', $value );
			$tags  = array_filter( array_map( 'trim', explode( ',', $value ) ) );
			$tags  = array_slice( array_values( array_unique( $tags ) ), 0, 12 );

			if ( empty( $tags ) ) {
				wp_send_json_error( array( 'message' => __( '没解析出有效标签。', 'ai-content-assistant' ) ) );
			}

			$result = wp_set_post_tags( $post_id, $tags, true );
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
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
}
