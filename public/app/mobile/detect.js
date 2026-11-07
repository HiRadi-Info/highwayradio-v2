"use strict";
/* ============================================================
   放送音声検出エンジン（ポケットラジオ → スマホの音声入力）
   ------------------------------------------------------------
   走行中でも安定して「放送中 / ノイズ（放送なし）」を判定するための
   DSP + 状態機械。DOM にも Web Audio にも依存しないので Node でも検証できる。

   考え方（旧実装の課題への対処）:
   1. 絶対音量では判定しない。端末・入力ゲイン・ラジオの音量で RMS は簡単に
      10 倍以上変わるため、「適応ノイズフロアからの持ち上がり量(SNR)」で見る。
      → 音量が小さい放送でも拾える／大きいノイズを放送と誤認しない。
   2. スペクトル平坦度（幾何平均÷算術平均）でヒス（白色雑音）と番組音声を分ける。
      旧実装の「最大ビン÷平均」は 1 ビンのスパイクで暴れ、無音時に必ず 0 に
      なっていたため不安定だった。こちらは全帯域の統計量なので安定する。
   3. 1 フレーム(数十 ms)では判定せず、フレーム判定を時間方向に投票する。
      開始(attack)と終了(release)を別々の保持時間にし、走行中のトンネル・
      フェージング・段差による数秒のノイズで計測が終わらないようにする。
   4. 放送の「間（ま）」＝静寂は即終了にしない（長すぎるときだけ終了）。
   5. 短すぎる検出は誤検出として取り消し（valid:false）、計測を続ける。

   ブラウザ: window.HWDetect / Node: require()
   ============================================================ */
(function (root, factory) {
	const api = factory();
	if(typeof module === "object" && module && module.exports) module.exports = api;
	else if(root) root.HWDetect = api;
})(typeof globalThis !== "undefined" ? globalThis : this, function () {

	/* ---------- 感度プリセット ----------
		onSnrDb     : 放送と判定するのに必要な「ノイズフロアからの持ち上がり量」(dB)
		onFlatness  : 放送（番組音声）と判定する上限のスペクトル平坦度
		offFlatness : ノイズ（ヒス）と判定する下限のスペクトル平坦度
		minHighRel  : ヒスと判定するのに必要な高域(6kHz〜)のエネルギー比
		silentSnrDb : 「静寂」とみなす上限 SNR                        */
	const SENSITIVITY = {
		low:      { onSnrDb: 9.0, onFlatness: 0.42, offFlatness: 0.58, minHighRel: 0.10, silentSnrDb: 3.0 },
		standard: { onSnrDb: 6.0, onFlatness: 0.52, offFlatness: 0.66, minHighRel: 0.07, silentSnrDb: 2.0 },
		high:     { onSnrDb: 3.5, onFlatness: 0.60, offFlatness: 0.74, minHighRel: 0.04, silentSnrDb: 1.0 },
	};

	const DEFAULTS = {
		sensitivity: "standard",
		attackMs: 2000,        // 放送開始と確定するまで program が続く時間
		releaseMs: 6000,       // 放送終了と確定するまでノイズが続く時間（走行中の取りこぼし対策）
		unclearMs: 9000,       // 判定不能が続いたときに終了する時間
		silenceMs: 20000,      // 静寂（ラジオOFF・音量0・ミュート）が続いたときに終了する時間
		minAirMs: 4000,        // これ未満の区間は誤検出として取り消す
		headroomDb: 12,        // 初回フレームからノイズフロアを何 dB 下に見積もるか
		frameMs: 100,          // 想定する update 間隔
		bandLowHz: 150,        // 低域（ロードノイズ・風切り）の上限
		bandMidLoHz: 250,      // 平坦度を測る帯域の下限
		bandMidHiHz: 6000,     // 平坦度を測る帯域の上限
		bandHighHz: 6000,      // ヒス判定に使う高域の下限
		maxBandHz: 16000,      // これ以上の帯域は見ない
		floorMinDb: -95,
		floorMaxDb: -18,
		floorDownRate: 0.30,   // フロアを下げる速さ（速い）
		floorUpRate: 0.01,     // フロアを上げる速さ（静寂のときだけ・非常に遅い）
		maxLowRel: 0.70,       // 低域ばかりの音（ロードノイズ）は放送と見なさない
	};

	function clamp(v, lo, hi) { return v < lo ? lo : (v > hi ? hi : v); }

	/* ---------- フレーム特徴量 ---------- */
	function rmsFloat(time) {
		let sum = 0;
		for(let i = 0; i < time.length; i++) { const v = time[i]; sum += v * v; }
		return time.length ? Math.sqrt(sum / time.length) : 0;
	}

	function rmsByte(time) {
		let sum = 0;
		for(let i = 0; i < time.length; i++) { const v = (time[i] - 128) / 128; sum += v * v; }
		return time.length ? Math.sqrt(sum / time.length) : 0;
	}

	/* dB スペクトルから平坦度と帯域エネルギー比を求める */
	function spectralFeatures(freqDb, sampleRate, fftSize, cfg) {
		const binHz = sampleRate / fftSize;
		const nyq = sampleRate / 2;
		const n = freqDb.length;
		let lowSum = 0, midSum = 0, highSum = 0, totalSum = 0, logSum = 0, midCount = 0;
		for(let i = 1; i < n; i++) {
			const f = i * binHz;
			if(f > cfg.maxBandHz || f > nyq) break;
			const db = freqDb[i];
			if(!Number.isFinite(db) || db < -150) continue;
			const p = Math.pow(10, db / 10);
			if(!(p > 0)) continue;
			totalSum += p;
			if(f < cfg.bandLowHz) lowSum += p;
			if(f >= cfg.bandMidLoHz && f <= cfg.bandMidHiHz) { midSum += p; logSum += Math.log(p); midCount++; }
			if(f >= cfg.bandHighHz) highSum += p;
		}
		// スペクトル平坦度: 1 に近いほど白色雑音（ヒス）、0 に近いほどトーン/番組音声
		const flatness = (midCount > 0 && midSum > 0) ? Math.exp(logSum / midCount) / (midSum / midCount) : 1;
		return {
			flatness: clamp(flatness, 0, 1),
			lowRel: totalSum > 0 ? lowSum / totalSum : 0,
			highRel: totalSum > 0 ? highSum / totalSum : 0,
		};
	}

	/**
	 * 1 フレーム分の特徴量を計算する。
	 * @param {{time:Float32Array|Uint8Array, freqDb:Float32Array|number[], sampleRate:number, fftSize:number, timeIsByte?:boolean, config?:object}} frame
	 */
	function measure(frame) {
		const cfg = (frame && frame.config) || DEFAULTS;
		const time = frame && frame.time;
		const freqDb = frame && frame.freqDb;
		const sampleRate = (frame && frame.sampleRate) || 48000;
		const fftSize = (frame && frame.fftSize) || 1024;
		const rms = time ? (frame.timeIsByte ? rmsByte(time) : rmsFloat(time)) : 0;
		const dbfs = rms > 1e-7 ? 20 * Math.log10(rms) : -120;
		const sp = freqDb ? spectralFeatures(freqDb, sampleRate, fftSize, cfg) : { flatness: 1, lowRel: 0, highRel: 0 };
		return { rms, dbfs, flatness: sp.flatness, lowRel: sp.lowRel, highRel: sp.highRel };
	}

	/* ---------- 状態機械 ---------- */
	class BroadcastDetector {
		constructor(options) {
			this.cfg = { ...DEFAULTS };
			this.applySensitivity(options && options.sensitivity);
			this.configure(options);
			this.floorDb = null;   // 学習前は null（初回フレームから headroomDb ぶん下に見積もる）
			this.reset();
			if(options && Number.isFinite(options.noiseFloorDb)) this.floorDb = clamp(options.noiseFloorDb, this.cfg.floorMinDb, this.cfg.floorMaxDb);
		}

		/** 設定（感度・保持時間など）を反映する。学習済みのノイズフロアは保持する */
		configure(options) {
			if(options) {
				if(options.sensitivity !== undefined) this.applySensitivity(options.sensitivity);
				for(const k of Object.keys(DEFAULTS)) {
					if(k !== "sensitivity" && options[k] !== undefined) this.cfg[k] = options[k];
				}
			}
			return this.cfg;
		}

		applySensitivity(name) {
			const key = SENSITIVITY[name] ? name : "standard";
			Object.assign(this.cfg, SENSITIVITY[key], { sensitivity: key });
			return key;
		}

		/** 状態だけを初期化する（学習済みノイズフロアは保持） */
		reset() {
			this.state = "idle";
			this.pendingSince = 0;
			this.airStartedAt = 0;
			this.lastProgramAt = 0;
			this.gapSince = 0;
			this.programMs = 0;
			this.lastNow = 0;
			this.frames = 0;
			this.verdict = "silence";
			this.metrics = { rms: 0, dbfs: -120, snrDb: 0, flatness: 1, lowRel: 0, highRel: 0 };
		}

		/** ノイズフロアを捨てて再学習する（ラジオをノイズに合わせたとき） */
		recalibrate() { this.floorDb = null; }

		/** 現在の学習済みノイズフロア(dB) */
		get noiseFloorDb() { return this.floorDb; }

		/**
		 * フレームを 1 つ投入する。
		 * @param {{rms:number,dbfs:number,flatness:number,lowRel:number,highRel:number}} m
		 * @param {number} now ミリ秒（単調増加であれば何でもよい）
		 * @returns {{state:string, verdict:string, metrics:object, event:object|null}}
		 */
		update(m, now) {
			const cfg = this.cfg;
			const dt = this.lastNow ? clamp(now - this.lastNow, 1, 2000) : cfg.frameMs;
			this.lastNow = now;
			this.frames++;

			// --- 適応ノイズフロア ---
			// 「静かなときの最小レベル」を追う。下がるのは速く、上がるのは静寂のときだけ極端に遅い。
			// 放送中・ノイズ中は凍結するので、番組の音量にフロアが引きずられない。
			const dbfs = Number.isFinite(m.dbfs) ? m.dbfs : -120;
			if(this.floorDb === null || !Number.isFinite(this.floorDb)) this.floorDb = dbfs - cfg.headroomDb;
			else if(dbfs < this.floorDb) this.floorDb += (dbfs - this.floorDb) * cfg.floorDownRate;
			else if(this.state !== "air" && this.verdict === "silence") this.floorDb += (dbfs - this.floorDb) * cfg.floorUpRate;
			this.floorDb = clamp(this.floorDb, cfg.floorMinDb, cfg.floorMaxDb);

			const snrDb = dbfs - this.floorDb;
			const metrics = {
				rms: m.rms, dbfs, snrDb,
				flatness: m.flatness, lowRel: m.lowRel, highRel: m.highRel,
			};
			this.metrics = metrics;

			// --- フレーム判定 ---
			const verdict = this._classify(metrics);
			this.verdict = verdict;
			const event = this._transition(verdict, now, dt);
			return { state: this.state, verdict, metrics, event };
		}

		_classify(m) {
			const cfg = this.cfg;
			if(m.snrDb < cfg.silentSnrDb) return "silence";
			if(m.flatness >= cfg.offFlatness && m.highRel >= cfg.minHighRel) return "noise";
			if(m.snrDb >= cfg.onSnrDb && m.flatness <= cfg.onFlatness && m.lowRel <= cfg.maxLowRel) return "program";
			return "unclear";
		}

		_transition(verdict, now, dt) {
			const cfg = this.cfg;

			if(this.state === "idle") {
				if(verdict === "program") {
					if(!this.pendingSince) this.pendingSince = now;
					if(now - this.pendingSince >= cfg.attackMs) {
						const startedAt = this.pendingSince;
						this.state = "air";
						this.airStartedAt = startedAt;
						this.lastProgramAt = now;
						this.gapSince = 0;
						this.programMs = now - startedAt;
						this.pendingSince = 0;
						return { type: "air-start", at: startedAt, durationMs: now - startedAt };
					}
				} else if(verdict === "noise" || verdict === "silence") {
					this.pendingSince = 0;   // "unclear" は保留を維持する
				}
				return null;
			}

			// state === "air"
			if(verdict === "program") {
				this.programMs += dt;
				this.lastProgramAt = now;
				this.gapSince = 0;
				return null;
			}
			if(!this.gapSince) this.gapSince = now;
			const gap = now - this.gapSince;
			let reason = "";
			if(verdict === "noise" && gap >= cfg.releaseMs) reason = "noise";
			else if(verdict === "silence" && gap >= cfg.silenceMs) reason = "silence";
			else if(verdict === "unclear" && gap >= cfg.unclearMs) reason = "unclear";
			if(!reason) return null;

			const startedAt = this.airStartedAt;
			const durationMs = now - startedAt;
			const event = {
				type: "air-end", at: now, startedAt, durationMs,
				programMs: this.programMs,
				valid: durationMs >= cfg.minAirMs && this.programMs >= cfg.minAirMs,
				reason,
			};
			this.state = "idle";
			this.pendingSince = 0;
			this.gapSince = 0;
			this.programMs = 0;
			this.airStartedAt = 0;
			return event;
		}

		/** UI 表示用のスナップショット */
		snapshot() {
			return {
				state: this.state,
				verdict: this.verdict,
				floorDb: this.floorDb,
				metrics: { ...this.metrics },
				programMs: this.programMs,
				airStartedAt: this.airStartedAt,
				thresholds: {
					onSnrDb: this.cfg.onSnrDb, onFlatness: this.cfg.onFlatness,
					offFlatness: this.cfg.offFlatness, silentSnrDb: this.cfg.silentSnrDb,
					attackMs: this.cfg.attackMs, releaseMs: this.cfg.releaseMs,
					silenceMs: this.cfg.silenceMs, minAirMs: this.cfg.minAirMs,
					sensitivity: this.cfg.sensitivity,
				},
			};
		}
	}

	function create(options) { return new BroadcastDetector(options); }

	return { version: "1.0.0", SENSITIVITY, DEFAULTS, measure, spectralFeatures, BroadcastDetector, create };
});
