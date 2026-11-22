// ===================== MAP LINE EDITOR (上下線統合版) =====================
/** Tabler Icons（インラインSVGスプライト）の <svg> を組み立てる。 */
function tiIcon(name, className) {
	const safe = String(name ?? "").toLowerCase().replace(/[^a-z0-9-]/g, "");
	if (!safe) return "";
	const extra = className ? " " + String(className).replace(/[^a-z0-9- ]/gi, "") : "";
	return '<svg class="ti ti-' + safe + extra + '" aria-hidden="true" focusable="false"><use href="#ti-' + safe + '"></use></svg>';
}

function initMapLineEditor(mapId,options = {}) {
	const {
		center = [35.652832,139.839478],
		zoom = 5,
		onChangeUp = null,
		onChangeDown = null
	} = options;

	const map = L.map(mapId,{
		center,
		zoom
	});

	// ---- Base Layers ----
	const baseMaps = {
		"OpenStreetMap": L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png",{
			attribution: `&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a> contributors`,
			maxZoom: 21,
			maxNativeZoom: 19,
			referrerPolicy: "strict-origin-when-cross-origin",
		}),
		"地理院地図": L.tileLayer("https://cyberjapandata.gsi.go.jp/xyz/std/{z}/{x}/{y}.png",{
			attribution: `<a href="https://maps.gsi.go.jp/development/ichiran.html" target="_blank">国土地理院</a>`,
			maxZoom: 21,
			maxNativeZoom: 18,
			referrerPolicy: "strict-origin-when-cross-origin",
		}),
		"Google マップ": L.tileLayer("https://mt1.google.com/vt/lyrs=m&x={x}&y={y}&z={z}",{
			attribution: `&copy; <a href="https://developers.google.com/maps/documentation" target="_blank">Google</a>`,
			maxZoom: 21,
			referrerPolicy: "strict-origin-when-cross-origin",
		})
	};
	L.control.layers(baseMaps,{}).addTo(map);
	baseMaps["OpenStreetMap"].addTo(map);

	// ---- Satellite Overlay Sources ----
	const satelliteSources = {
		"Google": {
			url: "https://mt1.google.com/vt/lyrs=s&x={x}&y={y}&z={z}",
			attribution: `&copy; Google`,
			maxNativeZoom: 21
		},
		"地理院": {
			url: "https://cyberjapandata.gsi.go.jp/xyz/ort/{z}/{x}/{y}.jpg",
			attribution: `<a href="https://maps.gsi.go.jp/development/ichiran.html" target="_blank">国土地理院</a>`,
			maxNativeZoom: 18
		},
		"Esri": {
			url: "https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}",
			attribution: `Tiles &copy; Esri &mdash; Source: Esri, i-cubed, USDA, USGS, AEX, GeoEye, Getmapping, Aerogrid, IGN, IGP, UPR-EGP, and the GIS User Community`,
			maxNativeZoom: 19
		}
	};

	let currentOpacity = 0.5;
	let currentSourceKey = "Google";
	
	function createSatelliteLayer(sourceKey,opacity) {
		const source = satelliteSources[sourceKey];
		return L.tileLayer(source.url, {
			attribution: source.attribution,
			maxZoom: 21,
			maxNativeZoom: source.maxNativeZoom,
			opacity: opacity
		});
	}

	let satelliteLayer = createSatelliteLayer(currentSourceKey,currentOpacity);
	satelliteLayer.addTo(map);

	map.on("baselayerchange",() => {
		satelliteLayer.bringToFront();
	});

	L.control.scale({
		position: "topleft",
		imperial: false
	}).addTo(map);

	// ---- Line configs ----
	const LINE_CONFIG = {
		up: {
			label: "上り線",
			color: "#e34234",
			midColor: "#e34234",
			pointClass: "le-point-up",
			midClass: "le-mid-up"
		},
		down: {
			label: "下り線",
			color: "#3b82f6",
			midColor: "#3b82f6",
			pointClass: "le-point-down",
			midClass: "le-mid-down"
		}
	};

	// ---- State ----
	let activeLine = "up"; // "up" | "down"
	const lineData = {
		up: {
			points: [],
			midPoints: [],
			polylineLayer: null,
			pointMarkers: [],
			midMarkers: []
		},
		down: {
			points: [],
			midPoints: [],
			polylineLayer: null,
			pointMarkers: [],
			midMarkers: []
		}
	};

	// ---- Undo/Redo (per active line) ----
	const MAX_HISTORY = 50;
	const history = {
		up: {
			undoStack: [],
			redoStack: []
		},
		down: {
			undoStack: [],
			redoStack: []
		}
	};

	function getState() { return lineData[activeLine]; }
	function getOtherState() { return lineData[activeLine === "up" ? "down" : "up"]; }
	function getHistory() { return history[activeLine]; }

	function saveState() {
		const state = getState();
		const snapshot = {
			points: state.points.map(ll => ({
				lat: ll.lat,
				lng: ll.lng
			})),
			midPoints: state.midPoints.map(mp => ({
				id: mp.id,
				latlng: {
					lat: mp.latlng.lat,
					lng: mp.latlng.lng
				},
				segmentIndex: mp.segmentIndex,
				order: mp.order
			}))
		};
		const h = getHistory();
		h.undoStack.push(snapshot);
		if(h.undoStack.length > MAX_HISTORY) h.undoStack.shift();
		h.redoStack = [];
		updateUndoRedoBtns();
		notifyChange();
	}

	function restoreState(snapshot) {
		const state = getState();
		state.points = snapshot.points.map(c => L.latLng(c.lat,c.lng));
		state.midPoints = snapshot.midPoints.map(mp => ({
			id: mp.id,
			latlng: L.latLng(mp.latlng.lat,mp.latlng.lng),
			segmentIndex: mp.segmentIndex,
			order: mp.order
		}));
	}

	function currentSnapshot() {
		const state = getState();
		return {
			points: state.points.map(ll => ({
				lat: ll.lat,
				lng: ll.lng
			})),
			midPoints: state.midPoints.map(mp => ({
				id: mp.id,
				latlng: { 
					lat: mp.latlng.lat,
					lng: mp.latlng.lng
				},
				segmentIndex: mp.segmentIndex,
				order: mp.order
			}))
		};
	}

	function undo() {
		const h = getHistory();
		if(h.undoStack.length === 0) return;
		h.redoStack.push(currentSnapshot());
		restoreState(h.undoStack.pop());
		redrawActiveLine();
		updateUndoRedoBtns();
		notifyChange();
	}

	function redo() {
		const h = getHistory();
		if(h.redoStack.length === 0) return;
		h.undoStack.push(currentSnapshot());
		restoreState(h.redoStack.pop());
		redrawActiveLine();
		updateUndoRedoBtns();
		notifyChange();
	}

	function updateUndoRedoBtns() {
		const h = getHistory();
		toolbarContainer.querySelector(".le-undo").disabled = h.undoStack.length === 0;
		toolbarContainer.querySelector(".le-redo").disabled = h.redoStack.length === 0;
	}

	function notifyChange() {
		const upData = exportLineData("up");
		const downData = exportLineData("down");
		if(onChangeUp) onChangeUp(upData);
		if(onChangeDown) onChangeDown(downData);
	}

	// ---- Toolbar ----
	const toolbarHtml = /* html */ `
		<div class="line-editor-toolbar">
			<button type="button" class="le-switch-up active" title="上り線を編集">⬆ 上り</button>
			<button type="button" class="le-switch-down" title="下り線を編集">⬇ 下り</button>
			<span class="le-separator">|</span>
			<button type="button" class="le-touch active" title="操作">${tiIcon("pointer")}</button>
			<button type="button" class="le-add-point" title="ポイント追加">${tiIcon("circle-dot")}</button>
			<button type="button" class="le-add-mid" title="中間点追加" disabled>${tiIcon("circle-dotted")}</button>
			<button type="button" class="le-delete" title="削除">${tiIcon("trash")}</button>
			<button type="button" class="le-undo" title="元に戻す" disabled>${tiIcon("arrow-back-up")}</button>
			<button type="button" class="le-redo" title="やり直す" disabled>${tiIcon("arrow-forward-up")}</button>
			<button type="button" class="le-reset-active" title="現在の線をリセット">${tiIcon("refresh")}</button>
			<button type="button" class="le-fix" title="全ポイント化">${tiIcon("hammer")}</button>
			<button type="button" class="le-lat-lng" title="緯度経度から">${tiIcon("map-pin")}</button>
			<button type="button" class="le-json" title="JSONインポート/エクスポート">${tiIcon("code")}</button>
			<button type="button" class="le-fullscreen" title="フルスクリーン">${tiIcon("maximize")}</button>
		</div>
	`;

	const toolbarContainer = document.createElement("div");
	toolbarContainer.innerHTML = toolbarHtml;
	map.getContainer().appendChild(toolbarContainer);

	// ---- Opacity & Source Control ----
	const opacityHtml = /* html */ `
		<div class="le-opacity-controls">
			<select class="le-satellite-select" title="航空写真のソース切り替え">
				<option value="Google" selected>Google 航空写真</option>
				<option value="地理院">地理院 航空写真</option>
				<option value="Esri">Esri 衛星画像</option>
			</select>
			<span class="le-separator-small">|</span>
			<span>透過率</span>
			<input type="range" class="le-opacity-slider" min="0" max="100" value="50">
			<span class="le-opacity-value">50%</span>
		</div>
	`;
	const opacityContainer = document.createElement("div");
	opacityContainer.innerHTML = opacityHtml;
	map.getContainer().appendChild(opacityContainer);
	
	const slider = opacityContainer.querySelector(".le-opacity-slider");
	const sourceSelect = opacityContainer.querySelector(".le-satellite-select");

	slider.addEventListener("mousedown",(e) => { e.stopPropagation(); map.dragging.disable(); });
	slider.addEventListener("touchstart",(e) => { e.stopPropagation(); map.dragging.disable(); });
	document.addEventListener("mouseup",() => map.dragging.enable());
	document.addEventListener("touchend",() => map.dragging.enable());
	[toolbarContainer,opacityContainer].forEach(el => L.DomEvent.disableClickPropagation(el));
	
	slider.addEventListener("input",(e) => {
		const val = e.target.value / 100;
		currentOpacity = val;
		satelliteLayer.setOpacity(val);
		opacityContainer.querySelector(".le-opacity-value").textContent = e.target.value + "%";
		if(val === 0) map.removeLayer(satelliteLayer);
		else if(!map.hasLayer(satelliteLayer)) satelliteLayer.addTo(map);
		if(map.hasLayer(satelliteLayer)) satelliteLayer.bringToFront();
	});

	sourceSelect.addEventListener("change",(e) => {
		currentSourceKey = e.target.value;
		map.removeLayer(satelliteLayer);
		satelliteLayer = createSatelliteLayer(currentSourceKey, currentOpacity);
		
		if(currentOpacity > 0) {
			satelliteLayer.addTo(map);
			satelliteLayer.bringToFront();
		}
	});

	// ---- CSS ----
	const style = document.createElement("style");
	style.textContent = /* css */ `
		#${mapId} img { border-radius: 0; }
		.line-editor-toolbar {
			position: absolute; bottom: 5px; left: 5px; z-index: 1000;
			padding: 6px 6px; border-radius: 32px;
			box-shadow: 0 2px 10px rgba(0,0,0,0.2);
			display: flex; gap: 4px; flex-wrap: wrap; pointer-events: auto;
			backdrop-filter: blur(3px);
			background: rgba(44,62,102,0.85);
			border: 1px solid rgba(255,255,255,0.3);
			align-items: center;
		}
		.line-editor-toolbar button {
			background: #2c3e66; border: none; color: white;
			padding: 6px 9px; border-radius: 24px; cursor: pointer;
			font-size: 14px; font-weight: bold; transition: 0.2s;
			box-shadow: 0 1px 3px rgba(0,0,0,0.2);
		}
		.line-editor-toolbar button:hover { background: #1e2b48; transform: scale(0.97); }
		.line-editor-toolbar button:disabled { background: #555; opacity: 0.5; cursor: not-allowed; transform: none; }
		.line-editor-toolbar button.active { background: #4c9f70; outline: 2px solid #ffd966; }
		.line-editor-toolbar .le-switch-up.active { background: #e34234 !important; outline: 2px solid #ffd966; }
		.line-editor-toolbar .le-switch-down.active { background: #3b82f6 !important; outline: 2px solid #ffd966; }
		.le-separator { color: rgba(255,255,255,0.4); margin: 0 4px; font-size: 18px; user-select: none; }
		.le-opacity-controls {
			position: absolute;
			top: 8px;
			left: 4%;
			z-index: 1000;
			background: rgba(0,0,0,0.7);
			padding: 6px;
			border-radius: 20px;
			color: white;
			font-size: 12px;
			backdrop-filter: blur(4px);
			display: flex;
			align-items: center;
			flex-wrap: wrap;
			gap: 4px;
			pointer-events: auto;
			user-select: none;
		}
		.le-opacity-controls input { width: 100px; pointer-events: auto; }
		.le-opacity-controls select {
			background: rgba(255,255,255,0.9); color: #333; border: none;
			border-radius: 15px; padding: 2px 4px; margin: 0; font-size: 11px; cursor: pointer;
			outline: none;
			width: auto;
		}
		.le-opacity-controls option {
			padding: 5px;
			font-size: 14px;
		}
		.le-separator-small { color: rgba(255,255,255,0.4); margin: 0 4px; }
		@media (max-width: 600px) {
			.line-editor-toolbar button { padding: 6px 10px; font-size: 12px; }
			.line-editor-toolbar { gap: 4px; padding: 6px 8px; }
		}
	`;
	document.head.appendChild(style);

	// ---- Icons ----
	function getMainIcon(lineType) {
		const color = LINE_CONFIG[lineType].color;
		return L.divIcon({
			className: "custom-div-icon",
			html: /* html */ `<div style="background:${color};width:12px;height:12px;border-radius:50%;border:2px solid white;box-shadow:0 0 0 1px black;"></div>`,
			iconSize: [16,16]
		});
	}

	function getMidIcon(lineType) {
		const color = LINE_CONFIG[lineType].midColor;
		return L.divIcon({
			className: "custom-div-icon",
			html: /* html */ `<div style="background:${color};width:8px;height:8px;border-radius:50%;border:2px solid white;box-shadow:0 0 0 1px #333;"></div>`,
			iconSize: [12,12]
		});
	}

	// 座標は常に6桁（約0.1m）に丸める。外部JSONに長い小数が混ざっていても増殖させない。
	function roundNum(v) {
		return Math.round(Number(v) * 1e6) / 1e6;
	}

	function roundLatLng(ll) {
		return L.latLng(roundNum(ll.lat),roundNum(ll.lng));
	}

	// ---- Line Logic (operates on activeLine state) ----
	function buildLineCoords(lineType) {
		const state = lineData[lineType];
		if(state.points.length === 0) return [];
		if(state.points.length === 1) return [state.points[0]];
		const result = [];
		for(let i = 0; i < state.points.length - 1; i++) {
			result.push(state.points[i]);
			state.midPoints
				.filter(mp => mp.segmentIndex === i)
				.sort((a,b) => a.order - b.order)
				.forEach(m => result.push(m.latlng));
		}
		result.push(state.points[state.points.length - 1]);
		return result;
	}

	function redrawLine(lineType) {
		const state = lineData[lineType];
		const config = LINE_CONFIG[lineType];
		const coords = buildLineCoords(lineType);

		if(state.polylineLayer) map.removeLayer(state.polylineLayer);
		state.polylineLayer = coords.length >= 2 ? L.polyline(coords,{
			color: config.color,
			weight: 6,
			opacity: 0.8
		}).addTo(map) : null;

		// Clear old markers
		state.pointMarkers.forEach(m => map.removeLayer(m));
		state.pointMarkers = [];
		state.midMarkers.forEach(m => {
			if(m.marker) map.removeLayer(m.marker);
		});
		state.midMarkers = [];

		// Draw main points
		state.points.forEach((latlng,idx) => {
			const marker = L.marker(latlng,{
				draggable: true,
				icon: getMainIcon(lineType)
			});
			marker.on("dragstart",() => {
				if(activeLine === lineType) saveState();
			});
			marker.on("drag",(e) => {
				state.points[idx] = roundLatLng(e.target.getLatLng());
				if(state.polylineLayer) state.polylineLayer.setLatLngs(buildLineCoords(lineType));
			});
			marker.on("dragend",() => redrawLine(lineType));
			marker.on("click",() => {
				if(activeLine === lineType && currentMode === "delete") {
					saveState();
					deleteMainPoint(idx);
				}
			});
			marker.addTo(map);
			state.pointMarkers.push(marker);
		});

		// Draw mid points
		state.midPoints.forEach((mp,mpIdx) => {
			const marker = L.marker(mp.latlng,{
				draggable: true,
				icon: getMidIcon(lineType)
			});
			marker.on("dragstart",() => {
				if(activeLine === lineType) saveState();
			});
			marker.on("drag",(e) => {
				mp.latlng = roundLatLng(e.target.getLatLng());
				if(state.polylineLayer) state.polylineLayer.setLatLngs(buildLineCoords(lineType));
			});
			marker.on("dragend",() => redrawLine(lineType));
			marker.on("click",(e) => {
				L.DomEvent.stopPropagation(e);
				if(activeLine === lineType && currentMode === "delete") {
					saveState();
					deleteMidPoint(mpIdx);
				}
			});
			marker.addTo(map);
			state.midMarkers.push({
				marker,
				idx: mpIdx,
				ref: mp
			});
		});
	}

	function redrawActiveLine() {
		redrawLine(activeLine);
		toolbarContainer.querySelector(".le-add-mid").disabled = getState().points.length < 2;
	}

	function redrawAllLines() {
		redrawLine("up");
		redrawLine("down");
		toolbarContainer.querySelector(".le-add-mid").disabled = getState().points.length < 2;
	}

	function addMidpointOnLine(latlng,segmentIndex) {
		saveState();
		const state = getState();
		const existingOnSegment = state.midPoints.filter(mp => mp.segmentIndex === segmentIndex);
		state.midPoints.push({
			id: Date.now() + Math.random(),
			latlng: roundLatLng(latlng),
			segmentIndex,
			order: existingOnSegment.length
		});
		rebuildMidpointOrders();
		redrawActiveLine();
	}

	function deleteMainPoint(index) {
		const state = getState();
		const newMids = state.midPoints.filter(mp => mp.segmentIndex !== index - 1 && mp.segmentIndex !== index);
		state.points.splice(index,1);
		for(let mp of newMids) if(mp.segmentIndex > index) mp.segmentIndex -= 1;
		state.midPoints.length = 0;
		state.midPoints.push(...newMids);
		rebuildMidpointOrders();
		redrawActiveLine();
	}

	function deleteMidPoint(mpIdx) {
		const state = getState();
		if(mpIdx >= 0 && mpIdx < state.midPoints.length) {
			state.midPoints.splice(mpIdx,1);
			rebuildMidpointOrders();
			redrawActiveLine();
		}
	}

	function rebuildMidpointOrders() {
		const state = getState();
		const groups = new Map();
		for(let mp of state.midPoints) {
			if(!groups.has(mp.segmentIndex)) groups.set(mp.segmentIndex,[]);
			groups.get(mp.segmentIndex).push(mp);
		}
		for(let [seg,arr] of groups.entries()) {
			if(seg >= 0 && seg < state.points.length - 1) {
				const p1 = state.points[seg],p2 = state.points[seg + 1];
				arr.sort((a,b) => getProjectionT(a.latlng,p1,p2) - getProjectionT(b.latlng,p1,p2));
			}
			arr.forEach((mp,i) => mp.order = i);
		}
		state.midPoints.sort((a,b) => a.segmentIndex - b.segmentIndex || a.order - b.order);
	}

	function getProjectionT(latlng,p1,p2) {
		const dx = p2.lng - p1.lng,dy = p2.lat - p1.lat;
		const len2 = dx * dx + dy * dy;
		if(len2 === 0) return 0;
		return Math.min(1,Math.max(0,((latlng.lng - p1.lng) * dx + (latlng.lat - p1.lat) * dy) / len2));
	}

	function nearestPointOnSegment(p,a,b) {
		const ax = a.lng,ay = a.lat,bx = b.lng,by = b.lat,px = p.lng,py = p.lat;
		const abx = bx - ax,aby = by - ay;
		const t = Math.min(1,Math.max(0,((px - ax) * abx + (py - ay) * aby) / (abx * abx + aby * aby || 1)));
		return L.latLng(ay + aby * t,ax + abx * t);
	}

	function findClosestSegmentPoint(clickLatLng) {
		const state = getState();
		if(state.points.length < 2) return {
			segmentIndex: -1
		};

		let minDist = Infinity,bestSegment = -1;
		for(let i = 0; i < state.points.length - 1; i++) {
			const nearest = nearestPointOnSegment(clickLatLng,state.points[i],state.points[i + 1]);
			const cp = map.latLngToContainerPoint(clickLatLng);
			const np = map.latLngToContainerPoint(nearest);
			const d = Math.hypot(cp.x - np.x,cp.y - np.y);
			if(d < minDist) {
				minDist = d;
				bestSegment = i;
			}
		}
		return { segmentIndex: bestSegment };
	}

	// ---- Modes ----
	let currentMode = "touch";
	let lineClickWrapper = null;

	function onMapClickForAddPoint(e) {
		if(currentMode !== "addPoint") return;
		saveState();
		getState().points.push(roundLatLng(e.latlng));
		redrawActiveLine();
	}

	function enableMidpointMode() {
		disableLineClickHandler();
		lineClickWrapper = (e) => {
			if(currentMode !== "addMidpoint") return;
			if(getState().points.length < 2) {
				showAlert("最初に2点以上のラインを作成してください。");
				return;
			}
			const { segmentIndex } = findClosestSegmentPoint(e.latlng);
			if(segmentIndex !== -1) addMidpointOnLine(e.latlng,segmentIndex);
		};
		map.on("click",lineClickWrapper);
	}

	function disableLineClickHandler() {
		if(lineClickWrapper) {
			map.off("click",lineClickWrapper);
			lineClickWrapper = null;
		}
	}

	function setMode(mode) {
		currentMode = mode;
		toolbarContainer.querySelectorAll(".le-touch,.le-add-point,.le-add-mid,.le-delete").forEach(b => b.classList.remove("active"));
		const modeMap = {
			touch: ".le-touch",
			addPoint: ".le-add-point",
			addMidpoint: ".le-add-mid",
			delete: ".le-delete"
		};
		if(modeMap[mode]) toolbarContainer.querySelector(modeMap[mode]).classList.add("active");
		map.off("click",onMapClickForAddPoint);
		disableLineClickHandler();

		if(mode === "addPoint") map.on("click",onMapClickForAddPoint);
		else if(mode === "addMidpoint") enableMidpointMode();
	}

	// ---- Active Line Switching ----
	function switchActiveLine(lineType) {
		activeLine = lineType;
		toolbarContainer.querySelector(".le-switch-up").classList.toggle("active",lineType === "up");
		toolbarContainer.querySelector(".le-switch-down").classList.toggle("active",lineType === "down");
		updateUndoRedoBtns();
		redrawAllLines(); // redraw both to ensure drag handlers use correct activeLine
		toolbarContainer.querySelector(".le-add-mid").disabled = getState().points.length < 2;
	}

	// ---- Export / Import ----
	function exportLineData(lineType) {
		const state = lineData[lineType];
		if(state.points.length === 0) return [];
		const combined = [];
		for(let i = 0; i < state.points.length - 1; i++) {
			combined.push(state.points[i]);
			state.midPoints.filter(mp => mp.segmentIndex === i).sort((a,b) => a.order - b.order).forEach(m => combined.push(m.latlng));
		}
		combined.push(state.points[state.points.length - 1]);
		return combined.map(ll => ({
			lat: roundNum(ll.lat),
			lng: roundNum(ll.lng)
		}));
	}

	function importLineData(lineType,coordArray) {
		if(!Array.isArray(coordArray) || coordArray.length === 0) return;
		const state = lineData[lineType];
		state.points = coordArray.map(c => roundLatLng(L.latLng(c.lat,c.lng)));
		state.midPoints = [];
		rebuildMidpointOrders();
		redrawLine(lineType);

		if(state.points.length > 0) {
			const allCoords = buildLineCoords(lineType);
			if(allCoords.length > 0) {
				map.fitBounds(L.latLngBounds(allCoords),{
					padding: [50,50]
				});
			}
		}
	}

	function exportActiveData() {
		return exportLineData(activeLine);
	}

	function importActiveData(coordArray) {
		saveState();
		importLineData(activeLine,coordArray);
		if(getState().points.length > 0) {
			map.fitBounds(L.latLngBounds(getState().points));
		}
		notifyChange();
	}

	async function resetActiveLine() {
		const ok = await modalConfirm("確認",`現在の${LINE_CONFIG[activeLine].label}を全部消去してもよろしいですか？`);
		if(!ok) return;

		saveState();
		const state = getState();
		state.points = [];
		state.midPoints = [];
		if(state.polylineLayer) map.removeLayer(state.polylineLayer);
		state.polylineLayer = null;
		state.pointMarkers.forEach(m => map.removeLayer(m));
		state.midMarkers.forEach(m => {
			if(m.marker) map.removeLayer(m.marker);
		});
		state.pointMarkers = [];
		state.midMarkers = [];
		redrawActiveLine();
		notifyChange();
	}

	// ---- JSON Modal ----
	function showJsonModal() {
		const jsonData = JSON.stringify(exportActiveData(),null,2);
		const body = /* html */ `
			<div class="le-json-container">
				<textarea class="le-json-textarea" rows="16">${jsonData}</textarea>
				<div class="le-json-buttons">
					<button class="btn blue le-json-import">${tiIcon("file-import")} インポート</button>
					<button class="btn light le-json-copy">${tiIcon("copy")} コピー</button>
				</div>
			</div>
			<style>
				.le-json-textarea { width: 100%; box-sizing: border-box; font-family: monospace; font-size: 13px; padding: 8px; border-radius: 6px; border: 1px solid #ccc; resize: vertical; }
				.le-json-buttons { display: flex; gap: 8px; margin-top: 10px; justify-content: flex-end; }
			</style>
		`;
		// 全画面中でない（または非アクティブな）ときに exitFullscreen を呼ぶと例外になる
		if(document.fullscreenElement) document.exitFullscreen().catch(() => {});
		modalControl(true,`JSON インポート/エクスポート (${LINE_CONFIG[activeLine].label})`,body);
		setTimeout(() => {
			const textarea = document.querySelector(".le-json-textarea");
			document.querySelector(".le-json-import")?.addEventListener("click",() => {
				try {
					const data = JSON.parse(textarea.value);
					if(!Array.isArray(data)) throw new Error("配列が必要です");
					if(!data.every(c => c && typeof c.lat === "number" && typeof c.lng === "number")) {
						throw new Error("各座標は {lat, lng} の形式（数値）で指定してください");
					}
					importActiveData(data);
					modalControl(false);
				} catch (err) {
					showAlert(`JSONの形式が無効です: ${err.message}`);
				}
			});
			document.querySelector(".le-json-copy")?.addEventListener("click",() => {
				textarea.select();
				navigator.clipboard.writeText(textarea.value).then(() => showAlert("クリップボードにコピーしました！","success"));
			});
		},100);
	}

	// ---- Event bindings ----
	toolbarContainer.querySelector(".le-switch-up").addEventListener("click",() => switchActiveLine("up"));
	toolbarContainer.querySelector(".le-switch-down").addEventListener("click",() => switchActiveLine("down"));
	toolbarContainer.querySelector(".le-touch").addEventListener("click",() => setMode("touch"));
	toolbarContainer.querySelector(".le-add-point").addEventListener("click",() => setMode("addPoint"));
	toolbarContainer.querySelector(".le-add-mid").addEventListener("click",() => setMode("addMidpoint"));
	toolbarContainer.querySelector(".le-delete").addEventListener("click",() => setMode("delete"));
	toolbarContainer.querySelector(".le-undo").addEventListener("click",undo);
	toolbarContainer.querySelector(".le-redo").addEventListener("click",redo);
	toolbarContainer.querySelector(".le-reset-active").addEventListener("click",resetActiveLine);
	toolbarContainer.querySelector(".le-fix").addEventListener("click",() => importActiveData(exportActiveData()));
	toolbarContainer.querySelector(".le-lat-lng").addEventListener("click",async () => {
		const body = /* html */ `
			<div style="display:flex;flex-direction:column;gap:8px;">
				<label>緯度経度を入力してください（例: 35.652832,139.839478）</label>
				<input type="text" class="input le-latlng-input" placeholder="35.652832,139.839478">
				<div style="display:flex;gap:8px;justify-content:center;">
					<button class="btn light le-latlng-ok">追加</button>
					<button class="btn red le-latlng-cancel">キャンセル</button>
				</div>
			</div>
		`;
		
		modalControl(true,"緯度経度から追加",body);
		
		const input = document.querySelector(".le-latlng-input");
		input.focus();
		
		const done = () => {
			const value = input.value.trim();
			modalControl(false);
			if(!value) return;
			const parts = value.split(",");
			const lat = parseFloat(parts[0]),lng = parseFloat(parts[1]);
			if(isNaN(lat) || isNaN(lng)) { showAlert("数値で入力してください"); return; }
			saveState();
			getState().points.push(roundLatLng(L.latLng(lat,lng)));
			redrawActiveLine();
		};
		
		document.querySelector(".le-latlng-ok").addEventListener("click",done);
		document.querySelector(".le-latlng-cancel").addEventListener("click",() => modalControl(false));
		input.addEventListener("keydown",(e) => {
			if(e.key === "Enter") done();
		});
	});
	toolbarContainer.querySelector(".le-json").addEventListener("click",showJsonModal);
	toolbarContainer.querySelector(".le-fullscreen").addEventListener("click",() => {
		const container = map.getContainer();
		if(document.fullscreenElement) {
			document.exitFullscreen().catch(() => {});
		} else {
			container.requestFullscreen().catch(() => {});
		}
	});
	document.addEventListener("fullscreenchange",() => {
		const icon = toolbarContainer.querySelector(".le-fullscreen .ti");
		const iconName = document.fullscreenElement ? "minimize" : "maximize";
		icon.className = "ti ti-" + iconName;
		icon.querySelector("use")?.setAttribute("href", "#ti-" + iconName);
		setTimeout(() => map.invalidateSize(),100);
	});

	// ---- Init ----
	setMode("touch");
	redrawAllLines();
	updateUndoRedoBtns();

	// ---- Public API ----
	return {
		getUpData: () => exportLineData("up"),
		getDownData: () => exportLineData("down"),
		setUpData: (coords) => {
			importLineData("up",coords);
			notifyChange();
		},
		setDownData: (coords) => {
			importLineData("down",coords);
			notifyChange();
		},
		setActiveLine: (lineType) => switchActiveLine(lineType),
		getActiveLine: () => activeLine,
		resetAll: async() => {
			const ok = await modalConfirm("確認","上下線両方を全て消去しますか？");
			if(!ok) return;
			["up","down"].forEach(lt => {
				const s = lineData[lt];
				s.points = []; s.midPoints = [];
				if(s.polylineLayer) map.removeLayer(s.polylineLayer);
				s.polylineLayer = null;
				s.pointMarkers.forEach(m => map.removeLayer(m));
				s.midMarkers.forEach(m => {
					if(m.marker) map.removeLayer(m.marker);
				});
				s.pointMarkers = []; s.midMarkers = [];
			});
			redrawAllLines();
			notifyChange();
		},
		map
	};
}