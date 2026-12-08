import { defineConfig } from "vite";

export default defineConfig({
	base: "./",
	build: {
		outDir: "../public_html/assets",
		emptyOutDir: true,
		manifest: true,
		assetsDir: ".",
		cssTarget: "esnext",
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