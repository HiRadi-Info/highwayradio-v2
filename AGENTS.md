# highwayradio-v2 — エージェント共通ルール

このファイルは Lead / 全 Teammate が必ず最初に読むこと。詳細は docs/CONTRACT.md を参照。

## プロジェクト
- PHP 8.4+ の SSR + Hotwire Turbo（先読み・View Transitions）による「ハイウェイラジオ 情報まとめ」V2。
- V1（C:\Users\user\Documents\highwayradio）の UI を当面そのまま踏襲する。UI 刷新は後フェーズ。
- ルーティングは自作の属性ルート＋コンパイル済みキャッシュ（App\Routing）。

## 守ること
- 担当外のファイルは編集しない（所有権は docs/CONTRACT.md の表に従う）。変更が必要なら Lead へメッセージ。
- PHP は declare(strict_types=1)、インデントはタブ、日本語コメント可。
- ビューでは必ず e() でエスケープする。DB は V1 と共通（highwayradio_*）で、V2 からの書き込みも同じ DB に行われる。
- public_html/data/ は公開アセットの置き場（画像は public_html/data/img、コミット対象）。data/ は非公開データ専用で Web から配信しない。両者を混ぜない・画像を data/ に置かない。
- DB は V1 と共通（highwayradio_{map,detail,notice,act,comment}）。V2 専用の複製DBは持たない。data は V2/data（DATA_DIR）を使い、V1 の data・Apache は変更しない。
- JS 内で HTML を書く場合は V1 同様 /* html */ を先頭に付ける（AGENTS.md の流儀）。
- Turbo の prefetch は hover だけで GET を発行する。ログアウト・削除など副作用のある GET リンクには data-turbo-prefetch="false"（必要なら data-turbo="false"）を付け、サーバー側でも X-Sec-Purpose: prefetch を無視する。
- 検証は「php -l」「php backend/bin/route-cache.php」「HTTP 200」まで最低限実施し、結果を Task 完了時に報告する。
- 完了報告は send_message で Lead へ。何を変えたか・検証コマンドと結果・残課題を簡潔に。
- public_html/js は、開発用と公開用でフォルダが分かれています。詳しくはREADME.mdを参照。

## 起動・検証コマンド（V2 ルートで実行）
- ルートキャッシュ: php backend/bin/route-cache.php
- 開発サーバー: php -S 127.0.0.1:8080 -t public_html scripts/dev-router.php
- フロントビルド: cd frontend; npm install; npm run build
- バックエンド依存: cd backend; composer install --no-dev -o（vendored V1ライブラリはcomposer管理）
- ルーター単体テスト: php tests/run.php
- ルーターベンチ: php backend/bin/bench-router.php
- 静的チェック: Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
- JS minify化: scripts/js-file-minify.ps1

## 禁止
- 承認プロンプトは無効。sandbox_permissions を要求しない。
- V1 ディレクトリ（C:\Users\user\Documents\highwayradio）を編集しない（参照のみ。ただしLegacy移植のための参照コピーは可）。
- 既存の V1 Apache（ポート80）は変更しない（参照のみ）。DB は共通のため、V2 からの書き込みは V1 側にも反映される点に注意する。
