<?php
/**
 * 共享内核：跨形态公共 helper（B2B / B2C 共用，唯一实现处）。
 *
 * 这里只放**与店铺形态无关**的取数与请求工具：
 *   · 市场国家清单；· 请求工具（限速 / IP / 实例标识）；
 *   · 商品公开视图与检索（★ 白名单，绝不含价格）。
 *
 * 设置读写三件套（aac_default_settings / aac_settings / aac_get_option /
 * aac_update_settings）**不在此处**：它们由各发行包按形态提供默认值。
 * B2B 专属的 RFQ / 线索 / 报价表存储也不在此处（留在 B2B 包的 functions 里）。
 *
 * @package AIAgenticCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * ① 市场国家
 * ---------------------------------------------------------------------- */

/**
 * EU-27 国家（ISO 3166-1 alpha-2 → 德文名）。产品默认市场清单。
 *
 * ⚠️ 默认值沿用我方经验口径（德国 + EU-27），但**客户可自由改**。
 *    这是「默认」，不是「强约束」。
 *
 * @return array<string,string> code => 德文名
 */
function aac_country_names() {
	return array(
		'BE' => 'Belgien',
		'BG' => 'Bulgarien',
		'DK' => 'Dänemark',
		'DE' => 'Deutschland',
		'EE' => 'Estland',
		'FI' => 'Finnland',
		'FR' => 'Frankreich',
		'GR' => 'Griechenland',
		'IE' => 'Irland',
		'IT' => 'Italien',
		'HR' => 'Kroatien',
		'LV' => 'Lettland',
		'LT' => 'Litauen',
		'LU' => 'Luxemburg',
		'MT' => 'Malta',
		'NL' => 'Niederlande',
		'AT' => 'Österreich',
		'PL' => 'Polen',
		'PT' => 'Portugal',
		'RO' => 'Rumänien',
		'SE' => 'Schweden',
		'SK' => 'Slowakei',
		'SI' => 'Slowenien',
		'ES' => 'Spanien',
		'CZ' => 'Tschechien',
		'HU' => 'Ungarn',
		'CY' => 'Zypern',
	);
}

/**
 * 目标市场清单（code + 德文名）。默认 EU-27，可由选项覆盖。
 *
 * 供 schema.org `areaServed`、`llms.txt` / `agents.md`、商品 Feed 共用，
 * 保证「我们卖到哪些国家」在各处口径一致。
 *
 * @return array<int,array{code:string,name:string}>
 */
function aac_market_countries() {
	$codes = (array) aac_get_option( 'market_countries', array() );
	$names = aac_country_names();
	$out   = array();
	foreach ( $codes as $c ) {
		$c = strtoupper( trim( (string) $c ) );
		if ( '' === $c ) {
			continue;
		}
		$out[] = array(
			'code' => $c,
			'name' => isset( $names[ $c ] ) ? $names[ $c ] : $c,
		);
	}
	return $out;
}

/* -------------------------------------------------------------------------
 * ② 请求工具
 * ---------------------------------------------------------------------- */

/**
 * 客户端公共端点参数名（默认 `aac_api`）。
 *
 * @return string
 */
function aac_query_var() {
	$var = (string) aac_get_option( 'query_var', 'aac_api' );
	$var = preg_replace( '/[^a-z0-9_]/i', '', $var );
	return $var ? $var : 'aac_api';
}

/**
 * 客户端 IP（只信 REMOTE_ADDR，不信任可伪造的 X-Forwarded-For）。
 *
 * @return string
 */
function aac_client_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
}

/**
 * 固定窗口限速（基于 transient）。
 *
 * @param string $bucket 桶名。
 * @param int    $max    窗口内最大次数。
 * @param int    $window 窗口秒数。
 * @return bool true = 允许；false = 超限。
 */
function aac_rate_check( $bucket, $max, $window ) {
	$ip  = aac_client_ip();
	$key = 'aac_rl_' . md5( $bucket . '|' . $ip . '|' . (int) floor( time() / max( 1, $window ) ) );
	$hit = (int) get_transient( $key );
	if ( $hit >= $max ) {
		return false;
	}
	set_transient( $key, $hit + 1, $window );
	return true;
}

/**
 * 客户站点标识（instance）：sha256(site_url) 前 16 位。
 *
 * @return string
 */
function aac_instance_id() {
	return substr( hash( 'sha256', untrailingslashit( home_url() ) ), 0, 16 );
}

/* -------------------------------------------------------------------------
 * ③ 商品公开视图（★ 绝不输出价格）
 * ---------------------------------------------------------------------- */

/**
 * 判断某个 meta 键是否属「禁止读取」名单（成本 / 货源类）。
 *
 * ⚠️ 即使选项里被误填，也在这里兜底拦截 —— 货源与成本绝不外泄。
 *
 * @param string $key meta 键。
 * @return bool true = 被禁止。
 */
function aac_is_blocked_meta_key( $key ) {
	$key = strtolower( (string) $key );
	$needles = array( 'cost', 'purchase', 'einkauf', '_ek_', '_ek', 'vendor', 'supplier', 'lieferant', 'margin', 'marge', 'rohertrag', 'gross_margin' );
	foreach ( $needles as $n ) {
		if ( false !== strpos( $key, $n ) ) {
			return true;
		}
	}
	return false;
}

/**
 * 取商品 EAN / GTIN（按配置的 meta 键顺序，最后回退 SKU）。
 *
 * @param WC_Product $product 商品。
 * @return string
 */
function aac_product_ean( $product ) {
	if ( ! $product instanceof WC_Product ) {
		return '';
	}
	$keys = (array) aac_get_option( 'ean_meta_keys', array() );
	foreach ( $keys as $k ) {
		if ( '' === $k || aac_is_blocked_meta_key( $k ) ) {
			continue;
		}
		$v = $product->get_meta( $k, true );
		if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
			return trim( (string) $v );
		}
	}
	return (string) $product->get_sku();
}

/**
 * 取商品品牌（配置 meta 键 → 商品品牌分类法 → 空）。
 *
 * @param WC_Product $product 商品。
 * @return string
 */
function aac_product_brand( $product ) {
	if ( ! $product instanceof WC_Product ) {
		return '';
	}
	$keys = (array) aac_get_option( 'brand_meta_keys', array() );
	foreach ( $keys as $k ) {
		if ( '' === $k || aac_is_blocked_meta_key( $k ) ) {
			continue;
		}
		$v = $product->get_meta( $k, true );
		if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
			return trim( (string) $v );
		}
	}
	foreach ( array( 'product_brand', 'pwb-brand', 'product_brands' ) as $tax ) {
		if ( ! taxonomy_exists( $tax ) ) {
			continue;
		}
		$terms = get_the_terms( $product->get_id(), $tax );
		if ( $terms && ! is_wp_error( $terms ) ) {
			return (string) $terms[0]->name;
		}
	}
	return '';
}

/**
 * 取每箱 / 每包装数量（meta 键 → 商品属性）。
 *
 * @param WC_Product $product 商品。
 * @return int 0 = 未知。
 */
function aac_product_carton_qty( $product ) {
	if ( ! $product instanceof WC_Product ) {
		return 0;
	}
	$mk = (string) aac_get_option( 'carton_meta_key', '' );
	if ( '' !== $mk && ! aac_is_blocked_meta_key( $mk ) ) {
		$v = $product->get_meta( $mk, true );
		if ( is_numeric( $v ) && (int) $v > 0 ) {
			return (int) $v;
		}
	}
	$ak = (string) aac_get_option( 'carton_attribute', '' );
	if ( '' !== $ak ) {
		$v = $product->get_attribute( $ak );
		if ( is_numeric( $v ) && (int) $v > 0 ) {
			return (int) $v;
		}
	}
	return 0;
}

/**
 * 商品图片 URL（特色图 → 首张图库图）。
 *
 * @param WC_Product $product 商品。
 * @return string
 */
function aac_product_image( $product ) {
	if ( ! $product instanceof WC_Product ) {
		return '';
	}
	$id = $product->get_image_id();
	if ( $id ) {
		$url = wp_get_attachment_image_url( $id, 'full' );
		if ( $url ) {
			return $url;
		}
	}
	$gallery = $product->get_gallery_image_ids();
	if ( $gallery ) {
		$url = wp_get_attachment_image_url( $gallery[0], 'full' );
		if ( $url ) {
			return $url;
		}
	}
	return '';
}

/**
 * 公开商品视图（**字段白名单，绝不含价格**）。
 *
 * @param int|WC_Product $product 商品 ID 或对象。
 * @return array<string,mixed> 空数组表示商品不存在。
 */
function aac_public_product_view( $product ) {
	if ( ! $product instanceof WC_Product ) {
		$product = wc_get_product( (int) $product );
	}
	if ( ! $product || 'publish' !== $product->get_status() ) {
		return array();
	}

	$cats = array();
	foreach ( array( 'product_cat' ) as $tax ) {
		if ( ! taxonomy_exists( $tax ) ) {
			continue;
		}
		$terms = get_the_terms( $product->get_id(), $tax );
		if ( $terms && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $t ) {
				$cats[] = $t->name;
			}
		}
	}

	$short = $product->get_short_description();
	if ( '' === trim( wp_strip_all_tags( (string) $short ) ) ) {
		$short = $product->get_description();
	}
	$short = wp_strip_all_tags( (string) $short );
	if ( mb_strlen( $short ) > 500 ) {
		$short = mb_substr( $short, 0, 500 ) . '…';
	}

	return array(
		'id'                => $product->get_id(),
		'sku'               => (string) $product->get_sku(),
		'ean'               => aac_product_ean( $product ),
		'title'             => $product->get_name(),
		'brand'             => aac_product_brand( $product ),
		'url'               => get_permalink( $product->get_id() ),
		'image'             => aac_product_image( $product ),
		'in_stock'          => $product->is_in_stock(),
		'carton_qty'        => aac_product_carton_qty( $product ),
		'unit'              => (string) aac_get_option( 'unit_label', 'Stück' ),
		'categories'        => $cats,
		'description_short' => $short,
	);
}

/**
 * 搜索公开商品（按关键词 + 可选品牌），返回公开视图数组。
 *
 * @param array<string,mixed> $args q / brand / limit / page。
 * @return array<int,array<string,mixed>>
 */
function aac_search_products( $args ) {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return array();
	}
	$q     = isset( $args['q'] ) ? sanitize_text_field( (string) $args['q'] ) : '';
	$brand = isset( $args['brand'] ) ? sanitize_text_field( (string) $args['brand'] ) : '';
	$limit = isset( $args['limit'] ) ? max( 1, min( 50, (int) $args['limit'] ) ) : 10;
	$page  = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;

	$query = array(
		'status'  => 'publish',
		'limit'   => $limit,
		'page'    => $page,
		'orderby' => 'relevance',
		'return'  => 'objects',
	);
	if ( '' !== $q ) {
		$query['s'] = $q;
	}

	if ( '' !== $brand ) {
		$meta_query = array( 'relation' => 'OR' );
		foreach ( (array) aac_get_option( 'brand_meta_keys', array() ) as $k ) {
			if ( '' === $k || aac_is_blocked_meta_key( $k ) ) {
				continue;
			}
			$meta_query[] = array(
				'key'     => $k,
				'value'   => $brand,
				'compare' => 'LIKE',
			);
		}
		if ( count( $meta_query ) > 1 ) {
			$query['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}
	}

	$products = wc_get_products( $query );
	$out      = array();
	foreach ( $products as $p ) {
		$view = aac_public_product_view( $p );
		if ( $view ) {
			$out[] = $view;
		}
	}
	return $out;
}

/**
 * 按编码（EAN / SKU / 自动）查单个公开商品。
 *
 * @param string $code 编码。
 * @param string $type 'ean' | 'sku' | 'auto'。
 * @return array<string,mixed> 空数组表示未找到。
 */
function aac_find_product_by_code( $code, $type = 'auto' ) {
	$code = trim( (string) $code );
	if ( '' === $code ) {
		return array();
	}

	// SKU 优先（精确）。
	if ( 'ean' !== $type && function_exists( 'wc_get_product_id_by_sku' ) ) {
		$pid = wc_get_product_id_by_sku( $code );
		if ( $pid ) {
			$view = aac_public_product_view( $pid );
			if ( $view ) {
				return $view;
			}
		}
	}

	// EAN / GTIN 按 meta 键查。
	if ( 'sku' !== $type ) {
		$keys = (array) aac_get_option( 'ean_meta_keys', array() );
		foreach ( $keys as $k ) {
			if ( '' === $k || aac_is_blocked_meta_key( $k ) ) {
				continue;
			}
			$ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => $k,
							'value' => $code,
						),
					),
				)
			);
			if ( $ids ) {
				$view = aac_public_product_view( (int) $ids[0] );
				if ( $view ) {
					return $view;
				}
			}
		}
	}

	return array();
}
