<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 文本处理小工具，1.2.0 从各处零散实现里抽出来的。
 *
 * 为什么要单独一个类：
 * - 模型返回的内容经常带着 ``` 围栏、**加粗**、"以下是改写后的内容："这种客套话，
 *   直接塞进正文很难看，得统一洗一遍。
 * - 服务器不一定装了 mbstring，之前 mb_strlen / mb_substr 直接调，没装的站点会白屏。
 *   这里全部带兜底实现。
 */
class ACA_Text {

	const ZERO_WIDTH = "/[\x{200B}-\x{200F}\x{FEFF}\x{00A0}]/u";

	public static function has_mb() {
		return function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' );
	}

	/**
	 * 字符数（中文按字算，不是按字节）
	 *
	 * @param string $text
	 * @return int
	 */
	public static function length( $text ) {
		$text = (string) $text;
		if ( self::has_mb() ) {
			return (int) mb_strlen( $text, 'UTF-8' );
		}
		// 没 mbstring 时用正则数一遍 UTF-8 字符，避免 strlen 把中文算成 3 个
		$count = preg_match_all( '/./us', $text );
		return false === $count ? strlen( $text ) : (int) $count;
	}

	/**
	 * @param string   $text
	 * @param int      $start
	 * @param int|null $len   按"字符"计数，不是字节
	 * @return string
	 */
	public static function substr( $text, $start, $len = null ) {
		$text = (string) $text;
		if ( self::has_mb() ) {
			return null === $len ? mb_substr( $text, $start, null, 'UTF-8' ) : mb_substr( $text, $start, $len, 'UTF-8' );
		}

		// 没有 mbstring 时按码点切：先拆成字符数组再取片，别按字节切（会切出半个汉字）
		$chars = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $chars ) ) {
			return null === $len ? substr( $text, $start ) : substr( $text, $start, $len );
		}

		$slice = null === $len ? array_slice( $chars, $start ) : array_slice( $chars, $start, $len );
		return implode( '', $slice );
	}

	/**
	 * 按字符截断，超出部分丢弃
	 *
	 * @param string $text
	 * @param int    $limit
	 * @return string
	 */
	public static function truncate( $text, $limit ) {
		$limit = (int) $limit;
		if ( $limit <= 0 || self::length( $text ) <= $limit ) {
			return (string) $text;
		}
		return self::substr( $text, 0, $limit );
	}

	/**
	 * 统一换行、去掉零宽字符和不换行空格
	 *
	 * @param string $text
	 * @return string
	 */
	public static function normalize( $text ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		$cleaned = preg_replace( self::ZERO_WIDTH, ' ', $text );
		return null === $cleaned ? $text : $cleaned;
	}

	/**
	 * 清洗模型输出：去掉代码围栏、客套前后缀、整体包裹的引号，可选去掉行内 Markdown 标记。
	 *
	 * @param string $text
	 * @param bool   $strip_markdown
	 * @return string
	 */
	public static function clean_output( $text, $strip_markdown = true ) {
		$text = trim( self::normalize( $text ) );
		if ( '' === $text ) {
			return '';
		}

		// ```json ... ``` 这种整段围栏
		if ( preg_match( '/^```[a-zA-Z0-9_-]*\s*\n(.*)\n\s*```$/s', $text, $m ) ) {
			$text = trim( $m[1] );
		}
		// 只有开头或只有结尾围栏的情况
		$text = preg_replace( '/^```[a-zA-Z0-9_-]*\s*\n/', '', $text );
		$text = preg_replace( '/\n?```\s*$/', '', $text );

		$lines = explode( "\n", trim( $text ) );

		// 第一行是"好的，以下是…："这类过渡句，且后面还有正文，就丢掉
		if ( count( $lines ) > 1 ) {
			$first = trim( $lines[0] );
			$is_small_talk = ( self::length( $first ) <= 40 ) && preg_match(
				'/^(好的|好|当然|没问题|收到|明白了|以下是|这是|下面是|根据你的要求|已为你|已为您)/u',
				$first
			);
			if ( $is_small_talk && preg_match( '/[：:。!！]$/u', $first ) ) {
				array_shift( $lines );
			}
		}

		// 末尾"希望对你有帮助""如需调整请告诉我"之类
		if ( count( $lines ) > 1 ) {
			$last = trim( $lines[ count( $lines ) - 1 ] );
			if ( self::length( $last ) <= 60 && preg_match( '/(希望.{0,12}(有帮助|对你有用|能帮到你))|(如需|如果需要|需要我).{0,16}(告诉我|调整|修改)|(欢迎.{0,6}反馈)/u', $last ) ) {
				array_pop( $lines );
			}
		}

		$text = trim( implode( "\n", $lines ) );

		// 整体被引号或书名号包住（模型怕你不知道边界）
		if ( preg_match( '/^[「“"《](.*)[」”"》]$/su', $text, $m ) && false === strpos( $m[1], "\n" ) ) {
			$text = trim( $m[1] );
		}

		if ( $strip_markdown ) {
			// 只去行内强调标记，标题/列表符号保留（大纲类功能要靠它们撑结构）
			$text = preg_replace( '/\*\*([^*\n]+)\*\*/u', '$1', $text );
			$text = preg_replace( '/(?<![\w`])__([^_\n]+)__(?![\w`])/u', '$1', $text );
			$text = preg_replace( '/`([^`\n]+)`/u', '$1', $text );
		}

		return trim( $text );
	}

	/**
	 * 生成 URL 别名。不调 sanitize_title 是因为它会把中文转成一串 %e4%b8%ad，
	 * 中文站点要的是"保留中文、去掉标点"。
	 *
	 * @param string $text
	 * @return string
	 */
	public static function slugify( $text ) {
		$text = self::normalize( $text );
		$text = trim( $text );

		// 模型有时会带上"slug: xxx"或引号
		$text = preg_replace( '/^(slug|别名|url)\s*[:：]\s*/i', '', $text );
		$text = trim( $text, " \t\n\r\0\x0B\"'`「」“”" );

		// 只留文字、数字、空格和连字符
		$text = preg_replace( '/[^\p{L}\p{N}\s\-_]+/u', ' ', $text );
		if ( null === $text ) {
			return '';
		}

		$text = strtolower( $text );
		$text = preg_replace( '/[\s_]+/u', '-', $text );
		$text = preg_replace( '/-{2,}/', '-', $text );
		$text = trim( $text, '-' );

		return self::substr( $text, 0, 90 );
	}

	/**
	 * 从 "标签1, 标签2" 里拆出干净的数组
	 *
	 * @param string $text
	 * @param int    $max
	 * @return array
	 */
	public static function split_list( $text, $max = 12 ) {
		$text = str_replace( array( '，', '、', ';', '；', '|', '/' ), ',', (string) $text );
		$text = str_replace( array( "\n", '·', '•' ), ',', $text );
		$parts = array_map( 'trim', explode( ',', $text ) );
		$parts = array_filter( $parts, function ( $v ) {
			return '' !== $v && self::length( $v ) <= 40;
		} );
		$parts = array_values( array_unique( $parts ) );
		return array_slice( $parts, 0, max( 1, (int) $max ) );
	}

	/**
	 * 1.2.1 安全修复：防止 CSV 公式注入（Excel / WPS 打开时单元格被当成公式执行）。
	 *
	 * 日志里的 model、错误信息、文章标题等字段可能带用户输入，若以 = + - @ 开头，
	 * 导出后在表格软件里会变成公式。这里给危险开头的单元格加一个英文单引号前缀，
	 * 表格软件会当纯文本显示，不影响数据本身含义。
	 *
	 * @param mixed $value
	 * @return string
	 */
	public static function csv_cell( $value ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return $value;
		}

		// 去掉前导空白后判断首个有效字符，攻击常把公式藏在空格后面
		$trimmed = ltrim( $value, " \t\n\r\0\x0B" );
		if ( '' === $trimmed ) {
			return $value;
		}
		$first = $trimmed[0];
		if ( in_array( $first, array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}

		return $value;
	}

	/**
	 * 1.2.1 安全修复：接口地址只允许 http/https，挡掉 file:// / gopher:// 之类的协议。
	 *
	 * @param string $url
	 * @return string 合法返回原地址，非法返回空串
	 */
	public static function safe_http_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return '';
		}
		return $url;
	}
}
