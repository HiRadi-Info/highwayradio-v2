<?php
declare(strict_types=1);

/**
 * 放送マップ（V1 src/router/Map.php の HTML を移植）
 *
 * @var string $status_panel_html 稼働状況パネル（V1 statusPanelHtml() 移植・信頼済みHTML）
 * @var string $base
 */
$statusPanelHtml = (string) ($status_panel_html ?? '');
?>
			<div class="main-side-container">
				<div class="left">
					<button data-btn="map-desc" class="btn light">地図について</button>
					<details>
						<summary><i class="fa-solid fa-filter"></i> 絞り込み <span class="map-filter-count" data-map-filter-count></span></summary>
						<div class="map-filter-panel">
							<div class="input-group">
								<label>局の状態（すべて外すとフィルタなし）</label>
								<div class="filter-check-grid" id="mapFilterStatus">
									<label class="filter-check"><input type="checkbox" value="0" checked> 運用中</label>
									<label class="filter-check"><input type="checkbox" value="1" checked> 準備中</label>
									<label class="filter-check"><input type="checkbox" value="2" checked> 休止中</label>
									<label class="filter-check"><input type="checkbox" value="-1" checked> 廃止</label>
									<label class="filter-check"><input type="checkbox" value="3" checked> 統合</label>
									<label class="filter-check"><input type="checkbox" value="-2" checked> 不明</label>
								</div>
							</div>
							<div class="input-group">
								<label>管制（すべて外すとフィルタなし）</label>
								<div class="filter-check-grid" id="mapFilterOperator">
									<div class="filter-check-group"><img src="<?= e(static_url('data/img/E_NEXCO_2.avif')) ?>" class="filter-group-logo" alt=""> NEXCO東日本</div>
									<label class="filter-check"><input type="checkbox" value="e-nexco-1" checked> 北海道道路管制</label>
									<label class="filter-check"><input type="checkbox" value="e-nexco-2" checked> 新潟道路管制</label>
									<label class="filter-check"><input type="checkbox" value="e-nexco-3" checked> 仙台道路管制</label>
									<label class="filter-check"><input type="checkbox" value="e-nexco-4" checked> 岩槻道路管制</label>
									<div class="filter-check-group"><img src="<?= e(static_url('data/img/C_NEXCO_2.avif')) ?>" class="filter-group-logo" alt=""> NEXCO中日本</div>
									<label class="filter-check"><input type="checkbox" value="c-nexco-1" checked> 川崎道路管制</label>
									<label class="filter-check"><input type="checkbox" value="c-nexco-2" checked> 八王子道路管制</label>
									<label class="filter-check"><input type="checkbox" value="c-nexco-3" checked> 一宮道路管制</label>
									<label class="filter-check"><input type="checkbox" value="c-nexco-4" checked> 金沢道路管制</label>
									<div class="filter-check-group"><img src="<?= e(static_url('data/img/W_NEXCO_2.avif')) ?>" class="filter-group-logo" alt=""> NEXCO西日本</div>
									<label class="filter-check"><input type="checkbox" value="w-nexco-1" checked> 吹田道路管制</label>
									<label class="filter-check"><input type="checkbox" value="w-nexco-2" checked> 四国管制</label>
									<label class="filter-check"><input type="checkbox" value="w-nexco-3" checked> 中国管制</label>
									<label class="filter-check"><input type="checkbox" value="w-nexco-4" checked> 九州管制</label>
									<div class="filter-check-group">その他</div>
									<label class="filter-check"><input type="checkbox" value="mlit" checked> 国土交通省</label>
									<label class="filter-check"><input type="checkbox" value="nagoya" checked> 名古屋高速</label>
									<label class="filter-check"><input type="checkbox" value="hanshin" checked> 阪神高速</label>
									<label class="filter-check"><input type="checkbox" value="pref" checked> 都道府県警察（廃止）</label>
									<label class="filter-check"><input type="checkbox" value="honshi" checked> 本四路側（廃止）</label>
									<label class="filter-check"><input type="checkbox" value="fukuoka" checked> 福岡高速（廃止）</label>
									<label class="filter-check"><input type="checkbox" value="other" checked> その他</label>
									<label class="filter-check"><input type="checkbox" value="unknown" checked> 不明</label>
								</div>
							</div>
						</div>
					</details>
					<div id="map"></div>
				</div>
				<div class="right">
<?= raw_html($statusPanelHtml) ?>
				</div>
			</div>
