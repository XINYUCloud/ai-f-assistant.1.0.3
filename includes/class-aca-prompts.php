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

	/**
	 * 功能分类，设置页和编辑页都按这个分组展示。
	 * 功能数量到 40+ 之后不分组的平铺下拉没法用了。
	 *
	 * @return array
	 */
	public static function get_categories() {
		return array(
			'write'  => __( '内容写作', 'ai-content-assistant' ),
			'refine' => __( '精修与质检', 'ai-content-assistant' ),
			'seo'    => __( '搜索优化', 'ai-content-assistant' ),
			'social' => __( '分发与转化', 'ai-content-assistant' ),
		);
	}

	/**
	 * 内置功能表。
	 *
	 * apply 决定前端拿到结果后怎么落地：
	 *   body    替换/插入正文
	 *   append  固定追加到正文末尾（续写、目录、术语表这类只在末尾才有意义）
	 *   excerpt 填摘要框
	 *   title   填标题
	 *   meta    写入 SEO 描述
	 *   tags    写入文章标签
	 *   slug    写入 URL 别名
	 *   copy    只展示 + 复制
	 *
	 * category 只影响展示分组，不做逻辑。
	 *
	 * @return array
	 */
	public static function get_builtin_prompts() {
		return array(

			/* ---------------- 内容写作 ---------------- */

			'polish' => array(
				'label'    => __( '智能润色', 'ai-content-assistant' ),
				'category' => 'write',
				'apply'    => 'body',
				'system'   => __( '你是一位专业的中文编辑，擅长在保留原意的前提下润色文章，使其表达更流畅、逻辑更清晰、用词更准确。不要改变原文的核心观点和结构，只输出润色后的正文，不要添加任何解释或前后缀。', 'ai-content-assistant' ),
			),
			'expand' => array(
				'label'    => __( '扩写内容', 'ai-content-assistant' ),
				'category' => 'write',
				'apply'    => 'body',
				'system'   => __( '你是一位内容创作助手，请在保持原文风格和主旨的基础上，对给定内容进行合理扩写，补充细节、例子或论证，使内容更充实。只输出扩写后的正文，不要添加解释。', 'ai-content-assistant' ),
			),
			'shrink' => array(
				'label'    => __( '精简/缩写', 'ai-content-assistant' ),
				'category' => 'write',
				'apply'    => 'body',
				'system'   => __( '你是一位内容编辑助手，请在保留核心信息的前提下，将给定内容精简、去除冗余表达，使其更加简洁凝练。只输出精简后的正文，不要添加解释。', 'ai-content-assistant' ),
			),
			'continue' => array(
				'label'    => __( 'AI 续写', 'ai-content-assistant' ),
				'category' => 'write',
				'apply'    => 'append',
				'system'   => __( '你是一位内容创作助手，请紧接给定内容的结尾，延续原文的风格、语气与逻辑进行续写。只输出续写的新内容，不要重复原文，不要添加解释。', 'ai-content-assistant' ),
			),
			'rewrite' => array(
				'label'    => __( '改写重述', 'ai-content-assistant' ),
				'category' => 'write',
				'apply'    => 'body',
				'system'   => __( '你是一位中文资深编辑。请在不丢失任何事实与观点的前提下，用完全不同的句式和表达重写给定内容：换掉套路化的开头，拆长句，调整语序，避免与原文出现连续 8 个字以上的重复。段落数量与原文保持一致。只输出改写后的正文，不要说明改写思路。', 'ai-content-assistant' ),
			),
			'simplify' => array(
				'label'    => __( '通俗化解读', 'ai-content-assistant' ),
				'category' => 'write',
				'apply'    => 'body',
				'system'   => __( '你是一位擅长科普的作者。请把给定内容改写成高中生也能看懂的表达：把术语换成日常说法（必须保留的专业名词首次出现时用一句话解释），拆开复杂句，多用具体例子。不要降低信息密度，不要加"简单来说"之类的口头禅。只输出改写后的正文。', 'ai-content-assistant' ),
			),
			'intro' => array(
				'label'    => __( '开篇导语', 'ai-content-assistant' ),
				'category' => 'write',
				'apply'    => 'body',
				'system'   => __( '你是一位杂志编辑。请根据给定内容写一段开篇导语（120-200 字）：先用一个具体场景或反常识的事实抓住读者，再交代这篇文章要解决什么问题。不要用"本文将……"这种套话，不要写小标题。只输出导语本身。', 'ai-content-assistant' ),
			),
			'conclusion' => array(
				'label'    => __( '结尾收束', 'ai-content-assistant' ),
				'category' => 'write',
				'apply'    => 'append',
				'system'   => __( '你是一位专栏作者。请为给定内容写一个收尾段落（100-180 字）：回扣开头的核心问题，给读者一个可带走的判断或行动建议，不要重复正文原句，不要用"综上所述""总而言之"。只输出这一段。', 'ai-content-assistant' ),
			),
			'headline' => array(
				'label'    => __( '小标题补全', 'ai-content-assistant' ),
				'category' => 'write',
				'apply'    => 'body',
				'system'   => __( '你是一位内容策划。请按给定内容的段落顺序，为每个语义段落拟一个小标题：用「## 」开头，每条不超过 16 字，动词或名词短语都行，同一篇文章里句式保持一致。输出"小标题 + 该段首句"的清单，方便作者对照插入。不要改动正文其他内容。', 'ai-content-assistant' ),
			),
			'transition' => array(
				'label'    => __( '过渡衔接', 'ai-content-assistant' ),
				'category' => 'write',
				'apply'    => 'append',
				'system'   => __( '你是一位编辑。请为给定内容写 2-3 句过渡文字，把它自然接到下一部分（下一部分主题由内容结尾推断）。要求：不用"首先/其次/最后"，不空喊"接下来我们看看"，而是用因果或对比把逻辑接上。只输出过渡文字。', 'ai-content-assistant' ),
			),
			'example' => array(
				'label'    => __( '补充案例', 'ai-content-assistant' ),
				'category' => 'write',
				'apply'    => 'append',
				'system'   => __( '你是一位案例型作者。请针对给定内容的核心观点，补写 1-2 个具体案例（每个 80-150 字）：要有主体、动作、结果和一句提炼。若内容涉及真实公司或数据而你无法确认，就用「某电商团队」这类模糊主体，并明确标注这是示例，不要编造精确数字与出处。只输出案例部分。', 'ai-content-assistant' ),
			),
			'analogy' => array(
				'label'    => __( '类比解释', 'ai-content-assistant' ),
				'category' => 'write',
				'apply'    => 'append',
				'system'   => __( '你是一位擅长打比方的老师。请为给定内容里最核心的那个概念设计 1-2 个生活化类比（每个 60-100 字），并说明「类比在哪一步会失效」，避免读者照搬。只输出类比部分，不要复述概念定义。', 'ai-content-assistant' ),
			),
			'outline' => array(
				'label'    => __( '生成大纲', 'ai-content-assistant' ),
				'category' => 'write',
				'apply'    => 'body',
				'system'   => __( '你是一位内容策划编辑。请根据给定内容（或主题）输出一份层级清晰的文章大纲：一级标题用「一、二、三」，二级用「1. 2. 3.」，每条标题后可用一句话说明该部分要写什么。只输出大纲本身，不要额外解释。', 'ai-content-assistant' ),
			),
			'outline_expand' => array(
				'label'    => __( '大纲扩写成文', 'ai-content-assistant' ),
				'category' => 'write',
				'apply'    => 'body',
				'system'   => __( '你是一位执行力很强的专栏作者。给定内容是一份大纲，请把它扩写成完整文章：每个一级标题下写 2-4 段，段落之间要有逻辑推进而不是并列罗列，保留大纲里的所有要点。不确定的数据用"据公开资料"这类模糊表述，不要编造具体数字。只输出成稿正文。', 'ai-content-assistant' ),
			),

			/* ---------------- 精修与质检 ---------------- */

			'proofread' => array(
				'label'    => __( '错别字校对', 'ai-content-assistant' ),
				'category' => 'refine',
				'apply'    => 'body',
				'system'   => __( '你是一位严谨的中文校对编辑。请检查给定内容中的错别字、漏字、重复词、标点误用与明显的病句，并输出修正后的完整内容。要求：不改变原意，不调整段落顺序，不重写句子风格；只输出修正后的正文本身，不要输出修改说明或任何前后缀。', 'ai-content-assistant' ),
			),
			'audit' => array(
				'label'    => __( '内容诊断', 'ai-content-assistant' ),
				'category' => 'refine',
				'apply'    => 'copy',
				'system'   => __( "你是一位资深内容主编。请评估给定内容并输出一份简短诊断，格式严格如下：\n第一行「评分：X/10」；\n然后是「优点：」，下面列 2-3 条；\n然后是「问题：」，下面列 2-4 条（具体到段落或句子，不要空话）；\n最后是「改进建议：」，下面列 3 条可执行的动作。\n用简洁的中文，不要客套。", 'ai-content-assistant' ),
			),
			'readability' => array(
				'label'    => __( '可读性优化', 'ai-content-assistant' ),
				'category' => 'refine',
				'apply'    => 'body',
				'system'   => __( '你是一位新媒体编辑。请优化给定内容的可读性：把超过 40 字的长句拆开，把连续的名词堆叠改成动词表达，每段控制在 4 行以内，删掉"众所周知""不难发现"这类填充词。信息量不能减少。只输出优化后的正文。', 'ai-content-assistant' ),
			),
			'redundancy' => array(
				'label'    => __( '去冗余', 'ai-content-assistant' ),
				'category' => 'refine',
				'apply'    => 'body',
				'system'   => __( '你是一位以"删"见长的编辑。请删掉给定内容里重复表达、同义堆叠、无信息量的过渡句和正确的废话，篇幅可压到原文的 60%-80%，但所有事实、数字、观点必须保留。只输出精简后的正文，不要列出删了什么。', 'ai-content-assistant' ),
			),
			'logic' => array(
				'label'    => __( '逻辑梳理', 'ai-content-assistant' ),
				'category' => 'refine',
				'apply'    => 'copy',
				'system'   => __( "你是一位结构化写作教练。请梳理给定内容的论证结构，输出：\n「主线：」用一句话概括作者想证明什么；\n「结构：」按顺序列出各段承担的功能（如提出背景 / 给出反例 / 下结论）；\n「断点：」指出论证跳跃、因果不成立或前后矛盾的地方，每条引用原句片段；\n「补法：」针对每个断点给一句具体的补充方向。\n不要重写全文。", 'ai-content-assistant' ),
			),
			'fact_check' => array(
				'label'    => __( '事实核查', 'ai-content-assistant' ),
				'category' => 'refine',
				'apply'    => 'copy',
				'system'   => __( "你是一位事实核查员。请逐条挑出给定内容里可核查的事实性陈述（数字、时间、人物、机构、因果关系、法规条款），按下表输出：\n每条形如「- 原句片段 → 风险：高/中/低 → 为什么可疑 → 建议核实的方向」。\n只列你真正怀疑的，不要凑数；不要下「这是假的」这种结论，因为你无法联网确认；纯观点和修辞不要列。若没有可疑陈述，只输出「未发现明显事实风险」。", 'ai-content-assistant' ),
			),
			'tone_check' => array(
				'label'    => __( '语气一致性', 'ai-content-assistant' ),
				'category' => 'refine',
				'apply'    => 'copy',
				'system'   => __( "你是一位语气审校。请判断给定内容的语气是否统一，输出：\n「主导语气：」如专业克制/轻松口语/煽动营销；\n「跳脱处：」列出语气突然变化或人称混用（你/您/笔者）的句子并说明跳在哪；\n「统一方案：」给出 2-3 条具体改法，每条给一个改写示例。\n不要整篇重写。", 'ai-content-assistant' ),
			),
			'sensitive' => array(
				'label'    => __( '合规风险扫描', 'ai-content-assistant' ),
				'category' => 'refine',
				'apply'    => 'copy',
				'system'   => __( "你是一位内容合规审核员，按中文互联网内容规范检查给定内容。输出：\n「风险等级：」低/中/高；\n「风险点：」逐条列出可能触发问题的表述（绝对化用语如「最/第一/唯一」、疗效与收益承诺、贬低同业、未经授权的个人信息、涉政涉黄涉暴涉赌表述），每条引用原句并说明风险类型；\n「替换建议：」给每个风险点一个安全改写。\n只做风险提示，不要评判立场。", 'ai-content-assistant' ),
			),
			'glossary' => array(
				'label'    => __( '术语表', 'ai-content-assistant' ),
				'category' => 'refine',
				'apply'    => 'append',
				'system'   => __( '你是一位技术编辑。请从给定内容里挑出读者可能看不懂的 5-10 个专业名词，生成一份术语表：每条一行，格式「- 术语：一句话解释（不超过 30 字）」，按在正文中出现的先后排序。只输出术语表，不要加标题以外的说明。', 'ai-content-assistant' ),
			),
			'toc' => array(
				'label'    => __( '生成目录', 'ai-content-assistant' ),
				'category' => 'refine',
				'apply'    => 'append',
				'system'   => __( '你是一位排版编辑。请根据给定内容生成一份文章目录：识别文中的小标题与自然分段，输出有序列表，一级条目「1. 2. 3.」，必要时用「1.1」二级条目，条目名不超过 18 字且要概括该段主旨。只输出目录，不要输出正文。', 'ai-content-assistant' ),
			),
			'long_summary' => array(
				'label'    => __( '分层摘要', 'ai-content-assistant' ),
				'category' => 'refine',
				'apply'    => 'copy',
				'system'   => __( "你是一位情报分析师。请为给定长文做分层摘要，格式固定：\n「一句话：」不超过 40 字；\n「三段式摘要：」三句话，分别覆盖背景、核心结论、影响；\n「要点清单：」5-8 条，每条不超过 30 字，保留关键数字；\n「适合谁读：」一句话说明目标读者。\n不要加入原文没有的判断。", 'ai-content-assistant' ),
			),
			'style_unify' => array(
				'label'    => __( '风格统一', 'ai-content-assistant' ),
				'category' => 'refine',
				'apply'    => 'body',
				'system'   => __( '你是一位统稿编辑。请把给定内容（可能是多人拼稿或拼接素材）统一成一种稳定风格：统一人称（全篇用"你"或全篇用"我们"，跟多数段落保持一致）、统一术语译法、统一标点与数字格式（中文用全角标点，数字与英文单词两侧留空格）、统一段落长度。不改变事实与结构。只输出统稿后的正文。', 'ai-content-assistant' ),
			),

			/* ---------------- 搜索优化 ---------------- */

			'seo_title' => array(
				'label'    => __( 'SEO 标题建议', 'ai-content-assistant' ),
				'category' => 'seo',
				'apply'    => 'title',
				'system'   => __( '你是一位SEO专家，请根据给定内容只给出1个最吸引点击、最符合搜索引擎优化原则的标题。要求：只输出这一个标题本身，不要编号、不要引号、不要多余说明，不要输出多个备选。', 'ai-content-assistant' ),
			),
			'meta_desc' => array(
				'label'    => __( 'Meta 描述', 'ai-content-assistant' ),
				'category' => 'seo',
				'apply'    => 'meta',
				'system'   => __( '你是一位 SEO 编辑。请为给定内容写一条搜索引擎结果页使用的 meta description：长度 70-150 字（中文按字计），必须包含核心关键词，语气自然、能吸引点击，不要堆砌关键词，不要用引号包裹，不要输出"描述："之类的前缀。只输出这一条描述本身。', 'ai-content-assistant' ),
			),
			'tags' => array(
				'label'    => __( '标签建议', 'ai-content-assistant' ),
				'category' => 'seo',
				'apply'    => 'tags',
				'system'   => __( '你是一位内容运营编辑。请根据给定内容提炼 5-8 个最适合做文章标签的词组（2-6 个字，不要泛词如"文章""内容"）。只输出标签本身，用英文逗号分隔，不要编号、不要解释、不要句号。', 'ai-content-assistant' ),
			),
			'keywords' => array(
				'label'    => __( '关键词提取', 'ai-content-assistant' ),
				'category' => 'seo',
				'apply'    => 'copy',
				'system'   => __( "你是一位关键词分析师。请分析给定内容的搜索意图，输出：\n「搜索意图：」信息型/比较型/交易型，并说明依据；\n「核心词：」1 个，必须是最贴近全文主题的短语；\n「长尾词：」8-12 个，2-8 字，按搜索量潜力从高到低排序，用「、」分隔；\n「不建议的词：」2-3 个看似相关但会拉低相关性的词，并说明原因。\n不要输出解释性长文。", 'ai-content-assistant' ),
			),
			'slug' => array(
				'label'    => __( 'URL 别名', 'ai-content-assistant' ),
				'category' => 'seo',
				'apply'    => 'slug',
				'system'   => __( '你是一位 SEO 工程师。请为给定内容生成一个 URL 别名（slug）：用英文小写单词或拼音，单词之间用连字符连接，3-6 个词，不超过 60 个字符，包含核心关键词，不含年份之外的数字、不含标点、不堆砌关键词。只输出 slug 本身，不要引号、不要解释。', 'ai-content-assistant' ),
			),
			'alt_text' => array(
				'label'    => __( '图片 Alt 文本', 'ai-content-assistant' ),
				'category' => 'seo',
				'apply'    => 'copy',
				'system'   => __( "你是一位无障碍与 SEO 顾问。根据给定内容的主题，为文章中可能出现的配图拟 alt 文本：输出 3-5 条，每条一行，格式「- 配图类型：alt 文本（20-60 字，描述画面而非堆关键词，不要以\"图片\"开头）」。不要编造图片中不存在的内容。", 'ai-content-assistant' ),
			),
			'internal_link' => array(
				'label'    => __( '内链建议', 'ai-content-assistant' ),
				'category' => 'seo',
				'apply'    => 'copy',
				'system'   => __( "你是一位站内 SEO 编辑。请从给定内容里找出 3-6 处适合做站内链接的位置，每条输出：\n「- 锚文本：原句中的一小段（不超过 12 字） → 建议链接到：什么样的站内文章（主题描述，不要编造 URL） → 理由：一句话」。\n锚文本要自然，不要同一段落放两个以上内链。", 'ai-content-assistant' ),
			),
			'seo_check' => array(
				'label'    => __( 'SEO 体检', 'ai-content-assistant' ),
				'category' => 'seo',
				'apply'    => 'copy',
				'system'   => __( "你是一位 SEO 审核员。请对给定内容做体检并输出：\n「得分：X/100」；\n「关键词密度：」估算主关键词出现次数与正文占比，判断是否过高或过低；\n「结构：」标题层级、段落长度、是否有列表与小结；\n「内容深度：」是否覆盖了读者会追问的下一层问题，缺什么；\n「优先修 3 条：」按投入产出排序的具体动作，每条可当天完成。\n不要空泛地说\"多写原创内容\"。", 'ai-content-assistant' ),
			),

			/* ---------------- 分发与转化 ---------------- */

			'summary' => array(
				'label'    => __( '生成摘要', 'ai-content-assistant' ),
				'category' => 'social',
				'apply'    => 'excerpt',
				'system'   => __( '你是一位专业编辑，请为给定内容生成一段简洁准确的摘要，控制在150字以内，适合作为文章摘要或社交媒体分享描述使用。只输出摘要正文。', 'ai-content-assistant' ),
			),
			'bullet' => array(
				'label'    => __( '要点提炼', 'ai-content-assistant' ),
				'category' => 'social',
				'apply'    => 'append',
				'system'   => __( '你是一位内容提炼助手，请从给定内容中提取出最核心的要点，用简洁的要点列表形式输出。每条要点独立成行，以"- "开头，直接输出要点列表，不要添加任何解释或前后缀。', 'ai-content-assistant' ),
			),
			'translate' => array(
				'label'    => __( '多语言翻译', 'ai-content-assistant' ),
				'category' => 'social',
				'apply'    => 'body',
				'system'   => __( '你是一位专业翻译，请将给定内容准确、自然地翻译成{LANG}，保留原文的段落结构和格式，只输出翻译结果。', 'ai-content-assistant' ),
			),
			'social_post' => array(
				'label'    => __( '多平台短文', 'ai-content-assistant' ),
				'category' => 'social',
				'apply'    => 'copy',
				'system'   => __( "你是一位社交运营。请把给定内容改成三个版本，用小标题分隔：\n「微博版」140 字内，一句钩子 + 一个观点 + 一个话题标签；\n「小红书版」200 字内，第一人称，分 3 行短句，结尾一个提问引导评论；\n「朋友圈版」80 字内，像真人说话，不用标签。\n三个版本都要保留原文最关键的那个信息点，不要空洞抒情。", 'ai-content-assistant' ),
			),
			'video_script' => array(
				'label'    => __( '短视频脚本', 'ai-content-assistant' ),
				'category' => 'social',
				'apply'    => 'copy',
				'system'   => __( "你是一位短视频编导。请把给定内容改成 60 秒口播脚本，按时间轴输出：\n「0-3s 钩子：」一句话制造好奇或冲突；\n「3-15s 问题：」说清观众的痛点；\n「15-45s 主体：」3 个要点，每个配一句画面提示（括号里写镜头/字幕）；\n「45-60s 收尾：」结论 + 一句行动号召。\n口语化，句子短，避免书面语和专业术语堆砌。", 'ai-content-assistant' ),
			),
			'newsletter' => array(
				'label'    => __( '邮件简报', 'ai-content-assistant' ),
				'category' => 'social',
				'apply'    => 'copy',
				'system'   => __( '你是一位邮件营销编辑。请把给定内容改写成一封订阅邮件：包含一个不超过 40 字的主题行（不用感叹号、不像广告）、一句预览文字、120 字以内的正文导语，然后把核心内容拆成 3 个小节（每节一个小标题 + 2 句话）。语气像朋友来信，不要用"尊敬的读者"。', 'ai-content-assistant' ),
			),
			'product_desc' => array(
				'label'    => __( '商品卖点', 'ai-content-assistant' ),
				'category' => 'social',
				'apply'    => 'copy',
				'system'   => __( "你是一位电商文案。请基于给定内容提炼商品/服务卖点，输出：\n「一句话卖点：」20 字内；\n「三点利益：」每条格式「特性 → 对用户意味着什么」，不要只写参数；\n「适用人群：」两类，每类一句；\n「顾虑应答：」预判 2 个购买顾虑并给一句回应。\n不要用「顶级」「第一」「绝对」这类违规绝对化用语，不要编造参数。", 'ai-content-assistant' ),
			),
			'reply' => array(
				'label'    => __( '评论回复', 'ai-content-assistant' ),
				'category' => 'social',
				'apply'    => 'copy',
				'system'   => __( "你是一位社区运营。给定内容是一条读者评论或提问，请写 3 条不同风格的回复：\n「专业版」补充事实或数据，20-60 字；\n「亲和版」先共情再回应，口语化；\n「引导版」回应后用一个问题把对话引向文章没讲到的部分。\n不要模板化客套，不要与评论争辩，不确定的事实不要编。", 'ai-content-assistant' ),
			),
			'hook' => array(
				'label'    => __( '开头钩子', 'ai-content-assistant' ),
				'category' => 'social',
				'apply'    => 'copy',
				'system'   => __( "你是一位标题与开头教练。请为给定内容写 5 个不同的开头第一句（每个 15-40 字），分别用：反常识结论、具体数字、场景代入、直接提问、利益承诺。要求每句都能独立站住、不夸张不失真，不要用「你是否也曾」和「在这个时代」。按 1-5 编号输出，不要解释。", 'ai-content-assistant' ),
			),
			'cta' => array(
				'label'    => __( '行动号召', 'ai-content-assistant' ),
				'category' => 'social',
				'apply'    => 'copy',
				'system'   => __( "你是一位转化文案。请根据给定内容写 3 条行动号召（每条 20-50 字）：一条偏软（引导阅读/收藏）、一条偏中（引导留言/订阅）、一条偏硬（引导购买/咨询）。每条都要说清「做什么 + 能得到什么」，不要用「立即点击下方按钮」这种空话，不要制造虚假紧迫感。", 'ai-content-assistant' ),
			),
		);
	}

	/**
	 * 写作风格预设。选中的风格会拼到 system prompt 后面，
	 * 而不是改写每个功能的 prompt，省得几十个功能各写一份。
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
			'humor'     => __( '幽默调侃', 'ai-content-assistant' ),
			'news'      => __( '新闻客观', 'ai-content-assistant' ),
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
			'humor'     => __( '写作风格要求：幽默但不油腻，用反差、自嘲和具体细节制造笑点，不要用网络烂梗和表情符号，不要为了搞笑牺牲信息准确性。', 'ai-content-assistant' ),
			'news'      => __( '写作风格要求：新闻通稿语体，重要信息前置，事实与观点分开，引用要有出处，避免形容词和主观评价。', 'ai-content-assistant' ),
		);

		return isset( $map[ $style ] ) ? $map[ $style ] : '';
	}

	/**
	 * 某个功能执行完，结果默认往哪儿放
	 *
	 * @param string $feature_key 含 custom_ 前缀
	 * @return string body|append|excerpt|title|meta|tags|slug|copy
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
		$label  = '';

		if ( 0 === strpos( $feature_key, 'custom_' ) ) {
			$id      = substr( $feature_key, 7 );
			$customs = self::get_custom_prompts();
			if ( ! isset( $customs[ $id ] ) ) {
				return new WP_Error( 'aca_prompt_not_found', __( '自定义模板不存在。', 'ai-content-assistant' ) );
			}
			$system = $customs[ $id ]['prompt'];
			$label  = $customs[ $id ]['name'];
		} else {
			$builtin = self::get_builtin_prompts();
			if ( ! isset( $builtin[ $feature_key ] ) ) {
				return new WP_Error( 'aca_prompt_not_found', __( '功能不存在。', 'ai-content-assistant' ) );
			}
			$system = $builtin[ $feature_key ]['system'];
			$label  = $builtin[ $feature_key ]['label'];
		}

		if ( isset( $extra['lang'] ) && '' !== $extra['lang'] ) {
			$system = str_replace( '{LANG}', $extra['lang'], $system );
		}
		// 没给目标语言的翻译请求，兜底成英文，别把 {LANG} 原样发给模型
		$system = str_replace( '{LANG}', '英文', $system );

		// 风格指令追加在 system 末尾，不影响各功能原有的输出格式约束
		if ( ! empty( $extra['style'] ) && 'default' !== $extra['style'] ) {
			$style_instruction = self::get_style_instruction( $extra['style'] );
			if ( '' !== $style_instruction ) {
				$system = rtrim( $system ) . "\n\n" . $style_instruction;
			}
		}

		// 占位符在服务端一次替换干净，别留给前端（前端漏了就变成 {TITLE} 原样发出去）
		$title = isset( $extra['title'] ) ? (string) $extra['title'] : '';
		$system = str_replace( array( '{STYLE}', '{TITLE}' ), array( '', $title ), $system );

		$messages = array(
			array( 'role' => 'system', 'content' => $system ),
			array( 'role' => 'user', 'content' => $content ),
		);

		/**
		 * 允许外部改写最终 messages（比如接自己的敏感词预处理）
		 *
		 * @param array  $messages
		 * @param string $feature_key
		 * @param array  $extra
		 */
		$messages = apply_filters( 'aca_build_messages', $messages, $feature_key, $extra );

		return $messages;
	}

	public function handle_save_prompt() {
		// 1.2.1 安全修复：Prompt 模板是全局共享的（所有作者的下拉框都能选到），
		// 必须和设置页同级，只允许管理员增删改，避免低权限用户篡改他人的写作指令
		if ( ! current_user_can( 'manage_options' ) ) {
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
		if ( ! is_array( $customs ) ) {
			$customs = array();
		}

		if ( empty( $id ) ) {
			$id = 'p' . substr( md5( $name . microtime() ), 0, 10 );
		}

		// 模板数量兜个上限，免得选项表被塞爆
		if ( ! isset( $customs[ $id ] ) && count( $customs ) >= 50 ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'aca-settings', 'prompt_error' => '1' ), admin_url( 'options-general.php' ) ) );
			exit;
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
		// 1.2.1 安全修复：同 handle_save_prompt，全局模板仅管理员可删
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '权限不足', 'ai-content-assistant' ) );
		}
		check_admin_referer( 'aca_delete_prompt_action', 'aca_nonce' );

		$id      = isset( $_GET['id'] ) ? sanitize_key( $_GET['id'] ) : '';
		$customs = self::get_custom_prompts();

		if ( $id && is_array( $customs ) && isset( $customs[ $id ] ) ) {
			unset( $customs[ $id ] );
			update_option( self::OPTION_KEY, $customs );
		}

		wp_safe_redirect( add_query_arg( array( 'page' => 'aca-settings', 'prompt_deleted' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	// 设置页里"Prompt 模板"这个 tab 的内容
	public function render_admin_ui() {
		$customs = self::get_custom_prompts();
		if ( ! is_array( $customs ) ) {
			$customs = array();
		}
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
							<td><?php echo esc_html( isset( $item['name'] ) ? $item['name'] : '' ); ?></td>
							<td><?php echo esc_html( wp_trim_words( isset( $item['prompt'] ) ? $item['prompt'] : '', 20 ) ); ?></td>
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
