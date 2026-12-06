<?php
/**
 * AI Agentic Commerce – 共享内核引导（B2B 与 B2C 两个发行包共用）。
 *
 * ── 这是什么 ────────────────────────────────────────────────────
 *   本目录（_shared/aac-core）是**唯一共享源**。发行时由
 *   `deploy/sync-shared-core.ps1` 复制到各发行包的 `includes/core/`，
 *   保证两个包使用同一份模块与 helper，避免复制粘贴导致口径漂移。
 *
 * ── 常量契约（由各发行包在主文件中**先**定义）──────────────────
 *   · AAC_MODE       'b2b' | 'b2c'（决定话术与默认口径）
 *   · AAC_CORE_DIR   本目录路径（供跨文件 require）
 *   · AAC_URL        发行包 URL（前端资源）
 *   · AAC_VERSION    发行包版本
 *   未定义时本文件给出安全兜底，绝不 fatal。
 *
 * @package AIAgenticCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** 店铺形态：b2b（批发 / 登录看价）| b2c（零售 / 公开价格）。 */
if ( ! defined( 'AAC_MODE' ) ) {
	define( 'AAC_MODE', 'b2b' );
}

/** 共享内核目录（各包可用常量覆盖，指向自身 includes/core/）。 */
if ( ! defined( 'AAC_CORE_DIR' ) ) {
	define( 'AAC_CORE_DIR', __DIR__ . '/' );
}

/** 共享内核版本（仅用于诊断展示，不参与更新流）。 */
if ( ! defined( 'AAC_CORE_VERSION' ) ) {
	define( 'AAC_CORE_VERSION', '1.0.0' );
}

/**
 * 当前店铺形态（可过滤）。
 *
 * @return string 'b2b' | 'b2c'
 */
function aac_mode() {
	$mode = (string) apply_filters( 'aac_mode', AAC_MODE );
	return in_array( $mode, array( 'b2b', 'b2c' ), true ) ? $mode : 'b2b';
}

/**
 * 是否 B2C（零售）形态。
 *
 * @return bool
 */
function aac_is_b2c() {
	return 'b2c' === aac_mode();
}

/**
 * Pro 能力是否启用。
 *
 * 判定顺序：开发常量 → Pro 闸门类 → false。B2C 免费包无 Pro 闸门类，
 * 因此恒为 false；将来 B2C 上 Pro 时只要引入同名闸门类即可自动生效。
 *
 * @return bool
 */
function aac_is_pro() {
	if ( defined( 'AAC_DEV_UNLOCK' ) && AAC_DEV_UNLOCK ) {
		return true;
	}
	if ( class_exists( 'AAC_Pro_Gate' ) ) {
		return (bool) AAC_Pro_Gate::is_active();
	}
	return false;
}

/**
 * 面向客群的中性称谓（用于 llms.txt / agents.md 等话术）。
 *
 * @return string
 */
function aac_audience_label() {
	return aac_is_b2c()
		? __( 'Kunden (B2C)', 'ai-agentic-commerce-b2c' )
		: __( 'Wiederverkäufer (B2B)', 'ai-agentic-commerce-b2c' );
}

/**
 * 价格可见性默认值（形态相关）。
 *
 * @return string 'public' | 'login'
 */
function aac_default_price_visibility() {
	return aac_is_b2c() ? 'public' : 'login';
}

/**
 * 后台设置页 slug（B2B 用 Tools 页，B2C 用自身设置页）。
 *
 * @return string
 */
function aac_admin_page_slug() {
	if ( class_exists( 'AAC_Tools_Admin' ) && defined( 'AAC_Tools_Admin::SLUG' ) ) {
		return (string) AAC_Tools_Admin::SLUG;
	}
	return 'aac-settings';
}

/**
 * 发行包版本（供诊断快照 / 前端资源版本号使用）。
 *
 * 各包定义 AAC_VERSION；未定义时回退内核版本，绝不 fatal。
 *
 * @return string
 */
function aac_plugin_version() {
	if ( defined( 'AAC_VERSION' ) ) {
		return (string) AAC_VERSION;
	}
	return defined( 'AAC_CORE_VERSION' ) ? (string) AAC_CORE_VERSION : '';
}
