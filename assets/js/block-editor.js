/**
 * AI 助手侧边栏，塞进 Gutenberg 里。
 * 用的都是老三样：wp-element / wp-components / wp-data，没上构建工具，图个直接改直接生效。
 *
 * 1.2.0 的改动：
 * - 功能涨到 40+，加了"分类"下拉先收窄再选功能
 * - 支持 append（固定追加文末）和 slug（写 URL 别名）两种落地方式
 * - nonce 过期自动换新的并重试一次，不用刷新编辑页
 * - 输入超长、输出被截断都会明确提示
 * - 请求进行中禁用按钮，避免连点重复扣费
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || typeof ACA_DATA === 'undefined' ) {
		return;
	}

	var registerPlugin = wp.plugins.registerPlugin;
	var PluginSidebar = wp.editPost.PluginSidebar;
	var PluginSidebarMoreMenuItem = wp.editPost.PluginSidebarMoreMenuItem;
	var h = wp.element.createElement;
	var useState = wp.element.useState;
	var Fragment = wp.element.Fragment;

	var PanelBody = wp.components.PanelBody;
	var Button = wp.components.Button;
	var SelectControl = wp.components.SelectControl;
	var TextareaControl = wp.components.TextareaControl;
	var TextControl = wp.components.TextControl;
	var Notice = wp.components.Notice;
	var Spinner = wp.components.Spinner;
	var ButtonGroup = wp.components.ButtonGroup;

	var useSelect = wp.data.useSelect;
	var useDispatch = wp.data.useDispatch;
	var useRef = wp.element.useRef;
	var createBlock = wp.blocks.createBlock;

	var I18N = ACA_DATA.i18n;

	// 每个错误码配一句排查方向，别让用户干瞪眼
	var ERROR_HINTS = {
		aca_network_error: '接口地址是不是填错了，或者服务器出不了网。',
		aca_invalid_json: '对方没返回 JSON，接口地址大概率不对（漏了 /v1 之类的）。',
		aca_api_error: '密钥、余额或者模型名称，大概率是这三样出问题。',
		aca_auth_error: '密钥无效或被禁用，也可能这个服务器 IP 不在白名单里。',
		aca_rate_limited: '被服务商限流了，等几十秒再试，或换个更高配额的套餐。',
		aca_server_error: '服务商那边 5xx 了，等一会儿再试，通常自己会恢复。',
		aca_circuit_open: '刚才连续报错触发了保护，等一分钟或去设置页"系统状态"里一键修复。',
		aca_busy: '上一次请求还没结束，等它出结果再点。',
		aca_too_fast: '点得太快了，稍等一两秒。',
		aca_empty_response: '内容可能被拦了，换个说法再试一次。',
		quota_exceeded: ''
	};

	var ALL_FEATURES = ( ACA_DATA.features || [] ).concat( ACA_DATA.customPrompts || [] );
	var CATEGORIES = ACA_DATA.categories || [];
	var LIMITS = ACA_DATA.limits || { maxInputChars: 8000, minInterval: 0 };

	function grabSelectedText() {
		var sel = window.getSelection ? window.getSelection().toString() : '';
		return sel ? sel.trim() : '';
	}

	function stripHtml( html ) {
		var tmp = document.createElement( 'div' );
		tmp.innerHTML = html || '';
		return tmp.textContent || tmp.innerText || '';
	}

	function charLength( str ) {
		if ( ! str ) {
			return 0;
		}
		// 用 Array.from 按码点数，中文和 emoji 都算一个字
		if ( typeof Array.from === 'function' ) {
			return Array.from( str ).length;
		}
		return str.length;
	}

	function findFeature( key ) {
		for ( var i = 0; i < ALL_FEATURES.length; i++ ) {
			if ( ALL_FEATURES[ i ].key === key ) {
				return ALL_FEATURES[ i ];
			}
		}
		return null;
	}

	// 结果默认往哪儿放：body / append / excerpt / title / meta / tags / slug / copy
	function applyModeOf( key ) {
		var f = findFeature( key );
		return f && f.apply ? f.apply : 'body';
	}

	function applyLabelOf( mode ) {
		if ( 'excerpt' === mode ) {
			return I18N.applyToExcerpt;
		}
		if ( 'title' === mode ) {
			return I18N.applyToTitle;
		}
		if ( 'meta' === mode ) {
			return I18N.applyToMeta;
		}
		if ( 'tags' === mode ) {
			return I18N.applyToTags;
		}
		if ( 'slug' === mode ) {
			return I18N.applyToSlug;
		}
		return I18N.applyResult;
	}

	function hintOf( mode ) {
		if ( 'excerpt' === mode ) {
			return I18N.summaryHint;
		}
		if ( 'meta' === mode ) {
			return I18N.metaHint;
		}
		if ( 'tags' === mode ) {
			return I18N.tagsHint;
		}
		if ( 'title' === mode ) {
			return I18N.seoTitleHint;
		}
		if ( 'slug' === mode ) {
			return I18N.slugHint;
		}
		if ( 'append' === mode ) {
			return I18N.appendHint;
		}
		if ( 'copy' === mode ) {
			return I18N.copyOnlyHint;
		}
		return I18N.bodyApplyNotice;
	}

	// 把长结果按空行拆成多段，落进编辑器时是小段落而不是一大坨
	function toParagraphBlocks( text ) {
		var chunks = String( text ).split( /\n{2,}/ );
		var blocks = [];
		chunks.forEach( function ( chunk ) {
			var value = chunk.trim();
			if ( value ) {
				blocks.push( createBlock( 'core/paragraph', { content: value.replace( /\n/g, '<br>' ) } ) );
			}
		} );
		if ( ! blocks.length ) {
			blocks.push( createBlock( 'core/paragraph', { content: String( text ) } ) );
		}
		return blocks;
	}

	// 服务端 nonce 过期时换一个新的，具体请求逻辑在 requestJson 里
	function refreshNonce() {
		var form = new FormData();
		form.append( 'action', 'aca_refresh_nonce' );
		return fetch( ACA_DATA.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: form } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( json ) {
				if ( json && json.success && json.data && json.data.nonce ) {
					ACA_DATA.nonce = json.data.nonce;
					return true;
				}
				return false;
			} )
			.catch( function () { return false; } );
	}

	/**
	 * 统一的请求入口：带 nonce，遇到 aca_bad_nonce 自动换码重试一次
	 *
	 * @param {string}  action  wp_ajax 动作名
	 * @param {object}  fields  额外字段
	 * @param {boolean} retried 是否已经重试过
	 */
	function requestJson( action, fields, retried ) {
		var form = new FormData();
		form.append( 'action', action );
		form.append( 'nonce', ACA_DATA.nonce );
		Object.keys( fields || {} ).forEach( function ( k ) {
			form.append( k, fields[ k ] );
		} );

		return fetch( ACA_DATA.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: form } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( json ) {
				var code = json && json.data && json.data.code;
				if ( 'aca_bad_nonce' === code && ! retried ) {
					return refreshNonce().then( function ( ok ) {
						if ( ! ok ) {
							return json;
						}
						return requestJson( action, fields, true );
					} );
				}
				return json;
			} );
	}

	function AcaPanel() {
		var catState = useState( 'all' );
		var category = catState[0], setCategory = catState[1];

		var featureState = useState( '' );
		var feature = featureState[0], setFeature = featureState[1];

		var langState = useState( 'English' );
		var lang = langState[0], setLang = langState[1];

		var styleState = useState( ACA_DATA.defaultStyle || 'default' );
		var style = styleState[0], setStyle = styleState[1];

		var loadingState = useState( false );
		var loading = loadingState[0], setLoading = loadingState[1];

		var errorState = useState( '' );
		var error = errorState[0], setError = errorState[1];

		var resultState = useState( '' );
		var resultText = resultState[0], setResultText = resultState[1];

		var metaState = useState( null );
		var meta = metaState[0], setMeta = metaState[1];

		var scopeState = useState( 'selection' );
		var scope = scopeState[0], setScope = scopeState[1];

		var noticeState = useState( '' );
		var saveNotice = noticeState[0], setSaveNotice = noticeState[1];

		var truncatedState = useState( false );
		var truncated = truncatedState[0], setTruncated = truncatedState[1];

		var inputCutState = useState( false );
		var inputCut = inputCutState[0], setInputCut = inputCutState[1];

		var overLimitState = useState( false );
		var overLimit = overLimitState[0], setOverLimit = overLimitState[1];

		// "换一个"要用跟上一次一模一样的输入内容重新生成，不能等点了按钮再现抓选区
		var lastRequestRef = useRef( null );

		var editorDispatch = useDispatch( 'core/editor' );
		var editPost = editorDispatch.editPost;
		var blockEditorDispatch = useDispatch( 'core/block-editor' );
		var insertBlocks = blockEditorDispatch.insertBlocks;

		var postContent = useSelect( function ( select ) {
			return select( 'core/editor' ).getEditedPostContent();
		}, [] );

		var postId = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostId();
		}, [] );

		var visibleFeatures = ALL_FEATURES.filter( function ( f ) {
			return 'all' === category || f.category === category;
		} );

		var categoryOptions = [ { label: I18N.allCategories, value: 'all' } ].concat(
			CATEGORIES.map( function ( c ) {
				return { label: c.label, value: c.value };
			} )
		);

		var featureOptions = [ { label: I18N.selectFeature, value: '' } ].concat(
			visibleFeatures.map( function ( f ) {
				return { label: f.label, value: f.key };
			} )
		);

		var fullLength = charLength( stripHtml( postContent ) );

		function onCategoryChange( value ) {
			setCategory( value );
			setFeature( '' );
		}

		function handleError( json ) {
			var msg = ( json && json.data && json.data.message ) || I18N.error;
			var code = json && json.data && json.data.code;
			var hint = code && ERROR_HINTS[ code ] ? '（' + ERROR_HINTS[ code ] + '）' : '';
			setError( msg + hint );
		}

		function runIt( reuse ) {
			setError( '' );
			setMeta( null );
			setSaveNotice( '' );
			setTruncated( false );
			setInputCut( false );
			setOverLimit( false );

			var runFeature = feature;
			var runContent;
			var runLang = lang;
			var runStyle = style;

			if ( reuse && lastRequestRef.current ) {
				runFeature = lastRequestRef.current.feature;
				runContent = lastRequestRef.current.content;
				runLang = lastRequestRef.current.lang;
				runStyle = lastRequestRef.current.style;
			} else {
				if ( ! runFeature ) {
					setError( I18N.selectFeature );
					return;
				}
				runContent = 'selection' === scope ? grabSelectedText() : '';
				if ( ! runContent ) {
					runContent = stripHtml( postContent );
				}
				if ( ! runContent || ! runContent.trim() ) {
					setError( I18N.noSelection );
					return;
				}
				runContent = runContent.trim();

				if ( charLength( runContent ) > LIMITS.maxInputChars ) {
					setOverLimit( true );
				}
			}

			lastRequestRef.current = { feature: runFeature, content: runContent, lang: runLang, style: runStyle };
			setLoading( true );

			var fields = {
				feature: runFeature,
				content: runContent,
				post_id: postId || 0,
				style: runStyle
			};
			if ( 'translate' === runFeature ) {
				fields.lang = runLang;
			}

			requestJson( 'aca_process_text', fields )
				.then( function ( json ) {
					setLoading( false );

					if ( json && json.success ) {
						setResultText( json.data.result );
						setTruncated( !! json.data.truncated );
						setInputCut( !! json.data.input_cut );
						if ( json.data.meta ) {
							setMeta( json.data.meta );
						}
						return;
					}

					handleError( json );
				} )
				.catch( function ( err ) {
					setLoading( false );
					setError( I18N.error + ' ' + err.message );
				} );
		}

		// 把结果写进前端写不了的地方（SEO 描述 / 标签 / 摘要）
		function saveViaAjax( field, value ) {
			setSaveNotice( I18N.saving );

			return requestJson( 'aca_apply_meta', {
				post_id: postId || 0,
				field: field,
				value: value
			} ).then( function ( json ) {
				if ( json && json.success ) {
					setSaveNotice( json.data.message );
					return true;
				}
				handleError( json );
				setSaveNotice( '' );
				return false;
			} ).catch( function ( err ) {
				setError( I18N.error + ' ' + err.message );
				setSaveNotice( '' );
				return false;
			} );
		}

		function applyIt() {
			if ( ! resultText ) {
				return;
			}

			var appliedFeature = lastRequestRef.current ? lastRequestRef.current.feature : feature;
			var mode = applyModeOf( appliedFeature );

			if ( 'excerpt' === mode ) {
				editPost( { excerpt: resultText } );
				closeResult();
				return;
			}
			if ( 'title' === mode ) {
				editPost( { title: resultText } );
				closeResult();
				return;
			}
			if ( 'meta' === mode ) {
				saveViaAjax( 'meta', resultText ).then( function ( ok ) {
					if ( ok ) {
						// 本地编辑态也同步一份，避免没保存前摘要还是空的
						editPost( { excerpt: resultText } );
						closeResult();
					}
				} );
				return;
			}
			if ( 'tags' === mode ) {
				saveViaAjax( 'tags', resultText ).then( function ( ok ) {
					if ( ok ) {
						closeResult();
					}
				} );
				return;
			}
			if ( 'slug' === mode ) {
				var slug = String( resultText ).toLowerCase().replace( /["'`「」“”]/g, '' ).replace( /[^\p{L}\p{N}]+/gu, '-' ).replace( /-{2,}/g, '-' ).replace( /^-|-$/g, '' );
				if ( slug ) {
					editPost( { slug: slug } );
					setSaveNotice( I18N.applyToSlug + '：' + slug );
					closeResult();
				} else {
					setError( '这段内容没法生成有效的别名，手动改一下再应用。' );
				}
				return;
			}

			// 正文类：不整体覆盖 content，而是把结果作为新段落块追加到文末，
			// 即使中途出状况也不会弄丢用户原有的正文。
			insertBlocks( toParagraphBlocks( resultText ) );
			closeResult();
		}

		function closeResult() {
			setResultText( '' );
			setMeta( null );
			setTruncated( false );
			setInputCut( false );
		}

		function copyIt() {
			if ( resultText && navigator.clipboard ) {
				navigator.clipboard.writeText( resultText ).then( function () {
					setSaveNotice( I18N.copied );
				} ).catch( function () { /* 复制失败就不提示，用户还能手动选 */ } );
			}
		}

		if ( ! ACA_DATA.configured ) {
			return h( PanelBody, { title: I18N.panelTitle },
				h( Notice, { status: 'warning', isDismissible: false }, I18N.notConfigured ),
				h( 'p', { style: { marginTop: '8px' } },
					h( 'a', { href: ACA_DATA.settingsUrl, target: '_blank', rel: 'noopener noreferrer' }, I18N.goSettings )
				)
			);
		}

		var displayFeature = ( resultText && lastRequestRef.current ) ? lastRequestRef.current.feature : feature;
		var mode = applyModeOf( displayFeature );

		var metaLine = '';
		if ( meta ) {
			var parts = [];
			if ( meta.total_tokens ) {
				parts.push( I18N.usedTokens.replace( '{tokens}', String( meta.total_tokens ) ) );
			}
			if ( meta.cost_text ) {
				parts.push( I18N.usedCost.replace( '{cost}', meta.cost_text ) );
			}
			metaLine = parts.join( ' · ' );
		}

		return h( PanelBody, { title: I18N.panelTitle, initialOpen: true },

			ACA_DATA.update && ACA_DATA.update.available ? h( Notice, { status: 'info', isDismissible: false },
				h( 'span', null, I18N.updateAvailable.replace( '{version}', ACA_DATA.update.version ) + '  ' ),
				h( 'a', { href: ACA_DATA.update.url }, '去更新' )
			) : null,

			CATEGORIES.length ? h( SelectControl, {
				label: I18N.categoryLabel,
				value: category,
				options: categoryOptions,
				onChange: onCategoryChange
			} ) : null,

			h( SelectControl, {
				label: I18N.selectFeature,
				value: feature,
				options: featureOptions,
				onChange: setFeature
			} ),

			h( SelectControl, {
				label: I18N.styleLabel,
				value: style,
				options: ( ACA_DATA.styles || [] ).map( function ( s ) {
					return { label: s.label, value: s.value };
				} ),
				onChange: setStyle
			} ),

			'translate' === feature ? h( TextControl, {
				label: I18N.translateTo,
				value: lang,
				onChange: setLang,
				placeholder: 'English / 日本語 / Français ...'
			} ) : null,

			h( ButtonGroup, { className: 'aca-scope-group' },
				h( Button, {
					isPrimary: 'selection' === scope,
					isSecondary: 'selection' !== scope,
					onClick: function () { setScope( 'selection' ); }
				}, I18N.runOnSelection ),
				h( Button, {
					isPrimary: 'full' === scope,
					isSecondary: 'full' !== scope,
					onClick: function () { setScope( 'full' ); }
				}, I18N.runOnFull )
			),

			'full' === scope && fullLength > LIMITS.maxInputChars ? h( 'p', { className: 'aca-scope-hint aca-hint-warn' },
				I18N.inputOverLimit.replace( '{chars}', String( fullLength ) ).replace( '{limit}', String( LIMITS.maxInputChars ) )
			) : null,

			'body' !== applyModeOf( feature ) && 'append' !== applyModeOf( feature ) ? h( 'p', { className: 'aca-scope-hint' },
				I18N.scopeBodyNotice
			) : null,

			h( Button, {
				isPrimary: true,
				onClick: function () { runIt( false ); },
				disabled: loading,
				style: { marginTop: '10px', width: '100%', justifyContent: 'center' }
			}, loading ? h( Spinner, null ) : I18N.panelTitle ),

			loading ? h( 'p', { className: 'aca-processing-hint' }, I18N.processing ) : null,

			error ? h( Notice, {
				status: 'error',
				isDismissible: true,
				onRemove: function () { setError( '' ); }
			}, error ) : null,

			saveNotice && ! resultText ? h( Notice, {
				status: 'success',
				isDismissible: true,
				onRemove: function () { setSaveNotice( '' ); }
			}, saveNotice ) : null,

			overLimit && ! resultText ? h( 'p', { className: 'aca-scope-hint aca-hint-warn' },
				I18N.inputOverLimit.replace( '{chars}', String( fullLength ) ).replace( '{limit}', String( LIMITS.maxInputChars ) )
			) : null,

			resultText ? h( 'div', { className: 'aca-result-box' },
				h( Notice, { status: 'info', isDismissible: false }, hintOf( mode ) ),
				truncated ? h( Notice, { status: 'warning', isDismissible: false }, I18N.resultTruncated ) : null,
				inputCut ? h( 'p', { className: 'aca-scope-hint aca-hint-warn' }, I18N.inputCut ) : null,
				h( TextareaControl, { value: resultText, onChange: setResultText, rows: ( 'title' === mode || 'meta' === mode || 'slug' === mode ) ? 3 : 8 } ),
				metaLine ? h( 'p', { className: 'aca-result-meta' }, metaLine ) : null,
				h( 'div', { className: 'aca-result-actions' },
					'copy' !== mode ? h( Button, { isPrimary: true, onClick: applyIt }, applyLabelOf( mode ) ) : null,
					h( Button, { isSecondary: true, onClick: function () { runIt( true ); }, disabled: loading }, I18N.regenerate ),
					h( Button, { isSecondary: true, onClick: copyIt }, I18N.copyResult ),
					h( Button, { isTertiary: true, onClick: closeResult }, I18N.discard )
				)
			) : null
		);
	}

	registerPlugin( 'aca-assistant', {
		icon: 'edit',
		render: function () {
			return h( Fragment, null,
				h( PluginSidebarMoreMenuItem, { target: 'aca-assistant-sidebar', icon: 'edit' }, I18N.panelTitle ),
				h( PluginSidebar, { name: 'aca-assistant-sidebar', title: I18N.panelTitle, icon: 'edit' },
					h( AcaPanel, null )
				)
			);
		}
	} );

} )( window.wp );
