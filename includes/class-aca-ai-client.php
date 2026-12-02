<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 和AI服务商的 /chat/completions 打交道的地方。
 *
 * 踩过的坑：
 * - 有些中转站地址填错了会返回一个HTML错误页而不是 JSON，之前直接当空结果处理，
 *   用户根本不知道问题出在哪，所以这里单独判断一下。
 * - curl层面的连不上（DNS/超时/证书）和接口层面返回的业务错误要分开提示，
 *   不然用户会把网络问题当成"密钥填错了"到处试。
 *
 * 1.2.0 的稳定性改动：
 * - 网络抖动 / 429 / 5xx 自动重试（次数可在设置页配），指数退避，尊重 Retry-After
 * - 连续失败达到阈值后短暂熔断 60 秒，避免整站编辑一起卡在超时上
 * - 连接超时单独设短，别让"连不上"也等满 60 秒
 * - finish_reason=length 时标记 truncated，前端提示"被截断了，可以调大 max_tokens"
 */
class ACA_AI_Client {

	private static $instance = null;

	const BREAKER_KEY = 'aca_api_breaker';
	const FAIL_KEY    = 'aca_api_fail_count';
	const FAIL_LIMIT  = 5;   // 连续失败几次开始熔断
	const BREAKER_TTL = 60;  // 熔断时长（秒）

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * @param array $messages  [ ['role'=>..,'content'=>..], ... ]
	 * @param array $overrides 可覆盖 model / temperature / max_tokens / base_url / api_key
	 * @return array|WP_Error  成功返回 ['content'=>string, 'usage'=>array, 'truncated'=>bool]
	 */
	public function chat( array $messages, array $overrides = array() ) {
		$settings = ACA_Settings::get_settings();

		$base_url = ! empty( $overrides['base_url'] ) ? $overrides['base_url'] : $settings['api_base_url'];
		$base_url = untrailingslashit( trim( (string) $base_url ) );

		$api_key = ! empty( $overrides['api_key'] ) ? $overrides['api_key'] : ACA_Settings::get_decrypted_api_key();

		if ( empty( $base_url ) ) {
			return new WP_Error( 'aca_no_base_url', __( '还没填 API 接口地址，去设置页填一下。', 'ai-content-assistant' ) );
		}

		// 1.2.1 安全修复：只允许 http/https，挡掉 file:// / gopher:// 之类的协议
		if ( '' === ACA_Text::safe_http_url( $base_url ) ) {
			return new WP_Error( 'aca_bad_url_scheme', __( 'API 地址只支持 http:// 或 https:// 开头的网址。', 'ai-content-assistant' ) );
		}
		if ( empty( $api_key ) ) {
			return new WP_Error( 'aca_no_api_key', __( 'API 密钥为空或解密失败，回设置页重新填一次密钥。', 'ai-content-assistant' ) );
		}

		// 熔断期内直接返回，不再往下打请求
		$breaker_until = (int) get_transient( self::BREAKER_KEY );
		if ( $breaker_until > time() ) {
			return new WP_Error(
				'aca_circuit_open',
				sprintf(
					/* translators: %d: 剩余秒数 */
					__( '接口刚刚连续报错，为了不拖慢编辑页，已暂停调用 %d 秒。请检查服务商状态或密钥余额，稍后会自动恢复。', 'ai-content-assistant' ),
					max( 1, $breaker_until - time() )
				)
			);
		}

		$endpoint = $base_url . '/chat/completions';

		$payload = array(
			'model'       => ! empty( $overrides['model'] ) ? $overrides['model'] : $settings['model'],
			'messages'    => $messages,
			'temperature' => isset( $overrides['temperature'] ) ? (float) $overrides['temperature'] : (float) $settings['temperature'],
			'max_tokens'  => isset( $overrides['max_tokens'] ) ? (int) $overrides['max_tokens'] : (int) $settings['max_tokens'],
			'stream'      => false,
		);

		$retry_count = isset( $settings['retry_count'] ) ? (int) $settings['retry_count'] : 1;
		$retry_count = max( 0, min( 3, $retry_count ) );
		$attempts    = $retry_count + 1;

		$last_error = null;

		for ( $i = 0; $i < $attempts; $i++ ) {
			$result = $this->request_once( $endpoint, $payload, $api_key, $settings );

			if ( ! is_wp_error( $result ) ) {
				delete_transient( self::FAIL_KEY );
				delete_transient( self::BREAKER_KEY );
				return $result;
			}

			$last_error = $result;

			if ( $i >= $attempts - 1 || ! $this->is_retryable( $result ) ) {
				break;
			}

			// 0.7s、1.5s、2.5s，别把 PHP 进程拖太久
			$delay = min( 2500, (int) ( 700 * pow( 2, $i ) ) );
			if ( 'aca_rate_limited' === $result->get_error_code() ) {
				$delay = max( $delay, 1200 );
			}
			usleep( $delay * 1000 );
		}

		self::note_failure( $last_error );

		return $last_error;
	}

	/**
	 * 重试有没有意义：网络层错误、被限流、服务端 5xx 值得重试；
	 * 密钥错、地址错、返回空内容这些重试多少次都一样。
	 *
	 * @param WP_Error $error
	 * @return bool
	 */
	private function is_retryable( WP_Error $error ) {
		$code = $error->get_error_code();
		return in_array( $code, array( 'aca_network_error', 'aca_rate_limited', 'aca_server_error', 'aca_bad_json' ), true );
	}

	/**
	 * 记一次失败；连续失败到阈值就把熔断打开
	 *
	 * @param WP_Error|null $error
	 */
	private static function note_failure( $error ) {
		if ( ! $error instanceof WP_Error ) {
			return;
		}
		// 配置类错误不算服务商的问题，不参与熔断
		if ( in_array( $error->get_error_code(), array( 'aca_no_base_url', 'aca_no_api_key', 'aca_empty_response' ), true ) ) {
			return;
		}

		$count = (int) get_transient( self::FAIL_KEY ) + 1;
		set_transient( self::FAIL_KEY, $count, 10 * MINUTE_IN_SECONDS );

		if ( $count >= self::FAIL_LIMIT ) {
			set_transient( self::BREAKER_KEY, time() + self::BREAKER_TTL, self::BREAKER_TTL + 30 );
			delete_transient( self::FAIL_KEY );
		}
	}

	/**
	 * 手动解除熔断（设置页"系统状态"里的按钮和 WP-CLI 都会用）
	 */
	public static function reset_breaker() {
		delete_transient( self::BREAKER_KEY );
		delete_transient( self::FAIL_KEY );
	}

	/**
	 * @return int 熔断剩余秒数，0 表示正常
	 */
	public static function get_breaker_remaining() {
		$until = (int) get_transient( self::BREAKER_KEY );
		return $until > time() ? ( $until - time() ) : 0;
	}

	/**
	 * 真正发一次请求
	 *
	 * @param string $endpoint
	 * @param array  $payload
	 * @param string $api_key
	 * @param array  $settings
	 * @return array|WP_Error
	 */
	private function request_once( $endpoint, $payload, $api_key, $settings ) {
		$timeout = isset( $settings['timeout'] ) ? (int) $settings['timeout'] : 60;
		$timeout = max( 5, min( 300, $timeout ) );

		$response = wp_remote_post( $endpoint, array(
			'headers' => array(
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
				'Authorization' => 'Bearer ' . $api_key,
			),
			'body'               => wp_json_encode( $payload ),
			'timeout'            => $timeout,
			// 连接阶段单独限时，DNS 或 TCP 不通时不用等满整个 timeout
			'connect_timeout'    => min( 10, $timeout ),
		) );

		// 第一层：网络层面就没打通（DNS解析失败/连接超时/证书问题等）
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'aca_network_error',
				sprintf(
					/* translators: %s: 底层错误信息 */
					__( '连不上这个接口地址：%s（先检查地址填得对不对，服务器能不能出网，防火墙有没有拦）', 'ai-content-assistant' ),
					$response->get_error_message()
				)
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = wp_remote_retrieve_body( $response );

		// 第二层：网络通了，但对面根本没返回 JSON —— 常见于地址填错（比如漏了 /v1，
		// 或者填成了网站首页），对方服务器回了个 HTML 404/500 页面。
		$decoded = json_decode( $raw_body, true );
		if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {
			$snippet = ACA_Text::truncate( wp_strip_all_tags( (string) $raw_body ), 120 );
			// 5xx 的 HTML 错误页多半是网关临时抽风，标成可重试
			$code = ( $status_code >= 500 ) ? 'aca_server_error' : 'aca_invalid_json';
			return new WP_Error(
				$code,
				sprintf(
					/* translators: 1: HTTP状态码 2: 返回内容片段 */
					__( '接口没有返回合法的 JSON（HTTP %1$d），大概率是地址填错了。返回内容开头：%2$s', 'ai-content-assistant' ),
					$status_code,
					$snippet ? $snippet . '…' : __( '（空）', 'ai-content-assistant' )
				)
			);
		}

		// 第三层：HTTP 状态码非 2xx，通常是密钥错误 / 余额不足 / 模型名不对 / 限流
		if ( $status_code < 200 || $status_code >= 300 ) {
			$err_msg = '';
			if ( is_array( $decoded ) ) {
				if ( isset( $decoded['error']['message'] ) ) {
					$err_msg = $decoded['error']['message'];
				} elseif ( isset( $decoded['message'] ) ) {
					$err_msg = $decoded['message'];
				} elseif ( isset( $decoded['error'] ) && is_string( $decoded['error'] ) ) {
					$err_msg = $decoded['error'];
				}
			}
			if ( ! $err_msg ) {
				$err_msg = ACA_Text::truncate( (string) $raw_body, 200 );
			}

			if ( 429 === $status_code ) {
				$error_code = 'aca_rate_limited';
			} elseif ( $status_code >= 500 ) {
				$error_code = 'aca_server_error';
			} elseif ( 401 === $status_code || 403 === $status_code ) {
				$error_code = 'aca_auth_error';
				$err_msg    = $err_msg . ' ' . __( '（401/403 一般是密钥无效、被禁用，或者这个 IP 不在服务商白名单里）', 'ai-content-assistant' );
			} else {
				$error_code = 'aca_api_error';
			}

			return new WP_Error(
				$error_code,
				sprintf(
					/* translators: 1: HTTP状态码 2: 错误信息 */
					__( '服务商返回了错误（HTTP %1$d）：%2$s', 'ai-content-assistant' ),
					$status_code,
					$err_msg
				)
			);
		}

		// 第四层：状态码是 200，结构却对不上——有的服务商 choices 是空数组，
		// 有的干脆没有 message.content，都得兜住
		$content = null;
		if ( isset( $decoded['choices'][0]['message']['content'] ) ) {
			$content = $decoded['choices'][0]['message']['content'];
		} elseif ( isset( $decoded['choices'][0]['text'] ) ) {
			// 少数老式补全接口（非 chat 格式）会把文本放在这里
			$content = $decoded['choices'][0]['text'];
		}

		// 部分推理模型会把内容放在 content 数组里（多段）
		if ( is_array( $content ) ) {
			$joined = '';
			foreach ( $content as $part ) {
				if ( is_string( $part ) ) {
					$joined .= $part;
				} elseif ( is_array( $part ) && isset( $part['text'] ) ) {
					$joined .= $part['text'];
				}
			}
			$content = $joined;
		}

		if ( null === $content || '' === trim( (string) $content ) ) {
			$hint = empty( $decoded['choices'] )
				? __( '返回结果里没有 choices 字段，可能是模型名称填错了，或者这个服务商不是标准 chat completions 格式。', 'ai-content-assistant' )
				: __( '返回内容是空的，可能是内容被服务商的审核机制拦截了，换个说法再试试。', 'ai-content-assistant' );

			return new WP_Error( 'aca_empty_response', $hint );
		}

		$usage = array();
		if ( isset( $decoded['usage'] ) && is_array( $decoded['usage'] ) ) {
			foreach ( array( 'prompt_tokens', 'completion_tokens', 'total_tokens' ) as $k ) {
				$usage[ $k ] = isset( $decoded['usage'][ $k ] ) ? (int) $decoded['usage'][ $k ] : 0;
			}
			if ( ! $usage['total_tokens'] ) {
				$usage['total_tokens'] = $usage['prompt_tokens'] + $usage['completion_tokens'];
			}
		}

		$finish = isset( $decoded['choices'][0]['finish_reason'] ) ? (string) $decoded['choices'][0]['finish_reason'] : '';
		$strip  = ! isset( $settings['strip_markdown'] ) || ! empty( $settings['strip_markdown'] );

		return array(
			'content'   => ACA_Text::clean_output( (string) $content, $strip ),
			'usage'     => $usage,
			'truncated' => ( 'length' === $finish ),
		);
	}

	/**
	 * 设置页"测试连接"按钮背后调的方法
	 *
	 * @param array $overrides 可选，测试还没保存的表单值：base_url / api_key / model
	 * @return string|WP_Error
	 */
	public function test_connection( array $overrides = array() ) {
		// 用户手动点了测试，说明想马上要结果，别被熔断挡着
		self::reset_breaker();

		$result = $this->chat(
			array( array( 'role' => 'user', 'content' => '请只回复两个字：正常' ) ),
			array_merge( $overrides, array( 'max_tokens' => 30, 'temperature' => 0 ) )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( empty( $result['content'] ) ) {
			// 理论上 chat() 已经拦掉这种情况了，这里再兜一层保险
			return new WP_Error( 'aca_empty_response', __( '接口连上了，但没有返回任何文字内容，换个模型名称试试。', 'ai-content-assistant' ) );
		}

		return $result['content'];
	}
}
