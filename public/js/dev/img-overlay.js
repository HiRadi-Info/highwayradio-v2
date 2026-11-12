/**
 * Image Overlay v 1.0.0
 * created by yu-.
 * MIT LICENSE
 */

document.addEventListener("DOMContentLoaded",function() {
	const overlay = document.createElement("div");
	overlay.className = "img-overlay";
	overlay.innerHTML = /* html */ `
		<div class="nav-arrow prev" data-direction="prev"></div>
		<div class="nav-arrow next" data-direction="next"></div>
		<img class="img-overlay-img" alt="">
		<small></small>
	`;
	document.body.appendChild(overlay);

	let touchStartX = 0;
	let touchCurrentX = 0;
	let isDragging = false;

	const overlayImg = document.querySelector(".img-overlay-img");
	const overlayPre = document.querySelector(".img-overlay small");
	const allImages = Array.from(document.querySelectorAll(`[data-img="click-large"]`));

	// キャプションは「ファイル名 - 説明」。説明が無ければファイル名だけにする（undefined を出さない）
	function caption(node) {
		const fileName = node.src.split("/").pop();
		const desc = (node.dataset.desc || node.alt || "").trim();
		return desc === "" ? fileName : `${fileName} - ${desc}`;
	}
	
	overlay.addEventListener("touchstart",(e) => {
		if (!overlay.classList.contains("show")) return;
		touchStartX = e.touches[0].clientX;
		touchCurrentX = touchStartX;
		isDragging = true;
		overlayImg.style.transition = "none";
	});

	overlay.addEventListener("touchmove",(e) => {
		if(!isDragging || !overlay.classList.contains("show")) return;
		e.preventDefault();
		
		touchCurrentX = e.touches[0].clientX;
		const diffX = touchCurrentX - touchStartX;
		
		const translateX = Math.max(Math.min(diffX,200),-200);
		overlayImg.style.transform = `translateX(${translateX}px) rotate(${translateX * 0.05}deg)`;
		// overlayImg.style.opacity = 1 - Math.abs(translateX) / 400;
	},{ passive: false });

	overlay.addEventListener("touchend",(e) => {
		if(!isDragging || !overlay.classList.contains("show")) return;
		
		const diffX = touchStartX - touchCurrentX;
		const absDiff = Math.abs(diffX);
		overlayImg.style.transition = "transform 0.3s ease, opacity 0.3s ease";
		
		if(absDiff > 50) {
			if(diffX > 0) {
				slideImage("next");
			} else {
				slideImage("prev");
			}
		} else {
			overlayImg.style.transform = "";
			overlayImg.style.opacity = "";
		}
		
		isDragging = false;
	});

	function slideImage(direction) {
		let newIndex = parseInt(overlay.dataset.currentIndex);
		if(direction === "prev") {
			newIndex = (newIndex - 1 + allImages.length) % allImages.length;
		} else {
			newIndex = (newIndex + 1) % allImages.length;
		}
		
		setTimeout(() => {
			const newImg = allImages[newIndex];
			overlayImg.src = newImg.src;
			overlayPre.textContent = caption(newImg);
			overlay.dataset.currentIndex = newIndex;
			
			overlayImg.style.transform = "";
		},50);
	}

	document.addEventListener("click",(e) => {
		const target = e.target;

		if(target.dataset.img === "click-large") {
			const currentIndex = allImages.indexOf(target);
			overlay.dataset.currentIndex = currentIndex;
			overlay.dataset.totalImages = allImages.length;
			overlay.dataset.single = allImages.length === 1;
			
			overlayImg.src = target.src;
			overlayImg.alt = "拡大画像";
			overlayPre.textContent = caption(target);
			
			overlay.classList.add("show");
		}

		if(target.classList.contains("img-overlay")) {
			target.classList.remove("show");
		}
		
		const navBtn = target.closest(".nav-arrow");
		if(navBtn) {
			const direction = navBtn.dataset.direction;
			slideImage(direction);
		}
	});
	
	document.addEventListener("keydown",(e) => {
		const overlay = document.querySelector(".img-overlay");
		if(!overlay.classList.contains("show")) return;
		
		if(e.key === "ArrowLeft") {
			slideImage("prev");
		} else if(e.key === "ArrowRight") {
			slideImage("next");
		} else if(e.key === "Escape") {
			overlay.classList.remove("show");
		}
	});
});