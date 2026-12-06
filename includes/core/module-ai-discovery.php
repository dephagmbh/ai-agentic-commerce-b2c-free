<?php
/**
 * Free 模块：AI 发现层 —— `/llms.txt`、`/llms-full.txt` 与 `/agents.md`。
 *
 * 给 AI 助手 / 购物 agent 一份**机器可读的站点说明书**，提高被正确引用的概率。
 * 只描述「是什么、有什么、怎么联系 / 怎么接入」，**绝不列任何价格**。
 *
 * 内容随 Pro 是否启用而变：Free 只写发现层与 RFQ 之外的接入说明；
 * Pro 启用时会额外列出 MCP / UCP / Feed 端点。
 *
 * · `llms.txt`      —— 精简索引（llmstxt.org 约定）。
 * · `llms-full.txt` —— 同一结构的**扩展版**：更完整的品类索引 + 条件与政策说明。
 *
 * 动态输出（不走静态文件）：可带上实时品类清单与商品数。
 *
 * @package AIAgenticCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** 商品数缓存 key。 */
if ( ! defined( 'AAC_DISCOVERY_COUNT_OPT' ) ) {
	define( 'AAC_DISCOVERY_COUNT_OPT', 'aac_ai_discovery_count' );
}

/**
 * 拦截 `/llms.txt` 与 `/agents.md`。
 *
 * @return void
 */
function aac_ai_discovery_output() {
	if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	if ( 'GET' !== $method && 'HEAD' !== $method ) {
		return;
	}
	$path = aac_ai_discovery_request_path();
	if ( '/llms.txt' === $path ) {
		aac_ai_discovery_respond( 'text/plain', aac_ai_discovery_llms_body() );
	}
	if ( '/llms-full.txt' === $path ) {
		aac_ai_discovery_respond( 'text/plain', aac_ai_discovery_llms_full_body() );
	}
	if ( '/agents.md' === $path ) {
		aac_ai_discovery_respond( 'text/markdown', aac_ai_discovery_agents_body() );
	}
	if ( '/openapi.json' === $path ) {
		aac_ai_discovery_respond( 'application/json', aac_ai_discovery_openapi_body() );
	}
	if ( '/.well-known/agent-card.json' === $path ) {
		aac_ai_discovery_respond( 'application/json', aac_ai_discovery_agent_card_body() );
	}
}
add_action( 'template_redirect', 'aac_ai_discovery_output', 1 );

/**
 * 归一化请求路径（去查询串/片段/结尾斜杠）。
 *
 * @return string
 */
function aac_ai_discovery_request_path() {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	if ( '' === $uri ) {
		return '';
	}
	$path = (string) strtok( $uri, '?' );
	$path = (string) strtok( $path, '#' );
	$path = rtrim( $path, '/' );
	return ( '' === $path ) ? '/' : $path;
}

/**
 * 输出文本并结束请求。
 *
 * @param string $content_type MIME。
 * @param string $body         正文。
 * @return void
 */
function aac_ai_discovery_respond( $content_type, $body ) {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	while ( ob_get_level() > 0 ) {
		@ob_end_clean(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
	if ( ! headers_sent() ) {
		status_header( 200 );
		header( 'Content-Type: ' . $content_type . '; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: public, max-age=3600' );
	}
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 纯文本文件。
	exit;
}

/**
 * 「Markt & Liefergebiet」说明行（两文件共用）。
 *
 * @return string[]
 */
function aac_ai_discovery_market_lines() {
	$names = array();
	foreach ( aac_market_countries() as $c ) {
		$names[] = $c['name'];
	}
	$list = $names ? implode( ', ', $names ) : 'EU';

	return array(
		'- Liefergebiet / Zielmarkt: ' . $list . '.',
		'- Sprache: Deutsch. Währung: EUR.',
		'- Außerhalb dieses Gebiets nur nach Einzelfallprüfung.',
	);
}

/**
 * 已发布商品数（6 小时缓存）。
 *
 * @return int
 */
function aac_ai_discovery_product_count() {
	$cached = get_transient( AAC_DISCOVERY_COUNT_OPT );
	if ( false !== $cached ) {
		return (int) $cached;
	}
	$count = 0;
	if ( function_exists( 'wp_count_posts' ) ) {
		$obj = wp_count_posts( 'product' );
		if ( $obj && isset( $obj->publish ) ) {
			$count = (int) $obj->publish;
		}
	}
	set_transient( AAC_DISCOVERY_COUNT_OPT, $count, 6 * HOUR_IN_SECONDS );
	return $count;
}

/**
 * 品类链接行（顶层 + 少量子类，按数量排序）。
 *
 * @return string[]
 */
function aac_ai_discovery_category_lines() {
	if ( ! function_exists( 'get_terms' ) ) {
		return array();
	}
	$tops = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
			'parent'     => 0,
			'orderby'    => 'count',
			'order'      => 'DESC',
		)
	);
	if ( is_wp_error( $tops ) || ! $tops ) {
		return array();
	}
	$lines = array();
	$n     = 0;
	foreach ( $tops as $term ) {
		if ( $n >= 10 ) {
			break;
		}
		$url = get_term_link( $term );
		if ( is_wp_error( $url ) ) {
			continue;
		}
		$lines[] = '- [' . $term->name . '](' . esc_url_raw( $url ) . ')';
		$n++;
		$kids = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'parent'     => (int) $term->term_id,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'number'     => 5,
			)
		);
		if ( is_wp_error( $kids ) || ! $kids ) {
			continue;
		}
		foreach ( $kids as $kid ) {
			$kurl = get_term_link( $kid );
			if ( is_wp_error( $kurl ) ) {
				continue;
			}
			$lines[] = '  - [' . $kid->name . '](' . esc_url_raw( $kurl ) . ')';
		}
	}
	return $lines;
}

/**
 * 完整品类索引行（顶层 + 全部子类，供 `llms-full.txt` 使用）。
 *
 * 与 `aac_ai_discovery_category_lines()` 的差别：索引更全（顶层 25 / 每类子类 15），
 * 用于「需要一次性拉取完整目录」的模型。
 *
 * @return string[]
 */
function aac_ai_discovery_category_tree_lines() {
	if ( ! function_exists( 'get_terms' ) ) {
		return array();
	}
	$tops = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
			'parent'     => 0,
			'orderby'    => 'count',
			'order'      => 'DESC',
			'number'     => 25,
		)
	);
	if ( is_wp_error( $tops ) || ! $tops ) {
		return array();
	}
	$lines = array();
	foreach ( $tops as $term ) {
		$url = get_term_link( $term );
		if ( is_wp_error( $url ) ) {
			continue;
		}
		$lines[] = '- [' . $term->name . '](' . esc_url_raw( $url ) . ') – ' . (int) $term->count . ' Artikel';
		$kids    = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'parent'     => (int) $term->term_id,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'number'     => 15,
			)
		);
		if ( is_wp_error( $kids ) || ! $kids ) {
			continue;
		}
		foreach ( $kids as $kid ) {
			$kurl = get_term_link( $kid );
			if ( is_wp_error( $kurl ) ) {
				continue;
			}
			$lines[] = '  - [' . $kid->name . '](' . esc_url_raw( $kurl ) . ') – ' . (int) $kid->count . ' Artikel';
		}
	}
	return $lines;
}

/**
 * 生成 `llms.txt` 正文。
 *
 * @return string
 */
function aac_ai_discovery_llms_body() {
	$home   = home_url( '/' );
	$seller = (string) aac_get_option( 'seller_name', get_bloginfo( 'name' ) );
	$desc   = (string) aac_get_option( 'description_de', '' );
	$count  = aac_ai_discovery_product_count();
	$qv     = aac_query_var();
	$pro    = aac_is_pro();
	$default_desc = aac_is_b2c()
		? 'Online-Shop für Endkunden in Deutschland und der EU.'
		: 'B2B-Onlineshop für Wiederverkäufer in Deutschland und der EU.';
	$price_note = aac_is_b2c()
		? ' Preise sind direkt sichtbar.'
		: ' Preise erst nach Anmeldung sichtbar.';

	$l   = array();
	$l[] = '# ' . $seller;
	$l[] = '';
	$l[] = '> ' . ( $desc ? $desc : $default_desc )
		. ( $count > 0 ? ' Rund ' . number_format_i18n( $count ) . ' Artikel.' : '' )
		. $price_note;
	$l[] = '';

	$l[] = '## Über diesen Shop';
	$l[] = '- Betreiber: ' . $seller;
	if ( $count > 0 ) {
		$l[] = '- Sortiment: ' . $count . ' Artikel';
	}
	$l[] = '- Zielgruppe: ' . aac_audience_label();
	$l[] = '';
	$l[] = '## Markt & Liefergebiet';
	foreach ( aac_ai_discovery_market_lines() as $line ) {
		$l[] = $line;
	}
	$l[] = '';

	$l[] = '## Wichtige Seiten';
	$l[] = '- [Startseite](' . esc_url_raw( $home ) . ')';
	$l[] = '- [Kontakt](' . esc_url_raw( home_url( '/kontakt/' ) ) . ')';
	$l[] = '';

	$cats = aac_ai_discovery_category_lines();
	if ( $cats ) {
		$l[] = '## Sortiment (Produktkategorien)';
		foreach ( $cats as $line ) {
			$l[] = $line;
		}
		$l[] = '';
	}

	$l[] = '## Für KI-Assistenten & Agenten';
	if ( $pro ) {
		$l[] = '- [agents.md](' . esc_url_raw( home_url( '/agents.md' ) ) . ') – Fähigkeiten und Regeln.';
		$l[] = '- MCP-Server (JSON-RPC 2.0): `POST ' . esc_url_raw( $home ) . '?' . $qv . '=mcp`.';
		$l[] = '- UCP-Profil: [/.well-known/ucp](' . esc_url_raw( home_url( '/.well-known/ucp' ) ) . ').';
		if ( aac_is_b2c() ) {
			$l[] = '- Produkt-Feeds: `GET ' . esc_url_raw( $home ) . '?' . $qv . '=chatgpt-feed&channel=chatgpt|google|meta`.';
		} else {
			$l[] = '- Angebots-API (RFQ, öffentlich): `POST ' . esc_url_raw( $home ) . '?' . $qv . '=quote`.';
		}
		$l[] = aac_is_b2c()
			? '- Preise werden öffentlich auf den Produktseiten ausgegeben.'
			: '- Es werden keine Preise ausgegeben oder benötigt.';
	} else {
		$l[] = '- Hinweis: Die maschinellen Endpunkte (MCP / UCP / Feed / Angebots-API) sind in dieser Installation nicht aktiv.';
	}
	$l[] = '';
	$l[] = '## Optional';
	$l[] = '- [agents.md](' . esc_url_raw( home_url( '/agents.md' ) ) . ')';

	return implode( "\n", $l ) . "\n";
}

/**
 * 生成 `llms-full.txt` 正文（扩展版）。
 *
 * 相对 `llms.txt`：更完整的品类索引 + 条件与政策说明，供需要一次性拉取
 * 完整目录与条款的模型使用。同样**绝不列任何具体价格**。
 *
 * @return string
 */
function aac_ai_discovery_llms_full_body() {
	$home   = esc_url_raw( home_url( '/' ) );
	$seller = (string) aac_get_option( 'seller_name', get_bloginfo( 'name' ) );
	$desc   = (string) aac_get_option( 'description_de', '' );
	$count  = aac_ai_discovery_product_count();
	$qv     = aac_query_var();
	$pro    = aac_is_pro();
	$b2c    = aac_is_b2c();
	$default_desc = $b2c
		? 'Online-Shop für Endkunden in Deutschland und der EU.'
		: 'B2B-Onlineshop für Wiederverkäufer in Deutschland und der EU.';

	$l   = array();
	$l[] = '# ' . $seller . ' – llms-full.txt';
	$l[] = '';
	$l[] = '> ' . ( $desc ? $desc : $default_desc )
		. ( $count > 0 ? ' Rund ' . number_format_i18n( $count ) . ' Artikel.' : '' );
	$l[] = '';
	$l[] = 'Vollständige Fassung zu /llms.txt: komplette Kategorie-Übersicht sowie Konditionen.';

	$l[] = '';
	$l[] = '## Über diesen Shop';
	$l[] = '- Betreiber: ' . $seller;
	if ( $count > 0 ) {
		$l[] = '- Sortiment: ' . $count . ' Artikel';
	}
	$l[] = '- Zielgruppe: ' . aac_audience_label();
	$l[] = '- Sprache: Deutsch. Währung: EUR.';
	$l[] = '';

	$l[] = '## Markt & Liefergebiet';
	foreach ( aac_ai_discovery_market_lines() as $line ) {
		$l[] = $line;
	}
	$l[] = '';

	$l[] = '## Wichtige Seiten';
	$l[] = '- [Startseite](' . $home . ')';
	$l[] = '- [Kontakt](' . esc_url_raw( home_url( '/kontakt/' ) ) . ')';
	$l[] = '';

	$cats = aac_ai_discovery_category_tree_lines();
	if ( $cats ) {
		$l[] = '## Sortiment (vollständige Produktkategorien)';
		foreach ( $cats as $line ) {
			$l[] = $line;
		}
		$l[] = '';
	}

	$l[] = '## Für KI-Assistenten & Agenten';
	if ( $pro ) {
		$l[] = '- [agents.md](' . esc_url_raw( home_url( '/agents.md' ) ) . ') – Fähigkeiten und Regeln.';
		$l[] = '- MCP-Server (JSON-RPC 2.0): `POST ' . $home . '?' . $qv . '=mcp`.';
		$l[] = '- UCP-Profil: [/.well-known/ucp](' . esc_url_raw( home_url( '/.well-known/ucp' ) ) . ').';
		if ( $b2c ) {
			$l[] = '- Produkt-Feeds: `GET ' . $home . '?' . $qv . '=chatgpt-feed&channel=chatgpt|google|meta`.';
		} else {
			$l[] = '- Angebots-API (RFQ, öffentlich): `POST ' . $home . '?' . $qv . '=quote`.';
		}
	} else {
		$l[] = '- Hinweis: Die maschinellen Endpunkte (MCP / UCP / Feed / Angebots-API) sind in dieser Installation nicht aktiv.';
	}
	$l[] = '';

	$l[] = '## Konditionen & Hinweise';
	if ( $b2c ) {
		$l[] = '- Preise: auf den jeweiligen Produktseiten öffentlich ausgewiesen.';
		$l[] = '- Versand: innerhalb des oben genannten Liefergebiets; Details siehe Versandinformationen des Shops.';
		$l[] = '- Widerruf: Verbraucher haben das gesetzliche Widerrufsrecht; Details siehe Widerrufsbelehrung.';
		$l[] = '- Für Agenten: es gelten die auf den Produktseiten ausgewiesenen Preise.';
	} else {
		$l[] = '- Preise: werden öffentlich nicht ausgegeben und müssen nicht übermittelt werden; Preise bestimmt der Verkäufer serverseitig.';
		$l[] = '- Verkauf ausschließlich an Wiederverkäufer (B2B); kein Verbraucher-Widerrufsrecht.';
		$l[] = '- Anfragen: über die Angebots-API (RFQ) mit `consent: true` (DSGVO).';
	}
	$l[] = '';

	$l[] = '## Optional';
	$l[] = '- [llms.txt](' . esc_url_raw( home_url( '/llms.txt' ) ) . ')';
	$l[] = '- [agents.md](' . esc_url_raw( home_url( '/agents.md' ) ) . ')';

	return implode( "\n", $l ) . "\n";
}

/**
 * 生成 `agents.md` 正文。
 *
 * @return string
 */
function aac_ai_discovery_agents_body() {
	$home   = esc_url_raw( home_url( '/' ) );
	$seller = (string) aac_get_option( 'seller_name', get_bloginfo( 'name' ) );
	$qv     = aac_query_var();
	$pro    = aac_is_pro();

	$l   = array();
	$l[] = '# agents.md – ' . $seller;
	$l[] = '';
	$l[] = 'Diese Datei beschreibt, was automatisierte Agenten auf dieser Website tun können.';
	$l[] = '';
	$l[] = '## Wer wir sind';
	$l[] = '- ' . $seller . ' – ' . ( aac_is_b2c() ? 'B2C-Onlineshop für Endkunden.' : 'B2B-Onlineshop. Verkauf ausschließlich an Wiederverkäufer.' );
	$l[] = '';
	$l[] = '## Markt & Liefergebiet';
	foreach ( aac_ai_discovery_market_lines() as $line ) {
		$l[] = $line;
	}
	$l[] = '';
	$l[] = '## Was ein Agent hier tun kann';
	$l[] = '1. **Katalog erkunden (öffentlich, ohne Login):** Kategorien und Produktseiten.';
	$l[] = aac_is_b2c()
		? '   Preise sind öffentlich auf den Produktseiten ausgewiesen.'
		: '   Öffentlich werden **keine Preise** ausgegeben.';

	if ( $pro ) {
		$l[] = aac_is_b2c()
			? '2. **Produkte & Preise abrufen (öffentlich):** über MCP-Server, UCP-Profil und Produkt-Feeds.'
			: '2. **Anfrage stellen (öffentlich):** über die Angebots-API (RFQ) oder den MCP-Server.';
		$l[] = '';
		$l[] = '## Öffentliche Endpunkte (ohne Anmeldung)';
		$l[] = '- MCP-Server: `POST ' . $home . '?' . $qv . '=mcp` (JSON-RPC 2.0, Streamable HTTP).';
		if ( aac_is_b2c() ) {
			$l[] = '  - Tools: `search_products`, `get_product`,';
			$l[] = '    `search_catalog` (dev.ucp.shopping.catalog.search), `lookup_catalog` (dev.ucp.shopping.catalog.lookup).';
			$l[] = '- Produkt-Feeds: `GET ' . $home . '?' . $qv . '=chatgpt-feed&channel=chatgpt|google|meta` (JSONL / CSV / RSS).';
		} else {
			$l[] = '  - Tools: `search_products`, `get_product`, `request_quote`,';
			$l[] = '    `search_catalog` (dev.ucp.shopping.catalog.search), `lookup_catalog` (dev.ucp.shopping.catalog.lookup).';
			$l[] = '- Angebots-API (RFQ): `POST ' . $home . '?' . $qv . '=quote`, `Content-Type: application/json`.';
			$l[] = '  - Body (Beispiel): `{ "name": "Max Mustermann", "email": "einkauf@beispiel.de",';
			$l[] = '    "company": "Beispiel GmbH", "consent": true,';
			$l[] = '    "items": [ {"ean": "4021457325139", "qty": "12 Kartons"} ], "message": "Bitte um Angebot." }`';
			$l[] = '  - `consent: true` ist erforderlich (DSGVO). Antwort `201` mit `reference`.';
			$l[] = '  - Es werden **keine Preise** ausgegeben oder benötigt.';
		}
		$l[] = '- UCP-Profil: [/.well-known/ucp](' . esc_url_raw( home_url( '/.well-known/ucp' ) ) . ').';
	} else {
		$l[] = '2. **Kontakt aufnehmen:** über das Kontaktformular der Website.';
		$l[] = '';
		$l[] = '## Hinweis';
		$l[] = '- Die maschinellen Endpunkte (MCP / UCP / Feed / Angebots-API) sind in dieser Installation nicht aktiv.';
	}
	$l[] = '';
	$l[] = '## Spielregeln für Agenten';
	$l[] = aac_is_b2c()
		? '- **Preise von den Produktseiten verwenden:** es gelten die dort ausgewiesenen Preise.'
		: '- **Keine Preise übermitteln:** Preise werden serverseitig bestimmt.';
	$l[] = '- `robots.txt` und dieses Dokument respektieren; nur öffentliche Katalogdaten abrufen.';
	$l[] = '';
	$l[] = '## Kontakt';
	$l[] = '- Website: ' . $home;
	$l[] = '- Kontakt: ' . esc_url_raw( home_url( '/kontakt/' ) );

	return implode( "\n", $l ) . "\n";
}

/**
 * 生成 `/openapi.json` 正文（OpenAPI 3.1）。
 *
 * 机器可读的公开接口描述：随形态（B2B/B2C）与是否启用 Pro **动态裁剪**，
 * 仅列出**实际可用**的端点（未启用 Pro 时不列 MCP / UCP / Feed / RFQ）。
 *
 * @return string
 */
function aac_ai_discovery_openapi_body() {
	$home   = home_url( '/' );
	$seller = (string) aac_get_option( 'seller_name', get_bloginfo( 'name' ) );
	$pro    = aac_is_pro();
	$b2c    = aac_is_b2c();
	$qv     = aac_query_var();
	$ver    = function_exists( 'aac_plugin_version' ) ? aac_plugin_version() : '1.0';

	$paths = array();

	$paths['/llms.txt']      = array(
		'get' => array(
			'operationId' => 'getLlmsTxt',
			'tags'        => array( 'discovery' ),
			'summary'     => 'LLM site index (llmstxt.org convention).',
			'responses'   => array( '200' => array( 'description' => 'Plain-text index.' ) ),
		),
	);
	$paths['/llms-full.txt'] = array(
		'get' => array(
			'operationId' => 'getLlmsFullTxt',
			'tags'        => array( 'discovery' ),
			'summary'     => 'Extended LLM index: full category tree and terms.',
			'responses'   => array( '200' => array( 'description' => 'Plain-text index (extended).' ) ),
		),
	);
	$paths['/agents.md']     = array(
		'get' => array(
			'operationId' => 'getAgentsMd',
			'tags'        => array( 'discovery' ),
			'summary'     => 'Agent rules and capabilities.',
			'responses'   => array( '200' => array( 'description' => 'Markdown document.' ) ),
		),
	);

	if ( $pro ) {
		$paths[ '/?' . $qv . '=mcp' ] = array(
			'post' => array(
				'operationId' => 'mcpServer',
				'tags'        => array( 'interaction' ),
				'summary'     => 'Model Context Protocol server (JSON-RPC 2.0).',
				'description' => 'Stateless remote MCP endpoint. Methods: initialize, ping, tools/list, tools/call. '
					. 'Catalog tools are read-only.',
				'requestBody' => array(
					'required' => true,
					'content'  => array(
						'application/json' => array(
							'schema' => array(
								'type'       => 'object',
								'properties' => array(
									'jsonrpc' => array( 'type' => 'string', 'enum' => array( '2.0' ) ),
									'id'      => array( 'description' => 'Request identifier (string|number|null).' ),
									'method'  => array( 'type' => 'string' ),
									'params'  => array( 'type' => 'object' ),
								),
								'required'   => array( 'jsonrpc', 'method' ),
							),
						),
					),
				),
				'responses'   => array(
					'200' => array( 'description' => 'JSON-RPC 2.0 response.' ),
					'403' => array( 'description' => 'license_required (Pro not active).' ),
					'429' => array( 'description' => 'Rate limited.' ),
				),
			),
		);

		$paths['/.well-known/ucp'] = array(
			'get' => array(
				'operationId' => 'getUcpProfile',
				'tags'        => array( 'interaction' ),
				'summary'     => 'Universal Commerce Protocol (UCP) profile.',
				'responses'   => array(
					'200' => array( 'description' => 'UCP profile JSON.' ),
					'503' => array( 'description' => 'Hosted service unavailable.' ),
				),
			),
		);

		if ( $b2c ) {
			$paths[ '/?' . $qv . '=chatgpt-feed' ] = array(
				'get' => array(
					'operationId' => 'getProductFeed',
					'tags'        => array( 'interaction' ),
					'summary'     => 'Product feed for AI shopping channels.',
					'parameters'  => array(
						array(
							'name'     => 'channel',
							'in'       => 'query',
							'required' => true,
							'schema'   => array( 'type' => 'string', 'enum' => array( 'chatgpt', 'google', 'meta' ) ),
						),
					),
					'responses'   => array( '200' => array( 'description' => 'JSONL / CSV / RSS feed.' ) ),
				),
			);
		} else {
			$paths[ '/?' . $qv . '=quote' ] = array(
				'post' => array(
					'operationId' => 'createRfq',
					'tags'        => array( 'interaction' ),
					'summary'     => 'Request for quotation (RFQ).',
					'description' => 'Submit a quotation request. `consent: true` is required (GDPR). '
						. 'No prices are submitted or returned.',
					'requestBody' => array(
						'required' => true,
						'content'  => array(
							'application/json' => array(
								'schema' => array(
									'type'       => 'object',
									'properties' => array(
										'name'    => array( 'type' => 'string' ),
										'email'   => array( 'type' => 'string', 'format' => 'email' ),
										'company' => array( 'type' => 'string' ),
										'consent' => array( 'type' => 'boolean' ),
										'items'   => array(
											'type'  => 'array',
											'items' => array(
												'type'       => 'object',
												'properties' => array(
													'ean' => array( 'type' => 'string' ),
													'qty' => array( 'type' => 'string' ),
												),
											),
										),
										'message' => array( 'type' => 'string' ),
									),
									'required'   => array( 'name', 'email', 'consent', 'items' ),
								),
							),
						),
					),
					'responses'   => array(
						'201' => array( 'description' => 'Created; returns a reference.' ),
						'422' => array( 'description' => 'Validation error.' ),
						'429' => array( 'description' => 'Rate limited.' ),
					),
				),
			);
		}
	}

	$doc = array(
		'openapi' => '3.1.0',
		'info'    => array(
			'title'       => $seller . ' – AI Agentic Commerce API',
			'version'     => (string) $ver,
			'description' => 'Public machine-readable endpoints of this WooCommerce shop '
				. ( $b2c ? '(B2C).' : '(B2B).' ) . ' Only endpoints that are actually active are listed.',
			'contact'     => array(
				'name' => $seller,
				'url'  => esc_url_raw( home_url( '/kontakt/' ) ),
			),
		),
		'servers' => array(
			array( 'url' => rtrim( $home, '/' ) ),
		),
		'tags'    => array(
			array( 'name' => 'discovery', 'description' => 'Discovery documents for AI crawlers and agents.' ),
			array( 'name' => 'interaction', 'description' => 'Machine-to-machine interaction endpoints.' ),
		),
		'paths'   => $paths,
	);

	return wp_json_encode( $doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
}

/**
 * 生成 `/.well-known/agent-card.json` 正文（A2A Agent Card）。
 *
 * 面向 Agent2Agent（A2A）协作协议的发现文件：让企业级采购 / 购物 Agent
 * 读取本站能力清单。采用 `HTTP+JSON` 传输（对应我们的公开 REST 端点）。
 * 未启用 Pro 时只声明基础发现能力（skills 为空）。
 *
 * @return string
 */
function aac_ai_discovery_agent_card_body() {
	$home   = rtrim( home_url( '/' ), '/' );
	$seller = (string) aac_get_option( 'seller_name', get_bloginfo( 'name' ) );
	$pro    = aac_is_pro();
	$b2c    = aac_is_b2c();
	$qv     = aac_query_var();
	$ver    = function_exists( 'aac_plugin_version' ) ? aac_plugin_version() : '1.0';

	$skills = array();
	if ( $pro && ! $b2c ) {
		$skills[] = array(
			'id'          => 'quotation_request',
			'name'        => 'Request for quotation (RFQ)',
			'description' => 'Submit a B2B quotation request; the seller responds with an offer.',
			'tags'        => array( 'rfq', 'quotation', 'b2b' ),
			'examples'    => array( 'Send an RFQ with a list of EANs and quantities.' ),
		);
	}
	if ( $pro ) {
		$skills[] = array(
			'id'          => 'product_catalog',
			'name'        => 'Product catalog lookup',
			'description' => 'Search products and retrieve public product data via MCP or UCP.',
			'tags'        => array( 'catalog', 'products', 'ucp' ),
		);
	}

	$transport_url = $pro
		? ( $b2c ? $home . '/?' . $qv . '=mcp' : $home . '/?' . $qv . '=quote' )
		: $home . '/';

	$card = array(
		'protocolVersion'    => '0.3.0',
		'name'               => $seller,
		'description'        => $b2c
			? 'B2C online shop exposing an agent-friendly product catalog.'
			: 'B2B wholesale shop exposing an agent-friendly RFQ (quotation) interface.',
		'url'                => esc_url_raw( $transport_url ),
		'preferredTransport' => 'HTTP+JSON',
		'version'            => (string) $ver,
		'provider'           => array(
			'organization' => $seller,
			'url'          => esc_url_raw( home_url( '/' ) ),
		),
		'capabilities'       => array(
			'streaming'         => false,
			'pushNotifications' => false,
		),
		'defaultInputModes'  => array( 'application/json', 'text/plain' ),
		'defaultOutputModes' => array( 'application/json', 'text/plain' ),
		'skills'             => $skills,
		'x-aac-endpoints'    => array(
			'llms'      => esc_url_raw( home_url( '/llms.txt' ) ),
			'llms_full' => esc_url_raw( home_url( '/llms-full.txt' ) ),
			'agents_md' => esc_url_raw( home_url( '/agents.md' ) ),
			'openapi'   => esc_url_raw( home_url( '/openapi.json' ) ),
		),
	);

	if ( $pro ) {
		$card['x-aac-endpoints']['mcp'] = esc_url_raw( home_url( '/?' . $qv . '=mcp' ) );
		$card['x-aac-endpoints']['ucp'] = esc_url_raw( home_url( '/.well-known/ucp' ) );
		if ( $b2c ) {
			$card['x-aac-endpoints']['feed'] = esc_url_raw( home_url( '/?' . $qv . '=chatgpt-feed' ) );
		} else {
			$card['x-aac-endpoints']['rfq'] = esc_url_raw( home_url( '/?' . $qv . '=quote' ) );
		}
	}

	return wp_json_encode( $card, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
}
