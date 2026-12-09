<?php
/**
 * Plugin Name: 때빼고 광내고 (출시 전 버전)
 * Description: 깃허브 pre-launch 브랜치의 때광 사이트 파일을 /ttaegwang/ 주소에서 그대로 보여 주고, 후기 · 광톡 · 출시 알림 · 회원(카카오 로그인, 이메일 사전 가입) · 찜 · 광일기를 이 워드프레스에 저장해요. 관리: 도구 > 때광 관리
 * Version: 1.5.0
 * Author: 때광 팀
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TTG_VER', '1.5.0' );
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
	add_rewrite_rule( '^ttaegwang/diary/?$', 'index.php?ttg_app=diary', 'top' );
	add_rewrite_rule( '^ttaegwang/auth/kakao/?$', 'index.php?ttg_auth=start', 'top' );
	add_rewrite_rule( '^ttaegwang/auth/kakao/callback/?$', 'index.php?ttg_auth=callback', 'top' );
}
add_action( 'init', 'ttg_rewrite' );
/* 플러그인 파일만 바꿔 올려도 새 주소(카카오 로그인)가 바로 작동하게 해요 */
add_action( 'init', function () {
	if ( get_option( 'ttg_rw_ver' ) !== TTG_VER ) {
		flush_rewrite_rules( false );
		update_option( 'ttg_rw_ver', TTG_VER );
	}
}, 99 );

add_filter( 'query_vars', function ( $v ) {
	$v[] = 'ttg_app';
	$v[] = 'ttg_auth';
	return $v;
} );

add_action( 'template_redirect', function () {
	$auth = get_query_var( 'ttg_auth' );
	if ( 'start' === $auth ) {
		ttg_kakao_start();
	} elseif ( 'callback' === $auth ) {
		ttg_kakao_callback();
	}
	if ( 'diary' === get_query_var( 'ttg_app' ) ) {
		ttg_serve_diary();
	}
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
	$api = '<script>window.TTG_API=' . wp_json_encode( rest_url( 'ttaegwang/v1/' ) ) . ';var TTG_API=window.TTG_API;window.TTG_KAKAO=' . wp_json_encode( home_url( '/ttaegwang/auth/kakao/' ) ) . ';</script>';
	$h   = preg_replace( '/<head[^>]*>/i', '$0' . $api, $h, 1 );
	$h   = str_replace(
		array( "'/api/reviews?id='", "'/api/reviews'", "'/api/posts'", "fetch('/',", '"/api/reviews"', '"/api/posts"', "'/api/me'", "'/api/popular?all=1'", "'/api/views'", "location.href='/api/auth/kakao'" ),
		array( "TTG_API+'reviews?id='", "TTG_API+'reviews'", "TTG_API+'posts'", "fetch(TTG_API+'launch',", "TTG_API+'reviews'", "TTG_API+'posts'", "TTG_API+'me'", "TTG_API+'popular?all=1'", "TTG_API+'views'", "location.href=window.TTG_KAKAO" ),
		$h
	);
	/* 아티팩트 미리보기용 가짜 회원 기능은 워드프레스에서는 항상 꺼요 */
	$h   = str_replace( '(function(){if(/netlify\.app$|ttaegwang/.test(location.hostname))return;', '(function(){return;', $h );
	/* 개인정보처리방침: 저장 위치를 넷리파이(미국) → 카페24 워드프레스(국내)로 */
	$h   = preg_replace(
		'#<h4>5\. 처리 위탁 및 국외 이전</h4>\s*<ul>.*?</ul>#su',
		'<h4>5. 처리 위탁</h4><ul><li>카페24(주) · 웹사이트(워드프레스) 운영과 신청 · 회원 정보 저장 · 국내 서버에 보관 · 보유 기간은 3번과 같아요</li><li>카카오 로그인을 쓰면 (주)카카오에서 회원번호 · 닉네임 · 이메일(동의한 경우)을 받아 회원 식별에만 써요</li></ul>',
		$h,
		1
	);
	/* 마이광 › 나의 광나는 일기 = 새 광일기 화면(따로 된 페이지를 안에 넣어 보여 줘요) */
	$frame = '<div class="tg-dyframe"><iframe src="' . esc_url( home_url( '/ttaegwang/diary/?embed=1' ) ) . '" title="광일기" loading="lazy"></iframe></div>';
	$h     = str_replace( 'diary:()=>{const now=new Date()', 'diary:()=>' . wp_json_encode( $frame ) . ',_oldDiary:()=>{const now=new Date()', $h );
	$h     = preg_replace( '#</head>#i', '<style>.tg-dyframe{display:flex;justify-content:center}.tg-dyframe iframe{width:390px;max-width:100%;height:844px;border:0;border-radius:28px;box-shadow:0 10px 40px rgba(0,0,0,.10);background:#FAFAF7}</style></head>', $h, 1 );
	/* 카카오 로그인이 실패하고 돌아왔을 때 안내 */
	$fail = '<script>(function(){var m={fail:"카카오 로그인을 마치지 못했어요. 잠시 뒤 다시 시도해 주세요",cancel:"카카오 로그인을 취소했어요"};var h=location.hash.match(/login=(fail|cancel)/);if(!h)return;addEventListener("load",function(){setTimeout(function(){try{toast(m[h[1]])}catch(_){}},300);history.replaceState(null,"",location.pathname+"#home")})})();</script>';
	$h   = preg_replace( '#</body>#i', $fail . '</body>', $h, 1 );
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
	register_rest_route( 'ttaegwang/v1', '/me', array(
		array( 'methods' => 'GET', 'callback' => 'ttg_me_get', 'permission_callback' => $pub ),
		array( 'methods' => 'POST', 'callback' => 'ttg_me_post', 'permission_callback' => $pub ),
	) );
	register_rest_route( 'ttaegwang/v1', '/popular', array(
		array( 'methods' => 'GET', 'callback' => 'ttg_popular_get', 'permission_callback' => $pub ),
	) );
	register_rest_route( 'ttaegwang/v1', '/views', array(
		array( 'methods' => 'POST', 'callback' => 'ttg_views_post', 'permission_callback' => $pub ),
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
				ttg_member_unact( 'pid', $pid );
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
	ttg_member_act( array( 't' => 'post', 'pid' => $p['pid'], 'title' => $title, 'at' => $p['at'] ) );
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
				ttg_member_unact( 'rid', $rid );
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
	ttg_member_act( array( 't' => 'review', 'id' => $id, 'rid' => $r['rid'], 'stars' => $stars, 'at' => $r['at'] ) );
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

/* ───────────── 회원: 이메일 사전 가입 · 카카오 로그인 · 찜 · 광일기 ─────────────
 * 회원 한 명 = 옵션 하나 (ttg_m_<회원번호>). 이메일 · 카카오 번호 → 회원번호 목록은 ttg_m_idx.
 * 로그인 유지는 쿠키(ttg_s = 회원번호.비밀값)로 해요. 비밀값은 해시로만 저장해요.
 */

define( 'TTG_COOKIE', 'ttg_s' );
define( 'TTG_STAGES', serialize( array( 0, 1, 3, 6, 10 ) ) );

function ttg_m_get( $uid ) {
	if ( ! preg_match( '/^[a-z0-9]{12}$/', (string) $uid ) ) {
		return null;
	}
	$m = get_option( 'ttg_m_' . $uid, null );
	return is_array( $m ) ? $m : null;
}
function ttg_m_put( $m ) {
	ttg_set( 'ttg_m_' . $m['uid'], $m );
}
function ttg_m_idx() {
	$i = ttg_get( 'ttg_m_idx' );
	return array_merge( array( 'email' => array(), 'kakao' => array(), 'all' => array() ), $i );
}
function ttg_m_new( $nick, $email, $provider ) {
	$uid = strtolower( wp_generate_password( 12, false ) );
	$m   = array(
		'uid'      => $uid,
		'nick'     => $nick,
		'email'    => $email,
		'provider' => $provider,
		'kakao'    => '',
		'saved'    => array(),
		'diary'    => array(),
		'logs'     => array(),
		'act'      => array(),
		'sess'     => array(),
		'at'       => ttg_now(),
	);
	$idx          = ttg_m_idx();
	$idx['all'][] = $uid;
	if ( $email ) {
		$idx['email'][ strtolower( $email ) ] = $uid;
	}
	ttg_set( 'ttg_m_idx', $idx );
	ttg_m_put( $m );
	return $m;
}

/** 로그인 쿠키를 만들어요 (1년, 이 사이트에서만, 자바스크립트로는 못 읽게) */
function ttg_login_as( &$m ) {
	$secret       = wp_generate_password( 32, false );
	$m['sess']    = array_slice( array_merge( (array) $m['sess'], array( ttg_hash( $secret ) ) ), -10 );
	ttg_m_put( $m );
	ttg_cookie( $m['uid'] . '.' . $secret, time() + YEAR_IN_SECONDS );
}
function ttg_cookie( $v, $exp ) {
	$secure = is_ssl();
	if ( PHP_VERSION_ID >= 70300 ) {
		setcookie( TTG_COOKIE, $v, array( 'expires' => $exp, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax' ) );
	} else {
		setcookie( TTG_COOKIE, $v, $exp, '/; samesite=Lax', '', $secure, true );
	}
	$_COOKIE[ TTG_COOKIE ] = $v;
}
/** 지금 로그인한 회원 (없으면 null) */
function ttg_me() {
	static $cache = false;
	if ( false !== $cache ) {
		return $cache;
	}
	$cache = null;
	$c     = isset( $_COOKIE[ TTG_COOKIE ] ) ? (string) $_COOKIE[ TTG_COOKIE ] : '';
	if ( ! preg_match( '/^([a-z0-9]{12})\.([A-Za-z0-9]{32})$/', $c, $mm ) ) {
		return null;
	}
	$m = ttg_m_get( $mm[1] );
	if ( ! $m ) {
		return null;
	}
	$h = ttg_hash( $mm[2] );
	foreach ( (array) $m['sess'] as $s ) {
		if ( hash_equals( $s, $h ) ) {
			$cache = $m;
			return $m;
		}
	}
	return null;
}
function ttg_stage( $n ) {
	$k = 0;
	foreach ( unserialize( TTG_STAGES ) as $i => $min ) {
		if ( $n >= $min ) {
			$k = $i;
		}
	}
	return $k;
}
function ttg_mask_email( $e ) {
	return $e ? preg_replace( '/^(.{2})[^@]*(@.*)$/', '$1***$2', $e ) : '';
}
/* 광일기 v2 (한 날짜 = 기록 하나) — 예전 한 줄 일기는 처음 읽을 때 옮겨요 */
function ttg_logs_of( &$m ) {
	if ( ! isset( $m['logs'] ) || ! is_array( $m['logs'] ) ) {
		$m['logs'] = array();
		foreach ( (array) ( isset( $m['diary'] ) ? $m['diary'] : array() ) as $e ) {
			$mood = (int) $e['m'];
			$m['logs'][ $e['d'] ] = array( 'place' => (string) $e['s'], 'place_id' => '', 'place_custom' => false, 'map_request' => false, 'before' => -1, 'face' => $mood <= 2 ? 0 : ( $mood <= 4 ? 1 : 2 ), 'course' => null, 'tags' => array(), 'extras' => array(), 'memo' => mb_substr( (string) $e['t'], 0, 60 ), 'reviewed' => false, 'rating' => 0, 'rvText' => '' );
			foreach ( $m['act'] as $i => $a ) {
				if ( 'diary' === $a['t'] && isset( $a['did'] ) && $a['did'] === $e['id'] ) {
					$m['act'][ $i ]['did'] = $e['d'];
				}
			}
		}
		$m['diary'] = array();
		/* 같은 날짜 일기가 여러 개였으면 활동 기록도 하나로 */
		$seen     = array();
		$m['act'] = array_values( array_filter( (array) $m['act'], function ( $a ) use ( &$seen ) {
			if ( 'diary' !== $a['t'] ) {
				return true;
			}
			if ( isset( $seen[ $a['did'] ] ) ) {
				return false;
			}
			$seen[ $a['did'] ] = 1;
			return true;
		} ) );
		ttg_m_put( $m );
	}
	return $m['logs'];
}
function ttg_mood_of_face( $f ) {
	return 0 === (int) $f ? 2 : ( 1 === (int) $f ? 4 : 5 );
}

function ttg_me_public( $m ) {
	$logs  = ttg_logs_of( $m );
	$diary = array();
	foreach ( $logs as $d => $l ) {
		$diary[] = array( 'id' => $d, 'd' => $d, 's' => $l['place'], 'm' => ttg_mood_of_face( $l['face'] ), 't' => $l['memo'] );
	}
	$act = array_reverse( (array) $m['act'] );
	return array(
		'nick'     => $m['nick'],
		'email'    => ttg_mask_email( $m['email'] ),
		'provider' => $m['provider'],
		'kakao'    => '' !== (string) $m['kakao'],
		'saved'    => array_values( (array) $m['saved'] ),
		'diary'    => $diary,
		'logs'     => (object) $logs,
		'act'      => $act,
		'n'        => count( $act ),
		'stage'    => ttg_stage( count( $act ) ),
	);
}
function ttg_me_res( $m, $code = 200 ) {
	$r = new WP_REST_Response( $m ? ttg_me_public( $m ) : array( 'error' => 'login' ), $m ? $code : 401 );
	$r->header( 'Cache-Control', 'no-store, private' );
	return $r;
}

/** 로그인한 회원이 후기 · 광톡을 쓰면 마이광 기록에 남겨요 */
function ttg_member_act( $a ) {
	$m = ttg_me();
	if ( ! $m ) {
		return;
	}
	$m        = ttg_m_get( $m['uid'] );
	$m['act'] = array_slice( array_merge( (array) $m['act'], array( $a ) ), -2000 );
	ttg_m_put( $m );
}
function ttg_member_unact( $key, $val ) {
	$m = ttg_me();
	if ( ! $m ) {
		return;
	}
	$m        = ttg_m_get( $m['uid'] );
	$m['act'] = array_values( array_filter( (array) $m['act'], function ( $a ) use ( $key, $val ) {
		return ! isset( $a[ $key ] ) || $a[ $key ] !== $val;
	} ) );
	ttg_m_put( $m );
}

/* 찜 수 (인기 순위용) */
function ttg_save_count( $old, $new ) {
	$cnt = ttg_get( 'ttg_save_cnt' );
	foreach ( array_diff( $new, $old ) as $id ) {
		$cnt[ $id ] = ( isset( $cnt[ $id ] ) ? $cnt[ $id ] : 0 ) + 1;
	}
	foreach ( array_diff( $old, $new ) as $id ) {
		$cnt[ $id ] = max( 0, ( isset( $cnt[ $id ] ) ? $cnt[ $id ] : 0 ) - 1 );
		if ( ! $cnt[ $id ] ) {
			unset( $cnt[ $id ] );
		}
	}
	ttg_set( 'ttg_save_cnt', $cnt );
}

function ttg_me_get() {
	return ttg_me_res( ttg_me() );
}

function ttg_me_post( WP_REST_Request $req ) {
	$b   = (array) $req->get_json_params();
	$act = isset( $b['action'] ) ? (string) $b['action'] : '';

	if ( 'signup' === $act ) {
		if ( ! empty( $b['hp'] ) ) {
			return ttg_err( '가입하지 못했어요' );
		}
		if ( empty( $b['agree'] ) ) {
			return ttg_err( '개인정보 수집 · 이용에 동의해 주세요' );
		}
		$email = sanitize_email( isset( $b['email'] ) ? $b['email'] : '' );
		if ( ! is_email( $email ) ) {
			return ttg_err( '이메일 주소를 확인해 주세요' );
		}
		if ( ! ttg_rate_ok() ) {
			return ttg_err( '잠시 뒤에 다시 시도해 주세요', 429 );
		}
		$idx = ttg_m_idx();
		if ( isset( $idx['email'][ strtolower( $email ) ] ) ) {
			return ttg_err( '이미 사전 가입한 이메일이에요. 처음 가입한 기기에서 쓰거나, 같은 이메일의 카카오 계정으로 로그인해 주세요', 409 );
		}
		if ( count( $idx['all'] ) >= 50000 ) {
			return ttg_err( '가입이 너무 많아요', 429 );
		}
		$nick = ttg_clean( isset( $b['nick'] ) ? $b['nick'] : '', 12 );
		$m    = ttg_m_new( '' !== $nick ? $nick : '뜨끈한 광란이', $email, 'email' );
		ttg_login_as( $m );
		return ttg_me_res( $m );
	}

	$me = ttg_me();
	if ( 'logout' === $act ) {
		if ( $me ) {
			$m = ttg_m_get( $me['uid'] );
			$c = explode( '.', (string) $_COOKIE[ TTG_COOKIE ] );
			$h = ttg_hash( isset( $c[1] ) ? $c[1] : '' );
			$m['sess'] = array_values( array_filter( (array) $m['sess'], function ( $s ) use ( $h ) {
				return ! hash_equals( $s, $h );
			} ) );
			ttg_m_put( $m );
		}
		ttg_cookie( '', time() - 3600 );
		return ttg_ok();
	}
	if ( ! $me ) {
		return ttg_me_res( null );
	}
	$m = ttg_m_get( $me['uid'] );

	if ( 'save' === $act ) {
		$new = array();
		foreach ( (array) ( isset( $b['saved'] ) ? $b['saved'] : array() ) as $id ) {
			$id = (string) $id;
			if ( ttg_valid_sauna_id( $id ) && ! in_array( $id, $new, true ) ) {
				$new[] = $id;
			}
		}
		$new = array_slice( $new, 0, 300 );
		ttg_save_count( (array) $m['saved'], $new );
		$m['saved'] = $new;
		ttg_m_put( $m );
		return ttg_me_res( $m );
	}
	if ( 'diary' === $act ) { // 예전 마이광 한 줄 일기 화면
		$e = (array) ( isset( $b['entry'] ) ? $b['entry'] : array() );
		$mood = max( 1, min( 5, (int) ( isset( $e['m'] ) ? $e['m'] : 4 ) ) );
		$b    = array( 'date' => isset( $e['d'] ) ? $e['d'] : '', 'log' => array( 'place' => isset( $e['s'] ) ? $e['s'] : '', 'face' => $mood <= 2 ? 0 : ( $mood <= 4 ? 1 : 2 ), 'memo' => isset( $e['t'] ) ? $e['t'] : '' ) );
		$act  = 'log';
	}
	if ( 'diaryDel' === $act ) {
		$b   = array( 'date' => isset( $b['id'] ) ? $b['id'] : '' );
		$act = 'logDel';
	}
	if ( 'log' === $act ) {
		$d = isset( $b['date'] ) ? (string) $b['date'] : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) || ! checkdate( (int) substr( $d, 5, 2 ), (int) substr( $d, 8, 2 ), (int) substr( $d, 0, 4 ) ) ) {
			return ttg_err( '날짜를 확인해 주세요' );
		}
		if ( $d > gmdate( 'Y-m-d', time() + 14 * HOUR_IN_SECONDS ) ) {
			return ttg_err( '아직 오지 않은 날은 기록할 수 없어요' );
		}
		$l   = ttg_clean_log( (array) ( isset( $b['log'] ) ? $b['log'] : array() ) );
		if ( is_string( $l ) ) {
			return ttg_err( $l );
		}
		$logs = ttg_logs_of( $m );
		if ( ! isset( $logs[ $d ] ) && count( $logs ) >= 2000 ) {
			return ttg_err( '기록이 너무 많아요', 429 );
		}
		$isnew = ! isset( $logs[ $d ] );
		if ( $l['map_request'] && $l['place_custom'] && ( $isnew || empty( $logs[ $d ]['map_request'] ) || $logs[ $d ]['place'] !== $l['place'] ) ) {
			ttg_map_request( $l['place'], $m['nick'] );
		}
		$m['logs'][ $d ] = $l;
		ksort( $m['logs'] );
		if ( $isnew ) {
			$m['act'] = array_merge( (array) $m['act'], array( array( 't' => 'diary', 'did' => $d, 'at' => ttg_now() ) ) );
		}
		ttg_m_put( $m );
		return ttg_me_res( $m );
	}
	if ( 'logDel' === $act ) {
		$d = isset( $b['date'] ) ? (string) $b['date'] : '';
		ttg_logs_of( $m );
		unset( $m['logs'][ $d ] );
		$m['act'] = array_values( array_filter( (array) $m['act'], function ( $x ) use ( $d ) {
			return ! ( 'diary' === $x['t'] && isset( $x['did'] ) && $x['did'] === $d );
		} ) );
		ttg_m_put( $m );
		return ttg_me_res( $m );
	}
	if ( 'withdraw' === $act ) {
		ttg_m_delete( $m['uid'] );
		ttg_cookie( '', time() - 3600 );
		return ttg_ok();
	}
	return ttg_err( 'action' );
}

/** 광일기 기록 한 개를 정해진 모양으로 다듬어요 (틀리면 오류 문구를 돌려줘요) */
function ttg_clean_log( $l ) {
	$TAGS   = array( '물 깨끗해요', '한산해요', '사우나 뜨거워요', '쿨다운 시원해요', '휴게 공간 좋아요', '수건 넉넉해요', '가성비 좋아요', '다시 갈래요' );
	$EXTRAS = array( '세신', '식혜', '바나나 우유', '맥반석 계란', '마사지', '수면실' );
	$place  = ttg_clean( isset( $l['place'] ) ? $l['place'] : '', 40 );
	if ( '' === $place ) {
		return '어디서 광냈는지 골라 주세요';
	}
	$face = isset( $l['face'] ) ? (int) $l['face'] : -1;
	if ( $face < 0 || $face > 2 ) {
		return '다녀온 느낌을 골라 주세요';
	}
	$pid    = isset( $l['place_id'] ) ? (string) $l['place_id'] : '';
	$course = null;
	if ( ! empty( $l['course'] ) && is_array( $l['course'] ) ) {
		$c      = $l['course'];
		$course = array(
			'dry'  => max( 0, min( 60, (int) ( isset( $c['dry'] ) ? $c['dry'] : 0 ) ) ),
			'wet'  => max( 0, min( 60, (int) ( isset( $c['wet'] ) ? $c['wet'] : 0 ) ) ),
			'cool' => max( 0, min( 60, (int) ( isset( $c['cool'] ) ? $c['cool'] : 0 ) ) ),
			'rest' => max( 0, min( 60, (int) ( isset( $c['rest'] ) ? $c['rest'] : 0 ) ) ),
			'sets' => max( 1, min( 9, (int) ( isset( $c['sets'] ) ? $c['sets'] : 1 ) ) ),
		);
	}
	$custom = ! empty( $l['place_custom'] );
	return array(
		'place'        => $place,
		'place_id'     => ( ! $custom && ttg_valid_sauna_id( $pid ) ) ? $pid : '',
		'place_custom' => $custom,
		'map_request'  => $custom && ! empty( $l['map_request'] ),
		'before'       => max( -1, min( 4, (int) ( isset( $l['before'] ) ? $l['before'] : -1 ) ) ),
		'face'         => $face,
		'course'       => $course,
		'tags'         => array_values( array_intersect( $TAGS, (array) ( isset( $l['tags'] ) ? $l['tags'] : array() ) ) ),
		'extras'       => array_values( array_intersect( $EXTRAS, (array) ( isset( $l['extras'] ) ? $l['extras'] : array() ) ) ),
		'memo'         => ttg_clean( isset( $l['memo'] ) ? $l['memo'] : '', 60 ),
		'reviewed'     => ! empty( $l['reviewed'] ),
		'rating'       => max( 0, min( 5, (int) ( isset( $l['rating'] ) ? $l['rating'] : 0 ) ) ),
		'rvText'       => ttg_clean( isset( $l['rvText'] ) ? $l['rvText'] : '', 200 ),
	);
}

/** 광맵에 없는 사우나 등록 요청 (도구 > 때광 관리에서 봐요) */
function ttg_map_request( $name, $nick ) {
	$list = ttg_get( 'ttg_map_req' );
	foreach ( $list as $i => $x ) {
		if ( $x['name'] === $name ) {
			$list[ $i ]['n'] = (int) $x['n'] + 1;
			ttg_set( 'ttg_map_req', $list );
			return;
		}
	}
	if ( count( $list ) >= 2000 ) {
		return;
	}
	$list[] = array( 'name' => $name, 'nick' => $nick, 'n' => 1, 'at' => ttg_now() );
	ttg_set( 'ttg_map_req', $list );
}

function ttg_m_delete( $uid ) {
	$m = ttg_m_get( $uid );
	if ( ! $m ) {
		return;
	}
	ttg_save_count( (array) $m['saved'], array() );
	$idx        = ttg_m_idx();
	$idx['all'] = array_values( array_diff( $idx['all'], array( $uid ) ) );
	foreach ( array( 'email', 'kakao' ) as $k ) {
		foreach ( $idx[ $k ] as $key => $u ) {
			if ( $u === $uid ) {
				unset( $idx[ $k ][ $key ] );
			}
		}
	}
	ttg_set( 'ttg_m_idx', $idx );
	delete_option( 'ttg_m_' . $uid );
}

/* ───────────── 인기 순위 · 조회수 ───────────── */

function ttg_views_post( WP_REST_Request $req ) {
	$b  = (array) $req->get_json_params();
	$id = isset( $b['id'] ) ? (string) $b['id'] : '';
	if ( ! ttg_valid_sauna_id( $id ) ) {
		return ttg_err( 'bad id' );
	}
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '';
	$key = 'ttg_vw_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= 200 ) {
		return ttg_ok();
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );
	$v        = ttg_get( 'ttg_views' );
	$v[ $id ] = ( isset( $v[ $id ] ) ? (int) $v[ $id ] : 0 ) + 1;
	ttg_set( 'ttg_views', $v );
	return ttg_ok();
}

/** 인기 점수 = 후기 수 × 5 + 찜 수 × 3 + 조회수 */
function ttg_popular_get() {
	$sum   = ttg_get( 'ttg_rv_summary' );
	$saves = ttg_get( 'ttg_save_cnt' );
	$views = ttg_get( 'ttg_views' );
	$ids   = array_unique( array_merge( array_keys( $sum ), array_keys( $saves ), array_keys( $views ) ) );
	$items = array();
	foreach ( $ids as $id ) {
		$rv      = isset( $sum[ $id ]['n'] ) ? (int) $sum[ $id ]['n'] : 0;
		$sv      = isset( $saves[ $id ] ) ? (int) $saves[ $id ] : 0;
		$vw      = isset( $views[ $id ] ) ? (int) $views[ $id ] : 0;
		$items[] = array( 'id' => (string) $id, 'score' => $rv * 5 + $sv * 3 + $vw, 'rv' => $rv, 'sv' => $sv, 'v' => $vw );
	}
	usort( $items, function ( $a, $b ) {
		return $b['score'] - $a['score'];
	} );
	$r = new WP_REST_Response( array( 'items' => array_slice( $items, 0, 500 ) ), 200 );
	$r->header( 'Cache-Control', 'no-store' );
	return $r;
}

/* ───────────── 카카오 로그인 ─────────────
 * 카카오 디벨로퍼스 > 내 애플리케이션 > (지도에 쓰는 그 앱)
 *  - 앱 키: REST API 키 → 도구 > 때광 관리에 넣어요
 *  - 카카오 로그인: 사용 설정 ON, Redirect URI 에 아래 주소 등록
 *  - 동의항목: 닉네임(필수), 카카오계정(이메일)(선택)
 */

function ttg_kakao_redirect_uri() {
	return home_url( '/ttaegwang/auth/kakao/callback/' );
}
function ttg_back( $hash ) {
	wp_safe_redirect( home_url( '/ttaegwang/' ) . '#' . $hash );
	exit;
}

function ttg_kakao_start() {
	nocache_headers();
	$key = trim( (string) get_option( 'ttg_kakao_key', '' ) );
	if ( '' === $key ) {
		ttg_back( 'home?login=setup' );
	}
	$state = wp_generate_password( 24, false );
	setcookie( 'ttg_ks', $state, array( 'expires' => time() + 600, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
	$url = add_query_arg( array(
		'response_type' => 'code',
		'client_id'     => rawurlencode( $key ),
		'redirect_uri'  => rawurlencode( ttg_kakao_redirect_uri() ),
		'state'         => rawurlencode( $state ),
	), 'https://kauth.kakao.com/oauth/authorize' );
	wp_redirect( $url ); // 카카오 주소라 safe_redirect 대신 써요
	exit;
}

/* 워드프레스가 ?error= 를 지워 버려서 주소에서 직접 읽어요 */
function ttg_qs( $k ) {
	parse_str( isset( $_SERVER['QUERY_STRING'] ) ? (string) $_SERVER['QUERY_STRING'] : '', $q );
	return isset( $q[ $k ] ) && is_string( $q[ $k ] ) ? $q[ $k ] : '';
}

function ttg_kakao_callback() {
	nocache_headers();
	$key = trim( (string) get_option( 'ttg_kakao_key', '' ) );
	if ( '' === $key ) {
		ttg_back( 'home?login=setup' );
	}
	if ( '' !== ttg_qs( 'error' ) ) {
		ttg_back( 'home?login=cancel' );
	}
	$state = ttg_qs( 'state' );
	$ck    = isset( $_COOKIE['ttg_ks'] ) ? (string) $_COOKIE['ttg_ks'] : '';
	setcookie( 'ttg_ks', '', array( 'expires' => time() - 3600, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
	$code = ttg_qs( 'code' );
	if ( '' === $state || '' === $ck || ! hash_equals( $ck, $state ) || '' === $code ) {
		ttg_back( 'home?login=fail' );
	}
	$body = array(
		'grant_type'   => 'authorization_code',
		'client_id'    => $key,
		'redirect_uri' => ttg_kakao_redirect_uri(),
		'code'         => $code,
	);
	$sec = trim( (string) get_option( 'ttg_kakao_secret', '' ) );
	if ( '' !== $sec ) {
		$body['client_secret'] = $sec;
	}
	$r = wp_remote_post( 'https://kauth.kakao.com/oauth/token', array( 'timeout' => 15, 'body' => $body ) );
	$t = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
	if ( empty( $t['access_token'] ) ) {
		update_option( 'ttg_kakao_last_err', array( 'at' => ttg_now(), 'step' => 'token', 'msg' => is_wp_error( $r ) ? $r->get_error_message() : substr( wp_remote_retrieve_body( $r ), 0, 300 ) ), false );
		ttg_back( 'home?login=fail' );
	}
	$r = wp_remote_get( 'https://kapi.kakao.com/v2/user/me', array( 'timeout' => 15, 'headers' => array( 'Authorization' => 'Bearer ' . $t['access_token'] ) ) );
	$u = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
	if ( empty( $u['id'] ) ) {
		update_option( 'ttg_kakao_last_err', array( 'at' => ttg_now(), 'step' => 'user', 'msg' => is_wp_error( $r ) ? $r->get_error_message() : substr( wp_remote_retrieve_body( $r ), 0, 300 ) ), false );
		ttg_back( 'home?login=fail' );
	}
	$kid  = (string) $u['id'];
	$acc  = isset( $u['kakao_account'] ) ? (array) $u['kakao_account'] : array();
	$nick = ttg_clean( isset( $acc['profile']['nickname'] ) ? $acc['profile']['nickname'] : ( isset( $u['properties']['nickname'] ) ? $u['properties']['nickname'] : '' ), 12 );
	/* 카카오가 인증했다고 알려 준 이메일만 계정 잇기에 써요 */
	$email = ( ! empty( $acc['email'] ) && ! empty( $acc['is_email_valid'] ) && ! empty( $acc['is_email_verified'] ) ) ? sanitize_email( $acc['email'] ) : '';

	$idx = ttg_m_idx();
	$m   = isset( $idx['kakao'][ $kid ] ) ? ttg_m_get( $idx['kakao'][ $kid ] ) : null;
	if ( ! $m ) {
		$cur = ttg_me();
		if ( $cur && '' === (string) $cur['kakao'] ) {
			$m = ttg_m_get( $cur['uid'] ); // 이 기기에서 이메일로 사전 가입한 계정에 카카오를 이어요
		} elseif ( $email && isset( $idx['email'][ strtolower( $email ) ] ) ) {
			$m = ttg_m_get( $idx['email'][ strtolower( $email ) ] );
			if ( $m && '' !== (string) $m['kakao'] ) {
				$m = null; // 그 이메일 계정은 이미 다른 카카오와 이어져 있어요
			}
		}
		if ( ! $m ) {
			if ( count( $idx['all'] ) >= 50000 ) {
				ttg_back( 'home?login=fail' );
			}
			$m = ttg_m_new( '' !== $nick ? $nick : '뜨끈한 광란이', $email, 'kakao' );
		}
		$m['kakao']                         = $kid;
		$idx                                = ttg_m_idx();
		$idx['kakao'][ $kid ]               = $m['uid'];
		if ( $email && empty( $m['email'] ) ) {
			$m['email']                               = $email;
			$idx['email'][ strtolower( $email ) ] = $m['uid'];
		}
		ttg_set( 'ttg_m_idx', $idx );
	}
	ttg_login_as( $m );
	ttg_back( 'my' );
}

/* ───────────── 광일기 페이지: /ttaegwang/diary/ ───────────── */
function ttg_serve_diary() {
	$file = TTG_DIR . 'app/diary/index.html';
	if ( ! file_exists( $file ) ) {
		return;
	}
	nocache_headers();
	$h   = file_get_contents( $file );
	$cfg = '<script>window.TTG=' . wp_json_encode( array( 'api' => rest_url( 'ttaegwang/v1/' ), 'app' => TTG_URL . 'app/', 'home' => home_url( '/ttaegwang/' ) ) ) . ';</script>';
	if ( isset( $_GET['embed'] ) ) {
		$cfg .= '<style>html,body{background:transparent!important}#app{margin:0 auto!important;box-shadow:none!important;border-radius:0!important}</style>';
	}
	$h = preg_replace( '#</head>#i', $cfg . '</head>', $h, 1 );
	$h = str_replace( 'src="assets/', 'src="' . esc_url( TTG_URL . 'app/diary/assets/' ), $h );
	status_header( 200 );
	header( 'Content-Type: text/html; charset=utf-8' );
	echo $h; // phpcs:ignore
	exit;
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
		} elseif ( 'kakao' === $do ) {
			update_option( 'ttg_kakao_key', sanitize_text_field( wp_unslash( $_POST['kakao_key'] ) ), false );
			if ( isset( $_POST['kakao_secret'] ) && '' !== trim( wp_unslash( $_POST['kakao_secret'] ) ) ) {
				update_option( 'ttg_kakao_secret', sanitize_text_field( wp_unslash( $_POST['kakao_secret'] ) ), false );
			}
			if ( ! empty( $_POST['secret_clear'] ) ) {
				delete_option( 'ttg_kakao_secret' );
			}
			delete_option( 'ttg_kakao_last_err' );
			$msg = '카카오 로그인 설정을 저장했어요.';
		} elseif ( 'mapreq_del' === $do ) {
			$nm = sanitize_text_field( wp_unslash( $_POST['name'] ) );
			ttg_set( 'ttg_map_req', array_values( array_filter( ttg_get( 'ttg_map_req' ), function ( $x ) use ( $nm ) {
				return $x['name'] !== $nm;
			} ) ) );
			$msg = '등록 요청을 처리 완료로 지웠어요.';
		} elseif ( 'member_del' === $do ) {
			ttg_m_delete( sanitize_key( wp_unslash( $_POST['uid'] ) ) );
			$msg = '회원 정보를 지웠어요.';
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

	$kk  = (string) get_option( 'ttg_kakao_key', '' );
	$ks  = (string) get_option( 'ttg_kakao_secret', '' );
	$ker = get_option( 'ttg_kakao_last_err' );
	echo '<h2>카카오 로그인</h2><p>' . ( $kk ? '✅ 켜져 있어요.' : '⏸ 아직 꺼져 있어요. REST API 키를 넣으면 켜져요. (꺼져 있는 동안 로그인 창에서는 이메일 사전 가입만 쓸 수 있어요)' ) . '</p>';
	echo '<table class="form-table"><tr><th>카카오 디벨로퍼스에 등록할 Redirect URI</th><td><code>' . esc_html( ttg_kakao_redirect_uri() ) . '</code></td></tr><tr><th>등록할 사이트 도메인</th><td><code>' . esc_html( untrailingslashit( home_url() ) ) . '</code></td></tr></table>';
	echo '<form method="post">' . $nonce . '<input type="hidden" name="ttg_do" value="kakao"><table class="form-table"><tr><th><label for="kk">REST API 키</label></th><td><input id="kk" name="kakao_key" class="regular-text" value="' . esc_attr( $kk ) . '" autocomplete="off"></td></tr><tr><th><label for="ks">Client Secret (켜 둔 경우만)</label></th><td><input id="ks" name="kakao_secret" type="password" class="regular-text" placeholder="' . ( $ks ? '저장됨 · 바꿀 때만 입력' : '안 쓰면 비워 두세요' ) . '" autocomplete="new-password">' . ( $ks ? ' <label><input type="checkbox" name="secret_clear" value="1"> 지우기</label>' : '' ) . '</td></tr></table><button class="button button-primary">저장</button></form>';
	if ( is_array( $ker ) ) {
		echo '<p style="color:#b32d2e">마지막 로그인 오류 (' . esc_html( get_date_from_gmt( $ker['at'], 'm-d H:i' ) ) . ', ' . esc_html( $ker['step'] ) . '): <code>' . esc_html( $ker['msg'] ) . '</code></p>';
	}

	$idx = ttg_m_idx();
	echo '<h2>회원 (' . count( $idx['all'] ) . ')</h2><p><small>탈퇴나 삭제를 요청하면 여기서 바로 지워 주세요.</small></p><table class="widefat striped"><thead><tr><th>가입일</th><th>닉네임</th><th>가입 방법</th><th>이메일</th><th>활동(후기·광톡·일기)</th><th>찜</th><th></th></tr></thead><tbody>';
	foreach ( array_reverse( array_slice( $idx['all'], -500 ) ) as $uid ) {
		$m = ttg_m_get( $uid );
		if ( ! $m ) {
			continue;
		}
		echo '<tr><td>' . esc_html( get_date_from_gmt( $m['at'], 'Y-m-d H:i' ) ) . '</td><td>' . esc_html( $m['nick'] ) . '</td><td>' . ( 'kakao' === $m['provider'] ? '카카오' : '이메일 사전 가입' . ( $m['kakao'] ? ' + 카카오' : '' ) ) . '</td><td>' . esc_html( $m['email'] ) . '</td><td>' . count( (array) $m['act'] ) . '</td><td>' . count( (array) $m['saved'] ) . '</td><td>' . $btn( array( 'ttg_do' => 'member_del', 'uid' => $uid ), '삭제', '이 회원 정보를 지울까요? 쓴 후기 · 광톡은 남고, 찜 · 광일기 · 로그인은 사라져요.' ) . '</td></tr>';
	}
	echo '</tbody></table>';

	$reqs = array_reverse( ttg_get( 'ttg_map_req' ) );
	echo '<h2>광맵 등록 요청 (' . count( $reqs ) . ')</h2><p><small>광일기에서 ‘광맵에 없는 사우나’로 기록하며 보낸 요청이에요.</small></p><table class="widefat striped"><thead><tr><th>날짜</th><th>사우나 이름</th><th>요청 수</th><th>처음 요청한 닉네임</th><th></th></tr></thead><tbody>';
	foreach ( $reqs as $x ) {
		echo '<tr><td>' . esc_html( get_date_from_gmt( $x['at'], 'Y-m-d H:i' ) ) . '</td><td>' . esc_html( $x['name'] ) . '</td><td>' . (int) $x['n'] . '</td><td>' . esc_html( $x['nick'] ) . '</td><td>' . $btn( array( 'ttg_do' => 'mapreq_del', 'name' => $x['name'] ), '처리 완료' ) . '</td></tr>';
	}
	echo '</tbody></table>';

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
