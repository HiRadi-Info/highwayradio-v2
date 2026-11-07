window.addEventListener("load",() => {
	document.querySelector(".page").classList.add("fade-in");
	const fadeTargets = document.querySelectorAll(".fade-target");
	fadeTargets.forEach((el) => el.classList.add("fade-in"));
	const loading = document.getElementById("loading");

	setTimeout(() => {
		loading.classList.remove("show");
	},150);
});

// a
const page = document.querySelector(".page");
document.addEventListener("click",(e) => {
	const link = e.target.closest("a");
	if(!link) return;
	// 編集者アバターはユーザーカードを開くので遷移しない（js/user-card.js が処理）
	if(link.classList.contains("edit-avatar")) return;
	
	const href = link.href;
	if(link.dataset.transition === "false") return;
	if(href.includes("#")) return;
	if(link.target === "_blank") return;
	if(!href) return;
	
	e.preventDefault();

	document.body.style.overflow = "hidden";
	page.classList.remove("fade-in");
	page.classList.add("fade-out");
	const fadeTargets = document.querySelectorAll(".fade-target");
	fadeTargets.forEach((el) => {
		el.classList.remove("fade-in");
		el.classList.add("fade-out");
	});
	loading.classList.add("show");

	let loadingPhase = 0;
	const loadingMessages = [
		"Loading...",
		"Loading takes a long time...",
		"Still working on it...",
		"Almost there...",
		"The server may be busy!"
	];
	const intervalId = setInterval(() => {
		loadingPhase++;
		if(loadingPhase < loadingMessages.length) {
			document.querySelector(".loading-span").textContent = loadingMessages[loadingPhase];
		}
	},6000);
	setTimeout(() => {
		clearInterval(intervalId);
		location.href = href;
	},200);
});

window.addEventListener("pageshow",(e) => {
	if(e.persisted) {
		// bfcache復帰時は fade-out が残っているため、外してすりガラスを消す
		const page = document.querySelector(".page");
		page.classList.remove("fade-out");
		page.classList.add("fade-in");
		document.getElementById("loading")?.classList.remove("show");
		document.body.style.overflow = "";
	}
});