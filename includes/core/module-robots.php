<?php
/**
 * Free 模块：robots.txt —— AI / LLM 爬虫白名单。
 *
 * ── 为什么 ──────────────────────────────────────────────────────
 *   AI 助手（ChatGPT / Claude / Perplexity / Gemini 等）抓取公开页面来回答
 *   用户问题并可能引用来源。要「被 AI 发现」，先得让它们的爬虫进得来。
 *   本模块通过 WordPress 的 `robots_txt` 过滤器，向动态生成的 robots.txt
 *   追加一份**显式允许**的 AI 爬虫白名单。
 *
 * ── 与静态文件的关系 ────────────────────────────────────────────
 *   若站点根目录**存在**静态 `robots.txt`，Web 服务器会直接把它当静态资源
 *   返回，PHP 不再执行 → `robots_txt` 过滤器不生效。
 *   此时本模块不做任何事（不报错）；白名单需写进那份静态文件。
 *   本模块面向「没有静态 robots.txt、由 WordPress 动态输出」的站点。
 *
 * ── 不覆盖已有规则 ──────────────────────────────────────────────
 *   只在 WordPress 生成的正文**末尾追加**一个 User-agent 组，不改动
 *   站点已有的 Disallow 规则（那些多由 SEO 插件输出）。
 *
 * @package AIAgenticCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI / LLM 爬虫 User-agent 清单（可过滤）。
 *
 * 命名分组按「同一条规则适用多个 UA」写法输出（robots.txt 允许连续多行
 * `User-agent` 后跟一组 Allow/Disallow，表示这组 UA 共用规则）。
 *
 * @return string[]
 */
function aac_robots_ai_agents() {
	$agents = apply_filters(
		'aac_robots_ai_agents',
		array(
			'GPTBot',
			'OAI-SearchBot',
			'ChatGPT-User',
			'PerplexityBot',
			'Perplexity-User',
			'ClaudeBot',
			'Claude-Web',
			'Google-Extended',
			'Applebot-Extended',
			'meta-externalagent',
		)
	);
	return array_values( array_filter( array_map( 'strval', (array) $agents ) ) );
}

/**
 * 向 robots.txt 正文追加 AI 白名单分组。
 *
 * @param string $output WordPress 已生成的 robots.txt 正文。
 * @param bool   $public 站点是否对搜索引擎公开（`blog_public`）。
 * @return string
 */
function aac_robots_append_ai( $output, $public ) {
	// 站点设为「不索引」时不追加允许规则（尊重站点主人意图）。
	if ( ! $public ) {
		return $output;
	}

	$agents = aac_robots_ai_agents();
	if ( ! $agents ) {
		return $output;
	}

	$body = (string) $output;
	if ( '' !== $body && "\n" !== substr( $body, -1 ) ) {
		$body .= "\n";
	}
	$body .= "\n";
	$body .= "# --- AI / LLM assistants: explicitly welcome ---\n";
	foreach ( $agents as $ua ) {
		$body .= 'User-agent: ' . $ua . "\n";
	}
	$body .= "Allow: /\n";

	return $body;
}
add_filter( 'robots_txt', 'aac_robots_append_ai', 20, 2 );
