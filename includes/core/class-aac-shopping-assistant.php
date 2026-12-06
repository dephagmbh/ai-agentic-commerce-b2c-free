<?php
/**
 * KI-Produktberater (B2C, Free) — dialogische Produktsuche & Empfehlung.
 *
 * ── 做什么 ──────────────────────────────────────────────────────
 *   前台悬浮式的对话组件：访客用**任意语言**描述需求，插件先用
 *   `aac_search_products()` 从**本店真实商品库**取出候选，再把「候选清单 +
 *   访客原话」交给店主自己的大模型（BYOK，复用 KI-Diagnose 的 Key 配置），
 *   由模型**只在候选清单内**推荐，从而避免幻觉。
 *
 * ── 价格口径 ────────────────────────────────────────────────────
 *   价格显示严格**跟随** `price_visibility`：
 *     · public：公开价格；
 *     · hidden：完全不显示；
 *     · login ：仅对已登录用户显示（未登录显示「Preis nach Anmeldung」）。
 *   送给模型的清单里**仅在允许时**附带价格文本；否则绝不出现价格。
 *   价格**绝不**进入公开商品视图（`aac_public_product_view()`）。
 *
 * ── 多语言 ──────────────────────────────────────────────────────
 *   系统提示要求模型「用访客提问的语言作答」，默认按访客语言自动切换；
 *   亦可固定为德语（选项 assistant_language_mode）。
 *
 * ── 隐私 ────────────────────────────────────────────────────────
 *   Key 与数据只留在客户服务器与厂商之间；只发送**店内公开商品字段**与访客
 *   本次的提问文本，不发送任何客户 / 订单 / 联系人数据。
 *
 * @package AIAgenticCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 前台 B2C 商品导购。
 */
class AAC_Shopping_Assistant {

	/** AJAX nonce 动作名。 */
	const NONCE_ACTION = 'aac_assistant';

	/** 单次提问最大字符数。 */
	const MAX_MESSAGE = 800;

	/** 候选商品数上限（选项再收窄）。 */
	const MAX_PRODUCTS = 12;

	/**
	 * 注册钩子。
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'wp_ajax_aac_assistant', array( __CLASS__, 'handle_ajax' ) );
		add_action( 'wp_ajax_nopriv_aac_assistant', array( __CLASS__, 'handle_ajax' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_widget' ), 100 );
	}

	/* ----------------------------------------------------------------- 设置 */

	/**
	 * 前台导购是否启用（默认关闭）。
	 *
	 * @return bool
	 */
	public static function enabled() {
		return ! empty( aac_get_option( 'assistant_enabled', false ) );
	}

	/**
	 * 组件标题。
	 *
	 * @return string
	 */
	public static function title() {
		$title = trim( (string) aac_get_option( 'assistant_title', '' ) );
		return '' !== $title ? $title : __( 'Produktberater', 'ai-agentic-commerce-b2c' );
	}

	/**
	 * 欢迎语（可留空）。
	 *
	 * @return string
	 */
	public static function greeting() {
		$greeting = trim( (string) aac_get_option( 'assistant_greeting', '' ) );
		if ( '' !== $greeting ) {
			return $greeting;
		}
		return __( 'Hallo! Beschreiben Sie kurz, was Sie suchen – ich empfehle passende Artikel aus unserem Sortiment.', 'ai-agentic-commerce-b2c' );
	}

	/**
	 * 候选商品数（clamp 1..MAX_PRODUCTS，默认 6）。
	 *
	 * @return int
	 */
	public static function max_products() {
		$n = (int) aac_get_option( 'assistant_max_products', 6 );
		return max( 1, min( self::MAX_PRODUCTS, $n ) );
	}

	/**
	 * 语言模式：auto（跟随访客语言）| de（固定德语）。
	 *
	 * @return string
	 */
	public static function language_mode() {
		$mode = (string) aac_get_option( 'assistant_language_mode', 'auto' );
		return in_array( $mode, array( 'auto', 'de' ), true ) ? $mode : 'auto';
	}

	/* ----------------------------------------------------------------- 价格 */

	/**
	 * 当前上下文是否允许向访客展示价格（跟随 price_visibility）。
	 *
	 * @return bool
	 */
	public static function price_allowed() {
		$vis = (string) aac_get_option( 'price_visibility', 'login' );
		if ( 'public' === $vis ) {
			return true;
		}
		if ( 'hidden' === $vis ) {
			return false;
		}
		return is_user_logged_in();
	}

	/**
	 * 卡片上的价格 HTML（交给 WooCommerce，已被 aac_b2b_price_html 按
	 * price_visibility 改写，故与全站口径一致）。
	 *
	 * @param WC_Product $product 商品。
	 * @return string
	 */
	private static function price_html( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		return (string) $product->get_price_html();
	}

	/**
	 * 送给模型的纯文本价格（仅在允许时；否则返回空串）。
	 *
	 * @param WC_Product $product 商品。
	 * @return string
	 */
	private static function price_plain( $product ) {
		if ( ! self::price_allowed() || ! $product instanceof WC_Product ) {
			return '';
		}
		$price = $product->get_price();
		if ( ( '' === $price || null === $price ) && $product->is_type( 'variable' ) ) {
			$price = $product->get_variation_price( 'min', true );
		}
		if ( '' === $price || null === $price ) {
			return '';
		}
		return trim( wp_strip_all_tags( wc_price( (float) $price ) ) );
	}

	/* ----------------------------------------------------------------- 候选 */

	/**
	 * 依据访客提问检索候选商品（公开视图）。
	 *
	 * @param string $message 访客提问。
	 * @return array<int,array<string,mixed>> 公开商品视图数组。
	 */
	private static function catalog_for( $message ) {
		$limit = self::max_products();

		// 1) 提问本身可能就是 EAN / SKU。
		$by_code = aac_find_product_by_code( $message );
		if ( $by_code ) {
			return array( $by_code );
		}

		// 2) 整句检索（WooCommerce 搜索为 AND 匹配）。
		$found = aac_search_products(
			array(
				'q'     => $message,
				'limit' => $limit,
			)
		);

		// 3) 无结果时退化为逐关键词检索（取首个有结果的词）。
		if ( ! $found ) {
			foreach ( self::keywords( $message ) as $kw ) {
				$found = aac_search_products(
					array(
						'q'     => $kw,
						'limit' => $limit,
					)
				);
				if ( $found ) {
					break;
				}
			}
		}

		// 4) 仍无结果 → 取最近上架商品，保证模型有可推荐的真实数据。
		if ( ! $found ) {
			$found = self::recent_products( $limit );
		}

		return $found;
	}

	/**
	 * 提取有意义的关键词（去停用词、去重、最多 5 个）。
	 *
	 * @param string $message 提问。
	 * @return string[]
	 */
	private static function keywords( $message ) {
		$parts = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( (string) $message ) );
		if ( ! is_array( $parts ) ) {
			return array();
		}
		$stop = array( 'der', 'die', 'das', 'und', 'oder', 'für', 'fur', 'mit', 'ohne', 'ein', 'eine', 'einen', 'ich', 'wir', 'sie', 'ist', 'sind', 'the', 'and', 'for', 'with', 'you', 'have', 'need', 'want', 'about', 'from', 'this', 'that', 'please', 'bitte', 'suche', 'brauche', 'haben', 'gibt', 'nach', 'von', 'den', 'dem', 'des', 'einem', 'einer' );
		$out  = array();
		foreach ( $parts as $p ) {
			$p = trim( (string) $p );
			if ( mb_strlen( $p ) < 3 || in_array( $p, $stop, true ) || in_array( $p, $out, true ) ) {
				continue;
			}
			$out[] = $p;
			if ( count( $out ) >= 5 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * 最近上架商品（公开视图）。
	 *
	 * @param int $limit 数量。
	 * @return array<int,array<string,mixed>>
	 */
	private static function recent_products( $limit ) {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		$products = wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => max( 1, (int) $limit ),
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'objects',
			)
		);
		$out = array();
		foreach ( (array) $products as $p ) {
			$view = aac_public_product_view( $p );
			if ( $view ) {
				$out[] = $view;
			}
		}
		return $out;
	}

	/* ----------------------------------------------------------------- 提示 */

	/**
	 * 组装系统提示。
	 *
	 * @return string
	 */
	private static function system_prompt() {
		$seller = (string) aac_get_option( 'seller_name', get_bloginfo( 'name' ) );

		$lines   = array();
		$lines[] = 'Du bist der Produktberater des Online-Shops "' . $seller . '".';
		$lines[] = 'Du hilfst Besuchern, aus dem unten gelisteten Sortiment passende Produkte zu finden.';
		$lines[] = '';
		$lines[] = 'Regeln:';
		$lines[] = '- Empfehle ausschließlich Produkte aus der bereitgestellten Liste. Erfinde niemals Produkte, Marken, Preise oder Fakten.';
		$lines[] = '- Nenne die Produktnamen (und ggf. Artikelnummern) und verlinke sie mit der angegebenen URL.';
		$lines[] = '- Sei freundlich, knapp und konkret (höchstens ein kurzer Absatz plus Liste).';
		$lines[] = '- Wenn nichts wirklich passt, sage das ehrlich und biete an, eine Angebotsanfrage zu stellen.';
		$lines[] = '- Erfinde keine Lieferzeiten, Rabatte oder Zusagen.';

		if ( 'de' === self::language_mode() ) {
			$lines[] = '- Antworte immer auf Deutsch.';
		} else {
			$lines[] = '- Antworte in der Sprache der Anfrage des Besuchers. Ist die Anfrage unklar, antworte auf Deutsch.';
		}

		if ( ! self::price_allowed() ) {
			$lines[] = '- In der Liste sind KEINE Preise enthalten und es dürfen KEINE Preise genannt werden. Verweise bei Preisfragen auf die Anmeldung bzw. eine Angebotsanfrage.';
		} else {
			$lines[] = '- Preise sind Nettopreise in EUR; nenne sie nur, wenn sie in der Liste stehen.';
		}

		return implode( "\n", $lines );
	}

	/**
	 * 组装用户内容（候选清单 + 访客提问）。
	 *
	 * @param string                          $message  访客提问。
	 * @param array<int,array<string,mixed>>  $catalog  候选商品视图。
	 * @return string
	 */
	private static function user_prompt( $message, $catalog ) {
		$out = "Sortiment (nur diese Produkte verwenden):\n";
		if ( ! $catalog ) {
			$out .= "(keine Treffer für diese Anfrage)\n";
		} else {
			foreach ( $catalog as $v ) {
				$row = '- [' . (int) $v['id'] . '] ' . $v['title'];
				if ( ! empty( $v['brand'] ) ) {
					$row .= ' | Marke: ' . $v['brand'];
				}
				if ( ! empty( $v['sku'] ) ) {
					$row .= ' | SKU: ' . $v['sku'];
				}
				if ( ! empty( $v['ean'] ) ) {
					$row .= ' | EAN: ' . $v['ean'];
				}
				if ( ! empty( $v['categories'] ) ) {
					$row .= ' | Kategorie: ' . implode( ', ', (array) $v['categories'] );
				}
				$row .= ' | ' . ( ! empty( $v['in_stock'] ) ? 'verfügbar' : 'derzeit nicht verfügbar' );

				$product = wc_get_product( (int) $v['id'] );
				$plain   = self::price_plain( $product );
				if ( '' !== $plain ) {
					$row .= ' | Preis: ' . $plain;
				}
				if ( ! empty( $v['description_short'] ) ) {
					$row .= "\n  " . $v['description_short'];
				}
				$row  .= "\n  URL: " . $v['url'];
				$out  .= $row . "\n";
			}
		}
		$out .= "\nAnfrage des Besuchers:\n" . $message;
		return $out;
	}

	/* ----------------------------------------------------------------- 渲染 */

	/**
	 * 渲染商品卡片 HTML（服务端转义后交给前端注入）。
	 *
	 * @param array<int,array<string,mixed>> $catalog 候选商品视图。
	 * @return string
	 */
	private static function render_product_cards( $catalog ) {
		if ( ! $catalog ) {
			return '';
		}
		$out = '<div class="aac-assistant-products">';
		foreach ( $catalog as $v ) {
			$product    = wc_get_product( (int) $v['id'] );
			$price_html = self::price_html( $product );

			$out .= '<a class="aac-assistant-product" href="' . esc_url( (string) $v['url'] ) . '" target="_blank" rel="noopener">';
			if ( ! empty( $v['image'] ) ) {
				$out .= '<img src="' . esc_url( (string) $v['image'] ) . '" alt="' . esc_attr( (string) $v['title'] ) . '" loading="lazy" />';
			}
			$out .= '<span class="aac-assistant-product-body">';
			$out .= '<span class="aac-assistant-product-title">' . esc_html( (string) $v['title'] ) . '</span>';
			if ( ! empty( $v['brand'] ) ) {
				$out .= '<span class="aac-assistant-product-brand">' . esc_html( (string) $v['brand'] ) . '</span>';
			}
			if ( '' !== $price_html ) {
				$out .= '<span class="aac-assistant-product-price">' . wp_kses_post( $price_html ) . '</span>';
			}
			$out .= '</span></a>';
		}
		return $out . '</div>';
	}

	/**
	 * 前端资源（仅在启用时加载）。
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! self::enabled() || is_admin() ) {
			return;
		}
		wp_enqueue_style( 'aac-assistant', AAC_URL . 'assets/assistant.css', array(), AAC_VERSION );
		wp_enqueue_script( 'aac-assistant', AAC_URL . 'assets/assistant.js', array(), AAC_VERSION, true );
		wp_localize_script(
			'aac-assistant',
			'aacAssistant',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( self::NONCE_ACTION ),
				'title'    => self::title(),
				'greeting' => self::greeting(),
				'labels'   => array(
					'open'      => __( 'Produktberater öffnen', 'ai-agentic-commerce-b2c' ),
					'close'     => __( 'Schließen', 'ai-agentic-commerce-b2c' ),
					'placeholder' => __( 'Ihre Frage …', 'ai-agentic-commerce-b2c' ),
					'send'      => __( 'Senden', 'ai-agentic-commerce-b2c' ),
					'loading'   => __( 'Einen Moment …', 'ai-agentic-commerce-b2c' ),
					'error'     => __( 'Es ist ein Fehler aufgetreten. Bitte später erneut versuchen.', 'ai-agentic-commerce-b2c' ),
				),
			)
		);
	}

	/**
	 * 输出悬浮组件容器。
	 *
	 * @return void
	 */
	public static function render_widget() {
		if ( ! self::enabled() || is_admin() ) {
			return;
		}
		?>
		<div id="aac-assistant" class="aac-assistant" aria-live="polite">
			<button type="button" class="aac-assistant-toggle" aria-expanded="false">
				<span class="aac-assistant-toggle-icon" aria-hidden="true">💬</span>
				<span class="aac-assistant-toggle-text"><?php echo esc_html( self::title() ); ?></span>
			</button>
			<div class="aac-assistant-panel" hidden>
				<div class="aac-assistant-head">
					<span><?php echo esc_html( self::title() ); ?></span>
					<button type="button" class="aac-assistant-close" aria-label="<?php esc_attr_e( 'Schließen', 'ai-agentic-commerce-b2c' ); ?>">&times;</button>
				</div>
				<div class="aac-assistant-log"></div>
				<form class="aac-assistant-form">
					<input type="text" class="aac-assistant-input" autocomplete="off" maxlength="<?php echo (int) self::MAX_MESSAGE; ?>"
						placeholder="<?php esc_attr_e( 'Ihre Frage …', 'ai-agentic-commerce-b2c' ); ?>" />
					<button type="submit" class="aac-assistant-send"><?php esc_html_e( 'Senden', 'ai-agentic-commerce-b2c' ); ?></button>
				</form>
			</div>
		</div>
		<?php
	}

	/* ----------------------------------------------------------------- AJAX */

	/**
	 * 处理前台提问：检索候选 → 调用模型 → 返回回答 + 卡片。
	 *
	 * @return void
	 */
	public static function handle_ajax() {
		if ( ! self::enabled() ) {
			wp_send_json_error( array( 'message' => __( 'Der Produktberater ist nicht aktiviert.', 'ai-agentic-commerce-b2c' ) ), 400 );
		}

		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			wp_send_json_error( array( 'message' => __( 'Sicherheitsprüfung fehlgeschlagen.', 'ai-agentic-commerce-b2c' ) ), 403 );
		}

		// 限速：按 IP，15 分钟最多 30 次对话。
		if ( ! aac_rate_check( 'assistant', 30, 900 ) ) {
			wp_send_json_error( array( 'message' => __( 'Zu viele Anfragen. Bitte später erneut versuchen.', 'ai-agentic-commerce-b2c' ) ), 429 );
		}

		if ( ! function_exists( 'wc_get_product' ) ) {
			wp_send_json_error( array( 'message' => __( 'WooCommerce ist nicht verfügbar.', 'ai-agentic-commerce-b2c' ) ), 400 );
		}

		$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		$message = trim( mb_substr( (string) $message, 0, self::MAX_MESSAGE ) );
		if ( '' === $message ) {
			wp_send_json_error( array( 'message' => __( 'Bitte geben Sie eine Frage ein.', 'ai-agentic-commerce-b2c' ) ), 400 );
		}

		$catalog = self::catalog_for( $message );

		// Pro：优先走托管算力（无需客户自备 Key）；失败或无授权时回退 BYOK。
		$reply = null;
		if ( self::hosted_active() && class_exists( 'AAC_Service_Client' ) ) {
			$hosted = AAC_Service_Client::module_evaluate( 'assistant.advise', self::hosted_payload( $message, $catalog ) );
			if ( ! is_wp_error( $hosted ) && ! empty( $hosted['reply'] ) && is_string( $hosted['reply'] ) ) {
				$reply = (string) $hosted['reply'];
			}
		}

		if ( null === $reply ) {
			if ( ! class_exists( 'AAC_AI_Advisor' ) || ! AAC_AI_Advisor::has_key() ) {
				wp_send_json_error( array( 'message' => __( 'Es ist noch kein API-Schlüssel hinterlegt.', 'ai-agentic-commerce-b2c' ) ), 400 );
			}
			$reply = AAC_AI_Advisor::call_provider(
				self::system_prompt(),
				self::user_prompt( $message, $catalog ),
				array(
					'max_tokens'  => 800,
					'temperature' => 0.4,
				)
			);
			if ( is_wp_error( $reply ) ) {
				wp_send_json_error( array( 'message' => $reply->get_error_message() ), 502 );
			}
		}

		wp_send_json_success(
			array(
				'reply'         => (string) $reply,
				'products_html' => self::render_product_cards( $catalog ),
			)
		);
	}

	/**
	 * 托管算力是否可用（Pro 且授权激活时）。
	 *
	 * @return bool
	 */
	private static function hosted_active() {
		return function_exists( 'aac_is_pro' ) && aac_is_pro() && class_exists( 'AAC_Service_Client' ) && method_exists( 'AAC_Service_Client', 'module_evaluate' );
	}

	/**
	 * 组装托管算力请求载荷（仅公开商品字段 + 访客提问）。
	 *
	 * @param string                         $message 访客提问。
	 * @param array<int,array<string,mixed>> $catalog 候选商品视图。
	 * @return array<string,mixed>
	 */
	private static function hosted_payload( $message, $catalog ) {
		$rows = array();
		foreach ( (array) $catalog as $v ) {
			$product = wc_get_product( (int) $v['id'] );
			$cats    = array();
			foreach ( (array) ( isset( $v['categories'] ) ? $v['categories'] : array() ) as $c ) {
				$cats[] = (string) $c;
			}
			$rows[] = array(
				'id'                => (int) $v['id'],
				'title'             => isset( $v['title'] ) ? (string) $v['title'] : '',
				'brand'             => isset( $v['brand'] ) ? (string) $v['brand'] : '',
				'sku'               => isset( $v['sku'] ) ? (string) $v['sku'] : '',
				'ean'               => isset( $v['ean'] ) ? (string) $v['ean'] : '',
				'categories'        => $cats,
				'in_stock'          => ! empty( $v['in_stock'] ),
				'price'             => self::price_plain( $product ),
				'url'               => isset( $v['url'] ) ? (string) $v['url'] : '',
				'description_short' => isset( $v['description_short'] ) ? (string) $v['description_short'] : '',
			);
		}
		return array(
			'message'       => mb_substr( (string) $message, 0, self::MAX_MESSAGE ),
			'seller'        => mb_substr( (string) aac_get_option( 'seller_name', get_bloginfo( 'name' ) ), 0, 120 ),
			'language'      => self::language_mode(),
			'price_allowed' => self::price_allowed(),
			'catalog'       => $rows,
		);
	}
}
