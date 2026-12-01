/**
 * 经典编辑器（TinyMCE）那边的面板，塞进 meta box 里。
 *
 * 1.2.0 的改动：
 * - 功能按分类分组（optgroup），再加一个分类筛选，功能多了也不至于翻半天
 * - 支持 append（固定追加文末）和 slug（写 URL 别名）
 * - nonce 过期自动换新的重试一次
 * - 输入超长提示、输出被截断提示、请求中禁用按钮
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

		var I18N = ACA_DATA.i18n;
		var LIMITS = ACA_DATA.limits || { maxInputChars: 8000, minInterval: 0 };

		if ( ! ACA_DATA.configured ) {
			var $warn = $( '<div class="notice notice-warning inline"><p></p></div>' );
			$warn.find( 'p' ).text( I18N.notConfigured );
			$root.append( $warn );
			return;
		}

		var allFeatures = ( ACA_DATA.features || [] ).concat( ACA_DATA.customPrompts || [] );
		var categories = ACA_DATA.categories || [];

		var panel = document.createElement( 'div' );
		panel.className = 'aca-classic-panel';

		panel.innerHTML =
			'<p id="aca-cat-wrap">' +
				'<label for="aca-cat-select" data-key="categoryLabel"></label>' +
				'<select id="aca-cat-select" class="widefat"></select>' +
			'</p>' +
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
			'<p id="aca-len-hint" class="aca-scope-hint aca-hint-warn" style="display:none;"></p>' +
			'<p><button type="button" class="button button-primary widefat" id="aca-run-btn"></button></p>' +
			'<div id="aca-status-area"></div>' +
			'<div id="aca-notice-area"></div>' +
			'<div id="aca-result-area" style="display:none;">' +
				'<div id="aca-mode-hint" class="notice notice-info inline"><p></p></div>' +
				'<div id="aca-trunc-hint" class="notice notice-warning inline" style="display:none;"><p></p></div>' +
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

		var $catSelect = $panel.find( '#aca-cat-select' );
		var $featureSelect = $panel.find( '#aca-feature-select' );
		var $styleSelect = $panel.find( '#aca-style-select' );

		// 静态文案统统一把梭
		$panel.find( '[data-key=categoryLabel]' ).text( I18N.categoryLabel );
		$panel.find( '[data-key=styleLabel]' ).text( I18N.styleLabel );
		$panel.find( '[data-key=runOnSelection]' ).text( I18N.runOnSelection );
		$panel.find( '[data-key=runOnFull]' ).text( I18N.runOnFull );
		$panel.find( '[data-key=translateTo]' ).text( I18N.translateTo );
		$panel.find( '#aca-run-btn' ).text( I18N.panelTitle );
		$panel.find( '#aca-discard-btn' ).text( I18N.discard );
		$panel.find( '#aca-copy-btn' ).text( I18N.copyResult );
		$panel.find( '#aca-regenerate-btn' ).text( I18N.regenerate );

		$catSelect.append( $( '<option value="all"></option>' ).text( I18N.allCategories ) );
		categories.forEach( function ( c ) {
			$catSelect.append( $( '<option></option>' ).attr( 'value', c.value ).text( c.label ) );
		} );

		// 下拉选项用 DOM 方式构造并 text() 赋值，避免名称里带 HTML 时被解析执行
		function rebuildFeatureOptions() {
			var cat = $catSelect.val() || 'all';
			$featureSelect.empty();
			$featureSelect.append( $( '<option value=""></option>' ).text( I18N.selectFeature ) );

			categories.forEach( function ( c ) {
				if ( 'all' !== cat && c.value !== cat ) {
					return;
				}
				var list = allFeatures.filter( function ( f ) { return f.category === c.value; } );
				if ( ! list.length ) {
					return;
				}
				var $group = $( '<optgroup></optgroup>' ).attr( 'label', c.label );
				list.forEach( function ( f ) {
					var $opt = $( '<option></option>' ).attr( 'value', f.key );
					if ( f.needsLang ) {
						$opt.attr( 'data-needslang', '1' );
					}
					$opt.attr( 'data-apply', f.apply || 'body' );
					$opt.text( f.label );
					$group.append( $opt );
				} );
				$featureSelect.append( $group );
			} );

			// 没有归到任何分类的功能（理论上不会有）兜个底
			var orphan = allFeatures.filter( function ( f ) {
				return ! categories.some( function ( c ) { return c.value === f.category; } );
			} );
			orphan.forEach( function ( f ) {
				$featureSelect.append( $( '<option></option>' ).attr( 'value', f.key ).attr( 'data-apply', f.apply || 'body' ).text( f.label ) );
			} );

			$panel.find( '#aca-lang-wrap' ).hide();
		}

		rebuildFeatureOptions();

		( ACA_DATA.styles || [] ).forEach( function ( s ) {
			$styleSelect.append( $( '<option></option>' ).attr( 'value', s.value ).text( s.label ) );
		} );
		$styleSelect.val( ACA_DATA.defaultStyle || 'default' );

		var ERROR_HINTS = {
			aca_network_error: '接口地址是不是填错了，或者服务器出不了网。',
			aca_invalid_json: '对方没返回 JSON，接口地址大概率不对。',
			aca_api_error: '密钥、余额或者模型名称，大概率是这三样出问题。',
			aca_auth_error: '密钥无效或被禁用，也可能这个 IP 不在白名单里。',
			aca_rate_limited: '被限流了，等几十秒再试。',
			aca_server_error: '服务商 5xx 了，等一会儿再试。',
			aca_circuit_open: '连续报错触发了保护，等一分钟或去"系统状态"一键修复。',
			aca_busy: '上一次请求还没结束，等它出结果再点。',
			aca_too_fast: '点得太快了，稍等一两秒。',
			aca_empty_response: '内容可能被拦了，换个说法再试一次。'
		};

		var lastRequest = null;

		$catSelect.on( 'change', rebuildFeatureOptions );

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

		function hintText( mode ) {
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

		function charLength( str ) {
			return str ? str.length : 0;
		}

		// 范围切到全文时，超长就提前提示，别等提交了才发现被截断
		function updateLengthHint() {
			var $hint = $panel.find( '#aca-len-hint' );
			var scope = $( 'input[name="aca_scope"]:checked' ).val();
			if ( 'full' !== scope ) {
				$hint.hide();
				return;
			}
			var len = charLength( getSelectedOrFull().text );
			if ( len > LIMITS.maxInputChars ) {
				$hint.text( I18N.inputOverLimit.replace( '{chars}', String( len ) ).replace( '{limit}', String( LIMITS.maxInputChars ) ) ).show();
			} else {
				$hint.hide();
			}
		}

		$( 'input[name="aca_scope"]' ).on( 'change', updateLengthHint );
		$panel.on( 'mouseenter focus', updateLengthHint );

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
				parts.push( I18N.usedTokens.replace( '{tokens}', String( meta.total_tokens ) ) );
			}
			if ( meta && meta.cost_text ) {
				parts.push( I18N.usedCost.replace( '{cost}', meta.cost_text ) );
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
			$panel.find( '#aca-result-textarea' ).attr( 'rows', ( 'title' === mode || 'meta' === mode || 'slug' === mode ) ? 3 : 10 );
		}

		// nonce 过期换新的，具体请求逻辑在 apiPost 里
		function refreshNonce() {
			var dfd = $.Deferred();
			$.ajax( {
				url: ACA_DATA.ajaxUrl,
				type: 'POST',
				dataType: 'json',
				data: { action: 'aca_refresh_nonce' }
			} ).done( function ( resp ) {
				if ( resp && resp.success && resp.data && resp.data.nonce ) {
					ACA_DATA.nonce = resp.data.nonce;
					dfd.resolve( true );
				} else {
					dfd.resolve( false );
				}
			} ).fail( function () {
				dfd.resolve( false );
			} );
			return dfd.promise();
		}

		/**
		 * 统一请求入口：始终 resolve 出 json（HTTP 错误也尽量带上响应体），
		 * 遇到 aca_bad_nonce 换码后自动重试一次。
		 */
		function apiPost( fields, retried ) {
			var dfd = $.Deferred();
			$.ajax( {
				url: ACA_DATA.ajaxUrl,
				type: 'POST',
				dataType: 'json',
				data: $.extend( { nonce: ACA_DATA.nonce }, fields )
			} ).done( function ( resp ) {
				dfd.resolve( resp );
			} ).fail( function ( xhr ) {
				var resp = xhr.responseJSON;
				var code = resp && resp.data && resp.data.code;
				if ( 'aca_bad_nonce' === code && ! retried ) {
					refreshNonce().done( function ( ok ) {
						if ( ok ) {
							apiPost( fields, true ).done( function ( r ) {
								dfd.resolve( r );
							} );
						} else {
							dfd.resolve( resp );
						}
					} );
					return;
				}
				if ( resp ) {
					dfd.resolve( resp );
				} else {
					dfd.reject( xhr );
				}
			} );
			return dfd.promise();
		}

		function dispatchRequest( params ) {
			var feature = params ? params.feature : currentFeature();
			if ( ! feature ) {
				setStatus( I18N.selectFeature, 'error' );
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
				setStatus( I18N.noSelection, 'error' );
				return;
			}

			content = content.trim();
			lastRequest = { feature: feature, content: content, lang: lang, style: style };

			var $runBtn = $panel.find( '#aca-run-btn' ).prop( 'disabled', true );
			var $regenBtn = $panel.find( '#aca-regenerate-btn' ).prop( 'disabled', true );
			$panel.find( '#aca-result-meta' ).hide();
			$panel.find( '#aca-trunc-hint' ).hide();
			setNotice( '' );
			setStatus( I18N.processing, 'info' );

			apiPost( {
				action: 'aca_process_text',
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

					if ( resp.data.truncated ) {
						$panel.find( '#aca-trunc-hint p' ).text( I18N.resultTruncated );
						$panel.find( '#aca-trunc-hint' ).show();
					}
					if ( resp.data.input_cut ) {
						setNotice( I18N.inputCut );
					}
				} else {
					var msg = ( resp && resp.data && resp.data.message ) || I18N.error;
					var code = resp && resp.data && resp.data.code;
					var hint = code && ERROR_HINTS[ code ] ? '（' + ERROR_HINTS[ code ] + '）' : '';
					setStatus( msg + hint, 'error' );
				}
			} ).fail( function ( xhr ) {
				$runBtn.prop( 'disabled', false );
				$regenBtn.prop( 'disabled', false );
				setStatus( I18N.error + ' HTTP ' + xhr.status, 'error' );
			} );
		}

		// SEO 描述 / 标签 / 别名 / 摘要这类，交给后端存最稳
		function saveViaAjax( field, value, onDone ) {
			setNotice( I18N.saving );
			apiPost( {
				action: 'aca_apply_meta',
				post_id: $( '#post_ID' ).val() || 0,
				field: field,
				value: value
			} ).done( function ( resp ) {
				if ( resp && resp.success ) {
					setNotice( resp.data.message );
					if ( onDone ) {
						onDone( true, resp.data );
					}
				} else {
					setNotice( ( resp && resp.data && resp.data.message ) || I18N.error, 'error' );
					if ( onDone ) {
						onDone( false );
					}
				}
			} ).fail( function ( xhr ) {
				setNotice( I18N.error + ' HTTP ' + xhr.status, 'error' );
				if ( onDone ) {
					onDone( false );
				}
			} );
		}

		// 正文类功能的应用：
		// - apply=append → 一律追加到文末
		// - 有选中文本 → 结果替换选中部分
		// - 无选中 → 覆盖全文前先确认，避免手滑把正文清了
		function applyBodyResult( result, feature, forceAppend ) {
			var appendOnly = forceAppend || 'append' === currentMode( feature );

			if ( window.tinymce && tinymce.get( 'content' ) && ! tinymce.get( 'content' ).isHidden() ) {
				var editor = tinymce.get( 'content' );
				var html = result.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ).replace( /\n/g, '<br>' );
				if ( ! appendOnly && editor.selection.getContent() ) {
					editor.selection.setContent( html );
				} else if ( appendOnly ) {
					editor.setContent( editor.getContent() + '<p>' + html + '</p>' );
				} else {
					if ( ! window.confirm( I18N.overwriteConfirm ) ) {
						return false;
					}
					editor.setContent( html );
				}
				return true;
			}

			var $textarea = $( '#content' );
			if ( ! $textarea.length ) {
				return false;
			}
			var val = $textarea.val();
			var start = $textarea[0].selectionStart;
			var end = $textarea[0].selectionEnd;
			if ( ! appendOnly && start !== end ) {
				$textarea.val( val.substring( 0, start ) + result + val.substring( end ) );
			} else if ( ! appendOnly && ! window.confirm( I18N.overwriteConfirm ) ) {
				return false;
			} else if ( appendOnly ) {
				$textarea.val( val + ( val && ! /[\s]$/.test( val ) ? '\n\n' : '' ) + result );
			} else {
				$textarea.val( result );
			}
			return true;
		}

		function closeResult() {
			$panel.find( '#aca-result-area' ).hide();
			$panel.find( '#aca-result-textarea' ).val( '' );
			$panel.find( '#aca-result-meta' ).hide();
			$panel.find( '#aca-trunc-hint' ).hide();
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
					$excerpt.val( result ).trigger( 'change' );
					closeResult();
				} else {
					saveViaAjax( 'excerpt', result, function ( ok ) {
						if ( ok ) {
							closeResult();
						}
					} );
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
						var $excerpt2 = $( '#excerpt' );
						if ( $excerpt2.length && ! $.trim( $excerpt2.val() ) ) {
							$excerpt2.val( result ).trigger( 'change' );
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

			if ( 'slug' === mode ) {
				saveViaAjax( 'slug', result, function ( ok, data ) {
					if ( ok ) {
						if ( data && data.slug ) {
							$( '#post_name' ).val( data.slug );
						}
						closeResult();
					}
				} );
				return;
			}

			if ( applyBodyResult( result, feature, false ) ) {
				closeResult();
			}
		} );

		$panel.find( '#aca-copy-btn' ).on( 'click', function () {
			var result = $panel.find( '#aca-result-textarea' ).val();
			if ( ! result ) {
				return;
			}
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( result ).then( function () {
					setNotice( I18N.copied );
				} ).catch( function () { /* 忽略：用户仍可手动选择复制 */ } );
			} else {
				$panel.find( '#aca-result-textarea' ).trigger( 'select' );
			}
		} );

		$panel.find( '#aca-discard-btn' ).on( 'click', function () {
			closeResult();
		} );
	} );
} )( jQuery );
