<?php
/**
 * Free 模块：B2C 智能导购（前台商品推荐，BYOK）。
 *
 * 让访客用自然语言（任意语言）咨询商品，插件在**本店真实商品库**内检索候选，
 * 再由店主自己的大模型（BYOK，复用 KI-Diagnose 的 Key）推荐，避免幻觉。
 * 价格显示跟随 `price_visibility`，且绝不进入公开商品视图。
 *
 * 默认关闭：未启用时不注册前端资源、不输出组件、AJAX 直接拒绝。
 *
 * @package AIAgenticCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once AAC_CORE_DIR . 'class-aac-shopping-assistant.php';

AAC_Shopping_Assistant::boot();
