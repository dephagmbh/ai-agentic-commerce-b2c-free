<?php
/**
 * B2C Free 发行包专属设置层（设置读写三件套 + 零售默认值）。
 *
 * ── 为什么单独放这里 ────────────────────────────────────────────
 *   共享内核（includes/core/functions-core.php）刻意**不含**设置读写，
 *   因为默认值与选项名按形态不同：B2B 包用 `aac_settings`（登录看价、最低额、
 *   B2B 专属），B2C 包用 `aacb_settings`（公开价格、无最低额、非 B2B）。
 *   内核代码只通过 aac_get_option() 读取，形态差异由本文件决定。
 *
 * ── 零售默认值原则 ─────────────────────────────────────────────
 *   price_visibility = public、min_order_enabled = false、b2b_only = false。
 *   BYOK 顾问与前台导购默认关闭（未配置前不产生任何外发请求）。
 *
 * ── 与 B2C Pro 包的关系 ────────────────────────────────────────
 *   选项名与 B2C Pro 合体包一致（`aacb_settings`），上传 Pro 包原地替换后配置
 *   不丢失。授权（license_key）与商品 Feed（feed_*）键属 Pro，不入本免费包。
 *
 * @package AIAgenticCommerceB2C
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * B2C 产品默认设置（仅 Free 层使用的键）。
 *
 * 含共享内核实际读取的全部键；不含授权与 Pro 商品 Feed 键。
 *
 * @return array<string,mixed>
 */
function aac_default_settings() {
	return array(
		// ── 通用 ──
		'query_var'               => 'aac_api',
		'seller_name'             => get_bloginfo( 'name' ),
		'description_de'          => '',
		// ── 零售核心（B2C：价格公开、无最低额、非 B2B）──
		'price_visibility'        => 'public',   // login | hidden | public
		'min_order_enabled'       => false,
		'min_order_net'           => 0,
		'b2b_only'                => false,
		// ── 市场（schema.org areaServed / 发现层共用）──
		'market_countries'        => array_keys( aac_country_names() ),
		// ── 字段映射（不同站 meta 键不同，全部可配）──
		'brand_meta_keys'         => array( '_brand', '_manufacturer' ),
		'ean_meta_keys'           => array( '_global_unique_id', '_ean', '_gtin', '_ts_gtin' ),
		'carton_meta_key'         => '',
		'carton_attribute'        => '',
		'unit_label'              => 'Stück',
		// ── KI-Diagnose (BYOK) ──
		'ai_advisor_provider'     => 'openai',
		'ai_advisor_model'        => '',
		'ai_advisor_api_key'      => '',
		'ai_advisor_base_url'     => '',
		// ── 前台商品导购 / Produktberater (BYOK) ──
		// 默认关闭：未启用时不注册前端资源、不输出组件、AJAX 直接拒绝。
		'assistant_enabled'       => false,
		'assistant_title'         => 'Produktberater',
		'assistant_greeting'      => '',
		'assistant_max_products'  => 6,
		'assistant_language_mode' => 'auto',   // auto | de
	);
}

/**
 * 读取全部设置（合并默认值）。静态缓存一次，避免重复读 option。
 *
 * @return array<string,mixed>
 */
function aac_settings() {
	if ( isset( $GLOBALS['aacb_settings_cache'] ) && is_array( $GLOBALS['aacb_settings_cache'] ) ) {
		return $GLOBALS['aacb_settings_cache'];
	}
	$saved = get_option( 'aacb_settings', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	$GLOBALS['aacb_settings_cache'] = array_merge( aac_default_settings(), $saved );
	return $GLOBALS['aacb_settings_cache'];
}

/**
 * 读取单个设置项。
 *
 * @param string $key     键。
 * @param mixed  $default 默认值（null 时用产品默认）。
 * @return mixed
 */
function aac_get_option( $key, $default = null ) {
	$all = aac_settings();
	if ( array_key_exists( $key, $all ) ) {
		return $all[ $key ];
	}
	if ( null !== $default ) {
		return $default;
	}
	$defaults = aac_default_settings();
	return isset( $defaults[ $key ] ) ? $defaults[ $key ] : null;
}

/**
 * 更新设置项（并清静态缓存）。
 *
 * @param array<string,mixed> $patch 要合并的键值。
 * @return void
 */
function aac_update_settings( array $patch ) {
	$new = array_merge( aac_settings(), $patch );
	update_option( 'aacb_settings', $new );
	$GLOBALS['aacb_settings_cache'] = $new;
}
