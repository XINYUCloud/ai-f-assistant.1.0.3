<?php
// 变量都是从 ACA_Settings::render_settings_page() 传进来的：$settings, $has_key, $masked
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$feature_defs = ACA_Prompts::get_builtin_prompts();
$categories   = ACA_Prompts::get_categories();

$updater          = ACA_Updater::instance();
$latest_release   = $updater->get_latest_release();
$release_error    = is_wp_error( $latest_release ) ? $latest_release->get_error_message() : '';
$latest_version   = is_wp_error( $latest_release ) ? '' : $latest_release['version'];
$update_available = ! $release_error && $latest_version && version_compare( $latest_version, ACA_VERSION, '>' );
$check_result     = ACA_Updater::get_check_result();
$cache_ts         = 0;
if ( ! is_wp_error( $latest_release ) && ! empty( $latest_release['fetched_at'] ) ) {
	$cache_ts = (int) $latest_release['fetched_at'];
}

// 按分类把功能分堆，设置页和编辑器面板都按这个分组展示
$grouped = array();
foreach ( $feature_defs as $key => $item ) {
	$cat = isset( $item['category'] ) ? $item['category'] : 'write';
	if ( ! isset( $grouped[ $cat ] ) ) {
		$grouped[ $cat ] = array();
	}
	$grouped[ $cat ][ $key ] = $item;
}
?>
<div class="wrap aca-settings-wrap">
	<h1><?php esc_html_e( 'AI 文章润色助手 - 设置', 'ai-content-assistant' ); ?></h1>

	<?php if ( isset( $_GET['aca_updated'] ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( '设置已保存。', 'ai-content-assistant' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['aca_log_cleared'] ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( '使用记录已清空。', 'ai-content-assistant' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['prompt_saved'] ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( '模板已保存。', 'ai-content-assistant' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['prompt_deleted'] ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( '模板已删除。', 'ai-content-assistant' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['prompt_error'] ) ) : ?>
		<div class="notice notice-error is-dismissible">
			<p><?php esc_html_e( '模板名称或内容不能为空。', 'ai-content-assistant' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( $update_available ) : ?>
		<div class="notice notice-info">
			<p>
				<?php
				printf(
					/* translators: 1: 最新版本 2: 当前版本 */
					esc_html__( '发现新版本 %1$s（当前 %2$s）。', 'ai-content-assistant' ),
					'<strong>' . esc_html( $latest_version ) . '</strong>',
					esc_html( ACA_VERSION )
				);
				?>
				<a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( '去"插件"页面更新', 'ai-content-assistant' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<h2 class="nav-tab-wrapper">
		<a href="#aca-tab-provider" class="nav-tab nav-tab-active" data-tab="provider"><?php esc_html_e( 'AI 服务商', 'ai-content-assistant' ); ?></a>
		<a href="#aca-tab-features" class="nav-tab" data-tab="features"><?php esc_html_e( '功能开关', 'ai-content-assistant' ); ?></a>
		<a href="#aca-tab-advanced" class="nav-tab" data-tab="advanced"><?php esc_html_e( '高级选项', 'ai-content-assistant' ); ?></a>
		<a href="#aca-tab-prompts" class="nav-tab" data-tab="prompts"><?php esc_html_e( 'Prompt 模板', 'ai-content-assistant' ); ?></a>
		<a href="#aca-tab-logs" class="nav-tab" data-tab="logs"><?php esc_html_e( '使用记录', 'ai-content-assistant' ); ?></a>
		<a href="#aca-tab-update" class="nav-tab" data-tab="update">
			<?php esc_html_e( '版本更新', 'ai-content-assistant' ); ?>
			<?php if ( $update_available ) : ?>
				<span class="aca-tab-dot" title="<?php esc_attr_e( '有新版本', 'ai-content-assistant' ); ?>"></span>
			<?php endif; ?>
		</a>
		<a href="#aca-tab-health" class="nav-tab" data-tab="health"><?php esc_html_e( '系统状态', 'ai-content-assistant' ); ?></a>
	</h2>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="aca-settings-form">
		<input type="hidden" name="action" value="aca_save_settings" />
		<?php wp_nonce_field( 'aca_save_settings_action', 'aca_nonce' ); ?>

		<div class="aca-tab-panel" id="aca-tab-provider">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="api_base_url"><?php esc_html_e( 'API 接口地址', 'ai-content-assistant' ); ?></label></th>
					<td>
						<input type="url" id="api_base_url" name="api_base_url" class="regular-text"
							placeholder="https://api.openai.com/v1"
							value="<?php echo esc_attr( $settings['api_base_url'] ); ?>" />
						<p class="description">
							<?php esc_html_e( '请填写兼容 OpenAI 格式的接口 Base URL（不含 /chat/completions），例如自建中转、第三方代理或官方地址。', 'ai-content-assistant' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="api_key"><?php esc_html_e( 'API 密钥', 'ai-content-assistant' ); ?></label></th>
					<td>
						<input type="password" id="api_key" name="api_key" class="regular-text" autocomplete="off"
							placeholder="<?php echo $has_key ? esc_attr( $masked ) : 'sk-xxxxxxxxxxxxxxxx'; ?>" value="" />
						<?php if ( $has_key ) : ?>
							<label style="margin-left:10px;">
								<input type="checkbox" name="clear_api_key" value="1" /> <?php esc_html_e( '清除已保存的密钥', 'ai-content-assistant' ); ?>
							</label>
						<?php endif; ?>
						<p class="description">
							<?php esc_html_e( '密钥会通过 AES-256 加密后存储于数据库，不会以明文形式保存。留空则保留原有密钥不变。', 'ai-content-assistant' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="model"><?php esc_html_e( '模型名称', 'ai-content-assistant' ); ?></label></th>
					<td>
						<input type="text" id="model" name="model" class="regular-text"
							value="<?php echo esc_attr( $settings['model'] ); ?>" placeholder="gpt-3.5-turbo" />
						<p class="description"><?php esc_html_e( '填写服务商支持的模型标识，例如 gpt-4o-mini、deepseek-chat 等。', 'ai-content-assistant' ); ?></p>
						<div class="aca-model-presets">
							<button type="button" class="button button-small aca-model-preset" data-model="gpt-4o-mini">GPT-4o mini</button>
							<button type="button" class="button button-small aca-model-preset" data-model="deepseek-chat">DeepSeek-V3</button>
							<button type="button" class="button button-small aca-model-preset" data-model="moonshot-v1-8k">Moonshot 8k</button>
							<button type="button" class="button button-small aca-model-preset" data-model="qwen-plus">通义千问 Plus</button>
						</div>
						<p class="description"><?php esc_html_e( '点击上面按钮可快速填入常用模型标识（需你的服务商支持对应模型）。', 'ai-content-assistant' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"></th>
					<td>
						<button type="button" class="button" id="aca-test-connection"><?php esc_html_e( '测试连接', 'ai-content-assistant' ); ?></button>
						<p class="description"><?php esc_html_e( '会用上面表单里当前填的地址/密钥/模型直接测试，不需要先保存。', 'ai-content-assistant' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<div class="aca-tab-panel" id="aca-tab-features" style="display:none;">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( '启用功能', 'ai-content-assistant' ); ?></th>
					<td>
						<p class="aca-feature-toolbar">
							<button type="button" class="button button-small" id="aca-select-all-features"><?php esc_html_e( '全选', 'ai-content-assistant' ); ?></button>
							<button type="button" class="button button-small" id="aca-clear-all-features"><?php esc_html_e( '全不选', 'ai-content-assistant' ); ?></button>
							<span class="description">
								<?php
								printf(
									/* translators: %d: 功能总数 */
									esc_html__( '共 %d 个内置功能，按分类折叠展示。关掉的功能不会出现在编辑页下拉里，接口层面也会拒绝调用。', 'ai-content-assistant' ),
									count( $feature_defs )
								);
								?>
							</span>
						</p>

						<?php foreach ( $categories as $cat_key => $cat_label ) : ?>
							<?php if ( empty( $grouped[ $cat_key ] ) ) : ?>
								<?php continue; ?>
							<?php endif; ?>
							<div class="aca-feature-group">
								<p class="aca-feature-group-title">
									<?php echo esc_html( $cat_label ); ?>
									<span class="description">（<?php echo (int) count( $grouped[ $cat_key ] ); ?>）</span>
								</p>
								<div class="aca-feature-grid">
									<?php foreach ( $grouped[ $cat_key ] as $key => $item ) : ?>
										<label class="aca-feature-item">
											<input type="checkbox" name="enabled_features[]" value="<?php echo esc_attr( $key ); ?>"
												<?php checked( in_array( $key, (array) $settings['enabled_features'], true ) ); ?> />
											<?php echo esc_html( $item['label'] ); ?>
										</label>
									<?php endforeach; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="default_style"><?php esc_html_e( '默认写作风格', 'ai-content-assistant' ); ?></label></th>
					<td>
						<select id="default_style" name="default_style">
							<?php foreach ( ACA_Prompts::get_styles() as $skey => $slabel ) : ?>
								<option value="<?php echo esc_attr( $skey ); ?>" <?php selected( $settings['default_style'], $skey ); ?>>
									<?php echo esc_html( $slabel ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( '编辑页面板里仍可临时切换，这里只是默认值。风格指令会追加到该功能的 system prompt 后面。', 'ai-content-assistant' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<div class="aca-tab-panel" id="aca-tab-advanced" style="display:none;">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="temperature"><?php esc_html_e( 'Temperature', 'ai-content-assistant' ); ?></label></th>
					<td>
						<input type="number" id="temperature" name="temperature" step="0.1" min="0" max="2"
							value="<?php echo esc_attr( $settings['temperature'] ); ?>" class="small-text" />
						<p class="description"><?php esc_html_e( '值越高输出越有创意，越低越保守稳定。建议 0.3 - 0.9。', 'ai-content-assistant' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="max_tokens"><?php esc_html_e( '最大 Token 数', 'ai-content-assistant' ); ?></label></th>
					<td><input type="number" id="max_tokens" name="max_tokens" min="1" max="32000"
						value="<?php echo esc_attr( $settings['max_tokens'] ); ?>" class="small-text" />
						<p class="description"><?php esc_html_e( '输出上限。扩写、长文翻译这类功能建议 3000 以上，太小会被截断。', 'ai-content-assistant' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="timeout"><?php esc_html_e( '请求超时（秒）', 'ai-content-assistant' ); ?></label></th>
					<td><input type="number" id="timeout" name="timeout" min="5" max="300"
						value="<?php echo esc_attr( $settings['timeout'] ); ?>" class="small-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="max_input_chars"><?php esc_html_e( '单次处理字数上限', 'ai-content-assistant' ); ?></label></th>
					<td>
						<input type="number" id="max_input_chars" name="max_input_chars" min="1000" max="30000" step="500"
							value="<?php echo esc_attr( $settings['max_input_chars'] ); ?>" class="small-text" />
						<p class="description"><?php esc_html_e( '超过这个字数的内容会被截断后再发给模型，避免一次请求过大导致超时或费用失控。默认 8000。', 'ai-content-assistant' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="retry_count"><?php esc_html_e( '失败自动重试', 'ai-content-assistant' ); ?></label></th>
					<td>
						<select id="retry_count" name="retry_count">
							<?php foreach ( array( 0 => __( '不重试', 'ai-content-assistant' ), 1 => __( '重试 1 次（推荐）', 'ai-content-assistant' ), 2 => __( '重试 2 次', 'ai-content-assistant' ), 3 => __( '重试 3 次（较慢）', 'ai-content-assistant' ) ) as $rv => $rl ) : ?>
								<option value="<?php echo esc_attr( $rv ); ?>" <?php selected( (int) $settings['retry_count'], (int) $rv ); ?>><?php echo esc_html( $rl ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( '只在网络抖动、被限流、服务商 5xx 时重试；密钥错误、地址错误这类重试也没用，不会浪费时间。', 'ai-content-assistant' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="min_interval"><?php esc_html_e( '最小调用间隔（秒）', 'ai-content-assistant' ); ?></label></th>
					<td>
						<input type="number" id="min_interval" name="min_interval" min="0" max="60"
							value="<?php echo esc_attr( $settings['min_interval'] ); ?>" class="small-text" />
						<p class="description"><?php esc_html_e( '同一用户两次调用之间的最短间隔，防止连点或脚本刷接口。0 表示不限制。', 'ai-content-assistant' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( '输出清洗', 'ai-content-assistant' ); ?></th>
					<td>
						<label>
							<input type="hidden" name="strip_markdown" value="0" />
							<input type="checkbox" name="strip_markdown" value="1" <?php checked( ! empty( $settings['strip_markdown'] ) ); ?> />
							<?php esc_html_e( '自动去掉模型输出里的 ``` 代码围栏、"以下是改写后的内容："这类客套前后缀和行内 Markdown 标记', 'ai-content-assistant' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="daily_quota"><?php esc_html_e( '每用户每日调用上限', 'ai-content-assistant' ); ?></label></th>
					<td>
						<input type="number" id="daily_quota" name="daily_quota" min="0"
							value="<?php echo esc_attr( $settings['daily_quota'] ); ?>" class="small-text" />
						<p class="description"><?php esc_html_e( '0 表示不限制。用于防止 API 额度被过度消耗。', 'ai-content-assistant' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( '费用估算单价', 'ai-content-assistant' ); ?></th>
					<td>
						<label style="margin-right:14px;">
							<?php esc_html_e( '输入', 'ai-content-assistant' ); ?>
							<input type="number" name="price_input" step="0.001" min="0" class="small-text"
								value="<?php echo esc_attr( $settings['price_input'] ); ?>" />
						</label>
						<label style="margin-right:14px;">
							<?php esc_html_e( '输出', 'ai-content-assistant' ); ?>
							<input type="number" name="price_output" step="0.001" min="0" class="small-text"
								value="<?php echo esc_attr( $settings['price_output'] ); ?>" />
						</label>
						<select name="currency">
							<option value="CNY" <?php selected( $settings['currency'], 'CNY' ); ?>>¥ CNY</option>
							<option value="USD" <?php selected( $settings['currency'], 'USD' ); ?>>$ USD</option>
						</select>
						<p class="description">
							<?php esc_html_e( '填"每 100 万 token"的价格（服务商定价页上的 Input / Output 单价）。填 0 表示不估算，使用记录里只显示 token 数。', 'ai-content-assistant' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="log_retention_days"><?php esc_html_e( '日志保留天数', 'ai-content-assistant' ); ?></label></th>
					<td>
						<input type="number" id="log_retention_days" name="log_retention_days" min="0" max="365"
							value="<?php echo esc_attr( $settings['log_retention_days'] ); ?>" class="small-text" />
						<p class="description"><?php esc_html_e( '超过该天数的使用记录将在每日计划任务中自动清理，0 表示永久保留。', 'ai-content-assistant' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( '卸载插件时', 'ai-content-assistant' ); ?></th>
					<td>
						<label>
							<input type="hidden" name="purge_on_uninstall" value="0" />
							<input type="checkbox" name="purge_on_uninstall" value="1"
								<?php checked( ! empty( $settings['purge_on_uninstall'] ) ); ?> />
							<?php esc_html_e( '彻底删除插件时，同时清除全部设置、Prompt 模板与使用记录', 'ai-content-assistant' ); ?>
						</label>
						<p class="description"><?php esc_html_e( '默认不勾选：即使删除插件，你的 API 配置和历史记录也会保留，方便重新安装后继续使用。', 'ai-content-assistant' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<div class="aca-tab-panel" id="aca-tab-update" style="display:none;">
			<?php if ( $check_result ) : ?>
				<div class="notice <?php echo 'error' === $check_result['level'] ? 'notice-error' : 'notice-success'; ?> inline">
					<p>
						<?php echo esc_html( $check_result['message'] ); ?>
						<?php if ( ! empty( $check_result['time'] ) ) : ?>
							<span class="description">
								（<?php echo esc_html( sprintf( /* translators: %s: 时间 */ __( '检查于 %s', 'ai-content-assistant' ), wp_date( 'Y-m-d H:i', (int) $check_result['time'] ) ) ); ?>）
							</span>
						<?php endif; ?>
					</p>
				</div>
			<?php endif; ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( '当前版本', 'ai-content-assistant' ); ?></th>
					<td>
						<code><?php echo esc_html( ACA_VERSION ); ?></code>
						<?php if ( $update_available ) : ?>
							<span class="aca-badge aca-badge-warn"><?php esc_html_e( '有新版本', 'ai-content-assistant' ); ?></span>
						<?php elseif ( '' !== $latest_version ) : ?>
							<span class="aca-badge aca-badge-ok"><?php esc_html_e( '已是最新', 'ai-content-assistant' ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( '仓库最新发行版', 'ai-content-assistant' ); ?></th>
					<td>
						<?php if ( '' !== $release_error ) : ?>
							<span class="aca-badge aca-badge-error"><?php esc_html_e( '读取失败', 'ai-content-assistant' ); ?></span>
							<p class="description"><?php echo esc_html( $release_error ); ?></p>
						<?php else : ?>
							<code><?php echo esc_html( $latest_version ); ?></code>
							<?php if ( ! empty( $latest_release['published_at'] ) ) : ?>
								<span class="description">
									<?php
									printf(
										/* translators: %s: 发布时间 */
										esc_html__( '发布于 %s', 'ai-content-assistant' ),
										esc_html( wp_date( 'Y-m-d H:i', strtotime( $latest_release['published_at'] ) ) )
									);
									?>
								</span>
							<?php endif; ?>
							<?php if ( ! empty( $latest_release['html_url'] ) ) : ?>
								<a href="<?php echo esc_url( $latest_release['html_url'] ); ?>" target="_blank" rel="noopener noreferrer">
									<?php esc_html_e( '在 GitHub 查看', 'ai-content-assistant' ); ?>
								</a>
							<?php endif; ?>
							<?php if ( $cache_ts ) : ?>
								<p class="description">
									<?php
									printf(
										/* translators: %s: 缓存时间 */
										esc_html__( '这份结果缓存于 %s，点下面的按钮可强制刷新。', 'ai-content-assistant' ),
										esc_html( wp_date( 'Y-m-d H:i', $cache_ts ) )
									);
									?>
								</p>
							<?php endif; ?>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( '操作', 'ai-content-assistant' ); ?></th>
					<td>
						<a class="button button-primary"
							href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=aca_check_update' ), 'aca_check_update_action', 'aca_nonce' ) ); ?>">
							<?php esc_html_e( '立即检查更新', 'ai-content-assistant' ); ?>
						</a>
						<?php if ( $update_available ) : ?>
							<a class="button" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( '前往插件页更新', 'ai-content-assistant' ); ?></a>
						<?php endif; ?>
						<p class="description">
							<?php esc_html_e( '更新走 WordPress 自带的更新流程：这里检查到新版本后，"插件"页面和仪表盘都会出现更新提示，也可以开启下面的自动更新。', 'ai-content-assistant' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( '自动更新', 'ai-content-assistant' ); ?></th>
					<td>
						<label>
							<input type="hidden" name="auto_update" value="0" />
							<input type="checkbox" name="auto_update" value="1" <?php checked( ! empty( $settings['auto_update'] ) ); ?> />
							<?php esc_html_e( '有新版本时让 WordPress 自动安装（跟随站点的自动更新策略）', 'ai-content-assistant' ); ?>
						</label>
					</td>
				</tr>
			</table>

			<h3><?php esc_html_e( '这个版本的更新说明', 'ai-content-assistant' ); ?></h3>
			<?php if ( ! is_wp_error( $latest_release ) && ! empty( $latest_release['body'] ) ) : ?>
				<div class="aca-release-body">
					<?php echo wp_kses_post( $updater->markdown_to_html( $latest_release['body'] ) ); ?>
				</div>
			<?php else : ?>
				<p class="description"><?php esc_html_e( '没有可显示的更新说明。', 'ai-content-assistant' ); ?></p>
			<?php endif; ?>
		</div>

		<?php submit_button( __( '保存设置', 'ai-content-assistant' ) ); ?>
	</form>

	<div class="aca-tab-panel" id="aca-tab-prompts" style="display:none;">
		<?php ACA_Prompts::instance()->render_admin_ui(); ?>
	</div>

	<div class="aca-tab-panel" id="aca-tab-logs" style="display:none;">
		<?php ACA_Logger::instance()->render_admin_ui(); ?>
	</div>

	<div class="aca-tab-panel" id="aca-tab-health" style="display:none;">
		<?php ACA_Health::instance()->render_admin_ui(); ?>
	</div>

	<div id="aca-test-modal-overlay" class="aca-modal-overlay" style="display:none;">
		<div class="aca-modal-box">
			<h3 id="aca-test-modal-title"></h3>
			<p id="aca-test-modal-message"></p>
			<p class="aca-modal-actions">
				<button type="button" class="button button-primary" id="aca-test-modal-close"><?php esc_html_e( '知道了', 'ai-content-assistant' ); ?></button>
			</p>
		</div>
	</div>
</div>
