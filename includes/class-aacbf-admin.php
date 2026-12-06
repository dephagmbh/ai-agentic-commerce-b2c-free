<?php
/**
 * B2C Free 发行包后台设置页。
 *
 * 采用**手动表单处理**（admin-post + nonce + capability），与 B2C Pro 合体包
 * 一致：单一数组 option 的字段名拼装更简单，且 patch 更新天然保留
 * KI-Diagnose 写入的 ai_advisor_* 键（Settings API 的 sanitize 会整表覆盖）。
 *
 * ── 与 B2C Pro 合体包的差别 ─────────────────────────────────────
 *   本页**不含**任何授权相关部分（Lizenzstatus / KI-Token-Kontingent /
 *   Lizenzformular）与 Pro 商品 Feed 段；这些属于 Pro，不入免费发行包。
 *   共享同一 `aacb_settings` 选项，上传 Pro 包原地替换后配置不丢失。
 *
 * @package AIAgenticCommerceB2C
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * B2C Free 设置页。
 */
final class AACBF_Admin {

	/**
	 * 注册钩子。
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_aacbf_save_settings', array( __CLASS__, 'handle_save' ) );
	}

	/**
	 * 注册设置页（与 KI-Diagnose 卡片的返回链接使用同一 slug）。
	 *
	 * @return void
	 */
	public static function menu() {
		add_options_page(
			__( 'AI Agentic Commerce B2C', 'ai-agentic-commerce-b2c' ),
			__( 'AI Agentic Commerce', 'ai-agentic-commerce-b2c' ),
			'manage_options',
			aac_admin_page_slug(),
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * 处理设置保存（patch 合并，保留未提交的键，如 ai_advisor_*）。
	 *
	 * @return void
	 */
	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Nicht erlaubt.', 'ai-agentic-commerce-b2c' ) );
		}
		check_admin_referer( 'aacbf_save_settings' );

		$in = wp_unslash( $_POST );

		// 市场国家：勾选框整表提交；隐藏字段兜底允许「全部清空」。
		if ( isset( $in['market_countries_present'] ) ) {
			$countries = isset( $in['market_countries'] ) ? (array) $in['market_countries'] : array();
		} else {
			$countries = (array) aac_get_option( 'market_countries', array() );
		}
		$countries = array_map( 'strtoupper', array_map( 'sanitize_key', $countries ) );
		$countries = array_values( array_unique( array_intersect( $countries, array_keys( aac_country_names() ) ) ) );

		$visibility = isset( $in['price_visibility'] ) ? sanitize_key( $in['price_visibility'] ) : 'public';
		if ( ! in_array( $visibility, array( 'login', 'hidden', 'public' ), true ) ) {
			$visibility = 'public';
		}

		$language = isset( $in['assistant_language_mode'] ) ? sanitize_key( $in['assistant_language_mode'] ) : 'auto';
		if ( ! in_array( $language, array( 'auto', 'de' ), true ) ) {
			$language = 'auto';
		}

		$seller = isset( $in['seller_name'] ) ? sanitize_text_field( $in['seller_name'] ) : '';
		if ( '' === $seller ) {
			$seller = get_bloginfo( 'name' );
		}

		$patch = array(
			'seller_name'             => $seller,
			'description_de'          => isset( $in['description_de'] ) ? sanitize_textarea_field( $in['description_de'] ) : '',
			'price_visibility'        => $visibility,
			'market_countries'        => $countries,
			'assistant_enabled'       => ! empty( $in['assistant_enabled'] ),
			'assistant_title'         => isset( $in['assistant_title'] ) ? sanitize_text_field( $in['assistant_title'] ) : '',
			'assistant_greeting'      => isset( $in['assistant_greeting'] ) ? sanitize_textarea_field( $in['assistant_greeting'] ) : '',
			'assistant_max_products'  => max( 1, min( 12, (int) ( isset( $in['assistant_max_products'] ) ? $in['assistant_max_products'] : 6 ) ) ),
			'assistant_language_mode' => $language,
		);
		aac_update_settings( $patch );

		wp_safe_redirect(
			add_query_arg(
				array( 'page' => aac_admin_page_slug(), 'aacb_msg' => rawurlencode( __( 'Einstellungen gespeichert.', 'ai-agentic-commerce-b2c' ) ) ),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * 渲染设置页。
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = aac_settings();

		if ( isset( $_GET['aacb_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$msg = sanitize_text_field( wp_unslash( $_GET['aacb_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( rawurldecode( $msg ) ) . '</p></div>';
		}
		if ( isset( $_GET['aac_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$msg = sanitize_text_field( wp_unslash( $_GET['aac_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( rawurldecode( $msg ) ) . '</p></div>';
		}
		if ( isset( $_GET['aac_err'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$err = sanitize_text_field( wp_unslash( $_GET['aac_err'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-error"><p>' . esc_html( rawurldecode( $err ) ) . '</p></div>';
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AI Agentic Commerce B2C', 'ai-agentic-commerce-b2c' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Machen Sie Ihren Shop für KI-Assistenten und Shopping-Agents auffindbar. Der Free-Kern ist dauerhaft kostenlos.', 'ai-agentic-commerce-b2c' ); ?>
			</p>

			<?php self::render_endpoints( $s ); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'aacbf_save_settings' ); ?>
				<input type="hidden" name="action" value="aacbf_save_settings" />

				<h2 class="title"><?php esc_html_e( 'Allgemein', 'ai-agentic-commerce-b2c' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="aacbf-seller"><?php esc_html_e( 'Shopname', 'ai-agentic-commerce-b2c' ); ?></label></th>
						<td><input id="aacbf-seller" name="seller_name" type="text" class="regular-text" value="<?php echo esc_attr( $s['seller_name'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="aacbf-description"><?php esc_html_e( 'Deutsche Shop-Beschreibung', 'ai-agentic-commerce-b2c' ); ?></label></th>
						<td><textarea id="aacbf-description" name="description_de" rows="3" class="large-text"><?php echo esc_textarea( $s['description_de'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Erscheint in llms.txt und agents.md als Kurzbeschreibung Ihres Shops.', 'ai-agentic-commerce-b2c' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Zielmärkte', 'ai-agentic-commerce-b2c' ); ?></th>
						<td>
							<fieldset>
								<input type="hidden" name="market_countries_present" value="1" />
								<legend class="screen-reader-text"><?php esc_html_e( 'Länder, in die dieser Shop liefert', 'ai-agentic-commerce-b2c' ); ?></legend>
								<?php foreach ( aac_country_names() as $code => $name ) : ?>
									<label style="display:inline-block;min-width:180px;margin:0 12px 8px 0">
										<input type="checkbox" name="market_countries[]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( $code, (array) $s['market_countries'], true ) ); ?> />
										<?php echo esc_html( $name . ' (' . $code . ')' ); ?>
									</label>
								<?php endforeach; ?>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Wird für das areaServed-Signal in den strukturierten Daten verwendet.', 'ai-agentic-commerce-b2c' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aacbf-price-visibility"><?php esc_html_e( 'Preissichtbarkeit', 'ai-agentic-commerce-b2c' ); ?></label></th>
						<td>
							<select id="aacbf-price-visibility" name="price_visibility">
								<option value="public" <?php selected( $s['price_visibility'], 'public' ); ?>><?php esc_html_e( 'Öffentlich', 'ai-agentic-commerce-b2c' ); ?></option>
								<option value="login" <?php selected( $s['price_visibility'], 'login' ); ?>><?php esc_html_e( 'Nur nach Anmeldung', 'ai-agentic-commerce-b2c' ); ?></option>
								<option value="hidden" <?php selected( $s['price_visibility'], 'hidden' ); ?>><?php esc_html_e( 'Preise ausblenden', 'ai-agentic-commerce-b2c' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Standard für einen B2C-Shop: öffentlich. Der Produktberater zeigt Preise nur gemäß dieser Einstellung.', 'ai-agentic-commerce-b2c' ); ?></p>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Produktberater', 'ai-agentic-commerce-b2c' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Berater aktivieren', 'ai-agentic-commerce-b2c' ); ?></th>
						<td>
							<label><input type="checkbox" name="assistant_enabled" value="1" <?php checked( ! empty( $s['assistant_enabled'] ) ); ?> /> <?php esc_html_e( 'Dialogischen Produktberater im Shop anzeigen', 'ai-agentic-commerce-b2c' ); ?></label>
							<p class="description"><?php esc_html_e( 'Besucher stellen Fragen in natürlicher Sprache; der Berater empfiehlt Artikel aus Ihrem echten Sortiment. Nutzt den eigenen API-Schlüssel (BYOK) aus dem Abschnitt „KI-Diagnose“ unten. Standardmäßig aus.', 'ai-agentic-commerce-b2c' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="aacbf-assistant-title"><?php esc_html_e( 'Titel', 'ai-agentic-commerce-b2c' ); ?></label></th>
						<td><input id="aacbf-assistant-title" name="assistant_title" type="text" class="regular-text" value="<?php echo esc_attr( $s['assistant_title'] ); ?>" placeholder="Produktberater" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="aacbf-assistant-greeting"><?php esc_html_e( 'Begrüßung', 'ai-agentic-commerce-b2c' ); ?></label></th>
						<td><textarea id="aacbf-assistant-greeting" name="assistant_greeting" rows="2" class="large-text" placeholder="<?php esc_attr_e( 'Leer lassen für Standardtext.', 'ai-agentic-commerce-b2c' ); ?>"><?php echo esc_textarea( $s['assistant_greeting'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="aacbf-assistant-max"><?php esc_html_e( 'Empfehlungen pro Anfrage', 'ai-agentic-commerce-b2c' ); ?></label></th>
						<td><input id="aacbf-assistant-max" name="assistant_max_products" type="number" min="1" max="12" step="1" class="small-text" value="<?php echo esc_attr( $s['assistant_max_products'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Wie viele Artikel der Berater höchstens als Kandidaten heranzieht (1–12).', 'ai-agentic-commerce-b2c' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Sprache', 'ai-agentic-commerce-b2c' ); ?></th>
						<td>
							<select name="assistant_language_mode">
								<option value="auto" <?php selected( $s['assistant_language_mode'], 'auto' ); ?>><?php esc_html_e( 'Automatisch (Sprache des Besuchers)', 'ai-agentic-commerce-b2c' ); ?></option>
								<option value="de" <?php selected( $s['assistant_language_mode'], 'de' ); ?>><?php esc_html_e( 'Immer Deutsch', 'ai-agentic-commerce-b2c' ); ?></option>
							</select>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Einstellungen speichern', 'ai-agentic-commerce-b2c' ) ); ?>
			</form>

			<?php
			if ( class_exists( 'AAC_AI_Advisor' ) ) {
				AAC_AI_Advisor::render_card();
			}
			?>

			<div class="aac-card">
				<h2><?php esc_html_e( 'Enthaltene Module', 'ai-agentic-commerce-b2c' ); ?></h2>
				<p><strong><?php esc_html_e( 'Free (dauerhaft kostenlos)', 'ai-agentic-commerce-b2c' ); ?></strong></p>
				<ul>
					<li><?php esc_html_e( 'KI-Discovery: dynamische /llms.txt, /llms-full.txt, /agents.md, /openapi.json und /.well-known/agent-card.json.', 'ai-agentic-commerce-b2c' ); ?></li>
					<li><?php esc_html_e( 'Marktsignale: schema.org areaServed und knowsLanguage.', 'ai-agentic-commerce-b2c' ); ?></li>
					<li><?php esc_html_e( 'AI-Crawler-Regeln in der von WordPress erzeugten robots.txt.', 'ai-agentic-commerce-b2c' ); ?></li>
					<li><?php esc_html_e( 'Produktberater (optional, BYOK).', 'ai-agentic-commerce-b2c' ); ?></li>
				</ul>
				<p><strong><?php esc_html_e( 'Pro (separate Ausgabe)', 'ai-agentic-commerce-b2c' ); ?></strong></p>
				<ul>
					<li><?php esc_html_e( 'Agenten-Zugang: MCP-Server und UCP-Profil.', 'ai-agentic-commerce-b2c' ); ?></li>
					<li><?php esc_html_e( 'Produkt-Feeds für ChatGPT, Google Merchant und Meta Catalog.', 'ai-agentic-commerce-b2c' ); ?></li>
					<li><?php esc_html_e( 'AI-Traffic- & Conversion-Analyse: woher KI-Besucher kommen und was sie kaufen.', 'ai-agentic-commerce-b2c' ); ?></li>
					<li><?php esc_html_e( 'KI-SEO: automatische LLM-Kurztexte je Produkt und sichtbare FAQ-Schemata.', 'ai-agentic-commerce-b2c' ); ?></li>
				</ul>
				<p class="description"><?php esc_html_e( 'Die Pro-Funktionen sind in diesem Paket nicht enthalten und werden hier nur zur Information aufgeführt.', 'ai-agentic-commerce-b2c' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * 端点一览（仅 Free 端点）。
	 *
	 * @param array<string,mixed> $s 设置。
	 * @return void
	 */
	private static function render_endpoints( $s ) {
		$home = home_url( '/' );
		$rows = array(
			array( 'llms.txt', $home . 'llms.txt' ),
			array( 'llms-full.txt', $home . 'llms-full.txt' ),
			array( 'agents.md', $home . 'agents.md' ),
			array( 'openapi.json', $home . 'openapi.json' ),
			array( 'Agent-Card (A2A)', $home . '.well-known/agent-card.json' ),
		);
		echo '<div class="aac-card"><h2>' . esc_html__( 'Endpunkte', 'ai-agentic-commerce-b2c' ) . '</h2><table class="widefat striped"><thead><tr>'
			. '<th>' . esc_html__( 'Funktion', 'ai-agentic-commerce-b2c' ) . '</th>'
			. '<th>URL</th><th>Tier</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			printf(
				'<tr><td>%s</td><td><code>%s</code></td><td>%s</td></tr>',
				esc_html( $r[0] ),
				esc_html( $r[1] ),
				esc_html__( 'Free', 'ai-agentic-commerce-b2c' )
			);
		}
		echo '</tbody></table></div>';
		echo '<p class="description">' . esc_html__( 'Alle Entdeckungs-Dokumente sind preisfrei und enthalten keine machine-ausführbaren Shopping-APIs; Preise bleiben durch Ihre WooCommerce-Einstellungen und die Preissichtbarkeit oben geregelt.', 'ai-agentic-commerce-b2c' ) . '</p>';
	}
}
