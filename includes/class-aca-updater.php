<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 版本更新：直接读 GitHub 仓库的最新 Release，跟本地 ACA_VERSION 比大小。
 *
 * 不用 WordPress.org 那套，是因为插件本来就不在官方目录里卖，而 GitHub Release
 * 自带 tag + 描述的变更日志，正好能拿来当"查看详情"里的更新说明。
 *
 * 几个绕不开的点：
 * - 同一个接口不能每次进后台都调，GitHub 没登录时每个 IP 只有 60 次/小时，缓存 6 小时。
 * - GitHub 打出来的包顶层目录叫 `仓库名-版本号`，直接丢进 plugins 目录会变成一个乱七八糟
 *   的文件夹名，WordPress 会当成新插件。所以要用 upgrader_source_selection 改成当前插件目录名。
 *
 * 1.2.0 起更新源固定指向官方仓库，设置页里不再暴露"仓库地址 / GitHub Token"两项：
 * 这两个输入框除了给用户制造配置负担，还多了一个把 Token 写进 options 表的攻击面。
 * 想换源（比如自己 fork 维护）用 `aca_update_repo` 过滤器，一行代码的事。
 */
class ACA_Updater {

	// 官方仓库。改这里或挂 aca_update_repo 过滤器都行
	const DEFAULT_REPO = 'XINYUCloud/ai-f-assistant.1.0.3';

	const CACHE_KEY = 'aca_latest_release';
	const CACHE_TTL = 6 * HOUR_IN_SECONDS;
	const ERROR_TTL = 10 * MINUTE_IN_SECONDS;

	private static $instance = null;

	// 单次请求内复用，避免一页里好几个 filter 各调一次接口
	private $release = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'inject_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_information' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'fix_source_dir' ), 10, 4 );
		add_filter( 'auto_update_plugin', array( $this, 'maybe_auto_update' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( $this, 'flush_cache' ), 10, 2 );

		add_action( 'admin_post_aca_check_update', array( $this, 'handle_manual_check' ) );
		add_action( 'admin_notices', array( $this, 'maybe_show_update_notice' ) );

		// 每天自己刷一次版本信息：不点设置页也能在"插件"列表看到更新提示
		add_action( 'aca_daily_update_check', array( $this, 'cron_check' ) );
		if ( ! wp_next_scheduled( 'aca_daily_update_check' ) ) {
			wp_schedule_event( time() + 3 * HOUR_IN_SECONDS, 'daily', 'aca_daily_update_check' );
		}
	}

	/**
	 * 每日计划任务：强制拉一次 Release 填充缓存
	 */
	public function cron_check() {
		// 只在后台或 CRON 环境跑，前台请求没必要触发外部请求
		if ( ! is_admin() && ! ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return;
		}
		$this->get_latest_release( true );
	}

	/* ---------------------------------------------------------------------
	 * 基础信息
	 * ------------------------------------------------------------------ */

	/**
	 * 更新源仓库，固定官方仓库；需要换源用过滤器覆盖
	 *
	 * @return string
	 */
	public static function get_repo() {
		$repo = (string) self::DEFAULT_REPO;

		/**
		 * @param string $repo owner/repo
		 */
		$repo = (string) apply_filters( 'aca_update_repo', $repo );
		$repo = trim( $repo, "/ \t\n\r\0\x0B" );

		// 只接受 owner/repo，别让过滤器把整条 URL 塞进来
		if ( '' === $repo || ! preg_match( '#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo ) ) {
			return self::DEFAULT_REPO;
		}

		return $repo;
	}

	public static function get_slug() {
		return dirname( plugin_basename( ACA_PLUGIN_FILE ) );
	}

	public static function get_plugin_basename() {
		return plugin_basename( ACA_PLUGIN_FILE );
	}

	/**
	 * 私有源需要鉴权时，用过滤器补一个 Token（默认不带任何凭证）
	 *
	 * @return string
	 */
	public static function get_token() {
		$token = (string) apply_filters( 'aca_update_token', '' );
		return trim( $token );
	}

	/* ---------------------------------------------------------------------
	 * 拉 Release
	 * ------------------------------------------------------------------ */

	/**
	 * @param bool $force 忽略缓存强制拉一次
	 * @return array|WP_Error ['version','tag','name','body','published_at','html_url','package','assets']
	 */
	public function get_latest_release( $force = false ) {
		if ( ! $force && is_array( $this->release ) ) {
			return $this->release;
		}

		if ( ! $force ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) && isset( $cached['version'] ) ) {
				$this->release = $cached;
				return $cached;
			}
			if ( is_array( $cached ) && isset( $cached['error'] ) ) {
				return new WP_Error( 'aca_release_cached_error', $cached['error'] );
			}
		}

		$repo     = self::get_repo();
		$response = $this->request( 'https://api.github.com/repos/' . $repo . '/releases/latest' );

		// 有的仓库只打 tag 不发 Release，退一步读 tags
		if ( is_wp_error( $response ) && 'aca_http_404' === $response->get_error_code() ) {
			$response = $this->release_from_tags( $repo );
		}

		if ( is_wp_error( $response ) ) {
			set_transient( self::CACHE_KEY, array( 'error' => $response->get_error_message() ), self::ERROR_TTL );
			return $response;
		}

		$data = $response;

		if ( empty( $data['tag_name'] ) ) {
			$msg = __( '仓库返回的数据里没有 tag 信息，检查一下设置里的仓库名是否填对。', 'ai-content-assistant' );
			set_transient( self::CACHE_KEY, array( 'error' => $msg ), self::ERROR_TTL );
			return new WP_Error( 'aca_no_tag', $msg );
		}

		$version = ltrim( (string) $data['tag_name'], 'vV' );

		$package = '';
		$assets  = array();
		if ( ! empty( $data['assets'] ) && is_array( $data['assets'] ) ) {
			foreach ( $data['assets'] as $asset ) {
				if ( empty( $asset['browser_download_url'] ) ) {
					continue;
				}
				if ( '.zip' !== substr( strtolower( (string) $asset['name'] ), -4 ) ) {
					continue;
				}
				$assets[] = array(
					'name' => $asset['name'],
					'url'  => $asset['browser_download_url'],
					'size' => isset( $asset['size'] ) ? (int) $asset['size'] : 0,
				);
			}
		}
		if ( ! empty( $assets ) ) {
			// 优先用发版时上传的成品包，里面目录结构是规整的
			$package = $assets[0]['url'];
		} elseif ( ! empty( $data['zipball_url'] ) ) {
			$package = $data['zipball_url'];
		}

		$release = array(
			'version'      => $version,
			'tag'          => (string) $data['tag_name'],
			'name'         => isset( $data['name'] ) && '' !== $data['name'] ? $data['name'] : (string) $data['tag_name'],
			'body'         => isset( $data['body'] ) ? (string) $data['body'] : '',
			'published_at' => isset( $data['published_at'] ) ? (string) $data['published_at'] : '',
			'html_url'     => isset( $data['html_url'] ) ? (string) $data['html_url'] : 'https://github.com/' . $repo . '/releases',
			'package'      => $package,
			'assets'       => $assets,
			'prerelease'   => ! empty( $data['prerelease'] ),
			'fetched_at'   => time(),
		);

		$this->release = $release;
		set_transient( self::CACHE_KEY, $release, self::CACHE_TTL );

		return $release;
	}

	/**
	 * 没有 Release 时退回读 tag 列表，至少能比版本号
	 *
	 * @param string $repo
	 * @return array|WP_Error
	 */
	private function release_from_tags( $repo ) {
		$tags = $this->request( 'https://api.github.com/repos/' . $repo . '/tags?per_page=30' );

		if ( is_wp_error( $tags ) ) {
			return $tags;
		}
		if ( empty( $tags ) || ! is_array( $tags ) ) {
			return new WP_Error( 'aca_no_release', __( '仓库里既没有 Release 也没有 Tag，没法比较版本。', 'ai-content-assistant' ) );
		}

		$best = null;
		foreach ( $tags as $tag ) {
			if ( empty( $tag['name'] ) ) {
				continue;
			}
			if ( null === $best || version_compare( ltrim( $tag['name'], 'vV' ), ltrim( $best['name'], 'vV' ), '>' ) ) {
				$best = $tag;
			}
		}

		if ( null === $best ) {
			return new WP_Error( 'aca_no_release', __( '仓库里没有可用的版本标签。', 'ai-content-assistant' ) );
		}

		return array(
			'tag_name'     => $best['name'],
			'name'         => $best['name'],
			'body'         => '',
			'published_at' => '',
			'html_url'     => isset( $best['commit']['url'] ) ? 'https://github.com/' . $repo . '/tags' : 'https://github.com/' . $repo . '/tags',
			'zipball_url'  => isset( $best['zipball_url'] ) ? $best['zipball_url'] : '',
			'assets'       => array(),
		);
	}

	/**
	 * @param string $url
	 * @return array|WP_Error
	 */
	private function request( $url ) {
		$args = array(
			'timeout' => 15,
			'headers' => array(
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'AI-Content-Assistant/' . ACA_VERSION . '; ' . home_url(),
			),
		);

		$token = self::get_token();
		if ( '' !== $token ) {
			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}

		$response = wp_remote_get( $url, $args );

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'aca_release_network',
				sprintf(
					/* translators: %s: 底层错误信息 */
					__( '连不上 GitHub：%s。服务器可能无法访问外网，或者被防火墙拦了。', 'ai-content-assistant' ),
					$response->get_error_message()
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( 403 === $code || 429 === $code ) {
			$remaining = wp_remote_retrieve_header( $response, 'x-ratelimit-remaining' );
			if ( '0' === (string) $remaining ) {
				return new WP_Error(
					'aca_rate_limited',
					__( 'GitHub 接口调用次数用完了（未登录时每小时 60 次，按服务器 IP 算）。过一个小时再点"立即检查更新"，或者等每日计划任务自动检查。', 'ai-content-assistant' )
				);
			}
			return new WP_Error( 'aca_http_403', __( 'GitHub 拒绝了这次请求（403）。如果是公司网络或代理拦截，换一台服务器再试。', 'ai-content-assistant' ) );
		}

		if ( 404 === $code ) {
			return new WP_Error( 'aca_http_404', __( '仓库或发行版不存在（404）。如果你是自行改过更新源的，检查一下仓库名。', 'ai-content-assistant' ) );
		}

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'aca_http_error',
				sprintf(
					/* translators: %d: HTTP 状态码 */
					__( 'GitHub 返回了 HTTP %d，稍后再试。', 'ai-content-assistant' ),
					$code
				)
			);
		}

		$decoded = json_decode( $body, true );
		if ( ! is_array( $decoded ) ) {
			return new WP_Error( 'aca_bad_json', __( 'GitHub 返回的内容不是合法 JSON。', 'ai-content-assistant' ) );
		}

		return $decoded;
	}

	/* ---------------------------------------------------------------------
	 * 比较 / 注入 WordPress 更新机制
	 * ------------------------------------------------------------------ */

	/**
	 * @return bool
	 */
	public function is_update_available() {
		$release = $this->get_latest_release();
		if ( is_wp_error( $release ) || empty( $release['package'] ) ) {
			return false;
		}
		return version_compare( $release['version'], ACA_VERSION, '>' );
	}

	/**
	 * @param mixed $transient
	 * @return mixed
	 */
	public function inject_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}

		$plugin  = self::get_plugin_basename();
		$release = $this->get_latest_release();

		if ( is_wp_error( $release ) ) {
			return $transient;
		}

		$item = (object) array(
			'id'            => 'https://github.com/' . self::get_repo(),
			'slug'          => self::get_slug(),
			'plugin'        => $plugin,
			'new_version'   => $release['version'],
			'url'           => $release['html_url'],
			'package'       => $release['package'],
			'icons'         => array(),
			'banners'       => array(),
			'banners_rtl'   => array(),
			'tested'        => '6.6',
			'requires_php'  => '7.4',
			'compatibility' => new stdClass(),
		);

		if ( version_compare( $release['version'], ACA_VERSION, '>' ) && ! empty( $release['package'] ) ) {
			$transient->response[ $plugin ] = $item;
			if ( isset( $transient->no_update[ $plugin ] ) ) {
				unset( $transient->no_update[ $plugin ] );
			}
		} else {
			if ( isset( $transient->response[ $plugin ] ) ) {
				unset( $transient->response[ $plugin ] );
			}
			$transient->no_update[ $plugin ] = $item;
		}

		return $transient;
	}

	/**
	 * 插件详情弹窗（后台"查看详情"链接）走这里，内容用 Release 说明
	 *
	 * @param mixed  $result
	 * @param string $action
	 * @param object $args
	 * @return mixed
	 */
	public function plugin_information( $result, $action, $args ) {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}
		if ( empty( $args->slug ) || self::get_slug() !== $args->slug ) {
			return $result;
		}

		$release = $this->get_latest_release();
		$version = is_wp_error( $release ) ? ACA_VERSION : $release['version'];

		$changelog = '';
		if ( ! is_wp_error( $release ) && '' !== $release['body'] ) {
			$changelog = $this->markdown_to_html( $release['body'] );
		} elseif ( is_wp_error( $release ) ) {
			$changelog = '<p>' . esc_html( $release->get_error_message() ) . '</p>';
		}
		if ( '' === $changelog ) {
			$changelog = '<p>' . esc_html__( '这个版本没有写更新说明。', 'ai-content-assistant' ) . '</p>';
		}

		$description = '<p>' . esc_html__( '在 WordPress 编辑页里直接调用 OpenAI 兼容接口写作：润色、扩写、缩写、续写、改写、通俗化、导语结尾、小标题、案例类比、校对、可读性、去冗余、逻辑梳理、事实核查、语气检查、合规扫描、术语表、目录、分层摘要、SEO 标题/Meta/关键词/别名/内链/体检、标签、翻译、社交文案、短视频脚本、邮件简报、卖点、评论回复、钩子与行动号召。', 'ai-content-assistant' ) . '</p>';
		$description .= '<p>' . sprintf(
			/* translators: %s: 当前版本号 */
			esc_html__( '当前安装版本：%s', 'ai-content-assistant' ),
			esc_html( ACA_VERSION )
		) . '</p>';

		return (object) array(
			'name'          => 'AI 文章润色助手 (AI Content Assistant)',
			'slug'          => self::get_slug(),
			'version'       => $version,
			'author'        => '<a href="https://www.fohok.xin">fohok</a>',
			'homepage'      => 'https://github.com/' . self::get_repo(),
			'requires'      => '5.8',
			'tested'        => '6.6',
			'requires_php'  => '7.4',
			'download_link' => is_wp_error( $release ) ? '' : $release['package'],
			'last_updated'  => is_wp_error( $release ) ? '' : gmdate( 'Y-m-d', strtotime( $release['published_at'] ? $release['published_at'] : 'now' ) ),
			'sections'      => array(
				'description' => $description,
				'changelog'   => $changelog,
			),
		);
	}

	/**
	 * GitHub 的包顶层目录是「仓库名-版本号」，得改回当前插件目录名，否则会被当成另一个插件
	 *
	 * @param string $source
	 * @param string $remote_source
	 * @param object $upgrader
	 * @param array  $hook_extra
	 * @return string|WP_Error
	 */
	public function fix_source_dir( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		$targets = array();
		if ( ! empty( $hook_extra['plugin'] ) ) {
			$targets[] = $hook_extra['plugin'];
		}
		if ( ! empty( $hook_extra['plugins'] ) && is_array( $hook_extra['plugins'] ) ) {
			$targets = array_merge( $targets, $hook_extra['plugins'] );
		}
		if ( ! in_array( self::get_plugin_basename(), $targets, true ) ) {
			return $source;
		}

		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			return $source;
		}

		$desired = trailingslashit( $remote_source ) . self::get_slug();

		if ( untrailingslashit( $source ) === untrailingslashit( $desired ) ) {
			return $source;
		}

		// 源目录里得有主文件，否则不是我们要的包（比如手动传错了 zip）
		if ( ! $wp_filesystem->exists( trailingslashit( $source ) . basename( self::get_plugin_basename() ) ) ) {
			return $source;
		}

		if ( $wp_filesystem->exists( $desired ) ) {
			$wp_filesystem->delete( $desired, true );
		}

		$moved = $wp_filesystem->move( untrailingslashit( $source ), untrailingslashit( $desired ), true );
		if ( ! $moved ) {
			return new WP_Error(
				'aca_rename_failed',
				__( '更新包解压后无法重命名插件目录，可能是目录权限问题。可以手动下载 zip 在后台覆盖上传。', 'ai-content-assistant' )
			);
		}

		return trailingslashit( $desired );
	}

	/**
	 * @param bool   $update
	 * @param object $item
	 * @return bool
	 */
	public function maybe_auto_update( $update, $item ) {
		if ( empty( $item->plugin ) || self::get_plugin_basename() !== $item->plugin ) {
			return $update;
		}

		$settings = ACA_Settings::get_settings();
		if ( ! empty( $settings['auto_update'] ) ) {
			return true;
		}

		return $update;
	}

	/**
	 * 更新完成后把缓存清掉，免得新装的版本还提示"有更新"
	 *
	 * @param object $upgrader
	 * @param array  $data
	 */
	public function flush_cache( $upgrader, $data ) {
		$plugins = array();
		if ( ! empty( $data['plugins'] ) && is_array( $data['plugins'] ) ) {
			$plugins = $data['plugins'];
		}
		if ( ! empty( $data['plugin'] ) ) {
			$plugins[] = $data['plugin'];
		}

		if ( in_array( self::get_plugin_basename(), $plugins, true ) ) {
			delete_transient( self::CACHE_KEY );
		}
	}

	/* ---------------------------------------------------------------------
	 * 手动检查
	 * ------------------------------------------------------------------ */

	public function handle_manual_check() {
		if ( ! current_user_can( 'update_plugins' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '权限不足', 'ai-content-assistant' ) );
		}
		check_admin_referer( 'aca_check_update_action', 'aca_nonce' );

		delete_transient( self::CACHE_KEY );

		$release = $this->get_latest_release( true );
		$result  = array(
			'time'    => time(),
			'message' => '',
			'level'   => 'success',
		);

		if ( is_wp_error( $release ) ) {
			$result['level']   = 'error';
			$result['message'] = $release->get_error_message();
		} else {
			$result['latest'] = $release['version'];
			if ( version_compare( $release['version'], ACA_VERSION, '>' ) ) {
				$result['message'] = sprintf(
					/* translators: 1: 最新版本 2: 当前版本 */
					__( '发现新版本 %1$s（当前 %2$s），可以到「插件」页面点更新。', 'ai-content-assistant' ),
					$release['version'],
					ACA_VERSION
				);
			} else {
				$result['message'] = sprintf(
					/* translators: %s: 当前版本 */
					__( '已是最新版本（%s）。', 'ai-content-assistant' ),
					ACA_VERSION
				);
			}
		}

		set_transient( 'aca_update_check_result', $result, 5 * MINUTE_IN_SECONDS );

		// 让"插件"页面的更新列表立刻按新结果刷新
		delete_site_transient( 'update_plugins' );

		wp_safe_redirect( add_query_arg( array( 'page' => 'aca-settings', 'aca_tab' => 'update' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	public function maybe_show_update_notice() {
		if ( ! current_user_can( 'update_plugins' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// 设置页自己那条提示更详细，别重复弹
		$screen = get_current_screen();
		if ( $screen && 'settings_page_aca-settings' === $screen->id ) {
			return;
		}

		if ( ! $this->is_update_available() ) {
			return;
		}

		$release  = $this->get_latest_release();
		$settings = admin_url( 'options-general.php?page=aca-settings' );

		printf(
			'<div class="notice notice-info"><p>%s <a href="%s">%s</a> | <a href="%s">%s</a></p></div>',
			sprintf(
				/* translators: 1: 最新版本 2: 当前版本 */
				esc_html__( 'AI 文章润色助手 有可用更新：%1$s（当前 %2$s）。', 'ai-content-assistant' ),
				esc_html( $release['version'] ),
				esc_html( ACA_VERSION )
			),
			esc_url( admin_url( 'plugins.php' ) ),
			esc_html__( '去更新', 'ai-content-assistant' ),
			esc_url( $settings ),
			esc_html__( '查看更新说明', 'ai-content-assistant' )
		);
	}

	/* ---------------------------------------------------------------------
	 * 小工具
	 * ------------------------------------------------------------------ */

	/**
	 * Release 说明是 Markdown，这里不引第三方库，够用的子集转一下就行
	 *
	 * @param string $text
	 * @return string
	 */
	public function markdown_to_html( $text ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		$text = esc_html( $text );

		$lines = explode( "\n", $text );
		$html  = '';
		$in_ul = false;

		foreach ( $lines as $line ) {
			$trimmed = rtrim( $line );

			if ( preg_match( '/^###\s+(.*)$/', $trimmed, $m ) ) {
				if ( $in_ul ) {
					$html .= '</ul>';
					$in_ul = false;
				}
				$html .= '<h4>' . $m[1] . '</h4>';
				continue;
			}
			if ( preg_match( '/^##\s+(.*)$/', $trimmed, $m ) ) {
				if ( $in_ul ) {
					$html .= '</ul>';
					$in_ul = false;
				}
				$html .= '<h3>' . $m[1] . '</h3>';
				continue;
			}
			if ( preg_match( '/^[-*]\s+(.*)$/', $trimmed, $m ) ) {
				if ( ! $in_ul ) {
					$html .= '<ul>';
					$in_ul = true;
				}
				$html .= '<li>' . $m[1] . '</li>';
				continue;
			}
			if ( '' === trim( $trimmed ) ) {
				if ( $in_ul ) {
					$html .= '</ul>';
					$in_ul = false;
				}
				continue;
			}

			if ( $in_ul ) {
				$html .= '</ul>';
				$in_ul = false;
			}
			$html .= '<p>' . $trimmed . '</p>';
		}

		if ( $in_ul ) {
			$html .= '</ul>';
		}

		// 行内代码/粗体
		$html = preg_replace( '/`([^`]+)`/', '<code>$1</code>', $html );
		$html = preg_replace( '/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $html );

		return $html;
	}

	/**
	 * 设置页用：拿缓存里的检查结果，没有就返回 null
	 *
	 * @return array|null
	 */
	public static function get_check_result() {
		$result = get_transient( 'aca_update_check_result' );
		return is_array( $result ) ? $result : null;
	}
}
