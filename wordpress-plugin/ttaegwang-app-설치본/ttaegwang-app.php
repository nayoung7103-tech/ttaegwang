<?php
/**
 * Plugin Name: 때빼고 광내고 (출시 전 버전)
 * Description: 깃허브 pre-launch 브랜치의 때광 사이트 파일을 /ttaegwang/ 주소에서 그대로 보여 주고, 후기 · 광톡 · 출시 알림을 이 워드프레스에 저장해요. 관리: 도구 > 때광 관리
 * Version: 1.3.2
 * Author: 때광 팀
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TTG_VER', '1.3.2' );
define( 'TTG_DIR', plugin_dir_path( __FILE__ ) );
define( 'TTG_URL', plugin_dir_url( __FILE__ ) );
/* 파일이 빠졌을 때 다시 받아 올 곳: 깃허브 pre-launch 브랜치 */
define( 'TTG_ASSET_SOURCES', serialize( array(
	'https://raw.githubusercontent.com/nayoung7103-tech/ttaegwang/pre-launch/',
	'https://cdn.jsdelivr.net/gh/nayoung7103-tech/ttaegwang@pre-launch/',
) ) );

/* ───────────── 주소: /ttaegwang/ (선택하면 사이트 첫 화면에도) ───────────── */

function ttg_rewrite() {
	add_rewrite_rule( '^ttaegwang/?$', 'index.php?ttg_app=1', 'top' );
}
add_action( 'init', 'ttg_rewrite' );

add_filter( 'query_vars', function ( $v ) {
	$v[] = 'ttg_app';
	return $v;
} );

add_action( 'template_redirect', function () {
	$on_front = get_option( 'ttg_front', 0 ) && ( is_front_page() || is_home() ) && ! is_paged();
	if ( ! get_query_var( 'ttg_app' ) && ! $on_front ) {
		return;
	}
	$file = TTG_DIR . 'app/index.html';
	if ( ! file_exists( $file ) ) {
		return;
	}
	$html = ttg_adapt( file_get_contents( $file ) );
	status_header( 200 );
	header( 'Content-Type: text/html; charset=utf-8' );
	echo $html; // phpcs:ignore
	exit;
}, 0 );

/**
 * 깃허브 원본(index.html)은 그대로 두고, 보여 줄 때만 워드프레스에 맞게 바꿔요.
 *  - /api/posts · /api/reviews (Netlify 함수) → /wp-json/ttaegwang/v1/…
 *  - 출시 알림 폼 (Netlify Forms, fetch('/')) → /wp-json/ttaegwang/v1/launch
 *  - img/ · fonts/ · saunas.json 같은 상대 경로 → 플러그인 폴더 주소
 */
function ttg_adapt( $h ) {
	$api = '<script>window.TTG_API=' . wp_json_encode( rest_url( 'ttaegwang/v1/' ) ) . ';var TTG_API=window.TTG_API;</script>';
	$h   = preg_replace( '/<head[^>]*>/i', '$0' . $api, $h, 1 );
	$h   = str_replace(
		array( "'/api/reviews?id='", "'/api/reviews'", "'/api/posts'", "fetch('/',", '"/api/reviews"', '"/api/posts"' ),
		array( "TTG_API+'reviews?id='", "TTG_API+'reviews'", "TTG_API+'posts'", "fetch(TTG_API+'launch',", "TTG_API+'reviews'", "TTG_API+'posts'" ),
		$h
	);
	$app = TTG_URL . 'app/';
	$h   = preg_replace( '#(["\'`(])(\./)?((?:img|fonts)/|saunas\.json)#', '${1}' . $app . '${3}', $h );
	return $h;
}

/* ───────────── 설치 · 이미지 받기 ───────────── */

register_activation_hook( __FILE__, function () {
	ttg_rewrite();
	flush_rewrite_rules();
	/* nayoung777 때광 페이지에 올라온 실제 광톡 글을 처음 한 번만 가져와요 */
	$seed = TTG_DIR . 'app/seed-posts.json';
	if ( false === get_option( 'ttg_posts', false ) && file_exists( $seed ) ) {
		$rows = json_decode( file_get_contents( $seed ), true );
		if ( is_array( $rows ) ) {
			ttg_set( 'ttg_posts', array_reverse( $rows ) );
		}
	}
	if ( ! file_exists( TTG_DIR . 'app/index.html' ) ) {
		ttg_fetch_html();
	}
	ttg_fetch_assets( false );
} );
register_deactivation_hook( __FILE__, function () {
	flush_rewrite_rules();
} );

function ttg_manifest() {
	$m = TTG_DIR . 'app/manifest.txt';
	return file_exists( $m ) ? array_filter( array_map( 'trim', file( $m ) ) ) : array();
}

function ttg_missing_assets() {
	$out = array();
	foreach ( ttg_manifest() as $rel ) {
		if ( ! file_exists( TTG_DIR . 'app/' . $rel ) || 0 === filesize( TTG_DIR . 'app/' . $rel ) ) {
			$out[] = $rel;
		}
	}
	return $out;
}

/** 빠진 파일(또는 $all 이면 전부)을 받아 와요. 결과: [받은 수, 실패 목록] */
function ttg_fetch_assets( $all ) {
	@set_time_limit( 120 );
	$list = $all ? ttg_manifest() : ttg_missing_assets();
	$ok   = 0;
	$fail = array();
	foreach ( $list as $rel ) {
		if ( ! preg_match( '#^(img|fonts)/[A-Za-z0-9_./-]+$|^saunas\.json$#', $rel ) || false !== strpos( $rel, '..' ) ) {
			continue;
		}
		$got = false;
		foreach ( unserialize( TTG_ASSET_SOURCES ) as $src ) {
			$r = wp_remote_get( $src . $rel, array( 'timeout' => 20 ) );
			if ( ! is_wp_error( $r ) && 200 === wp_remote_retrieve_response_code( $r ) && strlen( wp_remote_retrieve_body( $r ) ) > 0 ) {
				$dest = TTG_DIR . 'app/' . $rel;
				wp_mkdir_p( dirname( $dest ) );
				if ( false !== file_put_contents( $dest, wp_remote_retrieve_body( $r ) ) ) {
					$got = true;
					break;
				}
			}
		}
		if ( $got ) {
			$ok++;
		} else {
			$fail[] = $rel;
		}
	}
	return array( $ok, $fail );
}

/** 깃허브 pre-launch 브랜치의 index.html 을 새로 받아 app/index.html 로 저장해요 */
function ttg_fetch_html() {
	foreach ( unserialize( TTG_ASSET_SOURCES ) as $src ) {
		$r = wp_remote_get( $src . 'index.html', array( 'timeout' => 30 ) );
		if ( ! is_wp_error( $r ) && 200 === wp_remote_retrieve_response_code( $r ) ) {
			$h = wp_remote_retrieve_body( $r );
			if ( strlen( $h ) > 100000 && false !== stripos( $h, '<head' ) ) {
				return false !== file_put_contents( TTG_DIR . 'app/index.html', $h );
			}
		}
	}
	return false;
}

/* ───────────── 저장소 (워드프레스 옵션) ───────────── */

function ttg_get( $k, $d = array() ) {
	$v = get_option( $k, $d );
	return is_array( $v ) ? $v : $d;
}
function ttg_set( $k, $v ) {
	if ( false === get_option( $k, false ) ) {
		add_option( $k, $v, '', 'no' );
	} else {
		update_option( $k, $v, false );
	}
}
function ttg_clean( $s, $n, $keep_nl = false ) {
	$s = (string) $s;
	$s = $keep_nl ? preg_replace( '/[\x00-\x09\x0b-\x1f<>]/u', ' ', $s ) : preg_replace( '/[\x00-\x1f<>]/u', ' ', $s );
	$s = $keep_nl ? preg_replace( '/[ \t]+/u', ' ', $s ) : preg_replace( '/\s+/u', ' ', $s );
	if ( $keep_nl ) {
		$s = preg_replace( "/\n{3,}/", "\n\n", $s );
	}
	return mb_substr( trim( $s ), 0, $n );
}
function ttg_id() {
	return substr( wp_generate_uuid4(), 0, 12 );
}
function ttg_now() {
	return gmdate( 'c' );
}
function ttg_hash( $t ) {
	return hash_hmac( 'sha256', (string) $t, wp_salt( 'auth' ) );
}
function ttg_err( $msg, $code = 400 ) {
	return new WP_REST_Response( array( 'error' => $msg ), $code );
}
function ttg_ok( $d = array() ) {
	$r = new WP_REST_Response( array_merge( array( 'ok' => true ), $d ), 200 );
	$r->header( 'Cache-Control', 'no-store' );
	return $r;
}
/* 같은 곳에서 너무 많이 쓰면 잠깐 막아요 (10분에 20번) */
function ttg_rate_ok() {
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '';
	$key = 'ttg_rl_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= 20 ) {
		return false;
	}
	set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
	return true;
}

/* ───────────── REST API: /wp-json/ttaegwang/v1/ ───────────── */

add_action( 'rest_api_init', function () {
	$pub = '__return_true';
	register_rest_route( 'ttaegwang/v1', '/posts', array(
		array( 'methods' => 'GET', 'callback' => 'ttg_posts_get', 'permission_callback' => $pub ),
		array( 'methods' => 'POST', 'callback' => 'ttg_posts_post', 'permission_callback' => $pub ),
	) );
	register_rest_route( 'ttaegwang/v1', '/reviews', array(
		array( 'methods' => 'GET', 'callback' => 'ttg_reviews_get', 'permission_callback' => $pub ),
		array( 'methods' => 'POST', 'callback' => 'ttg_reviews_post', 'permission_callback' => $pub ),
	) );
	register_rest_route( 'ttaegwang/v1', '/launch', array(
		array( 'methods' => 'POST', 'callback' => 'ttg_launch_post', 'permission_callback' => $pub ),
	) );
} );

function ttg_public_post( $p ) {
	unset( $p['reports'], $p['tok'], $p['hidden'] );
	return $p;
}

function ttg_posts_get() {
	$list = array_values( array_filter( ttg_get( 'ttg_posts' ), function ( $p ) {
		return empty( $p['hidden'] );
	} ) );
	$list = array_reverse( array_slice( $list, -300 ) );
	$r    = new WP_REST_Response( array_map( 'ttg_public_post', $list ), 200 );
	$r->header( 'Cache-Control', 'no-store' );
	return $r;
}

function ttg_posts_post( WP_REST_Request $req ) {
	$b    = (array) $req->get_json_params();
	$list = ttg_get( 'ttg_posts' );
	$act  = isset( $b['action'] ) ? $b['action'] : '';

	if ( in_array( $act, array( 'like', 'report', 'delete' ), true ) ) {
		$pid = isset( $b['pid'] ) ? (string) $b['pid'] : '';
		foreach ( $list as $i => $p ) {
			if ( $p['pid'] !== $pid ) {
				continue;
			}
			if ( 'delete' === $act ) {
				if ( empty( $p['tok'] ) || empty( $b['token'] ) || ! hash_equals( $p['tok'], ttg_hash( $b['token'] ) ) ) {
					return ttg_err( '지울 수 있는 권한이 없어요', 403 );
				}
				array_splice( $list, $i, 1 );
				ttg_set( 'ttg_posts', $list );
				return ttg_ok();
			}
			if ( 'like' === $act ) {
				$list[ $i ]['likes'] = max( 0, (int) ( isset( $p['likes'] ) ? $p['likes'] : 0 ) + ( ( isset( $b['on'] ) && false === $b['on'] ) ? -1 : 1 ) );
			} else {
				$list[ $i ]['reports'] = (int) ( isset( $p['reports'] ) ? $p['reports'] : 0 ) + 1;
				if ( $list[ $i ]['reports'] >= 3 ) {
					$list[ $i ]['hidden'] = true;
				}
			}
			ttg_set( 'ttg_posts', $list );
			return ttg_ok( array( 'likes' => (int) ( isset( $list[ $i ]['likes'] ) ? $list[ $i ]['likes'] : 0 ) ) );
		}
		return ttg_err( 'not found', 404 );
	}

	if ( ! empty( $b['hp'] ) ) {
		return ttg_ok(); // 스팸 봇용 숨은 칸
	}
	if ( ! ttg_rate_ok() ) {
		return ttg_err( '잠시 뒤에 다시 올려 주세요', 429 );
	}
	$cats  = array( '사담', '꿀팁', '질문', '같이 가요' );
	$cat   = ( isset( $b['cat'] ) && in_array( $b['cat'], $cats, true ) ) ? $b['cat'] : '사담';
	$title = str_replace( "\n", ' ', ttg_clean( isset( $b['title'] ) ? $b['title'] : '', 40 ) );
	$body  = ttg_clean( isset( $b['body'] ) ? $b['body'] : '', 1000, true );
	if ( '' === $title ) {
		return ttg_err( '제목을 입력해 주세요' );
	}
	if ( mb_strlen( $body ) < 5 ) {
		return ttg_err( '내용을 5자 이상 써 주세요' );
	}
	if ( count( $list ) >= 5000 ) {
		return ttg_err( '글이 너무 많아요', 429 );
	}
	$token = wp_generate_password( 24, false );
	$nick  = ttg_clean( isset( $b['nick'] ) ? $b['nick'] : '', 12 );
	$p     = array(
		'pid'   => ttg_id(),
		'cat'   => $cat,
		'title' => $title,
		'body'  => $body,
		'tag'   => ttg_clean( isset( $b['tag'] ) ? $b['tag'] : '', 60 ),
		'nick'  => '' !== $nick ? $nick : '광내러 온 손님',
		'likes' => 0,
		'at'    => ttg_now(),
		'tok'   => ttg_hash( $token ),
	);
	$list[] = $p;
	ttg_set( 'ttg_posts', $list );
	return ttg_ok( array( 'post' => ttg_public_post( $p ), 'token' => $token ) );
}

function ttg_valid_sauna_id( $id ) {
	return (bool) preg_match( '/^[0-9A-Za-z-]{6,40}$/', $id );
}

function ttg_reviews_get( WP_REST_Request $req ) {
	$id = (string) $req->get_param( 'id' );
	if ( '' !== $id ) {
		if ( ! ttg_valid_sauna_id( $id ) ) {
			return ttg_err( 'bad id' );
		}
		$all  = ttg_get( 'ttg_reviews' );
		$list = isset( $all[ $id ] ) ? $all[ $id ] : array();
		$out  = array();
		foreach ( $list as $r ) {
			if ( empty( $r['hidden'] ) ) {
				unset( $r['reports'], $r['tok'], $r['hidden'] );
				$out[] = $r;
			}
		}
		$res = new WP_REST_Response( $out, 200 );
	} else {
		$res = new WP_REST_Response( (object) ttg_get( 'ttg_rv_summary' ), 200 );
	}
	$res->header( 'Cache-Control', 'no-store' );
	return $res;
}

function ttg_rebuild_summary( $id, $list ) {
	$sum   = ttg_get( 'ttg_rv_summary' );
	$shown = array_values( array_filter( $list, function ( $r ) {
		return empty( $r['hidden'] );
	} ) );
	if ( ! $shown ) {
		unset( $sum[ $id ] );
	} else {
		$fac = array();
		$st  = 0;
		$pr  = array();
		foreach ( $shown as $r ) {
			$st += (int) $r['stars'];
			foreach ( (array) $r['fac'] as $f ) {
				$fac[ $f ] = ( isset( $fac[ $f ] ) ? $fac[ $f ] : 0 ) + 1;
			}
			if ( ! empty( $r['price'] ) ) {
				$pr[] = (int) $r['price'];
			}
		}
		$sum[ $id ] = array( 'n' => count( $shown ), 'sum' => $st, 'fac' => (object) $fac, 'pr' => array_slice( $pr, -20 ) );
	}
	ttg_set( 'ttg_rv_summary', $sum );
}

function ttg_reviews_post( WP_REST_Request $req ) {
	$b  = (array) $req->get_json_params();
	$id = isset( $b['id'] ) ? (string) $b['id'] : '';
	if ( ! ttg_valid_sauna_id( $id ) ) {
		return ttg_err( 'bad id' );
	}
	$all  = ttg_get( 'ttg_reviews' );
	$list = isset( $all[ $id ] ) ? $all[ $id ] : array();
	$act  = isset( $b['action'] ) ? $b['action'] : '';

	if ( 'report' === $act || 'delete' === $act ) {
		$rid = isset( $b['rid'] ) ? (string) $b['rid'] : '';
		foreach ( $list as $i => $r ) {
			if ( $r['rid'] !== $rid ) {
				continue;
			}
			if ( 'delete' === $act ) {
				if ( empty( $r['tok'] ) || empty( $b['token'] ) || ! hash_equals( $r['tok'], ttg_hash( $b['token'] ) ) ) {
					return ttg_err( '지울 수 있는 권한이 없어요', 403 );
				}
				array_splice( $list, $i, 1 );
			} else {
				$list[ $i ]['reports'] = (int) ( isset( $r['reports'] ) ? $r['reports'] : 0 ) + 1;
				if ( $list[ $i ]['reports'] >= 3 ) {
					$list[ $i ]['hidden'] = true;
				}
			}
			$all[ $id ] = $list;
			ttg_set( 'ttg_reviews', $all );
			ttg_rebuild_summary( $id, $list );
			return ttg_ok();
		}
		return ttg_err( 'not found', 404 );
	}

	if ( ! empty( $b['hp'] ) ) {
		return ttg_ok();
	}
	if ( ! ttg_rate_ok() ) {
		return ttg_err( '잠시 뒤에 다시 올려 주세요', 429 );
	}
	$stars = (int) round( isset( $b['stars'] ) ? (float) $b['stars'] : 0 );
	$text  = ttg_clean( isset( $b['text'] ) ? $b['text'] : '', 500 );
	if ( $stars < 1 || $stars > 5 ) {
		return ttg_err( '별점을 골라 주세요' );
	}
	if ( mb_strlen( $text ) < 10 ) {
		return ttg_err( '후기를 10자 이상 써 주세요' );
	}
	$FAC  = array( 'hot', 'cold', 'dry', 'wet', 'scrub', 'snack', 'jjim', 'sleep', 'egg', 'park' );
	$fac  = array_values( array_unique( array_intersect( (array) ( isset( $b['fac'] ) ? $b['fac'] : array() ), $FAC ) ) );
	$tags = array();
	foreach ( (array) ( isset( $b['tags'] ) ? $b['tags'] : array() ) as $t ) {
		$t = ttg_clean( $t, 20 );
		if ( '' !== $t && ! in_array( $t, $tags, true ) ) {
			$tags[] = $t;
		}
	}
	$tags  = array_slice( $tags, 0, 8 );
	$nick  = ttg_clean( isset( $b['nick'] ) ? $b['nick'] : '', 12 );
	$p     = (int) preg_replace( '/[^0-9]/', '', (string) ( isset( $b['price'] ) ? $b['price'] : '' ) );
	$price = ( $p >= 1000 && $p <= 200000 ) ? $p : null;
	if ( count( $list ) >= 2000 ) {
		return ttg_err( '후기가 너무 많아요', 429 );
	}
	$first = true;
	foreach ( $list as $x ) {
		if ( empty( $x['hidden'] ) ) {
			$first = false;
			break;
		}
	}
	$token = wp_generate_password( 24, false );
	$r     = array(
		'rid'   => ttg_id(),
		'stars' => $stars,
		'text'  => $text,
		'fac'   => $fac,
		'tags'  => $tags,
		'nick'  => '' !== $nick ? $nick : '광내러 온 손님',
		'price' => $price,
		'at'    => ttg_now(),
		'first' => $first,
		'tok'   => ttg_hash( $token ),
	);
	$list[]     = $r;
	$all[ $id ] = $list;
	ttg_set( 'ttg_reviews', $all );
	ttg_rebuild_summary( $id, $list );
	unset( $r['tok'] );
	return ttg_ok( array( 'review' => $r, 'token' => $token ) );
}

function ttg_launch_post( WP_REST_Request $req ) {
	$b = $req->get_body_params();
	if ( ! $b ) {
		$b = (array) $req->get_json_params();
	}
	if ( ! empty( $b['bot-field'] ) ) {
		return ttg_ok();
	}
	$email = sanitize_email( isset( $b['email'] ) ? $b['email'] : '' );
	if ( ! is_email( $email ) ) {
		return ttg_err( '이메일 주소를 확인해 주세요' );
	}
	if ( empty( $b['agree'] ) ) {
		return ttg_err( '개인정보 수집·이용에 동의해 주세요' );
	}
	if ( ! ttg_rate_ok() ) {
		return ttg_err( '잠시 뒤에 다시 신청해 주세요', 429 );
	}
	$list = ttg_get( 'ttg_launch' );
	foreach ( $list as $x ) {
		if ( strtolower( $x['email'] ) === strtolower( $email ) ) {
			return ttg_ok( array( 'dup' => true ) );
		}
	}
	if ( count( $list ) >= 20000 ) {
		return ttg_err( '신청이 너무 많아요', 429 );
	}
	$list[] = array( 'email' => $email, 'source' => ttg_clean( isset( $b['source'] ) ? $b['source'] : '', 30 ), 'at' => ttg_now() );
	ttg_set( 'ttg_launch', $list );
	return ttg_ok();
}

/* ───────────── 관리 화면: 도구 > 때광 관리 ───────────── */

add_action( 'admin_menu', function () {
	add_management_page( '때광 관리', '때광 관리', 'manage_options', 'ttaegwang', 'ttg_admin_page' );
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $l ) {
	array_unshift( $l, '<a href="' . esc_url( admin_url( 'tools.php?page=ttaegwang' ) ) . '">관리</a>', '<a href="' . esc_url( home_url( '/ttaegwang/' ) ) . '" target="_blank">사이트 보기</a>' );
	return $l;
} );

add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$miss = ttg_missing_assets();
	if ( ! file_exists( TTG_DIR . 'app/index.html' ) ) {
		$miss[] = 'index.html';
	}
	if ( $miss ) {
		echo '<div class="notice notice-warning"><p>때광: 페이지·이미지·글꼴 파일 ' . count( $miss ) . '개를 아직 받지 못했어요. <a href="' . esc_url( admin_url( 'tools.php?page=ttaegwang' ) ) . '">도구 &gt; 때광 관리</a>에서 \'이미지 다시 받기\'를 눌러 주세요.</p></div>';
	}
} );

function ttg_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$msg = '';
	if ( isset( $_POST['ttg_do'] ) && check_admin_referer( 'ttg_admin' ) ) {
		$do = sanitize_key( $_POST['ttg_do'] );
		if ( 'assets' === $do ) {
			if ( ! empty( $_POST['all'] ) || ! file_exists( TTG_DIR . 'app/index.html' ) ) {
				$msg .= ttg_fetch_html() ? '페이지(index.html)를 새로 받았어요. ' : '페이지(index.html)를 받지 못했어요. ';
			}
			list( $ok, $fail ) = ttg_fetch_assets( ! empty( $_POST['all'] ) );
			$msg .= "파일 {$ok}개를 받았어요." . ( $fail ? ' 실패: ' . esc_html( implode( ', ', $fail ) ) : '' );
		} elseif ( 'front' === $do ) {
			update_option( 'ttg_front', empty( $_POST['front'] ) ? 0 : 1 );
			$msg = '저장했어요.';
		} elseif ( 'post' === $do ) {
			$pid  = sanitize_text_field( wp_unslash( $_POST['pid'] ) );
			$list = ttg_get( 'ttg_posts' );
			foreach ( $list as $i => $p ) {
				if ( $p['pid'] === $pid ) {
					if ( 'delete' === $_POST['act'] ) {
						array_splice( $list, $i, 1 );
					} else {
						$list[ $i ]['hidden'] = empty( $p['hidden'] );
						$list[ $i ]['reports'] = 0;
					}
					break;
				}
			}
			ttg_set( 'ttg_posts', $list );
			$msg = '광톡 글을 바꿨어요.';
		} elseif ( 'review' === $do ) {
			$id  = sanitize_text_field( wp_unslash( $_POST['sid'] ) );
			$rid = sanitize_text_field( wp_unslash( $_POST['rid'] ) );
			$all = ttg_get( 'ttg_reviews' );
			if ( isset( $all[ $id ] ) ) {
				foreach ( $all[ $id ] as $i => $r ) {
					if ( $r['rid'] === $rid ) {
						if ( 'delete' === $_POST['act'] ) {
							array_splice( $all[ $id ], $i, 1 );
						} else {
							$all[ $id ][ $i ]['hidden'] = empty( $r['hidden'] );
							$all[ $id ][ $i ]['reports'] = 0;
						}
						break;
					}
				}
				ttg_set( 'ttg_reviews', $all );
				ttg_rebuild_summary( $id, $all[ $id ] );
			}
			$msg = '후기를 바꿨어요.';
		} elseif ( 'launch_del' === $do ) {
			$em   = sanitize_email( wp_unslash( $_POST['email'] ) );
			$list = array_values( array_filter( ttg_get( 'ttg_launch' ), function ( $x ) use ( $em ) {
				return $x['email'] !== $em;
			} ) );
			ttg_set( 'ttg_launch', $list );
			$msg = '이메일을 지웠어요.';
		}
	}
	$nonce = wp_nonce_field( 'ttg_admin', '_wpnonce', true, false );
	$btn   = function ( $fields, $label, $confirm = '' ) use ( $nonce ) {
		$h = '<form method="post" style="display:inline">' . $nonce;
		foreach ( $fields as $k => $v ) {
			$h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		$oc = $confirm ? ' onclick="return confirm(\'' . esc_js( $confirm ) . '\')"' : '';
		return $h . '<button class="button button-small"' . $oc . '>' . esc_html( $label ) . '</button></form> ';
	};
	$miss = ttg_missing_assets();
	echo '<div class="wrap"><h1>때광 관리</h1>';
	if ( $msg ) {
		echo '<div class="notice notice-success"><p>' . $msg . '</p></div>';
	}
	echo '<p>사이트 주소: <a href="' . esc_url( home_url( '/ttaegwang/' ) ) . '" target="_blank">' . esc_html( home_url( '/ttaegwang/' ) ) . '</a></p>';

	echo '<h2>사이트 설정</h2><form method="post">' . $nonce . '<input type="hidden" name="ttg_do" value="front"><label><input type="checkbox" name="front" value="1" ' . checked( get_option( 'ttg_front', 0 ), 1, false ) . '> 사이트 첫 화면(' . esc_html( home_url( '/' ) ) . ')에서도 때광을 보여 주기</label> <button class="button">저장</button></form>';

	echo '<h2>이미지 · 글꼴</h2><p>' . ( $miss ? '빠진 파일 ' . count( $miss ) . '개' : '모든 파일이 준비됐어요 (' . count( ttg_manifest() ) . '개).' ) . '</p>';
	echo $btn( array( 'ttg_do' => 'assets' ), '빠진 파일 받기' ) . $btn( array( 'ttg_do' => 'assets', 'all' => 1 ), '깃허브에서 전부 다시 받기' );

	$posts = array_reverse( ttg_get( 'ttg_posts' ) );
	echo '<h2>광톡 글 (' . count( $posts ) . ')</h2><table class="widefat striped"><thead><tr><th>날짜</th><th>분류</th><th>제목 / 내용</th><th>닉네임</th><th>좋아요</th><th>신고</th><th>상태</th><th></th></tr></thead><tbody>';
	foreach ( $posts as $p ) {
		echo '<tr><td>' . esc_html( get_date_from_gmt( $p['at'], 'Y-m-d H:i' ) ) . '</td><td>' . esc_html( $p['cat'] ) . '</td><td><b>' . esc_html( $p['title'] ) . '</b><br><small>' . nl2br( esc_html( mb_substr( $p['body'], 0, 200 ) ) ) . '</small></td><td>' . esc_html( $p['nick'] ) . '</td><td>' . (int) ( isset( $p['likes'] ) ? $p['likes'] : 0 ) . '</td><td>' . (int) ( isset( $p['reports'] ) ? $p['reports'] : 0 ) . '</td><td>' . ( empty( $p['hidden'] ) ? '보임' : '<b>숨김</b>' ) . '</td><td>'
			. $btn( array( 'ttg_do' => 'post', 'pid' => $p['pid'], 'act' => 'toggle' ), empty( $p['hidden'] ) ? '숨기기' : '다시 보이기' )
			. $btn( array( 'ttg_do' => 'post', 'pid' => $p['pid'], 'act' => 'delete' ), '삭제', '이 글을 지울까요? 되돌릴 수 없어요.' ) . '</td></tr>';
	}
	echo '</tbody></table>';

	$all = ttg_get( 'ttg_reviews' );
	$cnt = 0;
	foreach ( $all as $l ) {
		$cnt += count( $l );
	}
	echo '<h2>사우나 후기 (' . $cnt . ')</h2><table class="widefat striped"><thead><tr><th>날짜</th><th>사우나 ID</th><th>별점</th><th>후기</th><th>입장료</th><th>닉네임</th><th>신고</th><th>상태</th><th></th></tr></thead><tbody>';
	foreach ( $all as $sid => $l ) {
		foreach ( array_reverse( $l ) as $r ) {
			echo '<tr><td>' . esc_html( get_date_from_gmt( $r['at'], 'Y-m-d H:i' ) ) . '</td><td>' . esc_html( $sid ) . '</td><td>' . (int) $r['stars'] . '</td><td>' . esc_html( $r['text'] ) . '</td><td>' . ( $r['price'] ? number_format( $r['price'] ) . '원' : '-' ) . '</td><td>' . esc_html( $r['nick'] ) . '</td><td>' . (int) ( isset( $r['reports'] ) ? $r['reports'] : 0 ) . '</td><td>' . ( empty( $r['hidden'] ) ? '보임' : '<b>숨김</b>' ) . '</td><td>'
				. $btn( array( 'ttg_do' => 'review', 'sid' => $sid, 'rid' => $r['rid'], 'act' => 'toggle' ), empty( $r['hidden'] ) ? '숨기기' : '다시 보이기' )
				. $btn( array( 'ttg_do' => 'review', 'sid' => $sid, 'rid' => $r['rid'], 'act' => 'delete' ), '삭제', '이 후기를 지울까요? 되돌릴 수 없어요.' ) . '</td></tr>';
		}
	}
	echo '</tbody></table>';

	$launch = array_reverse( ttg_get( 'ttg_launch' ) );
	echo '<h2>출시 알림 신청 (' . count( $launch ) . ')</h2><p><small>출시 안내를 보낸 뒤에는 개인정보 안내대로 바로 지워 주세요.</small></p><table class="widefat striped"><thead><tr><th>날짜</th><th>이메일</th><th>신청한 곳</th><th></th></tr></thead><tbody>';
	foreach ( $launch as $x ) {
		echo '<tr><td>' . esc_html( get_date_from_gmt( $x['at'], 'Y-m-d H:i' ) ) . '</td><td>' . esc_html( $x['email'] ) . '</td><td>' . esc_html( $x['source'] ) . '</td><td>' . $btn( array( 'ttg_do' => 'launch_del', 'email' => $x['email'] ), '삭제', '이 이메일을 지울까요?' ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
}
