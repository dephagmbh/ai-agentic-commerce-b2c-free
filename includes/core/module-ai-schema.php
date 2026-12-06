<?php
/**
 * Free 模块：schema.org 市场信号 —— Organization 的 `areaServed` + `knowsLanguage`。
 *
 * ── 为什么 ──────────────────────────────────────────────────────
 *   AI 助手与搜索引擎判断「这个站卖到哪些国家」时，最可靠的机器可读信号
 *   是 schema.org 的 `areaServed`。`llms.txt` / `agents.md` 只是文字说明，
 *   而 JSON-LD 是结构化、可被 RAG / 知识图谱直接消费的。
 *
 *   本模块把 `aac_market_countries()`（默认 EU-27）写成 Organization 节点的
 *   `areaServed`，并声明站内语言 `knowsLanguage`。
 *   同源数据还被 llms.txt / agents.md / ChatGPT Feed 共用，避免口径漂移。
 *
 * ── 兼容性 ──────────────────────────────────────────────────────
 *   同时兼容两大 SEO 插件：
 *     · Yoast SEO  → 过滤器 `wpseo_schema_graph`（priority 21，晚于其内置集成）；
 *     · Rank Math  → 过滤器 `rank_math/json_ld`。
 *   两者都只改 `@type` 含 `Organization` 的节点，其他节点一律不动。
 *
 * ── 语言 ────────────────────────────────────────────────────────
 *   `knowsLanguage` 默认 `de`（德语市场）；可用过滤器 `aac_schema_languages` 覆盖。
 *
 * @package AIAgenticCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// AI SEO（每商品 LLM 摘要 + 可见 FAQ schema）：
//   · B2B 包：作为 Free 能力保持常开（现状不变）；
//   · B2C 包：作为 Pro 能力，仅授权有效时挂载；无授权时完全不加载、零外发。
if ( ! aac_is_b2c() || aac_is_pro() ) {
	require_once AAC_CORE_DIR . 'class-aac-product-content.php';
	AAC_Product_Content::boot();
}

/**
 * 站内语言清单（BCP-47 简写）。默认德语，可过滤。
 *
 * @return string[]
 */
function aac_schema_languages() {
	$langs = apply_filters( 'aac_schema_languages', array( 'de' ) );
	$langs = array_filter( array_map( 'strval', (array) $langs ) );
	return array_values( $langs );
}

/**
 * 把市场国家转换成 schema.org `areaServed` 片段。
 *
 * @return array<int,array<string,string>>
 */
function aac_schema_area_served() {
	$out = array();
	foreach ( aac_market_countries() as $c ) {
		$out[] = array(
			'@type' => 'Country',
			'name'  => $c['name'],
		);
	}
	return $out;
}

/**
 * 给一个 schema 节点数组补齐 geo 信号（原地返回新数组）。
 *
 * @param array $graph 节点图（Yoast：节点数组；Rank Math：`@graph` 数组）。
 * @return array
 */
function aac_schema_inject_geo( $graph ) {
	if ( ! is_array( $graph ) || ! $graph ) {
		return $graph;
	}
	$countries = aac_schema_area_served();
	$langs     = aac_schema_languages();

	foreach ( $graph as $i => $piece ) {
		if ( ! is_array( $piece ) || empty( $piece['@type'] ) ) {
			continue;
		}
		if ( ! in_array( 'Organization', (array) $piece['@type'], true ) ) {
			continue;
		}
		$graph[ $i ]['areaServed'] = $countries;
		if ( $langs ) {
			$graph[ $i ]['knowsLanguage'] = array_values( $langs );
		}
	}
	return $graph;
}

/**
 * Yoast SEO：schema 图过滤器。
 *
 * priority 21 晚于 Yoast 的 WooCommerce 集成（priority 10），保证不被覆盖。
 *
 * @param array $graph Yoast schema 图。
 * @return array
 */
function aac_schema_filter_wpseo( $graph ) {
	return aac_schema_inject_geo( $graph );
}
add_filter( 'wpseo_schema_graph', 'aac_schema_filter_wpseo', 21 );

/**
 * Rank Math：JSON-LD 过滤器。
 *
 * Rank Math 的结构为 `{ "@graph": [ {…}, {…} ] }`。
 *
 * @param array $data JSON-LD 数据。
 * @return array
 */
function aac_schema_filter_rankmath( $data ) {
	if ( ! is_array( $data ) || empty( $data['@graph'] ) || ! is_array( $data['@graph'] ) ) {
		return $data;
	}
	$data['@graph'] = aac_schema_inject_geo( $data['@graph'] );
	return $data;
}
add_filter( 'rank_math/json_ld', 'aac_schema_filter_rankmath', 21 );

/**
 * 兜底：若两个 SEO 插件都没装，输出一个最小 Organization JSON-LD。
 *
 * 只在站点既无 Yoast 也无 Rank Math 时生效，避免与它们重复输出。
 *
 * @return void
 */
function aac_schema_fallback_output() {
	if ( is_admin() || wp_doing_ajax() ) {
		return;
	}
	$has_yoast = defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' );
	$has_rm    = defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
	if ( $has_yoast || $has_rm ) {
		return;
	}

	$node = array(
		'@context'       => 'https://schema.org',
		'@type'          => 'Organization',
		'name'           => (string) aac_get_option( 'seller_name', get_bloginfo( 'name' ) ),
		'url'            => home_url( '/' ),
		'areaServed'     => aac_schema_area_served(),
	);
	$langs = aac_schema_languages();
	if ( $langs ) {
		$node['knowsLanguage'] = array_values( $langs );
	}

	echo '<script type="application/ld+json">' . wp_json_encode( $node ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD。
}
add_action( 'wp_head', 'aac_schema_fallback_output', 20 );
