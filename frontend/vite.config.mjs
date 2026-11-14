import { defineConfig } from "vite";

// highwayradio-v2 / Vite ビルド設定（CONTRACT §8.1）
//
// - 出力先: ../public_html/assets （PHP の AssetManager が .vite/manifest.json を読む）
// - manifest のキーは src/main.js / src/styles/*.css（config.php の aliases と対応）
// - assetsDir を "." にして public/assets 直下へフラット出力する
//   （AssetManager::url() は base + "/assets/" + manifest.file で解決するため）
// - base を相対 "./" にして、CSS 内のフォント URL を資産ディレクトリ相対で出力する
//   （サイトがサブディレクトリ配下に置かれても壊れないようにする）
export default defineConfig({
	base: "./",
	build: {
		outDir: "../public_html/assets",
		emptyOutDir: true,
		manifest: true,
		assetsDir: ".",
		rollupOptions: {
			input: {
				app: "src/main.js",
				style: "src/styles/style.css",
				dark: "src/styles/dark.css",
				docs: "src/styles/docs.css",
			},
		},
	},
});
