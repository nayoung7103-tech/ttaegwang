/* 때광 광일기: 마이광(때광 블록) 탭 줄에 '광일기' 탭을 더해요
 * 때광 블록이 탭을 다시 그릴 때마다(다른 탭 누름 · 삭제 등) 광일기 탭을 다시 붙여요.
 * 처음 열면 광일기 탭이 먼저 보여요. 주소 뒤에 #talk · #review · #wish 가 있으면 그 탭을 그대로 둬요. */
( function () {
	var box = document.querySelector( '[data-tgb-my]' );
	if ( ! box || ! window.TGD_FRAME ) return;
	var on = ! /^#(talk|review|wish)$/.test( location.hash );
	var count = null;
	var frame = null;
	var dirty = false; /* 광일기에서 후기를 올렸으면 다른 탭을 열 때 새로 불러와요 */
	var want = ( location.hash.match( /^#(talk|review|wish)$/ ) || [] )[ 1 ];
	window.tgdDirty = function () {
		dirty = true;
	};

	function getFrame() {
		if ( ! frame ) {
			frame = document.createElement( 'div' );
			frame.className = 'tgd-wrap';
			frame.innerHTML = '<iframe src="' + window.TGD_FRAME + '" title="광일기" loading="eager"></iframe>';
		}
		return frame;
	}
	window.tgdCount = function ( n ) {
		count = n;
		var b = box.querySelector( '.tgd-tab span' );
		if ( b ) b.textContent = n;
	};

	function apply() {
		var tabs = box.querySelector( '.tgb-tabs' );
		if ( ! tabs ) return; /* 로그인 전 화면 */
		var mine = tabs.querySelector( '.tgd-tab' );
		if ( ! mine ) {
			mine = document.createElement( 'button' );
			mine.type = 'button';
			mine.setAttribute( 'role', 'tab' );
			mine.className = 'tgd-tab';
			mine.innerHTML = '광일기 <span>' + ( count == null ? '' : count ) + '</span>';
			tabs.insertBefore( mine, tabs.firstChild );
			mine.addEventListener( 'click', function () {
				on = true;
				apply();
			} );
			/* 때광 블록의 다른 탭을 누르면 광일기를 닫아요 (때광 블록이 다시 그려요) */
			tabs.addEventListener( 'click', function ( e ) {
				var t = e.target.closest( '[data-tab]' );
				if ( ! t ) return;
				if ( dirty ) {
					e.preventDefault();
					e.stopImmediatePropagation();
					location.hash = '#' + t.dataset.tab;
					location.reload();
					return;
				}
				on = false;
			}, true );
			if ( want ) {
				var w = tabs.querySelector( '[data-tab="' + want + '"]' );
				want = null;
				if ( w ) setTimeout( function () { w.click(); }, 0 );
			}
		}
		var rest = [];
		for ( var n = tabs.nextElementSibling; n; n = n.nextElementSibling ) {
			if ( ! n.classList.contains( 'tgd-wrap' ) ) rest.push( n );
		}
		tabs.querySelectorAll( '[role=tab]' ).forEach( function ( t ) {
			var me = t === mine, sel = on ? me : ( ! me && t.classList.contains( 'on' ) );
			t.setAttribute( 'aria-selected', sel ? 'true' : 'false' );
			if ( ! me ) t.classList.toggle( 'tgd-off', on );
		} );
		mine.classList.toggle( 'on', on );
		rest.forEach( function ( el ) {
			el.style.display = on ? 'none' : '';
		} );
		var f = getFrame();
		if ( on && f.parentNode !== box ) tabs.parentNode.insertBefore( f, tabs.nextSibling );
		f.style.display = on ? '' : 'none';
	}

	var st = document.createElement( 'style' );
	st.textContent = '.tgd-wrap{display:flex;justify-content:center;margin-top:16px}.tgd-wrap iframe{width:390px;max-width:100%;height:844px;border:0;border-radius:28px;box-shadow:0 10px 40px rgba(0,0,0,.10);background:#FAFAF7}' +
		'.tgb-tabs button.tgd-off.on{background:#fff;border-color:var(--line);color:inherit}.tgb-tabs button.tgd-off.on span{color:var(--g2)}';
	document.head.appendChild( st );
	new MutationObserver( apply ).observe( box, { childList: true } );
	apply();
} )();
