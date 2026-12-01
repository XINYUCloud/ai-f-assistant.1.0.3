<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Prompt 模板：内置功能 + 用户自己加的自定义模板 + 写作风格预设
class ACA_Prompts {

	private static $instance = null;
	const OPTION_KEY = 'aca_custom_prompts';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_post_aca_save_prompt', array( $this, 'handle_save_prompt' ) );
		add_action( 'admin_post_aca_delete_prompt', array( $this, 'handle_delete_prompt' ) );
	}

	// 内置功能对应的 system prompt；{LANG} 是翻译用的，{STYLE} 会被写作风格指令替换
	//
	// apply 字段决定前端拿到结果后默认怎么用：
	//   body    追加/替换正文
	//   excerpt 填摘要框
	//   title   填标题
	//   meta    写入 SEO 描述（Yoast / RankMath / AIOSEO，都没有就存自定义字段）
	//   tags    写入文章标签
	//   copy    只展示 + 复制，不改文章
	public static function get_builtin_prompts() {
		return array(
			'polish' => array(
				'label'  => __( '智能润色', 'ai-content-assistant' ),
				'apply'  => 'body',
				'system' => __( '你是一位专业的中文编辑，擅长在保留原意的前提下润色文章，使其表达更流畅、逻辑更清晰、用词更准确。不要改变原文的核心观点和结构，只输出润色后的正文，不要添加任何解释或前后缀。', 'ai-content-assistant' ),
			),
			'expand' => array(
				'label'  => __( '扩写内容', 'ai-content-assistant' ),
				'apply'  => 'body',
				'system' => __( '你是一位内容创作助手，请在保持原文风格和主旨的基础上，对给定内容进行合理扩写，补充细节、例子或论证，使内容更充实。只输出扩写后的正文，不要添加解释。', 'ai-content-assistant' ),
			),
			'shrink' => array(
				'label'  => __( '精简/缩写', 'ai-content-assistant' ),
				'apply'  => 'body',
				'system' => __( '你是一位内容编辑助手，请在保留核心信息的前提下，将给定内容精简、去除冗余表达，使其更加简洁凝练。只输出精简后的正文，不要添加解释。', 'ai-content-assistant' ),
			),
			'continue' => array(
				'label'  => __( 'AI 续写', 'ai-content-assistant' ),
				'apply'  => 'body',
				'system' => __( '你是一位内容创作助手，请紧接给定内容的结尾，延续原文的风格、语气与逻辑进行续写。只输出续写的新内容，不要重复原文，不要添加解释。', 'ai-content-assistant' ),
			),
			'proofread' => array(
				'label'  => __( '错别字校对', 'ai-content-assistant' ),
				'apply'  => 'body',
				'system' => __( '你是一位严谨的中文校对编辑。请检查给定内容中的错别字、漏字、重复词、标点误用与明显的病句，并输出修正后的完整内容。要求：不改变原意，不调整段落顺序，不重写句子风格；只输出修正后的正文本身，不要输出修改说明或任何前后缀。', 'ai-content-assistant' ),
			),
			'outline' => array(
				'label'  => __( '生成大纲', 'ai-content-assistant' ),
				'apply'  => 'body',
				'system' => __( '你是一位内容策划编辑。请根据给定内容（或主题）输出一份层级清晰的文章大纲：一级标题用「一、二、三」，二级用「1. 2. 3.」，每条标题后可用一句话说明该部分要写什么。只输出大纲本身，不要额外解释。', 'ai-content-assistant' ),
			),
			'summary' => array(
				'label'  => __( '生成摘要', 'ai-content-assistant' ),
				'apply'  => 'excerpt',
				'system' => __( '你是一位专业编辑，请为给定内容生成一段简洁准确的摘要，控制在150字以内，适合作为文章摘要或社交媒体分享描述使用。只输出摘要正文。', 'ai-content-assistant' ),
			),
			'meta_desc' => array(
				'label'  => __( 'Meta 描述', 'ai-content-assistant' ),
				'apply'  => 'meta',
				'system' => __( '你是一位 SEO 编辑。请为给定内容写一条搜索引擎结果页使用的 meta description：长度 70-150 字（中文按字计），必须包含核心关键词，语气自然、能吸引点击，不要堆砌关键词，不要用引号包裹，不要输出"描述："之类的前缀。只输出这一条描述本身。', 'ai-content-assistant' ),
			),
			'seo_title' => array(
				'label'  => __( 'SEO 标题建议', 'ai-content-assistant' ),
				'apply'  => 'title',
				'system' => __( '你是一位SEO专家，请根据给定内容只给出1个最吸引点击、最符合搜索引擎优化原则的标题。要求：只输出这一个标题本身，不要编号、不要引号、不要多余说明，不要输出多个备选。', 'ai-content-assistant' ),
			),
			'tags' => array(
				'label'  => __( '标签建议', 'ai-content-assistant' ),
				'apply'  => 'tags',
				'system' => __( '你是一位内容运营编辑。请根据给定内容提炼 5-8 个最适合做文章标签的词组（2-6 个字，不要泛词如"文章""内容"）。只输出标签本身，用英文逗号分隔，不要编号、不要解释、不要句号。', 'ai-content-assistant' ),
			),
			'audit' => array(
				'label'  => __( '内容诊断', 'ai-content-assistant' ),
				'apply'  => 'copy',
				'system' => __( "你是一位资深内容主编。请评估给定内容并输出一份简短诊断，格式严格如下：\n第一行「评分：X/10」；\n然后是「优点：」，下面列 2-3 条；\n然后是「问题：」，下面列 2-4 条（具体到段落或句子，不要空话）；\n最后是「改进建议：」，下面列 3 条可执行的动作。\n用简洁的中文，不要客套。", 'ai-content-assistant' ),
			),
			'translate' => array(
				'label'  => __( '多语言翻译', 'ai-content-assistant' ),
				'apply'  => 'body',
				'system' => __( '你是一位专业翻译，请将给定内容准确、自然地翻译成{LANG}，保留原文的段落结构和格式，只输出翻译结果。', 'ai-content-assistant' ),
			),
			'bullet' => array(
				'label'  => __( '要点提炼', 'ai-content-assistant' ),
				'apply'  => 'body',
				'system' => __( '你是一位内容提炼助手，请从给定内容中提取出最核心的要点，用简洁的要点列表形式输出。每条要点独立成行，以"- "开头，直接输出要点列表，不要添加任何解释或前后缀。', 'ai-content-assistant' ),
			),
		);
	}

	/**
	 * 写作风格预设。选中的风格会拼到 system prompt 后面，
	 * 而不是改写每个功能的 prompt，省得 13 个功能各写 7 份。
	 */
	public static function get_styles() {
		return array(
			'default'   => __( '跟随原文风格', 'ai-content-assistant' ),
			'formal'    => __( '正式严谨', 'ai-content-assistant' ),
			'casual'    => __( '轻松口语', 'ai-content-assistant' ),
			'marketing' => __( '营销说服', 'ai-content-assistant' ),
			'academic'  => __( '学术论文', 'ai-content-assistant' ),
			'concise'   => __( '极简直白', 'ai-content-assistant' ),
			'story'     => __( '故事叙述', 'ai-content-assistant' ),
		);
	}

	/**
	 * 风格对应的追加指令，空字符串表示不加
	 *
	 * @param string $style
	 * @return string
	 */
	public static function get_style_instruction( $style ) {
		$map = array(
			'formal'    => __( '写作风格要求：正式书面语，用词准确克制，避免口语词、网络用语和感叹号，句式完整。', 'ai-content-assistant' ),
			'casual'    => __( '写作风格要求：像跟读者面对面聊天，用短句和口语表达，可以适当用"你/我们"，读起来轻松不端着。', 'ai-content-assistant' ),
			'marketing' => __( '写作风格要求：营销文案口吻，突出读者收益与痛点，多用具体利益点和行动号召，短句为主，避免空洞形容词。', 'ai-content-assistant' ),
			'academic'  => __( '写作风格要求：学术论文语体，表述客观严谨，使用规范术语，避免第一人称与情绪化表达，逻辑连接清晰。', 'ai-content-assistant' ),
			'concise'   => __( '写作风格要求：极简表达，能删的词都删掉，一句话只说一件事，不用修饰性形容词和套话。', 'ai-content-assistant' ),
			'story'     => __( '写作风格要求：故事化叙述，多用场景、细节和具体例子推进，少讲道理，让读者自己得出结论。', 'ai-content-assistant' ),
		);

		return isset( $map[ $style ] ) ? $map[ $style ] : '';
	}

	/**
	 * 某个功能执行完，结果默认往哪儿放
	 *
	 * @param string $feature_key 含 custom_ 前缀
	 * @return string body|excerpt|title|meta|tags|copy
	 */
	public static function get_apply_mode( $feature_key ) {
		if ( 0 === strpos( (string) $feature_key, 'custom_' ) ) {
			return 'body';
		}
		$builtin = self::get_builtin_prompts();
		if ( isset( $builtin[ $feature_key ]['apply'] ) ) {
			return $builtin[ $feature_key ]['apply'];
		}
		return 'body';
	}

	public static function get_custom_prompts() {
		return get_option( self::OPTION_KEY, array() );
	}

	// 组装最终发给 AI 的 messages 数组，custom_ 前缀代表用户自己加的模板
	public static function build_messages( $feature_key, $content, $extra = array() ) {
		$system = '';

		if ( 0 === strpos( $feature_key, 'custom_' ) ) {
			$id      = substr( $feature_key, 7 );
			$customs = self::get_custom_prompts();
			if ( ! isset( $customs[ $id ] ) ) {
				return new WP_Error( 'aca_prompt_not_found', __( '自定义模板不存在。', 'ai-content-assistant' ) );
			}
			$system = $customs[ $id ]['prompt'];
		} else {
			$builtin = self::get_builtin_prompts();
			if ( ! isset( $builtin[ $feature_key ] ) ) {
				return new WP_Error( 'aca_prompt_not_found', __( '功能不存在。', 'ai-content-assistant' ) );
			}
			$system = $builtin[ $feature_key ]['system'];
		}

		if ( isset( $extra['lang'] ) && '' !== $extra['lang'] ) {
			$system = str_replace( '{LANG}', $extra['lang'], $system );
		}

		// 风格指令追加在 system 末尾，不影响各功能原有的输出格式约束
		if ( ! empty( $extra['style'] ) && 'default' !== $extra['style'] ) {
			$style_instruction = self::get_style_instruction( $extra['style'] );
			if ( '' !== $style_instruction ) {
				$system = rtrim( $system ) . "\n\n" . $style_instruction;
			}
		}

		$system = str_replace( '{STYLE}', '', $system );

		return array(
			array( 'role' => 'system', 'content' => $system ),
			array( 'role' => 'user', 'content' => $content ),
		);
	}

	public function handle_save_prompt() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( '权限不足', 'ai-content-assistant' ) );
		}
		check_admin_referer( 'aca_save_prompt_action', 'aca_nonce' );

		$name   = isset( $_POST['prompt_name'] ) ? sanitize_text_field( wp_unslash( $_POST['prompt_name'] ) ) : '';
		$prompt = isset( $_POST['prompt_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompt_text'] ) ) : '';
		$id     = isset( $_POST['prompt_id'] ) ? sanitize_key( $_POST['prompt_id'] ) : '';

		if ( empty( $name ) || empty( $prompt ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'aca-settings', 'prompt_error' => '1' ), admin_url( 'options-general.php' ) ) );
			exit;
		}

		$customs = self::get_custom_prompts();

		if ( empty( $id ) ) {
			$id = 'p' . substr( md5( $name . microtime() ), 0, 10 );
		}

		$customs[ $id ] = array(
			'name'   => $name,
			'prompt' => $prompt,
		);

		update_option( self::OPTION_KEY, $customs );

		wp_safe_redirect( add_query_arg( array( 'page' => 'aca-settings', 'prompt_saved' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	public function handle_delete_prompt() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( '权限不足', 'ai-content-assistant' ) );
		}
		check_admin_referer( 'aca_delete_prompt_action', 'aca_nonce' );

		$id      = isset( $_GET['id'] ) ? sanitize_key( $_GET['id'] ) : '';
		$customs = self::get_custom_prompts();

		if ( $id && isset( $customs[ $id ] ) ) {
			unset( $customs[ $id ] );
			update_option( self::OPTION_KEY, $customs );
		}

		wp_safe_redirect( add_query_arg( array( 'page' => 'aca-settings', 'prompt_deleted' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	// 设置页里"Prompt 模板"这个 tab 的内容
	public function render_admin_ui() {
		$customs = self::get_custom_prompts();
		?>
		<h3><?php esc_html_e( '新增自定义 Prompt 模板', 'ai-content-assistant' ); ?></h3>
		<p class="description"><?php esc_html_e( '自定义模板会出现在文章编辑页 AI 助手面板的"更多功能"下拉中，方便你固定常用的写作指令（如"转换为小红书文案风格"）。支持 {TITLE}（当前文章标题）和 {LANG}（翻译目标语言）占位符。', 'ai-content-assistant' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="aca_save_prompt" />
			<?php wp_nonce_field( 'aca_save_prompt_action', 'aca_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th><label for="prompt_name"><?php esc_html_e( '模板名称', 'ai-content-assistant' ); ?></label></th>
					<td><input type="text" name="prompt_name" id="prompt_name" class="regular-text" placeholder="<?php esc_attr_e( '例如：转换为小红书风格', 'ai-content-assistant' ); ?>" /></td>
				</tr>
				<tr>
					<th><label for="prompt_text"><?php esc_html_e( 'System Prompt 内容', 'ai-content-assistant' ); ?></label></th>
					<td><textarea name="prompt_text" id="prompt_text" rows="4" class="large-text" placeholder="<?php esc_attr_e( '描述你希望 AI 如何处理选中的文本…', 'ai-content-assistant' ); ?>"></textarea></td>
				</tr>
			</table>
			<?php submit_button( __( '保存模板', 'ai-content-assistant' ) ); ?>
		</form>

		<h3><?php esc_html_e( '已保存的模板', 'ai-content-assistant' ); ?></h3>
		<?php if ( empty( $customs ) ) : ?>
			<p><?php esc_html_e( '暂无自定义模板。', 'ai-content-assistant' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( '名称', 'ai-content-assistant' ); ?></th>
						<th><?php esc_html_e( 'Prompt 内容', 'ai-content-assistant' ); ?></th>
						<th><?php esc_html_e( '操作', 'ai-content-assistant' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $customs as $id => $item ) : ?>
						<tr>
							<td><?php echo esc_html( $item['name'] ); ?></td>
							<td><?php echo esc_html( wp_trim_words( $item['prompt'], 20 ) ); ?></td>
							<td>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=aca_delete_prompt&id=' . $id ), 'aca_delete_prompt_action', 'aca_nonce' ) ); ?>"
									onclick="return confirm('<?php echo esc_js( __( '确定要删除该模板吗？', 'ai-content-assistant' ) ); ?>');"
									class="button button-small"><?php esc_html_e( '删除', 'ai-content-assistant' ); ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}
}
