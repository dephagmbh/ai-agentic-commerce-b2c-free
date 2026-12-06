<?php
/**
 * Plugin Name:       Business AI Desk - AI Agentic Commerce B2C
 * Plugin URI:        https://business-ai-desk.de/ai-agentic-commerce
 * Description:       Make your retail WooCommerce shop discoverable to AI assistants and shopping agents: dynamic llms.txt / llms-full.txt / agents.md / openapi.json / agent-card.json (all price-free), Organization market signals, AI crawler allow-rules and an optional bring-your-own-key product consultant.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * Author:            Business AI Desk
 * Author URI:        https://business-ai-desk.de
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ai-agentic-commerce-b2c
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:   11.3
 *
 * @package AIAgenticCommerceB2C
 *
 * ── 本插件是什么 ────────────────────────────────────────────────
 *   面向**零售（B2C）**店铺的 WordPress.org 免费发行包。只含 Free 能力：
 *   共享内核（llms.txt / agents.md / schema.org / robots.txt）+ 零售默认值
 *   + BYOK 前台商品导购。Pro 能力（MCP/UCP、商品 Feed、AI 流量归因、AI SEO、
 *   托管导购）**不包含**在本包内。
 *
 * ── 与其它发行包的关系 ─────────────────────────────────────────
 *   · 与 B2C Pro 合体包（plugin/ai-agentic-commerce-b2c）共用同一 slug、
 *     同一 Text Domain、同一 `aacb_settings` 选项，因此上传 Pro 包会**原地
 *     替换**本免费版，配置不丢失；
 *   · 与 B2B 包（ai-agentic-commerce）或 B2B Free 包（ai-agentic-commerce-free）
 *     共用 `aac_*` 函数名与 `AAC_*` 常量，故三者必须互斥：检测到冲突时本插件
 *     **不加载**，只在后台提示。
 *
 * ── 共享内核 ────────────────────────────────────────────────────
 *   plugin/_shared/aac-core（单一源）→ 由 deploy/sync-shared-core.ps1 同步到
 *   includes/core/。本包只消费、不修改，发布前请先跑同步脚本。
 *
 * ── WordPress.org 合规 ─────────────────────────────────────────
 *   · 无 `Update URI`（不得自带更新服务器）；
 *   · 无授权层、无 Pro 模块、无付费导流；
 *   · 仅有的外发请求来自用户自行配置的 BYOK 大模型 Key（用户发起、厂商直连）。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * ① 本包专属常量（唯一前缀，避免与其它变体在加载期冲突）
 * ---------------------------------------------------------------------- */

define( 'AACBF_VERSION', '1.0.0' );
define( 'AACBF_FILE', __FILE__ );
define( 'AACBF_DIR', plugin_dir_path( __FILE__ ) );

/**
 * 是否存在冲突的 AI Agentic Commerce 变体（B2B 包 / B2B Free 包 / B2C Pro 包）。
 *
 * 三者共用 aac_* 函数名与 AAC_* 常量，故必须互斥。
 *
 * @return bool
 */
function aacbf_has_conflict() {
	return defined( 'AAC_FILE' ) || defined( 'AACF_FILE' ) || defined( 'AACB_FILE' ) || class_exists( 'AAC_Plugin', false );
}

/* -------------------------------------------------------------------------
 * ② 载入共享内核 + B2C 专属 + 启动
 * ---------------------------------------------------------------------- */

/**
 * 定义共享内核契约常量并加载内核与模块。
 *
 * 共享内核（includes/core/）由 deploy/sync-shared-core.ps1 从
 * plugin/_shared/aac-core 同步而来；此处仅消费，不修改。
 *
 * @return void
 */
function aacbf_boot() {
	if ( aacbf_has_conflict() ) {
		add_action( 'admin_notices', 'aacbf_conflict_notice' );
		return;
	}

	// 共享内核契约常量（形态 = b2c）。
	define( 'AAC_VERSION', AACBF_VERSION );
	define( 'AAC_FILE', AACBF_FILE );
	define( 'AAC_DIR', AACBF_DIR );
	define( 'AAC_URL', plugin_dir_url( AACBF_FILE ) );
	define( 'AAC_BASENAME', plugin_basename( AACBF_FILE ) );
	define( 'AAC_MODE', 'b2c' );
	define( 'AAC_CORE_DIR', AACBF_DIR . 'includes/core/' );

	load_plugin_textdomain( 'ai-agentic-commerce-b2c', false, dirname( AAC_BASENAME ) . '/languages' );
	// 共享内核字符串使用 'ai-agentic-commerce' 文本域；缺失 .mo 时回退德语源串。
	load_plugin_textdomain( 'ai-agentic-commerce', false, dirname( AAC_BASENAME ) . '/languages' );

	require_once AACBF_DIR . 'includes/functions-b2c.php';
	require_once AAC_CORE_DIR . 'core.php';
	require_once AAC_CORE_DIR . 'functions-core.php';
	require_once AAC_CORE_DIR . 'class-aac-ai-advisor.php';
	require_once AAC_CORE_DIR . 'class-aac-shopping-assistant.php';
	require_once AACBF_DIR . 'includes/class-aacbf-admin.php';

	// 共享内核模块（B2C Free 层；与形态无关，与 B2C Pro 包共用同一份实现）。
	foreach ( array( 'module-ai-discovery', 'module-ai-schema', 'module-robots', 'module-ai-shopping-assistant' ) as $mod ) {
		$file = AAC_CORE_DIR . $mod . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}

	AAC_AI_Advisor::boot();
	AACBF_Admin::boot();
}
add_action( 'plugins_loaded', 'aacbf_boot', 20 );

/**
 * 冲突提示（仅当其它变体已启用时）。
 *
 * @return void
 */
function aacbf_conflict_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>';
	echo esc_html__( 'AI Agentic Commerce B2C (Free) is inactive because another AI Agentic Commerce edition is active. Deactivate the other edition to avoid duplicate functionality.', 'ai-agentic-commerce-b2c' );
	echo '</p></div>';
}

/* -------------------------------------------------------------------------
 * ③ 激活 / 停用钩子
 * ---------------------------------------------------------------------- */

register_activation_hook(
	AACBF_FILE,
	static function () {
		if ( aacbf_has_conflict() ) {
			return;
		}
		// 激活时 plugins_loaded 已过（boot 不会运行），这里自足加载所需 helper。
		require_once AACBF_DIR . 'includes/core/functions-core.php';
		require_once AACBF_DIR . 'includes/functions-b2c.php';
		if ( false === get_option( 'aacb_settings', false ) ) {
			add_option( 'aacb_settings', aac_default_settings() );
		}
	}
);

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', AACBF_FILE, true );
		}
	}
);
