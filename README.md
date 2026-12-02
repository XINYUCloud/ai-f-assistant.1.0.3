# AI 文章润色助手

轻量级 WordPress AI 写作插件。在文章编辑页直接调用你配置的 AI 服务商，内置 **44 个写作功能**，覆盖内容创作、精修质检、搜索优化与多平台分发。插件更新直接对接本仓库的 GitHub Release。

兼容任意遵循 OpenAI `/chat/completions` 格式的接口，包括 OpenAI 官方 API、Azure OpenAI 中转、DeepSeek、Moonshot（Kimi）、通义千问兼容模式以及自建网关。

- 插件版本：`1.2.1`
- 兼容 WordPress：`5.8+`
- 兼容 PHP：`7.4+`
- 许可证：GPL-2.0-or-later
- 内置功能：`44`（内容写作 14 / 精修质检 12 / 搜索优化 8 / 分发转化 10）

## 功能特性

- **44 个写作功能**，按四类分组，可在设置页逐项启停：
  - 内容写作：润色、扩写、缩写、续写、改写重述、通俗化解读、开篇导语、结尾收束、小标题补全、过渡衔接、补充案例、类比解释、生成大纲、大纲扩写成文
  - 精修与质检：错别字校对、内容诊断、可读性优化、去冗余、逻辑梳理、事实核查、语气一致性、合规风险扫描、术语表、生成目录、分层摘要、风格统一
  - 搜索优化：SEO 标题、Meta 描述、标签建议、关键词提取、URL 别名、图片 Alt、内链建议、SEO 体检
  - 分发与转化：生成摘要、要点提炼、多语言翻译、多平台短文、短视频脚本、邮件简报、商品卖点、评论回复、开头钩子、行动号召
- **9 种写作风格**：跟随原文 / 正式严谨 / 轻松口语 / 营销说服 / 学术论文 / 极简直白 / 故事叙述 / 幽默调侃 / 新闻客观。风格指令追加在功能的 system prompt 后面，不改各功能原有的输出格式约束。
- **结果自动落地**：正文追加 / 固定追加文末 / 填入摘要 / 填入标题 / 写入 SEO 描述 / 写入文章标签 / 写入 URL 别名 / 只复制。
- **双编辑器支持**：同时适配 Gutenberg 区块编辑器和经典编辑器（TinyMCE），面板里带分类筛选。
- **兼容任意 OpenAI 格式服务商**：只需填写 Base URL、API Key 和模型名称。
- **API 密钥加密存储**：密钥使用 AES-256 加密后写入数据库，不以明文保存。
- **自定义 Prompt 模板**：把常用的写作指令固化成模板，支持 `{TITLE}` / `{LANG}` 占位符。
- **稳定性保护**：失败自动重试（网络/429/5xx）、连续失败熔断 60 秒、并发锁防重复扣费、最小调用间隔、nonce 过期自动换码重试、数据表丢失自动重建。
- **系统状态自检**：13 项环境与配置检查（PHP/扩展/出网/数据表/计划任务/密钥解密/熔断/执行时间…），配"一键修复"。
- **配额、日志与费用**：可设置每用户每日调用上限；记录用户、文章、功能、模型、Token 与估算费用，支持筛选、分页和导出 CSV。
- **版本更新**：读取官方仓库最新 Release 与本地版本比较，接入 WordPress 原生更新提示，支持自动更新。
- **WP-CLI 支持**：测试连接、清理日志、检查更新、直接升级、自检修复、批量开关功能。
- **可控卸载**：可自行选择卸载插件时是否清除设置、模板和使用记录。

## 安装

### 方式一：后台上传（推荐）

1. 从 [Releases](https://github.com/XINYUCloud/ai-f-assistant.1.0.3/releases) 下载 `ai-f-assistant-1.2.1.zip`。
2. 进入 WordPress 后台 **插件 → 安装插件 → 上传插件**，选择该 zip 并安装。
3. 启用插件。
4. 进入 **设置 → AI 润色助手**，填写 AI 服务商配置。

已在用 1.1.x 的话，直接等后台的更新提示，或在"设置 → AI 润色助手 → 版本更新"里点"立即检查更新"即可。升级会自动把你原先关掉的功能保持关闭，只补上新版本新增的功能。

### 方式二：源码部署

将本仓库源码放入 `/wp-content/plugins/ai-f-assistant/` 目录，然后在后台启用插件。

## 配置

进入 WordPress 后台 **设置 → AI 润色助手**，在"AI 服务商"页签填写：

| 配置项 | 说明 | 示例 |
| --- | --- | --- |
| API 接口地址 | 兼容 OpenAI 格式的 Base URL，不包含 `/chat/completions` | `https://api.openai.com/v1` |
| API 密钥 | 服务商提供的 Key，加密后存储；留空保存则保留原密钥 | `sk-...` |
| 模型名称 | 服务商支持的模型标识 | `gpt-4o-mini`、`deepseek-chat` |

填写后点击 **测试连接** 验证配置。测试会直接使用表单中的当前值，不需要先保存。

其他页签：

- **功能开关**：按分类勾选启用哪些功能（支持一键全选/全不选），并设置默认写作风格。
- **高级选项**：Temperature、最大 Token 数、请求超时、单次处理字数上限、失败自动重试、最小调用间隔、输出清洗、每用户每日调用上限、费用估算单价、日志保留天数、卸载时是否清除数据。
- **Prompt 模板**：新增、查看和删除自定义写作指令。
- **使用记录**：按功能/状态筛选调用日志（含模型与估算费用），支持导出 CSV 和清空记录。
- **版本更新**：当前版本、仓库最新发行版、发布时间、更新说明，以及"立即检查更新"和自动更新开关。
- **系统状态**：环境与配置自检、调试信息、"一键修复"。

## 版本更新机制

- 数据来源：`https://api.github.com/repos/<owner>/<repo>/releases/latest`，无 Release 时退回读 Tags。
- 更新源固定为官方仓库（`XINYUCloud/ai-f-assistant.1.0.3`）。需要自建源时用过滤器覆盖，不需要改设置：

```php
add_filter( 'aca_update_repo', function () {
    return 'your-name/your-repo';
} );
```

- 比较方式：取 tag 去掉 `v` 前缀，与 `ACA_VERSION` 做 `version_compare`。
- 结果缓存 6 小时；失败（网络 / 限额 / 403 / 404）缓存 10 分钟并给出具体原因；另有每日计划任务自动刷新一次。
- 命中新版本后写入 `pre_set_site_transient_update_plugins`，于是"插件"页、仪表盘、更新页面都会正常提示；`plugins_api` 提供详情弹窗，内容取自 Release 说明。
- 下载包优先用 Release 里上传的 `.zip` 资产，没有则用 GitHub 的 zipball，并在 `upgrader_source_selection` 里把顶层目录改成当前插件目录名。
- 自动更新开关：勾选后 `auto_update_plugin` 对本插件返回 true（仍受站点整体自动更新策略约束）。

## 稳定性设计

| 场景 | 处理方式 |
| --- | --- |
| 网络抖动 / 429 / 5xx | 自动重试，指数退避（0.7s → 1.5s → 2.5s），次数可配 0-3 |
| 连不上接口 | 连接超时单独限时 10 秒，不等满整个请求超时 |
| 连续失败 5 次 | 熔断 60 秒，避免整站编辑都卡在超时上；测试连接自动解除 |
| 用户连点 / 脚本刷接口 | 同用户同文章并发锁 + 最小调用间隔 |
| nonce 过期 | 前端自动换新校验码并重试一次，不用刷新页面 |
| 使用记录表被删 | 用到时自动重建；写日志失败不影响主流程 |
| 没有 mbstring | 内置码点级截断兜底，不会切出半个汉字 |
| 输出被 max_tokens 截断 | 结果面板明确提示并建议调大上限 |
| 模型返回客套话 / 代码围栏 | 自动清洗前后缀与行内 Markdown（可关闭） |

## 使用

打开任意文章编辑页：

- **Gutenberg**：编辑器右上角工具栏会显示 AI 助手面板。
- **经典编辑器**：AI 助手面板显示在编辑区侧边栏。

先选分类，再选功能与写作风格，按"处理选中/处理全文"执行，结果会展示在面板中：

| 落地方式 | 适用功能 | 结果去向 |
| --- | --- | --- |
| `body` | 润色、扩写、缩写、校对、改写、翻译等 | 作为新段落追加到正文末尾，不覆盖原文 |
| `append` | 续写、结尾、过渡、案例、类比、术语表、目录、要点 | 固定追加到正文末尾 |
| `excerpt` | 生成摘要 | 填入摘要框（Gutenberg excerpt / `#excerpt`），没有输入框时服务端写入 |
| `title` | SEO 标题 | 填入文章标题 |
| `meta` | Meta 描述 | 写入 Yoast / Rank Math / AIOSEO 描述字段，未装 SEO 插件则存 `_aca_meta_description` 并同步摘要 |
| `tags` | 标签建议 | 追加到文章已有标签（不覆盖） |
| `slug` | URL 别名 | 写入文章别名，重名自动加文章 ID 区分 |
| `copy` | 内容诊断、关键词、内链、社交文案等 | 只展示，复制走 |

## WP-CLI

```bash
# 测试 AI 服务商连接
wp aca test-connection

# 清理超过 30 天的使用日志
wp aca clear-logs --days=30

# 对比本地版本与仓库最新 Release
wp aca check-update

# 直接从仓库最新 Release 升级
wp aca update

# 环境与配置自检（同设置页"系统状态"）
wp aca health

# 一键修复：重建表、重挂计划任务、清缓存与熔断、补功能开关
wp aca repair

# 查看 / 开关功能
wp aca features --list
wp aca features --enable=seo_check,slug
wp aca features --disable=audit
```

## 目录结构

```text
.
├── ai-f-assistant.php          # 插件入口与元信息
├── uninstall.php               # 卸载逻辑
├── readme.txt                  # WordPress 插件目录格式说明
├── includes/
│   ├── class-aca-ai-client.php # Chat Completions 调用、重试与熔断
│   ├── class-aca-ajax.php      # 编辑器 AJAX 接口（生成 / 写入 SEO 描述、标签、别名、摘要）
│   ├── class-aca-cli.php       # WP-CLI 命令
│   ├── class-aca-crypto.php    # API 密钥加解密
│   ├── class-aca-editor.php    # 编辑器集成与前端数据
│   ├── class-aca-health.php    # 系统状态自检与一键修复
│   ├── class-aca-logger.php    # 使用日志、库表升级与统计
│   ├── class-aca-prompts.php   # 内置 44 个功能、自定义模板与写作风格
│   ├── class-aca-settings.php  # 设置页与保存逻辑
│   ├── class-aca-text.php      # 输出清洗、字符截断、slug 生成
│   ├── class-aca-updater.php   # GitHub Release 版本更新
│   └── views/settings-page.php # 设置页视图
├── assets/
│   ├── css/                    # 后台与编辑器样式
│   └── js/                     # 区块/经典编辑器与管理页脚本
└── LICENSE                     # GPL-2.0
```

## 开发与打包

要求本地具备 PHP 7.4+ 与 `zip` 命令。

```bash
# PHP 语法检查
for f in ai-f-assistant.php uninstall.php includes/*.php includes/views/*.php; do php -l "$f"; done

# 构建可安装的插件包（顶层目录必须是 ai-f-assistant）
mkdir -p /tmp/ai-f-assistant
cp -r ai-f-assistant.php uninstall.php readme.txt README.md includes assets LICENSE /tmp/ai-f-assistant/
cd /tmp && zip -r ai-f-assistant-1.2.1.zip ai-f-assistant
```

## 常见问题

**支持哪些 AI 服务商？**

任何暴露标准 `/v1/chat/completions` 接口、遵循 OpenAI 请求/响应格式的服务商都可以使用，包括 OpenAI、DeepSeek、Moonshot、通义千问兼容模式以及各类中转网关。

**API 密钥安全吗？**

密钥自 1.2.1 起使用 AES-256-GCM 带认证的加密（旧版 CBC 密文仍可解密，下次保存时平滑升级），密文被篡改会直接解密失败。密钥派生自站点 `wp-config.php` 中的安全 salt。仅在发起请求时于服务器内存中临时解密，不会向前端展示明文。换过 salts 或迁移过主机后如提示"解密失败"，重新填一次密钥即可。

**测试连接提示接口没有返回合法 JSON？**

通常是 Base URL 填写错误（例如漏掉 `/v1`，或直接填了网站首页），请确认地址后重试。需确保服务器可以访问外部 API。

**如何限制普通作者的调用次数？**

在"高级选项"中设置"每用户每日调用上限"，`0` 表示不限制。"最小调用间隔"可以再加一层防连点保护。

**提示"操作太快"或"上一次请求还在处理中"？**

这是插件的防重复扣费保护：同一用户、同一篇文章同一时刻只允许一个请求。等结果出来再点即可，也可以在"高级选项"里把"最小调用间隔"调成 0。

**后台一直提示"读取失败 / GitHub 接口调用次数用完了"？**

插件用 GitHub 公开 API 检查版本，匿名限额是每 IP 每小时 60 次，同一个出口 IP 上装了多套 WordPress 时容易撞上。结果会缓存 6 小时，失败只缓存 10 分钟，过了整点会自动恢复；急着看结果可以稍后再点"立即检查更新"。

**更新后功能不见了？**

1.1.0 起升级会把新增功能自动补进"已启用功能"列表。如果你之前手动关过某些功能，它们会保持关闭状态；去"功能开关"页签确认一下即可。1.2.0 还提供了"系统状态 → 一键修复"来补齐开关。

**功能没反应，怎么排查？**

打开 **设置 → AI 润色助手 → 系统状态**，看哪一项是红色/黄色，按说明处理；不确定就把底部"调试信息"复制给技术支持（不含密钥）。

## 更新日志

完整版本记录见 [readme.txt](readme.txt)。当前 `1.2.1` 为安全补丁：

- 密钥存储由 AES-256-CBC 升级为 AES-256-GCM 带认证加密，兼容旧密文
- 导出 CSV 增加公式注入防护
- API 地址与测试连接仅允许 http/https 协议
- 自定义 Prompt 模板管理权限提升到管理员
- AJAX nonce 校验显式判断返回值

`1.2.0` 主要更新：

- 新增 31 个写作功能，内置功能总数 44 个，按四类分组展示
- 新增 `append`（固定追加文末）与 `slug`（写 URL 别名）两种落地方式
- 版本更新页移除"更新源仓库 / GitHub Token"两项，更新源固定官方仓库，改源用 `aca_update_repo` 过滤器
- 稳定性：失败重试、熔断、并发锁、最小调用间隔、nonce 自动重试、日志表自愈、mbstring 兜底、连接超时分离
- 新增"系统状态"页签（13 项自检 + 一键修复 + 调试信息）
- 新增输出清洗、单次字数上限设置、功能开关分组与一键全选
- 写作风格增至 9 种
- 新增 `wp aca health` / `wp aca repair` / `wp aca features`

## 许可证

本项目基于 [GNU General Public License v2.0](LICENSE) 许可，附加条款为 GPL-2.0-or-later。

## 链接

- 插件主页：<https://www.fohok.xin/product/ai-f-assistant>
- 问题反馈：<https://github.com/XINYUCloud/ai-f-assistant.1.0.3/issues>
