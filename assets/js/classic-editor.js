/**
 * 经典编辑器（TinyMCE）那边的面板，塞进 meta box 里。
 *
 * 1.1.0 的改动：
 * - 新增"写作风格"下拉，随请求发给后端
 * - 结果按 apply 模式落地：正文 / 摘要 / 标题 / SEO 描述 / 标签 / 只复制
 *   · 有选中文本 → 结果替换选中部分，不碰其余内容
 *   · 无选中 → 增量类功能（续写/要点/大纲）追加到正文末尾，其余整篇处理类替换全文
 * - Meta 描述与标签走 aca_apply_meta 接口落库
 * - 展示 token 消耗与估算费用
 * - 仍然坚持用 text() 写用户可控内容，不拼 HTML
 */
( function ( $ ) {
	'use strict';

	$( function () {
		if ( typeof ACA_DATA === 'undefined' ) {
			return;
		}

		var $root = $( '#aca-classic-panel-root' );
		if ( ! $root.length ) {
			return;
		}

		if ( ! ACA_DATA.configured ) {
			var $warn = $( '<div class="notice notice-warning inline"><p></p></div>' );
			$warn.find( 'p' ).text( ACA_DATA.i18n.notConfigured );
			$root.append( $warn );
			return;
		}

		var allFeatures = ( ACA_DATA.features || [] ).concat( ACA_DATA.customPrompts || [] );

		var panel = document.createElement( 'div' );
		panel.className = 'aca-classic-panel';

		panel.innerHTML =
			'<p><select id="aca-feature-select" class="widefat"></select></p>' +
			'<p id="aca-style-wrap">' +
				'<label for="aca-style-select" data-key="styleLabel"></label>' +
				'<select id="aca-style-select" class="widefat"></select>' +
			'</p>' +
			'<p id="aca-lang-wrap" style="display:none;">' +
				'<label data-key="translateTo"></label>' +
				'<input type="text" id="aca-lang-input" class="widefat" value="English" />' +
			'</p>' +
			'<p class="aca-scope-row">' +
				'<label><input type="radio" name="aca_scope" value="selection" checked /> <span data-key="runOnSelection"></span></label><br/>' +
				'<label><input type="radio" name="aca_scope" value="full" /> <span data-key="runOnFull"></span></label>' +
			'</p>' +
			'<p><button type="button" class="button button-primary widefat" id="aca-run-btn"></button></p>' +
			'<div id="aca-status-area"></div>' +
			'<div id="aca-notice-area"></div>' +
			'<div id="aca-result-area" style="display:none;">' +
				'<div id="aca-mode-hint" class="notice notice-info inline"><p></p></div>' +
				'<textarea id="aca-result-textarea" class="widefat" rows="10"></textarea>' +
				'<p class="aca-result-meta-wrap"><span id="aca-result-meta" style="display:none;"></span></p>' +
				'<p>' +
					'<button type="button" class="button button-primary" id="aca-apply-btn"></button> ' +
					'<button type="button" class="button" id="aca-regenerate-btn"></button> ' +
					'<button type="button" class="button" id="aca-copy-btn"></button> ' +
					'<button type="button" class="button-link" id="aca-discard-btn"></button>' +
				'</p>' +
			'</div>';

		var $panel = $( panel );
		$root.append( panel );

		var $featureSelect = $panel.find( '#aca-feature-select' );
		var $styleSelect = $panel.find( '#aca-style-select' );

		// 静态文案统统一把梭
		$panel.find( '[data-key=styleLabel]' ).text( ACA_DATA.i18n.styleLabel );
		$panel.find( '[data-key=runOnSelection]' ).text( ACA_DATA.i18n.runOnSelection );
		$panel.find( '[data-key=runOnFull]' ).text( ACA_DATA.i18n.runOnFull );
		$panel.find( '[data-key=translateTo]' ).text( ACA_DATA.i18n.translateTo );
		$panel.find( '#aca-run-btn' ).text( ACA_DATA.i18n.panelTitle );
		$panel.find( '#aca-discard-btn' ).text( ACA_DATA.i18n.discard );
		$panel.find( '#aca-copy-btn' ).text( ACA_DATA.i18n.copyResult );
		$panel.find( '#aca-regenerate-btn' ).text( ACA_DATA.i18n.regenerate );

		// 下拉选项用 DOM 方式构造并 text() 赋值，避免名称里带 HTML 时被解析执行
		$featureSelect.append( $( '<option value=""></option>' ).text( ACA_DATA.i18n.selectFeature ) );
		allFeatures.forEach( function ( f ) {
			var $opt = $( '<option></option>' ).attr( 'value', f.key );
			if ( f.needsLang ) {
				$opt.attr( 'data-needslang', '1' );
			}
			$opt.attr( 'data-apply', f.apply || 'body' );
			$opt.text( f.label );
			$featureSelect.append( $opt );
		} );

		( ACA_DATA.styles || [] ).forEach( function ( s ) {
			$styleSelect.append( $( '<option></option>' ).attr( 'value', s.value ).text( s.label ) );
		} );
		$styleSelect.val( ACA_DATA.defaultStyle || 'default' );

		var ERROR_HINTS = {
			aca_network_error: '接口地址是不是填错了，或者服务器出不了网。',
			aca_invalid_json: '对方没返回 JSON，接口地址大概率不对。',
			aca_api_error: '密钥、余额或者模型名称，大概率是这三样出问题。',
			aca_empty_response: '内容可能被拦了，换个说法再试一次。'
		};

		var lastRequest = null;

		$featureSelect.on( 'change', function () {
			var $sel = $( this ).find( ':selected' );
			$panel.find( '#aca-lang-wrap' ).toggle( '1' === String( $sel.data( 'needslang' ) ) );
		} );

		function currentFeature() {
			return $featureSelect.val();
		}

		function currentMode( feature ) {
			var key = feature || currentFeature();
			for ( var i = 0; i < allFeatures.length; i++ ) {
				if ( allFeatures[ i ].key === key ) {
					return allFeatures[ i ].apply || 'body';
				}
			}
			return 'body';
		}

		function applyLabel( mode ) {
			if ( 'excerpt' === mode ) {
				return ACA_DATA.i18n.applyToExcerpt;
			}
			if ( 'title' === mode ) {
				return ACA_DATA.i18n.applyToTitle;
			}
			if ( 'meta' === mode ) {
				return ACA_DATA.i18n.applyToMeta;
			}
			if ( 'tags' === mode ) {
				return ACA_DATA.i18n.applyToTags;
			}
			return ACA_DATA.i18n.applyResult;
		}

		function hintText( mode ) {
			if ( 'excerpt' === mode ) {
				return ACA_DATA.i18n.summaryHint;
			}
			if ( 'meta' === mode ) {
				return ACA_DATA.i18n.metaHint;
			}
			if ( 'tags' === mode ) {
				return ACA_DATA.i18n.tagsHint;
			}
			if ( 'title' === mode ) {
				return ACA_DATA.i18n.seoTitleHint;
			}
			if ( 'copy' === mode ) {
				return ACA_DATA.i18n.copyOnlyHint;
			}
			return ACA_DATA.i18n.bodyApplyNotice;
		}

		function getSelectedOrFull() {
			if ( window.tinymce && tinymce.get( 'content' ) && ! tinymce.get( 'content' ).isHidden() ) {
				var editor = tinymce.get( 'content' );
				var selected = editor.selection.getContent( { format: 'text' } );
				if ( selected && selected.trim() ) {
					return { text: selected.trim(), hasSelection: true };
				}
				return { text: editor.getContent( { format: 'text' } ), hasSelection: false, editor: editor };
			}
			var $textarea = $( '#content' );
			if ( ! $textarea.length ) {
				return { text: '' };
			}
			var start = $textarea[0].selectionStart;
			var end = $textarea[0].selectionEnd;
			var textareaMode = start !== end;
			var out = {
				text: textareaMode ? $textarea.val().substring( start, end ).trim() : $textarea.val(),
				hasSelection: textareaMode
			};
			if ( textareaMode ) {
				out.start = start;
				out.end = end;
			}
			return out;
		}

		function setStatus( message, type ) {
			var $area = $panel.find( '#aca-status-area' );
			$area.empty();
			if ( message ) {
				var cls = 'error' === type ? 'notice-error' : 'notice-info';
				var $n = $( '<div class="notice ' + cls + ' inline"><p></p></div>' );
				$n.find( 'p' ).text( message );
				$area.append( $n );
			}
		}

		// 成功类提示（已保存/已复制）单独一块，别跟错误混在一起
		function setNotice( message, type ) {
			var $area = $panel.find( '#aca-notice-area' );
			$area.empty();
			if ( message ) {
				var cls = 'error' === type ? 'notice-error' : 'notice-success';
				var $n = $( '<div class="notice ' + cls + ' inline"><p></p></div>' );
				$n.find( 'p' ).text( message );
				$area.append( $n );
			}
		}

		function renderResultMeta( meta ) {
			var $meta = $panel.find( '#aca-result-meta' );
			var parts = [];
			if ( meta && meta.total_tokens ) {
				parts.push( ACA_DATA.i18n.usedTokens.replace( '{tokens}', String( meta.total_tokens ) ) );
			}
			if ( meta && meta.cost_text ) {
				parts.push( ACA_DATA.i18n.usedCost.replace( '{cost}', meta.cost_text ) );
			}
			if ( parts.length ) {
				$meta.text( parts.join( ' · ' ) ).show();
			} else {
				$meta.hide();
			}
		}

		function toggleFeatureHints( feature ) {
			var mode = currentMode( feature );
			$panel.find( '#aca-mode-hint p' ).text( hintText( mode ) );
			$panel.find( '#aca-mode-hint' ).show();
			$panel.find( '#aca-apply-btn' ).toggle( 'copy' !== mode ).text( applyLabel( mode ) );
			$panel.find( '#aca-result-textarea' ).attr( 'rows', ( 'title' === mode || 'meta' === mode ) ? 3 : 10 );
		}

		function dispatchRequest( params ) {
			var feature = params ? params.feature : currentFeature();
			if ( ! feature ) {
				setStatus( ACA_DATA.i18n.selectFeature, 'error' );
				return;
			}

			var content = params ? params.content : null;
			var lang = params ? params.lang : ( $panel.find( '#aca-lang-input' ).val() || 'English' );
			var style = params ? params.style : ( $styleSelect.val() || 'default' );

			if ( null === content ) {
				var scope = $( 'input[name="aca_scope"]:checked' ).val();
				if ( 'selection' === scope ) {
					content = getSelectedOrFull().text;
				} else if ( window.tinymce && tinymce.get( 'content' ) && ! tinymce.get( 'content' ).isHidden() ) {
					content = tinymce.get( 'content' ).getContent( { format: 'text' } );
				} else {
					content = $( '#content' ).val();
				}
			}

			if ( ! content || ! content.trim() ) {
				setStatus( ACA_DATA.i18n.noSelection, 'error' );
				return;
			}

			lastRequest = { feature: feature, content: content, lang: lang, style: style };

			var $runBtn = $panel.find( '#aca-run-btn' ).prop( 'disabled', true );
			var $regenBtn = $panel.find( '#aca-regenerate-btn' ).prop( 'disabled', true );
			$panel.find( '#aca-result-meta' ).hide();
			setNotice( '' );
			setStatus( ACA_DATA.i18n.processing, 'info' );

			$.post( ACA_DATA.ajaxUrl, {
				action: 'aca_process_text',
				nonce: ACA_DATA.nonce,
				feature: feature,
				content: content,
				post_id: $( '#post_ID' ).val() || 0,
				lang: lang,
				style: style
			} ).done( function ( resp ) {
				$runBtn.prop( 'disabled', false );
				$regenBtn.prop( 'disabled', false );

				if ( resp && resp.success ) {
					setStatus( '', '' );
					$panel.find( '#aca-result-textarea' ).val( resp.data.result );
					renderResultMeta( resp.data.meta );
					$panel.find( '#aca-result-area' ).show();
					toggleFeatureHints( feature );
				} else {
					var msg = ( resp && resp.data && resp.data.message ) || ACA_DATA.i18n.error;
					var code = resp && resp.data && resp.data.code;
					var hint = code && ERROR_HINTS[ code ] ? '（' + ERROR_HINTS[ code ] + '）' : '';
					setStatus( msg + hint, 'error' );
				}
			} ).fail( function ( xhr ) {
				$runBtn.prop( 'disabled', false );
				$regenBtn.prop( 'disabled', false );
				setStatus( ACA_DATA.i18n.error + ' HTTP ' + xhr.status, 'error' );
			} );
		}

		// 正文类功能的应用：
		// - 有选中文本 → 结果替换选中部分
		// - 无选中 → 续写/要点/大纲等"增量类"功能把结果追加到正文末尾（避免覆盖丢失原文），
		//   其余整篇处理类功能才用结果替换全文
		function applyBodyResult( result, feature ) {
			var isIncremental = ( 'continue' === feature || 'bullet' === feature || 'outline' === feature );
			if ( window.tinymce && tinymce.get( 'content' ) && ! tinymce.get( 'content' ).isHidden() ) {
				var editor = tinymce.get( 'content' );
				var html = result.replace( /\n/g, '<br>' );
				if ( editor.selection.getContent() ) {
					editor.selection.setContent( html );
				} else if ( isIncremental ) {
					editor.setContent( editor.getContent() + html );
				} else {
					editor.setContent( html );
				}
				return;
			}
			var $textarea = $( '#content' );
			if ( ! $textarea.length ) {
				return;
			}
			var val = $textarea.val();
			var start = $textarea[0].selectionStart;
			var end = $textarea[0].selectionEnd;
			if ( start !== end ) {
				var before = val.substring( 0, start );
				var after = val.substring( end );
				$textarea.val( before + result + after );
			} else if ( isIncremental ) {
				$textarea.val( val + ( val && ! /[\s]$/.test( val ) ? '\n\n' : '' ) + result );
			} else {
				$textarea.val( result );
			}
		}

		// SEO 描述 / 标签这类前端写不了的，交给后端存
		function saveViaAjax( field, value, onDone ) {
			setNotice( ACA_DATA.i18n.saving );
			$.post( ACA_DATA.ajaxUrl, {
				action: 'aca_apply_meta',
				nonce: ACA_DATA.nonce,
				post_id: $( '#post_ID' ).val() || 0,
				field: field,
				value: value
			} ).done( function ( resp ) {
				if ( resp && resp.success ) {
					setNotice( resp.data.message );
					if ( onDone ) {
						onDone( true );
					}
				} else {
					setNotice( ( resp && resp.data && resp.data.message ) || ACA_DATA.i18n.error, 'error' );
					if ( onDone ) {
						onDone( false );
					}
				}
			} ).fail( function ( xhr ) {
				setNotice( ACA_DATA.i18n.error + ' HTTP ' + xhr.status, 'error' );
				if ( onDone ) {
					onDone( false );
				}
			} );
		}

		function closeResult() {
			$panel.find( '#aca-result-area' ).hide();
			$panel.find( '#aca-result-textarea' ).val( '' );
			$panel.find( '#aca-result-meta' ).hide();
		}

		$panel.find( '#aca-run-btn' ).on( 'click', function () {
			dispatchRequest( null );
		} );

		$panel.find( '#aca-regenerate-btn' ).on( 'click', function () {
			if ( ! lastRequest ) {
				return;
			}
			dispatchRequest( lastRequest );
		} );

		$panel.find( '#aca-apply-btn' ).on( 'click', function () {
			var result = $panel.find( '#aca-result-textarea' ).val();
			if ( ! result ) {
				return;
			}

			var feature = lastRequest ? lastRequest.feature : currentFeature();
			var mode = currentMode( feature );

			if ( 'excerpt' === mode ) {
				var $excerpt = $( '#excerpt' );
				if ( $excerpt.length ) {
					$excerpt.val( result );
					closeResult();
				} else {
					window.alert( ACA_DATA.i18n.noExcerptBox );
				}
				return;
			}

			if ( 'title' === mode ) {
				$( '#title' ).val( result ).trigger( 'input' ).trigger( 'change' );
				closeResult();
				return;
			}

			if ( 'meta' === mode ) {
				saveViaAjax( 'meta', result, function ( ok ) {
					if ( ok ) {
						// 摘要框空着就顺手填一份，没装 SEO 插件时也不算白跑
						var $excerpt = $( '#excerpt' );
						if ( $excerpt.length && ! $.trim( $excerpt.val() ) ) {
							$excerpt.val( result );
						}
						closeResult();
					}
				} );
				return;
			}

			if ( 'tags' === mode ) {
				saveViaAjax( 'tags', result, function ( ok ) {
					if ( ok ) {
						closeResult();
					}
				} );
				return;
			}

			applyBodyResult( result, feature );
			closeResult();
		} );

		$panel.find( '#aca-copy-btn' ).on( 'click', function () {
			var result = $panel.find( '#aca-result-textarea' ).val();
			if ( result && navigator.clipboard ) {
				navigator.clipboard.writeText( result ).then( function () {
					setNotice( ACA_DATA.i18n.copied );
				} ).catch( function () {
					setNotice( '' );
				} );
			}
		} );

		$panel.find( '#aca-discard-btn' ).on( 'click', function () {
			closeResult();
		} );
	} );
} )( jQuery );
