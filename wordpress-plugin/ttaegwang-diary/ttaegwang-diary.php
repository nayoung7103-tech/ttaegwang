<?php
/**
 * Plugin Name: 때광 광일기
 * Description: 마이광에 '광일기' 탭을 더해요. 조원 시안(v9) 화면 그대로, 기록은 카카오로 로그인한 회원 계정에 저장돼요. '때광 블록'(로그인 · 후기)과 '때빼고 광내고 (출시 전 버전)'(사우나 목록 · 광란이 그림)이 켜져 있어야 해요. 관리: 도구 > 광일기 관리
 * Version: 1.1.0
 * Author: 때광 팀
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TGD_VER', '1.1.0' );
define( 'TGD_DIR', plugin_dir_path( __FILE__ ) );
define( 'TGD_URL', plugin_dir_url( __FILE__ ) );

/* ───────────── 주소: /gwangilgi/ (마이광 탭 안에 들어가는 화면) ───────────── */

add_action( 'init', function () {
	add_rewrite_rule( '^gwangilgi/?$', 'index.php?tgd_app=1', 'top' );
	if ( get_option( 'tgd_rw_ver' ) !== TGD_VER ) {
		flush_rewrite_rules( false );
		update_option( 'tgd_rw_ver', TGD_VER );
	}
} );
add_filter( 'query_vars', function ( $v ) {
	$v[] = 'tgd_app';
	return $v;
} );
register_activation_hook( __FILE__, function () {
	add_rewrite_rule( '^gwangilgi/?$', 'index.php?tgd_app=1', 'top' );
	flush_rewrite_rules();
} );
register_deactivation_hook( __FILE__, function () {
	flush_rewrite_rules();
} );

/** 사우나 목록 · 광란이 그림은 '때빼고 광내고' 플러그인 것을 같이 써요 */
function tgd_app_url() {
	return defined( 'TTG_URL' ) ? TTG_URL . 'app/' : plugins_url( 'ttaegwang-app/app/' );
}

add_action( 'template_redirect', function () {
	if ( ! get_query_var( 'tgd_app' ) ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // 회원마다 다른 화면이라 캐시하지 않아요
	}
	nocache_headers();
	$emb = isset( $_GET['embed'] ) ? sanitize_key( wp_unslash( $_GET['embed'] ) ) : '';
	$pc  = isset( $_GET['pc'] ) || 'pc' === $emb; // 넓은 화면(PC)용 광일기
	$h   = file_get_contents( TGD_DIR . ( $pc ? 'app/pc.html' : 'app/index.html' ) );
	$cfg = array(
		'api'   => rest_url( 'tgd/v1/' ),
		'tgb'   => rest_url( 'tgb/v1/' ),
		'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
		'app'   => tgd_app_url(),
		'ajax'  => admin_url( 'admin-ajax.php' ),
	);
	$add = '<script>window.TTG=' . wp_json_encode( $cfg ) . ';</script>';
	if ( $pc && '' !== $emb ) {
		// 마이광 오른쪽 칸 안: 조원 PC 화면에서 위 메뉴 · 왼쪽 마이광 메뉴 · 제목은 마이광 것을 쓰고, 칸 너비에 맞춰요
		$add .= '<style>html,body{background:transparent!important;margin:0}#app{width:100%!important;margin:0!important}#app>div{width:100%!important;background:transparent!important}#app>div>header{display:none!important}#app aside[aria-label="마이광 메뉴"]{display:none!important}#app>div>div:has(>aside){padding:0!important}#app main>div:first-child>div:first-child{display:none!important}#app main>div:first-child{justify-content:flex-end!important}</style>';
	} elseif ( '' !== $emb ) {
		$add .= '<style>html,body{background:transparent!important}#app{margin:0 auto!important;box-shadow:none!important;border-radius:0!important}</style>';
	} elseif ( $pc ) {
		// 따로 열었을 때: 좁은 화면이면 모바일 광일기로
		$add .= '<script>if(1024>innerWidth)location.replace(location.pathname);</script>';
	} else {
		// 따로 열었을 때: 넓은 화면이면 PC 광일기로
		$add .= '<script>if(innerWidth>=1024)location.replace(location.pathname+"?pc=1");</script>';
	}
	$h = preg_replace( '#</head>#i', $add . '</head>', $h, 1 );
	$h = str_replace( 'src="assets/', 'src="' . esc_url( TGD_URL . 'app/assets/' ), $h );
	status_header( 200 );
	header( 'Content-Type: text/html; charset=utf-8' );
	echo $h; // phpcs:ignore
	exit;
}, 1 );

/* ───────────── 저장: 회원(워드프레스 사용자)마다 user meta 'tgd_logs' ───────────── */

add_action( 'rest_api_init', function () {
	$in = function () {
		return is_user_logged_in();
	};
	register_rest_route( 'tgd/v1', '/logs', array(
		array( 'methods' => 'GET', 'callback' => 'tgd_logs_get', 'permission_callback' => $in ),
		array( 'methods' => 'POST', 'callback' => 'tgd_logs_post', 'permission_callback' => $in ),
		array( 'methods' => 'DELETE', 'callback' => 'tgd_logs_delete', 'permission_callback' => $in ),
	) );
} );

function tgd_logs( $uid ) {
	$l = get_user_meta( $uid, 'tgd_logs', true );
	return is_array( $l ) ? $l : array();
}
function tgd_res( $d, $code = 200 ) {
	$r = new WP_REST_Response( $d, $code );
	$r->header( 'Cache-Control', 'no-store, private' );
	return $r;
}
function tgd_err( $msg, $code = 400 ) {
	return tgd_res( array( 'error' => $msg ), $code );
}
function tgd_txt( $s, $n ) {
	$s = preg_replace( '/[\x00-\x1f<>]/u', ' ', (string) $s );
	$s = preg_replace( '/\s+/u', ' ', $s );
	return mb_substr( trim( $s ), 0, $n );
}

function tgd_logs_get() {
	return tgd_res( array( 'logs' => (object) tgd_logs( get_current_user_id() ) ) );
}

/** 기록 한 개를 정해진 모양으로 다듬어요 (틀리면 오류 문구) */
function tgd_clean( $l ) {
	$TAGS   = array( '물 깨끗해요', '한산해요', '사우나 뜨거워요', '쿨다운 시원해요', '휴게 공간 좋아요', '수건 넉넉해요', '가성비 좋아요', '다시 갈래요' );
	$EXTRAS = array( '세신', '식혜', '바나나 우유', '맥반석 계란', '마사지', '수면실' );
	$place  = tgd_txt( isset( $l['place'] ) ? $l['place'] : '', 40 );
	if ( '' === $place ) {
		return '어디서 광냈는지 골라 주세요';
	}
	$face = isset( $l['face'] ) ? (int) $l['face'] : -1;
	if ( $face < 0 || $face > 2 ) {
		return '다녀온 느낌을 골라 주세요';
	}
	$custom = ! empty( $l['place_custom'] );
	$pid    = isset( $l['place_id'] ) ? (string) $l['place_id'] : '';
	$course = null;
	if ( ! empty( $l['course'] ) && is_array( $l['course'] ) ) {
		$c = $l['course'];
		$g = function ( $k, $lo, $hi, $d ) use ( $c ) {
			return max( $lo, min( $hi, (int) ( isset( $c[ $k ] ) ? $c[ $k ] : $d ) ) );
		};
		$course = array( 'dry' => $g( 'dry', 0, 60, 0 ), 'wet' => $g( 'wet', 0, 60, 0 ), 'cool' => $g( 'cool', 0, 60, 0 ), 'rest' => $g( 'rest', 0, 60, 0 ), 'sets' => $g( 'sets', 1, 9, 1 ) );
	}
	return array(
		'place'        => $place,
		'place_id'     => ( ! $custom && preg_match( '/^[0-9A-Za-z-]{6,40}$/', $pid ) ) ? $pid : '',
		'place_custom' => $custom,
		'map_request'  => $custom && ! empty( $l['map_request'] ),
		'before'       => max( -1, min( 4, (int) ( isset( $l['before'] ) ? $l['before'] : -1 ) ) ),
		'face'         => $face,
		'course'       => $course,
		'tags'         => array_values( array_intersect( $TAGS, (array) ( isset( $l['tags'] ) ? $l['tags'] : array() ) ) ),
		'extras'       => array_values( array_intersect( $EXTRAS, (array) ( isset( $l['extras'] ) ? $l['extras'] : array() ) ) ),
		'memo'         => tgd_txt( isset( $l['memo'] ) ? $l['memo'] : '', 60 ),
		'reviewed'     => ! empty( $l['reviewed'] ),
		'rating'       => max( 0, min( 5, (int) ( isset( $l['rating'] ) ? $l['rating'] : 0 ) ) ),
		'rvText'       => tgd_txt( isset( $l['rvText'] ) ? $l['rvText'] : '', 200 ),
	);
}

function tgd_valid_date( $d ) {
	return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && checkdate( (int) substr( $d, 5, 2 ), (int) substr( $d, 8, 2 ), (int) substr( $d, 0, 4 ) );
}

function tgd_logs_post( WP_REST_Request $req ) {
	$b = (array) $req->get_json_params();
	$d = isset( $b['date'] ) ? (string) $b['date'] : '';
	if ( ! tgd_valid_date( $d ) ) {
		return tgd_err( '날짜를 확인해 주세요' );
	}
	if ( $d > gmdate( 'Y-m-d', time() + 14 * HOUR_IN_SECONDS ) ) {
		return tgd_err( '아직 오지 않은 날은 기록할 수 없어요' );
	}
	$l = tgd_clean( (array) ( isset( $b['log'] ) ? $b['log'] : array() ) );
	if ( is_string( $l ) ) {
		return tgd_err( $l );
	}
	$uid  = get_current_user_id();
	$logs = tgd_logs( $uid );
	if ( ! isset( $logs[ $d ] ) && count( $logs ) >= 2000 ) {
		return tgd_err( '기록이 너무 많아요', 429 );
	}
	if ( $l['map_request'] && ( ! isset( $logs[ $d ] ) || empty( $logs[ $d ]['map_request'] ) || $logs[ $d ]['place'] !== $l['place'] ) ) {
		tgd_map_request( $l['place'], wp_get_current_user()->display_name );
	}
	$logs[ $d ] = $l;
	ksort( $logs );
	update_user_meta( $uid, 'tgd_logs', $logs );
	return tgd_res( array( 'ok' => true, 'count' => count( $logs ) ) );
}

function tgd_logs_delete( WP_REST_Request $req ) {
	$d    = (string) $req->get_param( 'date' );
	$uid  = get_current_user_id();
	$logs = tgd_logs( $uid );
	unset( $logs[ $d ] );
	update_user_meta( $uid, 'tgd_logs', $logs );
	return tgd_res( array( 'ok' => true, 'count' => count( $logs ) ) );
}

/** 광맵에 없는 사우나 등록 요청 */
function tgd_map_request( $name, $nick ) {
	$list = get_option( 'tgd_map_req', array() );
	$list = is_array( $list ) ? $list : array();
	foreach ( $list as $i => $x ) {
		if ( $x['name'] === $name ) {
			$list[ $i ]['n'] = (int) $x['n'] + 1;
			update_option( 'tgd_map_req', $list, false );
			return;
		}
	}
	if ( count( $list ) < 2000 ) {
		$list[] = array( 'name' => $name, 'nick' => tgd_txt( $nick, 30 ), 'n' => 1, 'at' => gmdate( 'c' ) );
		update_option( 'tgd_map_req', $list, false );
	}
}

/* 회원을 지우면 광일기도 같이 지워져요 (user meta) */

/* ───────────── 마이광에 '광일기' 탭 넣기 ───────────── */

add_action( 'wp_enqueue_scripts', function () {
	/* 아주 작은 스크립트라 모든 화면에 넣고, 마이광 상자([data-tgb-my])가 있을 때만 움직여요 */
	wp_enqueue_script( 'tgd-my-tab', TGD_URL . 'my-tab.js', array(), TGD_VER, true );
	wp_add_inline_script( 'tgd-my-tab', 'window.TGD_FRAME=' . wp_json_encode( home_url( '/gwangilgi/?embed=1' ) ) . ';', 'before' );
} );

/* ───────────── 관리: 도구 > 광일기 관리 ───────────── */

add_action( 'admin_menu', function () {
	add_management_page( '광일기 관리', '광일기 관리', 'manage_options', 'ttaegwang-diary', 'tgd_admin_page' );
} );

function tgd_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$msg = '';
	if ( isset( $_POST['tgd_done'] ) && check_admin_referer( 'tgd_admin' ) ) {
		$nm   = sanitize_text_field( wp_unslash( $_POST['tgd_done'] ) );
		$list = array_values( array_filter( (array) get_option( 'tgd_map_req', array() ), function ( $x ) use ( $nm ) {
			return $x['name'] !== $nm;
		} ) );
		update_option( 'tgd_map_req', $list, false );
		$msg = '처리 완료로 지웠어요.';
	}
	global $wpdb;
	$users = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s", 'tgd_logs' ) );
	echo '<div class="wrap"><h1>광일기 관리</h1>';
	if ( $msg ) {
		echo '<div class="notice notice-success"><p>' . esc_html( $msg ) . '</p></div>';
	}
	echo '<p>광일기 화면: <a href="' . esc_url( home_url( '/gwangilgi/' ) ) . '" target="_blank">' . esc_html( home_url( '/gwangilgi/' ) ) . '</a> · 마이광 페이지에서는 \'광일기\' 탭으로 보여요.</p>';
	echo '<p>광일기를 쓴 회원: <b>' . $users . '명</b> (기록 내용은 회원 본인만 볼 수 있어요)</p>';
	if ( ! class_exists( 'WP_REST_Server' ) || ! function_exists( 'rest_url' ) ) {
		return;
	}
	$req = array_reverse( (array) get_option( 'tgd_map_req', array() ) );
	echo '<h2>광맵 등록 요청 (' . count( $req ) . ')</h2><p><small>광일기에서 ‘광맵에 없는 사우나’로 기록하며 보낸 요청이에요. 광맵에 올린 뒤 처리 완료를 눌러 주세요.</small></p>';
	echo '<table class="widefat striped"><thead><tr><th>날짜</th><th>사우나 이름</th><th>요청 수</th><th>처음 요청한 회원</th><th></th></tr></thead><tbody>';
	foreach ( $req as $x ) {
		echo '<tr><td>' . esc_html( get_date_from_gmt( $x['at'], 'Y-m-d H:i' ) ) . '</td><td>' . esc_html( $x['name'] ) . '</td><td>' . (int) $x['n'] . '</td><td>' . esc_html( $x['nick'] ) . '</td><td><form method="post">' . wp_nonce_field( 'tgd_admin', '_wpnonce', true, false ) . '<button class="button button-small" name="tgd_done" value="' . esc_attr( $x['name'] ) . '">처리 완료</button></form></td></tr>';
	}
	echo '</tbody></table></div>';
}
