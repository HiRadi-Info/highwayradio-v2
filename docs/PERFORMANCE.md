# V2 ルーティング性能

計測日: 2026-11-06 / PHP 8.5.2 (ZTS, Windows) / 反復 50,000 / php backend/bin/bench-router.php

## 新 Route の設計
- #[Route] 属性からビルド時にルート表をコンパイルし、storage/cache/routes.php に保存。
- 静的ルート: 連想配列の完全一致（O(1)）
- 動的ルート: セグメントTrie（O(セグメント数)）。静的セグメント優先、次に {param}。
- 実行時は require した配列を引くだけ。ファイル走査・URL→クラス名変換・候補クラスの class_exists 総当たりは行わない。
- development のみ、コントローラの mtime を見て自動再コンパイル。production はキャッシュ必須。

## 旧 Route（V1）との比較
旧方式は、URL セグメントをクラス名へ変換して候補（例: Router\Detail\Xxx → Router\Detail）を class_exists で順に試す。
存在しない候補では Composer autoloader のファイル探索（is_file）が走る。

| ケース | 旧方式シミュレーション | 新方式 | 高速化 |
|---|---|---|---|
| 総合（8サンプル） | 86,252 ops/s (11,594 ns/op) | 573,885 ops/s (1,743 ns/op) | **6.65x** |
| 静的ルート | 15,218 ns/op | 1,436 ns/op | **10.60x** |
| 動的ルート | 20,494 ns/op | 3,414 ns/op | **6.00x** |
| 未マッチURL | 117,339 ns/op | 1,332 ns/op | **88.08x** |

※ Windows + 同時作業負荷により計測値は 6.6x〜8.5x 程度で変動するが、いずれの計測でも静的・動的・未マッチすべてで大幅に高速。

- 旧方式は候補が多いほど遅く、404 になる URL ほど不利（全候補のファイル探索が走る）。
- 新方式は未マッチでも Trie を1回辿るだけで一定コスト。
- 計測は「ルーティング解決」のマイクロベンチマーク。ページ本体の DB/テンプレート処理は含まない。

## ルートキャッシュ
- 30ルート（静的26 / 動的末端4）で 18.4 KB。
- コールドコンパイル: 約53 ms（デプロイ時に1回）。
- production のリクエスト時コストは require 1回のみ（OPcache 有効前提）。
- デプロイ時: php backend/bin/route-cache.php
- 健全性確認: php backend/bin/route-cache.php --check

## SSR + Turbo 側の性能方針
- 初期表示は完全 SSR（クライアントでデータ取得しない。例外はマップの局データのみ）。
- 画面遷移は Turbo Drive（同一オリジンのリンク）。ページ全体の再評価を避け、<body> のみ差し替え。
- ホバー時の先読み（Turbo prefetch）で遷移体感を短縮。
- View Transitions API（meta name="view-transition"）で遷移を滑らかに。
- Vite のハッシュ付きアセット + 長期キャッシュ（public/.htaccess）。
- 検索は Turbo Frame で結果部分のみ更新。

## 制約・注意
- ベンチは同一プロセス内の解決コスト。実サイトの TTFB は DB・テンプレート・ネットワークの影響が大きい。
- OPcache 無効環境ではコンパイル済み配列の require コストが増えるため、本番は OPcache 推奨。
- ルート追加時は route-cache の再生成が必要（development では自動）。
