# AI 文章润色助手

轻量级 WordPress AI 写作插件。在文章编辑页直接调用你配置的 AI 服务商，完成润色、扩写、缩写、续写、校对、大纲、摘要、Meta 描述、SEO 标题、标签、内容诊断、翻译和要点提炼。插件更新直接对接本仓库的 GitHub Release。

兼容任意遵循 OpenAI `/chat/completions` 格式的接口，包括 OpenAI 官方 API、Azure OpenAI 中转、DeepSeek、Moonshot（Kimi）、通义千问兼容模式以及自建网关。

- 插件版本：`1.1.0`
- 兼容 WordPress：`5.8+`
- 兼容 PHP：`7.4+`
- 许可证：GPL-2.0-or-later

## 功能特性

- **13 种写作功能**：智能润色、扩写内容、精简/缩写、AI 续写、错别字校对、生成大纲、生成摘要、Meta 描述、SEO 标题建议、标签建议、内容诊断、多语言翻译、要点提炼，可在设置页自由启停。
- **7 种写作风格**：跟随原文 / 正式严谨 / 轻松口语 / 营销说服 / 学术论文 / 极简直白 / 故事叙述。风格指令追加在功能的 system prompt 后面，不改各功能原有的输出格式约束。
- **结果自动落地**：按功能类型决定去向——正文追加、填入摘要框、填入标题、写入 SEO 描述、写入文章标签、或只复制。
- **双编辑器支持**：同时适配 Gutenberg 区块编辑器和经典编辑器（TinyMCE）。
- **兼容任意 OpenAI 格式服务商**：只需填写 Base URL、API Key 和模型名称。
- **API 密钥加密存储**：密钥使用 AES-256 加密后写入数据库，不以明文保存。
- **自定义 Prompt 模板**：把常用的写作指令固化成模板，在编辑页"更多功能"中直接调用，支持 `{TITLE}` / `{LANG}` 占位符。
- **版本更新**：读取本仓库最新 Release 与本地版本比较，接入 WordPress 原生更新提示，支持自动更新、自定义更新源与可选 GitHub Token。
- **配额、日志与费用**：可设置每用户每日调用上限；记录用户、文章、功能、模型、Token 与估算费用，支持筛选、分页和导出 CSV。
- **一键测试连接**：保存前即可用当前表单值测试服务商是否可用。
- **WP-CLI 支持**：命令行测试连接、清理日志、检查更新、直接升级。
- **可控卸载**：可自行选择卸载插件时是否清除设置、模板和使用记录。

## 安装

### 方式一：后台上传（推荐）

1. 从 [Releases](https://github.com/XINYUCloud/ai-f-assistant.1.0.3/releases) 下载 `ai-f-assistant-1.1.0.zip`。
2. 进入 WordPress 后台 **插件 → 安装插件 → 上传插件**，选择该 zip 并安装。
3. 启用插件。
4. 进入 **设置 → AI 润色助手**，填写 AI 服务商配置。

已在用 1.0.x 的话，直接等后台的更新提示，或在"设置 → AI 润色助手 → 版本更新"里点"立即检查更新"即可。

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

- **功能开关**：启用或禁用编辑页中的功能按钮，并设置默认写作风格。
- **高级选项**：Temperature、最大 Token 数、请求超时、每用户每日调用上限、费用估算单价、日志保留天数、卸载时是否清除数据。
- **Prompt 模板**：新增、查看和删除自定义写作指令。
- **使用记录**：按功能/状态筛选调用日志（含模型与估算费用），支持导出 CSV 和清空记录。
- **版本更新**：当前版本、仓库最新发行版、发布时间、本月更新说明，以及"立即检查更新"、自动更新、更新源仓库与 GitHub Token。

## 版本更新机制

- 数据来源：`https://api.github.com/repos/<owner>/<repo>/releases/latest`，无 Release 时退回读 Tags。
- 比较方式：取 tag 去掉 `v` 前缀，与 `ACA_VERSION` 做 `version_compare`。
- 结果缓存 6 小时；失败（网络 / 限额 / 403 / 404）缓存 10 分钟并给出具体原因。
- 命中新版本后写入 `pre_set_site_transient_update_plugins`，于是"插件"页、仪表盘、更新页面都会正常提示；`plugins_api` 提供详情弹窗，内容取自 Release 说明。
- 下载包优先用 Release 里上传的 `.zip` 资产，没有则用 GitHub 的 zipball，并在 `upgrader_source_selection` 里把顶层目录改成当前插件目录名。
- 可选 GitHub Token（AES-256 加密存储）：用于私有仓库或突破匿名每小时 60 次的限额。
- 自动更新开关：勾选后 `auto_update_plugin` 对本插件返回 true（仍受站点整体自动更新策略约束）。

## 使用

打开任意文章编辑页：

- **Gutenberg**：编辑器右上角工具栏会显示 AI 助手面板。
- **经典编辑器**：AI 助手面板显示在编辑区侧边栏。

选择功能与写作风格，按"处理选中/处理全文"执行，结果会展示在面板中：

| 功能类型 | 结果去向 |
| --- | --- |
| 正文类（润色、扩写、缩写、续写、校对、大纲、翻译、要点） | 作为新段落追加到正文末尾，不覆盖原文 |
| 摘要 | 填入摘要框（Gutenberg excerpt / `#excerpt`） |
| Meta 描述 | 写入 Yoast / Rank Math / AIOSEO 描述字段，未装 SEO 插件则存 `_aca_meta_description` 并同步摘要 |
| SEO 标题 | 填入文章标题 |
| 标签建议 | 追加到文章已有标签（不覆盖） |
| 内容诊断 | 只展示，复制走 |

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
```

## 目录结构

```text
.
├── ai-f-assistant.php          # 插件入口与元信息
├── uninstall.php               # 卸载逻辑
├── readme.txt                  # WordPress 插件目录格式说明
├── includes/
│   ├── class-aca-ai-client.php # Chat Completions 调用与错误处理
│   ├── class-aca-ajax.php      # 编辑器 AJAX 接口（生成 / 写入 SEO 描述与标签）
│   ├── class-aca-cli.php       # WP-CLI 命令
│   ├── class-aca-crypto.php    # API 密钥与 Token 加解密
│   ├── class-aca-editor.php    # 编辑器集成
│   ├── class-aca-logger.php    # 使用日志、库表升级与统计
│   ├── class-aca-prompts.php   # 内置功能、自定义模板与写作风格
│   ├── class-aca-settings.php  # 设置页与保存逻辑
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
cp -r ai-f-assistant.php uninstall.php readme.txt includes assets LICENSE /tmp/ai-f-assistant/
cd /tmp && zip -r ai-f-assistant-1.1.0.zip ai-f-assistant
```

## 常见问题

**支持哪些 AI 服务商？**

任何暴露标准 `/v1/chat/completions` 接口、遵循 OpenAI 请求/响应格式的服务商都可以使用，包括 OpenAI、DeepSeek、Moonshot、通义千问兼容模式以及各类中转网关。

**API 密钥安全吗？**

密钥使用 AES-256-CBC 加密，密钥派生自站点 `wp-config.php` 中的安全 salt。仅在发起请求时于服务器内存中临时解密，不会向前端展示明文。

**测试连接提示接口没有返回合法 JSON？**

通常是 Base URL 填写错误（例如漏掉 `/v1`，或直接填了网站首页），请确认地址后重试。需确保服务器可以访问外部 API。

**如何限制普通作者的调用次数？**

在"高级选项"中设置"每用户每日调用上限"，`0` 表示不限制。

**后台一直提示"读取失败 / GitHub 接口调用次数用完了"？**

插件用 GitHub 公开 API 检查版本，匿名限额是每 IP 每小时 60 次，同一个出口 IP 上装了多套 WordPress 时很容易撞上。去"版本更新"里填一个只读 Token 就能解决。

**更新后功能不见了？**

1.1.0 起升级会把新增功能自动补进"已启用功能"列表。如果你是 1.0.x 手动覆盖文件升级的，去"功能开关"页签里勾选需要的功能再保存一次。

## 更新日志

完整版本记录见 [readme.txt](readme.txt)。当前 `1.1.0` 主要更新包括：

- 新增基于 GitHub Release 的版本更新检查，接入 WordPress 原生更新流程（含详情弹窗更新日志、自动更新、自定义更新源、可选 Token）
- 更新包解压后自动校正目录名
- 新增 5 个功能：错别字校对、生成大纲、Meta 描述、标签建议、内容诊断
- 新增 7 种写作风格预设，可按功能临时切换或设为默认
- 结果按功能自动落地到正文 / 摘要 / 标题 / SEO 描述 / 标签
- Meta 描述自动识别 Yoast / Rank Math / AIOSEO
- 使用记录新增模型与估算费用，导出 CSV 同步
- 库表自动升级，自动更新后无需重新激活插件
- 新增 `wp aca check-update` / `wp aca update`

## 许可证

本项目基于 [GNU General Public License v2.0](LICENSE) 许可，附加条款为 GPL-2.0-or-later。

## 链接

- 插件主页：<https://www.fohok.xin/product/ai-f-assistant>
- 问题反馈：<https://github.com/XINYUCloud/ai-f-assistant.1.0.3/issues>
