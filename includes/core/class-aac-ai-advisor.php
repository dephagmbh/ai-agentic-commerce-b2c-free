<?php
/**
 * KI-Diagnose mit eigenem API-Schlüssel (BYOK, Free).
 *
 * ── 做什么 ──────────────────────────────────────────────────────
 *   店主在后台填入**自己的**大模型 API Key（OpenAI / DeepSeek / Anthropic /
 *   Gemini / OpenRouter / Mistral / Groq / xAI / 自定义 OpenAI 兼容端点）。
 *   插件在本地把聚合的店铺状态（商品数据质量、价格可见性、最低金额、端点、
 *   可选的分析汇总）整理成一份快照，**从客户服务器直连所选厂商**，让模型
 *   给出一份按优先级排序的转化率改进建议。
 *
 * ── 为什么这么做 ────────────────────────────────────────────────
 *   · 数据与 Key 都只留在客户自己的服务器与厂商之间，**不经过 Business AI
 *     Desk**，符合欧洲 GDPR 预期；
 *   · 模型费用由客户承担，产品侧零成本；
 *   · 只送**聚合指标**，绝不发送客户、订单、联系人等 PII。
 *
 * @package AIAgenticCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * BYOK 诊断。
 */
class AAC_AI_Advisor {

	/** 最近一次诊断结果的 option 名。 */
	const OPT_LAST = 'aac_ai_advisor_last';

	/** 诊断请求超时（秒）。 */
	const TIMEOUT = 45;

	/**
	 * 注册钩子。
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'admin_post_aac_save_ai_advisor', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_aac_run_ai_advisor', array( __CLASS__, 'handle_run' ) );
		add_action( 'wp_ajax_aac_ai_advisor_fetch_models', array( __CLASS__, 'ajax_fetch_models' ) );
		add_action( 'wp_ajax_aac_ai_advisor_test', array( __CLASS__, 'ajax_test' ) );
	}

	/**
	 * 支持的厂商（endpoint / 默认模型 / 请求体风格 / 可选模型列表）。
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function providers() {
		return array(
			'openai'     => array(
				'label'         => 'OpenAI',
				'default_model' => 'gpt-4o-mini',
				'endpoint'      => 'https://api.openai.com/v1/chat/completions',
				'style'         => 'openai',
				'models'        => array(
					'gpt-4o-mini'   => 'gpt-4o-mini (empfohlen)',
					'gpt-4o'        => 'gpt-4o',
					'gpt-4-turbo'   => 'gpt-4-turbo',
					'gpt-3.5-turbo' => 'gpt-3.5-turbo',
				),
			),
			'deepseek'   => array(
				'label'         => 'DeepSeek',
				'default_model' => 'deepseek-chat',
				'endpoint'      => 'https://api.deepseek.com/v1/chat/completions',
				'style'         => 'openai',
				'models'        => array(
					'deepseek-chat'     => 'deepseek-chat (empfohlen)',
					'deepseek-reasoner' => 'deepseek-reasoner',
					'deepseek-coder'    => 'deepseek-coder',
				),
			),
			'anthropic'  => array(
				'label'         => 'Anthropic (Claude)',
				'default_model' => 'claude-3-5-sonnet-latest',
				'endpoint'      => 'https://api.anthropic.com/v1/messages',
				'style'         => 'anthropic',
				'models'        => array(
					'claude-3-5-sonnet-latest' => 'Claude 3.5 Sonnet (empfohlen)',
					'claude-3-5-haiku-latest'  => 'Claude 3.5 Haiku',
					'claude-3-7-sonnet-latest' => 'Claude 3.7 Sonnet',
					'claude-3-opus-latest'     => 'Claude 3 Opus',
				),
			),
			'gemini'     => array(
				'label'         => 'Google Gemini',
				'default_model' => 'gemini-1.5-flash',
				'endpoint'      => 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
				'style'         => 'gemini',
				'models'        => array(
					'gemini-1.5-flash'    => 'Gemini 1.5 Flash (empfohlen)',
					'gemini-1.5-flash-8b' => 'Gemini 1.5 Flash-8B',
					'gemini-1.5-pro'      => 'Gemini 1.5 Pro',
					'gemini-2.0-flash'    => 'Gemini 2.0 Flash',
					'gemini-2.5-pro'      => 'Gemini 2.5 Pro',
				),
			),
			'openrouter' => array(
				'label'         => 'OpenRouter',
				'default_model' => 'openai/gpt-4o-mini',
				'endpoint'      => 'https://openrouter.ai/api/v1/chat/completions',
				'style'         => 'openai',
				'models'        => array(
					'openai/gpt-4o-mini'              => 'OpenAI GPT-4o mini',
					'anthropic/claude-3-5-sonnet'     => 'Anthropic Claude 3.5 Sonnet',
					'google/gemini-1.5-flash'         => 'Google Gemini 1.5 Flash',
					'deepseek/deepseek-chat'          => 'DeepSeek Chat',
					'meta-llama/llama-3.3-70b-instruct' => 'Meta Llama 3.3 70B',
					'mistralai/mistral-large'         => 'Mistral Large',
				),
			),
			'mistral'    => array(
				'label'         => 'Mistral AI',
				'default_model' => 'mistral-large-latest',
				'endpoint'      => 'https://api.mistral.ai/v1/chat/completions',
				'style'         => 'openai',
				'models'        => array(
					'mistral-large-latest'  => 'Mistral Large (empfohlen)',
					'mistral-medium-latest' => 'Mistral Medium',
					'mistral-small-latest'  => 'Mistral Small',
					'open-mistral-nemo'     => 'Open Mistral Nemo',
					'open-mixtral-8x22b'    => 'Open Mixtral 8x22B',
				),
			),
			'groq'       => array(
				'label'         => 'Groq',
				'default_model' => 'llama-3.3-70b-versatile',
				'endpoint'      => 'https://api.groq.com/openai/v1/chat/completions',
				'style'         => 'openai',
				'models'        => array(
					'llama-3.3-70b-versatile' => 'Llama 3.3 70B (empfohlen)',
					'llama-3.1-8b-instant'    => 'Llama 3.1 8B Instant',
					'mixtral-8x7b-32768'      => 'Mixtral 8x7B',
					'gemma2-9b-it'            => 'Gemma 2 9B',
				),
			),
			'xai'        => array(
				'label'         => 'xAI (Grok)',
				'default_model' => 'grok-2-latest',
				'endpoint'      => 'https://api.x.ai/v1/chat/completions',
				'style'         => 'openai',
				'models'        => array(
					'grok-2-latest'      => 'Grok 2 (empfohlen)',
					'grok-2-mini-latest' => 'Grok 2 mini',
					'grok-2-1212'        => 'Grok 2 1212',
				),
			),
			'custom'     => array(
				'label'         => 'Eigener Endpunkt (OpenAI-kompatibel)',
				'default_model' => '',
				'endpoint'      => '',
				'style'         => 'openai',
				'models'        => array(),
			),
		);
	}

	/**
	 * 当前配置的厂商键。
	 *
	 * 公开供其它 BYOK 功能（如前台商品导购）复用同一套 Key 配置。
	 *
	 * @return string
	 */
	public static function provider() {
		$key = (string) aac_get_option( 'ai_advisor_provider', 'openai' );
		return array_key_exists( $key, self::providers() ) ? $key : 'openai';
	}

	/**
	 * 有效模型（空值时回退厂商默认）。
	 *
	 * @return string
	 */
	public static function model() {
		$model = trim( (string) aac_get_option( 'ai_advisor_model', '' ) );
		if ( '' !== $model ) {
			return $model;
		}
		$providers = self::providers();
		return (string) $providers[ self::provider() ]['default_model'];
	}

	/**
	 * Key 是否已配置。
	 *
	 * @return bool
	 */
	public static function has_key() {
		return '' !== trim( (string) aac_get_option( 'ai_advisor_api_key', '' ) );
	}

	/**
	 * Key 打码显示（仅用于占位，不泄露完整内容）。
	 *
	 * @return string
	 */
	private static function masked_key() {
		$key = trim( (string) aac_get_option( 'ai_advisor_api_key', '' ) );
		if ( '' === $key ) {
			return '';
		}
		$len = strlen( $key );
		if ( $len <= 8 ) {
			return str_repeat( '•', $len );
		}
		return substr( $key, 0, 4 ) . str_repeat( '•', 8 ) . substr( $key, -4 );
	}

	/* ----------------------------------------------------------------- 保存 */

	/**
	 * 保存诊断设置。
	 *
	 * @return void
	 */
	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Nicht erlaubt.', 'ai-agentic-commerce-b2c' ) );
		}
		check_admin_referer( 'aac_save_ai_advisor' );

		$providers = self::providers();
		$provider  = isset( $_POST['ai_advisor_provider'] ) ? sanitize_key( wp_unslash( $_POST['ai_advisor_provider'] ) ) : 'openai';
		if ( ! array_key_exists( $provider, $providers ) ) {
			$provider = 'openai';
		}

		$patch = array(
			'ai_advisor_provider' => $provider,
			'ai_advisor_model'    => isset( $_POST['ai_advisor_model'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_advisor_model'] ) ) : '',
			'ai_advisor_base_url' => isset( $_POST['ai_advisor_base_url'] ) ? esc_url_raw( wp_unslash( $_POST['ai_advisor_base_url'] ) ) : '',
		);

		// Key：留空 = 保留原值；填「remove」= 清空；否则覆盖。
		$submitted = isset( $_POST['ai_advisor_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_advisor_api_key'] ) ) : '';
		if ( '__remove__' === $submitted ) {
			$patch['ai_advisor_api_key'] = '';
		} elseif ( '' !== $submitted ) {
			$patch['ai_advisor_api_key'] = $submitted;
		}

		aac_update_settings( $patch );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => aac_admin_page_slug(),
					'aac_msg' => rawurlencode( __( 'KI-Diagnose gespeichert.', 'ai-agentic-commerce-b2c' ) ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/* ----------------------------------------------------------------- 运行 */

	/**
	 * 执行诊断并保存结果。
	 *
	 * @return void
	 */
	public static function handle_run() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Nicht erlaubt.', 'ai-agentic-commerce-b2c' ) );
		}
		check_admin_referer( 'aac_run_ai_advisor' );

		$back = admin_url( 'admin.php?page=' . aac_admin_page_slug() . '#aac-ai-advisor' );

		if ( ! self::has_key() ) {
			wp_safe_redirect( add_query_arg( 'aac_err', rawurlencode( __( 'Bitte zuerst einen API-Schlüssel speichern.', 'ai-agentic-commerce-b2c' ) ), $back ) );
			exit;
		}

		$result = self::diagnose();
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( add_query_arg( 'aac_err', rawurlencode( $result->get_error_message() ), $back ) );
			exit;
		}

		update_option( self::OPT_LAST, $result, false );

		wp_safe_redirect( add_query_arg( 'aac_msg', rawurlencode( __( 'KI-Diagnose abgeschlossen.', 'ai-agentic-commerce-b2c' ) ), $back ) );
		exit;
	}

	/**
	 * AJAX: Modell-Liste abrufen.
	 *
	 * @return void
	 */
	public static function ajax_fetch_models() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Keine Berechtigung.' ) );
		}
		check_ajax_referer( 'aac_save_ai_advisor', '_wpnonce' );

		$provider = isset( $_POST['ai_advisor_provider'] ) ? sanitize_key( wp_unslash( $_POST['ai_advisor_provider'] ) ) : '';
		$key      = isset( $_POST['ai_advisor_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_advisor_api_key'] ) ) : '';
		if ( '' === $key ) {
			$key = (string) aac_get_option( 'ai_advisor_api_key', '' );
		}
		$base = isset( $_POST['ai_advisor_base_url'] ) ? esc_url_raw( wp_unslash( $_POST['ai_advisor_base_url'] ) ) : '';
		if ( '' === $base ) {
			$base = (string) aac_get_option( 'ai_advisor_base_url', '' );
		}

		$result = self::fetch_models( $provider, $key, $base );
		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success( $result );
		}
		wp_send_json_error( $result );
	}

	/**
	 * AJAX: Verbindung testen.
	 *
	 * @return void
	 */
	public static function ajax_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Keine Berechtigung.' ) );
		}
		check_ajax_referer( 'aac_save_ai_advisor', '_wpnonce' );

		$provider = isset( $_POST['ai_advisor_provider'] ) ? sanitize_key( wp_unslash( $_POST['ai_advisor_provider'] ) ) : '';
		$model    = isset( $_POST['ai_advisor_model'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_advisor_model'] ) ) : '';
		$key      = isset( $_POST['ai_advisor_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_advisor_api_key'] ) ) : '';
		if ( '' === $key ) {
			$key = (string) aac_get_option( 'ai_advisor_api_key', '' );
		}
		$base = isset( $_POST['ai_advisor_base_url'] ) ? esc_url_raw( wp_unslash( $_POST['ai_advisor_base_url'] ) ) : '';
		if ( '' === $base ) {
			$base = (string) aac_get_option( 'ai_advisor_base_url', '' );
		}

		$result = self::test_connection( $provider, $model, $key, $base );
		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success( $result );
		}
		wp_send_json_error( $result );
	}

	/**
	 * 组装快照 → 调用厂商 → 返回结果数组。
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	private static function diagnose() {
		$snapshot = self::build_snapshot();
		$system   = 'Du bist ein erfahrener E-Commerce-/CRO-Berater für einen WooCommerce-Shop. '
			. 'Du erhältst eine anonymisierte, aggregierte Shop-Zusammenfassung als JSON. '
			. 'Gib konkrete, priorisierte Empfehlungen zur Steigerung der Conversion und der Auffindbarkeit durch KI-Assistenten. '
			. 'Antworte auf Deutsch als Liste: jeweils Priorität (Hoch/Mittel/Niedrig), Maßnahme und kurze Begründung. '
			. 'Maximal 12 Punkte. Erfinde keine Zahlen und nenne keine personenbezogenen Daten.';
		$user     = "Shop-Zusammenfassung (JSON):\n" . wp_json_encode( $snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		$text = self::call_provider( $system, $user );
		if ( is_wp_error( $text ) ) {
			return $text;
		}

		return array(
			'time'     => time(),
			'provider' => self::provider(),
			'model'    => self::model(),
			'text'     => (string) $text,
		);
	}

	/**
	 * 构建本地聚合快照（只含聚合指标，绝不含 PII）。
	 *
	 * @return array<string,mixed>
	 */
	private static function build_snapshot() {
		$snapshot = array(
			'shop'     => array(
				'name'              => get_bloginfo( 'name' ),
				'wp_version'        => get_bloginfo( 'version' ),
				'wc_version'        => defined( 'WC_VERSION' ) ? WC_VERSION : '',
				'plugin_version'    => aac_plugin_version(),
				'currency'          => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
				'locale'            => get_locale(),
			),
			'settings' => array(
				'price_visibility'  => (string) aac_get_option( 'price_visibility', 'login' ),
				'min_order_enabled' => (bool) aac_get_option( 'min_order_enabled' ),
				'min_order_net'     => (float) aac_get_option( 'min_order_net', 0 ),
				'b2b_only'          => (bool) aac_get_option( 'b2b_only' ),
				'market_countries'  => count( (array) aac_get_option( 'market_countries', array() ) ),
			),
			'catalog'   => class_exists( 'AAC_Tools_Admin' ) ? AAC_Tools_Admin::readiness_summary() : array(),
			'endpoints' => self::endpoints_status(),
			'analytics' => self::analytics_summary(),
		);
		return $snapshot;
	}

	/**
	 * 端点启用状态（不发起外部请求，只判断是否已注册/可用）。
	 *
	 * @return array<string,mixed>
	 */
	private static function endpoints_status() {
		$pro = aac_is_pro();
		return array(
			'llms_txt'     => true,
			'agents_md'    => true,
			'rfq_api'      => $pro,
			'mcp_server'   => $pro,
			'chatgpt_feed' => $pro,
			'ucp_profile'  => $pro,
		);
	}

	/**
	 * 最近 30 天聚合分析（仅在 Pro 分析可用时提供；否则为空）。
	 *
	 * @return array<string,mixed>
	 */
	private static function analytics_summary() {
		if ( ! class_exists( 'AAC_Analytics' ) ) {
			return array( 'available' => false );
		}
		$to   = gmdate( 'Y-m-d' );
		$from = gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
		$out  = array(
			'available' => true,
			'period'    => $from . '..' . $to,
		);
		if ( method_exists( 'AAC_Analytics', 'get_daily_totals' ) ) {
			$totals = AAC_Analytics::get_daily_totals( $from, $to );
			$sum    = array();
			foreach ( (array) $totals as $by_type ) {
				foreach ( (array) $by_type as $type => $count ) {
					$sum[ $type ] = ( isset( $sum[ $type ] ) ? $sum[ $type ] : 0 ) + (int) $count;
				}
			}
			$out['event_totals'] = $sum;
		}
		if ( method_exists( 'AAC_Analytics', 'get_rfq_counts' ) ) {
			$out['rfq_by_source'] = AAC_Analytics::get_rfq_counts( $from, $to );
		}
		if ( method_exists( 'AAC_Analytics', 'get_order_metrics' ) ) {
			$metrics = AAC_Analytics::get_order_metrics( $from, $to );
			$out['orders'] = array(
				'paid_total' => isset( $metrics['paid_total'] ) ? (int) $metrics['paid_total'] : 0,
				'by_source'  => isset( $metrics['by_source'] ) ? $metrics['by_source'] : array(),
			);
		}
		return $out;
	}

	/* ----------------------------------------------------------------- 调用 */

	/**
	 * 通过 WordPress AI Client（WP 7.0+ 引入）调用站点级 AI 配置。
	 *
	 * 若站点已在「设置 → AI」中配置了 Provider，则无需用户自带 Key，
	 * 直接走官方推荐的 wp_ai_client_prompt() 通道。
	 *
	 * @param string              $system 系统提示。
	 * @param string              $user   用户内容。
	 * @param array<string,mixed> $args   可选：max_tokens、temperature。
	 * @return string|WP_Error|false 成功返回文本；WP 7.0- 返回 false；失败返回 WP_Error。
	 */
	private static function call_wp_ai_client( $system, $user, $args = array() ) {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return false;
		}

		$builder = wp_ai_client_prompt( $user );
		if ( ! empty( $system ) ) {
			$builder->using_system_instruction( $system );
		}
		if ( isset( $args['max_tokens'] ) ) {
			$builder->with_max_tokens( max( 64, (int) $args['max_tokens'] ) );
		}
		if ( isset( $args['temperature'] ) ) {
			$builder->with_temperature( (float) $args['temperature'] );
		}

		$result = $builder->generate_text();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return trim( (string) $result );
	}

	/**
	 * 调用所选厂商的 API。
	 *
	 * 公开供其它 BYOK 功能复用（如前台 B2C 商品导购）：共用同一套
	 * provider / model / key 配置，数据同样只在客户服务器与厂商之间传输。
	 *
	 * @param string              $system 系统提示。
	 * @param string              $user   用户内容。
	 * @param array<string,mixed> $args   可选：max_tokens（默认 1500）、temperature（默认 0.3）。
	 * @return string|WP_Error 模型返回的纯文本。
	 */
	public static function call_provider( $system, $user, $args = array() ) {
		// ① 优先尝试 WordPress AI Client（WP 7.0+，站点级 AI 配置）。
		//    若站点已配置 AI Provider，则无需用户自带 Key，直接走官方推荐通道。
		//    失败或返回空时，回退到下方 BYOK 直连。
		$wp_ai = self::call_wp_ai_client( $system, $user, $args );
		if ( is_string( $wp_ai ) && '' !== $wp_ai ) {
			return $wp_ai;
		}

		// ② BYOK 直连（用户自带 Key，直连所选厂商）。
		$providers   = self::providers();
		$provider    = self::provider();
		$config      = $providers[ $provider ];
		$style       = $config['style'];
		$key         = trim( (string) aac_get_option( 'ai_advisor_api_key', '' ) );
		$model       = self::model();
		$max_tokens  = isset( $args['max_tokens'] ) ? max( 64, (int) $args['max_tokens'] ) : 1500;
		$temperature = isset( $args['temperature'] ) ? (float) $args['temperature'] : 0.3;

		$endpoint = $config['endpoint'];
		if ( 'gemini' === $style ) {
			$endpoint = sprintf( $config['endpoint'], rawurlencode( $model ) );
		} elseif ( 'custom' === $provider ) {
			$base = untrailingslashit( (string) aac_get_option( 'ai_advisor_base_url', '' ) );
			if ( '' === $base ) {
				return new WP_Error( 'aac_ai_no_base', __( 'Für den eigenen Endpunkt fehlt die Basis-URL.', 'ai-agentic-commerce-b2c' ) );
			}
			$endpoint = $base . '/chat/completions';
		}

		if ( '' === $model ) {
			return new WP_Error( 'aac_ai_no_model', __( 'Bitte ein Modell angeben.', 'ai-agentic-commerce-b2c' ) );
		}

		$args = array(
			'timeout'     => self::TIMEOUT,
			'headers'     => array( 'Content-Type' => 'application/json' ),
			'body'        => '',
			'data_format' => 'body',
		);

		if ( 'anthropic' === $style ) {
			$args['headers']['x-api-key']         = $key;
			$args['headers']['anthropic-version'] = '2023-06-01';
			$args['body']                          = wp_json_encode(
				array(
					'model'      => $model,
					'max_tokens' => $max_tokens,
					'system'     => $system,
					'messages'   => array(
						array(
							'role'    => 'user',
							'content' => $user,
						),
					),
				)
			);
		} elseif ( 'gemini' === $style ) {
			$endpoint = add_query_arg( 'key', rawurlencode( $key ), $endpoint );
			$args['body'] = wp_json_encode(
				array(
					'systemInstruction' => array(
						'parts' => array( array( 'text' => $system ) ),
					),
					'contents'          => array(
						array( 'parts' => array( array( 'text' => $user ) ) ),
					),
					'generationConfig'  => array( 'maxOutputTokens' => $max_tokens, 'temperature' => $temperature ),
				)
			);
		} else {
			// OpenAI / DeepSeek / OpenRouter / Mistral / Groq / xAI / 自定义 OpenAI 兼容。
			$args['headers']['Authorization'] = 'Bearer ' . $key;
			$args['body']                      = wp_json_encode(
				array(
					'model'       => $model,
					'temperature' => $temperature,
					'messages'    => array(
						array(
							'role'    => 'system',
							'content' => $system,
						),
						array(
							'role'    => 'user',
							'content' => $user,
						),
					),
				)
			);
		}

		$response = wp_remote_post( $endpoint, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'aac_ai_http', $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 ) {
			$msg = '';
			if ( is_array( $data ) && isset( $data['error']['message'] ) ) {
				$msg = (string) $data['error']['message'];
			} elseif ( is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) ) {
				$msg = $data['error'];
			}
			if ( '' === $msg ) {
				$msg = sprintf( 'HTTP %d', $code );
			}
			/* translators: %s: error message from the AI provider */
			return new WP_Error( 'aac_ai_api', sprintf( __( 'Der Anbieter meldete einen Fehler: %s', 'ai-agentic-commerce-b2c' ), $msg ) );
		}

		$text = self::extract_text( $style, $data );
		if ( '' === $text ) {
			return new WP_Error( 'aac_ai_empty', __( 'Der Anbieter lieferte keine auswertbare Antwort.', 'ai-agentic-commerce-b2c' ) );
		}
		return $text;
	}

	/**
	 * 从各厂商响应结构中提取文本。
	 *
	 * @param string $style 请求风格。
	 * @param mixed  $data  解析后的 JSON。
	 * @return string
	 */
	private static function extract_text( $style, $data ) {
		if ( ! is_array( $data ) ) {
			return '';
		}
		if ( 'anthropic' === $style ) {
			$parts = isset( $data['content'] ) && is_array( $data['content'] ) ? $data['content'] : array();
			$out   = array();
			foreach ( $parts as $part ) {
				if ( isset( $part['text'] ) ) {
					$out[] = (string) $part['text'];
				}
			}
			return trim( implode( "\n", $out ) );
		}
		if ( 'gemini' === $style ) {
			$cands = isset( $data['candidates'] ) && is_array( $data['candidates'] ) ? $data['candidates'] : array();
			if ( isset( $cands[0]['content']['parts'] ) && is_array( $cands[0]['content']['parts'] ) ) {
				$out = array();
				foreach ( $cands[0]['content']['parts'] as $part ) {
					if ( isset( $part['text'] ) ) {
						$out[] = (string) $part['text'];
					}
				}
				return trim( implode( "\n", $out ) );
			}
			return '';
		}
		// OpenAI 兼容。
		if ( isset( $data['choices'][0]['message']['content'] ) ) {
			return trim( (string) $data['choices'][0]['message']['content'] );
		}
		return '';
	}

	/* ------------------------------------------------------ Modelle + Test */

	/**
	 * Modell-Liste eines Anbieters abrufen (Live-Abruf per /models).
	 *
	 * @param string $provider  Anbieter-Schlüssel.
	 * @param string $key       API-Schlüssel.
	 * @param string $base_url  Basis-URL (nur bei custom).
	 * @return array{success:bool,message:string,models?:array<int,string>}
	 */
	public static function fetch_models( $provider, $key, $base_url = '' ) {
		$providers = self::providers();
		if ( ! isset( $providers[ $provider ] ) ) {
			return array( 'success' => false, 'message' => 'Unbekannter Anbieter.' );
		}
		$config = $providers[ $provider ];
		$style  = isset( $config['style'] ) ? $config['style'] : 'openai';

		if ( 'custom' === $provider ) {
			$base = untrailingslashit( $base_url );
			if ( '' === $base ) {
				return array( 'success' => false, 'message' => 'Bitte Basis-URL angeben.' );
			}
			$url = $base . '/models';
		} elseif ( 'anthropic' === $style ) {
			$url = 'https://api.anthropic.com/v1/models';
		} elseif ( 'gemini' === $style ) {
			$url = add_query_arg( 'key', rawurlencode( $key ), 'https://generativelanguage.googleapis.com/v1beta/models' );
		} else {
			// OpenAI-kompatibel: Base aus endpoint ableiten.
			$base = preg_replace( '#/chat/completions$#', '', $config['endpoint'] );
			$url  = $base . '/models';
		}

		$headers = array();
		if ( 'gemini' !== $style ) {
			if ( 'anthropic' === $style ) {
				$headers['x-api-key']         = $key;
				$headers['anthropic-version'] = '2023-06-01';
			} else {
				$headers['Authorization'] = 'Bearer ' . $key;
			}
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 20,
				'headers' => $headers,
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( 'success' => false, 'message' => $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 ) {
			$msg = '';
			if ( is_array( $data ) && isset( $data['error']['message'] ) ) {
				$msg = (string) $data['error']['message'];
			} elseif ( is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) ) {
				$msg = $data['error'];
			}
			return array( 'success' => false, 'message' => '' !== $msg ? $msg : sprintf( 'HTTP %d', $code ) );
		}

		$models = array();
		if ( is_array( $data ) && isset( $data['data'] ) ) {
			foreach ( $data['data'] as $m ) {
				if ( isset( $m['id'] ) ) {
					$models[] = (string) $m['id'];
				}
			}
		} elseif ( is_array( $data ) && isset( $data['models'] ) ) {
			foreach ( $data['models'] as $m ) {
				if ( isset( $m['id'] ) ) {
					$models[] = (string) $m['id'];
				}
			}
		}

		if ( empty( $models ) ) {
			return array( 'success' => false, 'message' => 'Keine Modelle gefunden.' );
		}

		sort( $models );
		return array(
			'success' => true,
			'message' => count( $models ) . ' Modell(e) abgerufen.',
			'models'  => $models,
		);
	}

	/**
	 * Konnektivitätstest: echte Chat-Completion mit minimalem Payload.
	 *
	 * @param string $provider Anbieter-Schlüssel.
	 * @param string $model    Modell-ID.
	 * @param string $key      API-Schlüssel.
	 * @param string $base_url Basis-URL (nur custom).
	 * @return array{success:bool,message:string}
	 */
	public static function test_connection( $provider, $model, $key, $base_url = '' ) {
		if ( '' === $model ) {
			return array( 'success' => false, 'message' => 'Bitte ein Modell auswählen.' );
		}
		$providers = self::providers();
		if ( ! isset( $providers[ $provider ] ) ) {
			return array( 'success' => false, 'message' => 'Unbekannter Anbieter.' );
		}
		$config = $providers[ $provider ];
		$style  = isset( $config['style'] ) ? $config['style'] : 'openai';

		$endpoint = $config['endpoint'];
		if ( 'gemini' === $style ) {
			$endpoint = sprintf( $config['endpoint'], rawurlencode( $model ) );
		} elseif ( 'custom' === $provider ) {
			$base = untrailingslashit( $base_url );
			if ( '' === $base ) {
				return array( 'success' => false, 'message' => 'Bitte Basis-URL angeben.' );
			}
			$endpoint = $base . '/chat/completions';
		}

		$headers = array( 'Content-Type' => 'application/json' );
		$body    = '';
		if ( 'anthropic' === $style ) {
			$headers['x-api-key']         = $key;
			$headers['anthropic-version'] = '2023-06-01';
			$body = wp_json_encode(
				array(
					'model'      => $model,
					'max_tokens' => 16,
					'messages'   => array(
						array( 'role' => 'user', 'content' => 'Antworte nur mit "Hallo".' ),
					),
				)
			);
		} elseif ( 'gemini' === $style ) {
			$endpoint = add_query_arg( 'key', rawurlencode( $key ), $endpoint );
			$body     = wp_json_encode(
				array(
					'contents'         => array(
						array( 'parts' => array( array( 'text' => 'Antworte nur mit "Hallo".' ) ) ),
					),
					'generationConfig' => array( 'maxOutputTokens' => 16, 'temperature' => 0.1 ),
				)
			);
		} else {
			$headers['Authorization'] = 'Bearer ' . $key;
			$body                      = wp_json_encode(
				array(
					'model'       => $model,
					'temperature' => 0.1,
					'max_tokens'  => 16,
					'messages'    => array(
						array( 'role' => 'user', 'content' => 'Antworte nur mit "Hallo".' ),
					),
				)
			);
		}

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 25,
				'headers' => $headers,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( 'success' => false, 'message' => $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 ) {
			$msg = '';
			if ( is_array( $data ) && isset( $data['error']['message'] ) ) {
				$msg = (string) $data['error']['message'];
			} elseif ( is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) ) {
				$msg = $data['error'];
			}
			return array( 'success' => false, 'message' => '' !== $msg ? $msg : sprintf( 'HTTP %d', $code ) );
		}

		$text = self::extract_text( $style, $data );
		if ( '' === $text ) {
			return array( 'success' => true, 'message' => 'Verbindung hergestellt, aber das Modell lieferte keinen Inhalt.' );
		}
		$short = mb_substr( trim( $text ), 0, 80 );
		return array( 'success' => true, 'message' => 'Verbindung erfolgreich. API-Schlüssel gültig, Modell antwortet: ' . $short );
	}

	/* ----------------------------------------------------------------- 渲染 */

	/**
	 * 渲染 Tools 页上的诊断卡片。
	 *
	 * @return void
	 */
	public static function render_card() {
		$providers = self::providers();
		$provider  = self::provider();
		$model     = trim( (string) aac_get_option( 'ai_advisor_model', '' ) );
		$base_url  = (string) aac_get_option( 'ai_advisor_base_url', '' );
		$masked    = self::masked_key();
		$last      = get_option( self::OPT_LAST );
		?>
		<div class="aac-card" id="aac-ai-advisor">
			<h2><?php esc_html_e( 'KI-Diagnose (eigener API-Schlüssel)', 'ai-agentic-commerce-b2c' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Lassen Sie Ihre eigene KI die Shop-Daten prüfen und konkrete Verbesserungen für die Conversion vorschlagen. Der Schlüssel und die Daten bleiben auf Ihrem Server bzw. gehen direkt an den von Ihnen gewählten Anbieter – nicht an Business AI Desk. Es werden nur aggregierte Kennzahlen gesendet, keine Kunden- oder Bestelldaten.', 'ai-agentic-commerce-b2c' ); ?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="aac-ai-advisor-form">
				<?php wp_nonce_field( 'aac_save_ai_advisor' ); ?>
				<input type="hidden" name="action" value="aac_save_ai_advisor" />
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="aac-ai-provider"><?php esc_html_e( 'Anbieter', 'ai-agentic-commerce-b2c' ); ?></label></th>
						<td>
							<select id="aac-ai-provider" name="ai_advisor_provider">
								<?php foreach ( $providers as $key => $conf ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $provider, $key ); ?>><?php echo esc_html( $conf['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aac-ai-key"><?php esc_html_e( 'API-Schlüssel', 'ai-agentic-commerce-b2c' ); ?></label></th>
						<td>
							<input id="aac-ai-key" name="ai_advisor_api_key" type="password" class="regular-text" autocomplete="off"
								placeholder="<?php echo esc_attr( '' !== $masked ? $masked : 'sk-…' ); ?>" value="" />
							<button type="button" id="aac-ai-fetch" class="button button-secondary"><?php esc_html_e( 'Modelle abrufen', 'ai-agentic-commerce-b2c' ); ?></button>
							<p class="description">
								<?php esc_html_e( 'Leer lassen = gespeicherten Schlüssel beibehalten.', 'ai-agentic-commerce-b2c' ); ?>
								<label style="margin-left:8px"><input type="checkbox" name="ai_advisor_api_key" value="__remove__" /> <?php esc_html_e( 'Schlüssel entfernen', 'ai-agentic-commerce-b2c' ); ?></label>
							</p>
							<div id="aac-ai-fetch-result" class="aac-ai-test-result" style="margin-top:4px"></div>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aac-ai-model"><?php esc_html_e( 'Modell', 'ai-agentic-commerce-b2c' ); ?></label></th>
						<td>
							<span id="aac-ai-model-wrap"><?php self::render_model_field( $provider, $model ); ?></span>
							<button type="button" id="aac-ai-test" class="button button-secondary"><?php esc_html_e( 'Verbindung testen', 'ai-agentic-commerce-b2c' ); ?></button>
							<p class="description"><?php esc_html_e( 'Wählen Sie zuerst den Anbieter, geben Sie den API-Schlüssel ein und klicken Sie auf „Modelle abrufen“.', 'ai-agentic-commerce-b2c' ); ?></p>
							<div id="aac-ai-test-result" class="aac-ai-test-result" style="margin-top:4px"></div>
						</td>
					</tr>
					<tr id="aac-ai-base-row"<?php echo 'custom' !== $provider ? ' style="display:none"' : ''; ?>>
						<th scope="row"><label for="aac-ai-base"><?php esc_html_e( 'Basis-URL (eigener Endpunkt)', 'ai-agentic-commerce-b2c' ); ?></label></th>
						<td>
							<input id="aac-ai-base" name="ai_advisor_base_url" type="url" class="regular-text"
								placeholder="https://api.example.com/v1" value="<?php echo esc_attr( $base_url ); ?>" />
							<p class="description"><?php esc_html_e( 'Nur erforderlich bei „Eigener Endpunkt“.', 'ai-agentic-commerce-b2c' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Einstellungen speichern', 'ai-agentic-commerce-b2c' ), 'secondary', 'submit', false ); ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px">
				<?php wp_nonce_field( 'aac_run_ai_advisor' ); ?>
				<input type="hidden" name="action" value="aac_run_ai_advisor" />
				<button class="button button-primary" <?php disabled( ! self::has_key() ); ?>><?php esc_html_e( 'Jetzt diagnostizieren', 'ai-agentic-commerce-b2c' ); ?></button>
				<?php if ( ! self::has_key() ) : ?>
					<span class="description" style="margin-left:8px"><?php esc_html_e( 'Bitte zuerst einen API-Schlüssel speichern.', 'ai-agentic-commerce-b2c' ); ?></span>
				<?php endif; ?>
			</form>

			<?php if ( is_array( $last ) && ! empty( $last['text'] ) ) : ?>
				<hr />
				<p class="description">
					<?php
					printf(
						/* translators: 1: provider label, 2: model, 3: date/time */
						esc_html__( 'Letzte Diagnose: %1$s / %2$s am %3$s', 'ai-agentic-commerce-b2c' ),
						esc_html( isset( $providers[ $last['provider'] ] ) ? $providers[ $last['provider'] ]['label'] : (string) $last['provider'] ),
						esc_html( (string) $last['model'] ),
						esc_html( ! empty( $last['time'] ) ? wp_date( 'd.m.Y H:i', (int) $last['time'] ) : '' )
					);
					?>
				</p>
				<div class="aac-ai-result" style="white-space:pre-wrap;background:#f6f7f7;border:1px solid #dcdcde;border-radius:3px;padding:12px;max-height:520px;overflow:auto"><?php echo esc_html( (string) $last['text'] ); ?></div>
			<?php endif; ?>
		</div>
		<script>
		(function () {
			var providers = <?php echo wp_json_encode( $providers ); ?>;
			var select = document.getElementById('aac-ai-provider');
			var wrap = document.getElementById('aac-ai-model-wrap');
			var baseRow = document.getElementById('aac-ai-base-row');
			var keyInput = document.getElementById('aac-ai-key');
			var baseInput = document.getElementById('aac-ai-base');
			var fetchBtn = document.getElementById('aac-ai-fetch');
			var fetchRes = document.getElementById('aac-ai-fetch-result');
			var testBtn = document.getElementById('aac-ai-test');
			var testRes = document.getElementById('aac-ai-test-result');
			var saved = <?php echo wp_json_encode( $model ); ?>;
			var form = document.getElementById('aac-ai-advisor-form');
			var nonceField = form.querySelector('input[name=_wpnonce]');
			var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;

			function esc(s) { return String(s == null ? '' : s); }
			function nonce() { return nonceField ? nonceField.value : ''; }

			function modelInput() { return document.getElementById('aac-ai-model'); }

			function postAjax(action, data, cb) {
				data.action = action;
				data._wpnonce = nonce();
				fetch(ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {'Content-Type': 'application/x-www-form-urlencoded'},
					body: new URLSearchParams(data).toString()
				}).then(function(r){ return r.json(); }).then(cb).catch(function(){
					cb({success:false, data:{message:'Netzwerkfehler.'}});
				});
			}

			function render() {
				var key = select.value;
				var conf = providers[key] || {};
				var models = conf.models || {};
				var keys = Object.keys(models);
				var html = '';

				if (keys.length > 0) {
					html = '<select id="aac-ai-model" name="ai_advisor_model" class="regular-text">';
					html += '<option value="">' + esc(conf.default_model ? ('Standardmodell (' + conf.default_model + ')') : 'Standardmodell') + '</option>';
					for (var i = 0; i < keys.length; i++) {
						var val = keys[i];
						var sel = (saved === val) ? ' selected' : '';
						html += '<option value="' + val + '"' + sel + '>' + esc(models[val]) + '</option>';
					}
					if (saved && keys.indexOf(saved) === -1) {
						html += '<option value="' + saved + '" selected>' + esc(saved) + ' (eigener Wert)</option>';
					}
					html += '</select>';
				} else {
					html = '<input id="aac-ai-model" name="ai_advisor_model" type="text" class="regular-text" value="' + saved + '" placeholder="Modell-Name" />';
				}
				wrap.innerHTML = html;

				if (baseRow) {
					baseRow.style.display = (key === 'custom') ? '' : 'none';
				}
			}

			if (fetchBtn) {
				fetchBtn.addEventListener('click', function () {
					fetchRes.style.color = '';
					fetchRes.textContent = '… rufe Modelle ab';
					fetchBtn.disabled = true; fetchBtn.textContent = '… lädt';
					postAjax('aac_ai_advisor_fetch_models', {
						ai_advisor_provider: select.value,
						ai_advisor_api_key: keyInput.value,
						ai_advisor_base_url: baseInput ? baseInput.value : ''
					}, function (j) {
						var d = j && j.data ? j.data : {};
						if (j && j.success && Array.isArray(d.models)) {
							fetchRes.style.color = '#1a7f37';
							fetchRes.textContent = '✓ ' + (d.message || '');
							var mi = modelInput();
							var current = mi ? mi.value : '';
							var html = '<select id="aac-ai-model" name="ai_advisor_model" class="regular-text">';
							html += '<option value="">— Modell wählen —</option>';
							d.models.forEach(function (m) {
								var sel = (m === current) ? ' selected' : '';
								html += '<option value="' + m + '"' + sel + '>' + m + '</option>';
							});
							html += '</select>';
							wrap.innerHTML = html;
						} else {
							fetchRes.style.color = '#b32d2e';
							fetchRes.textContent = '✗ ' + (d.message || 'Abruf fehlgeschlagen.');
						}
						fetchBtn.disabled = false; fetchBtn.textContent = 'Modelle abrufen';
					});
				});
			}

			if (testBtn) {
				testBtn.addEventListener('click', function () {
					var mi = modelInput();
					testRes.style.color = '';
					testRes.textContent = '… teste Verbindung';
					testBtn.disabled = true; testBtn.textContent = '… testet';
					postAjax('aac_ai_advisor_test', {
						ai_advisor_provider: select.value,
						ai_advisor_model: mi ? mi.value : '',
						ai_advisor_api_key: keyInput.value,
						ai_advisor_base_url: baseInput ? baseInput.value : ''
					}, function (j) {
						var d = j && j.data ? j.data : {};
						if (j && j.success) {
							testRes.style.color = '#1a7f37';
							testRes.textContent = '✓ ' + (d.message || 'OK');
						} else {
							testRes.style.color = '#b32d2e';
							testRes.textContent = '✗ ' + (d.message || 'Verbindung fehlgeschlagen.');
						}
						testBtn.disabled = false; testBtn.textContent = 'Verbindung testen';
					});
				});
			}

			if (select) {
				select.addEventListener('change', render);
				render();
			}
		})();
		</script>
		<?php
	}

	/**
	 * 渲染模型字段（服务器端首屏，与 JS 切换保持一致）。
	 *
	 * @param string $provider 当前厂商键。
	 * @param string $model    当前保存的模型值。
	 * @return void
	 */
	private static function render_model_field( $provider, $model ) {
		$providers = self::providers();
		$conf      = isset( $providers[ $provider ] ) ? $providers[ $provider ] : $providers['openai'];
		$models    = isset( $conf['models'] ) ? (array) $conf['models'] : array();

		if ( ! empty( $models ) ) {
			$default_label = ! empty( $conf['default_model'] )
				? sprintf( 'Standardmodell (%s)', $conf['default_model'] )
				: 'Standardmodell';
			echo '<select id="aac-ai-model" name="ai_advisor_model" class="regular-text">';
			echo '<option value="">' . esc_html( $default_label ) . '</option>';
			foreach ( $models as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"';
				selected( $model, $key );
				echo '>' . esc_html( $label ) . '</option>';
			}
			if ( '' !== $model && ! array_key_exists( $model, $models ) ) {
				echo '<option value="' . esc_attr( $model ) . '" selected>' . esc_html( $model . ' (eigener Wert)' ) . '</option>';
			}
			echo '</select>';
		} else {
			echo '<input id="aac-ai-model" name="ai_advisor_model" type="text" class="regular-text" value="' . esc_attr( $model ) . '" placeholder="Modell-Name" />';
		}
	}
}
