<?php
declare(strict_types=1);

/**
 * アカウント - お気に入り（V1 src/router/Account/Info.php の favorites() を移行）。
 * 一覧は frontend/src/main.js が #favTiles に描画する。
 */
?>
		<h2 class="account-page-title"><i class="fa-solid fa-star"></i> お気に入りの放送局</h2>
		<p class="section-desc">放送局の詳細ページの★ボタンから追加・解除できます。</p>
		<hr>
		<div id="favList" class="fav-list">
			<div class="tile-container" id="favTiles"><p>読み込み中...</p></div>
		</div>
		<template id="favTileTemplate">
			<a class="tile flex" href="">
				<img src="" class="thumbnail" alt="">
				<div class="info flex">
					<h3></h3>
					<div class="station-meta flex"></div>
				</div>
			</a>
		</template>
