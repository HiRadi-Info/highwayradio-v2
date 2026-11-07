<?php
declare(strict_types = 1);

/**
 * 「資料」（/docs）データ層
 *
 * - 1資料 = 1JSON（data/internal/docs/{UUID}.json）。MySQLのテーブルは作らない
 * - いいね = data/account/{userId}/doclike/{UUID} の空ファイル（お気に入りと同じ方式）
 * - 本文は Markdown。描画時に Parsedown へ通し、許可リスト方式でサニタイズする
 */

/* ============================================================
   基本パス・ID
   ============================================================ */

function docsDir(): string {
	return \HWR_ROOT."/data/internal/docs";
}

function docsTrashDir(): string {
	return docsDir()."/trash";
}

function docsEnsureDir(): void {
	$dir = docsDir();
	if(!\is_dir($dir)) @\mkdir($dir,0755,true);
}

function docsFilePath(string $id): string {
	return docsDir()."/".$id.".json";
}

function docsValidId(string $id): bool {
	return \is_valid_uuid($id);
}

/** 新規資料の雛形 */
function docsNewDoc(array $user): array {
	$now = \date("Y-m-d H:i:s");
	return [
		"schema" => 1,
		"id" => \uuidV7(),
		"title" => "",
		"tags" => [],
		"owner" => (string)($user["id"] ?? ""),
		"ownerName" => (string)($user["name"] ?? ""),
		"ownerUserId" => (string)($user["user_id"] ?? ""),
		"coAuthors" => [],
		"markdown" => "",
		"images" => [],
		"thumbnail" => null,
		"status" => "draft",
		"createdAt" => $now,
		"updatedAt" => $now,
		"updatedBy" => (string)($user["id"] ?? ""),
		"updatedByName" => (string)($user["name"] ?? ""),
		"publishedAt" => null,
		"oldTitles" => [],
	];
}

/* ============================================================
   タイトル
   ============================================================ */

/** 表記ゆれをそろえる（前後空白・改行・制御文字・連続空白） */
function docsNormalizeTitle(string $title): string {
	$title = \str_replace(["\r","\n","\t"]," ",$title);
	$title = \preg_replace('/[\x00-\x1F\x7F]/u',"",$title) ?? "";
	$title = \preg_replace('/[ \x{3000}]+/u'," ",$title) ?? "";
	return \trim($title);
}

/** タイトルの問題点を返す（問題なければ空文字）。$exceptId は自分自身を除外する */
function docsTitleError(string $title,?string $exceptId = null): string {
	$title = docsNormalizeTitle($title);
	if($title === "") return "タイトルを入力してください";
	if(\mb_strlen($title) > 80) return "タイトルは80文字以内で入力してください";
	if(\preg_match('~[/\\?#%]~u',$title)) return "タイトルに / \\ ? # % は使えません";
	$key = \mb_strtolower($title);
	foreach(docsAll(true) as $doc) {
		if($exceptId !== null && (string)$doc["id"] === $exceptId) continue;
		$titles = \array_merge([(string)$doc["title"]],$doc["oldTitles"]);
		foreach($titles as $existing) {
			if(\mb_strtolower(docsNormalizeTitle((string)$existing)) === $key) {
				return "同じタイトルの資料がすでにあります";
			}
		}
	}
	return "";
}

/* ============================================================
   読み書き
   ============================================================ */

function docsNormalizeDoc(array $doc): array {
	$str = fn($v) => \is_scalar($v) ? (string)$v : "";
	$list = function($v) use($str): array {
		return \array_values(\array_filter(\array_map($str,\is_array($v) ? $v : []),fn($s) => $s !== ""));
	};
	$doc["schema"] = (int)($doc["schema"] ?? 1);
	$doc["id"] = $str($doc["id"] ?? "");
	$doc["title"] = $str($doc["title"] ?? "");
	$doc["tags"] = $list($doc["tags"] ?? []);
	$doc["owner"] = $str($doc["owner"] ?? "");
	$doc["ownerName"] = $str($doc["ownerName"] ?? "");
	$doc["ownerUserId"] = $str($doc["ownerUserId"] ?? "");
	$doc["coAuthors"] = \array_values(\array_filter(\is_array($doc["coAuthors"] ?? null) ? $doc["coAuthors"] : [],"is_array"));
	$doc["markdown"] = $str($doc["markdown"] ?? "");
	$doc["images"] = $list($doc["images"] ?? []);
	$doc["thumbnail"] = $str($doc["thumbnail"] ?? "");
	$status = $str($doc["status"] ?? "draft");
	$doc["status"] = \in_array($status,["draft","published","deleted"],true) ? $status : "draft";
	$doc["createdAt"] = $str($doc["createdAt"] ?? "");
	$doc["updatedAt"] = $str($doc["updatedAt"] ?? "");
	$doc["updatedBy"] = $str($doc["updatedBy"] ?? "");
	$doc["updatedByName"] = $str($doc["updatedByName"] ?? "");
	$doc["publishedAt"] = $str($doc["publishedAt"] ?? "");
	$doc["oldTitles"] = $list($doc["oldTitles"] ?? []);
	return $doc;
}

function docsLoad(string $id): ?array {
	if(!docsValidId($id)) return null;
	$file = docsFilePath($id);
	if(!\is_file($file)) return null;
	$data = \json_decode((string)@\file_get_contents($file),true);
	if(!\is_array($data)) return null;
	return docsNormalizeDoc($data);
}

/** 一時ファイル＋renameで書き込む（flockで直列化） */
function docsSave(array $doc): bool {
	$id = (string)($doc["id"] ?? "");
	if(!docsValidId($id)) return false;
	docsEnsureDir();
	$json = \json_encode($doc,JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	if($json === false) return false;
	$lock = @\fopen(docsDir()."/.docs.lock","c");
	if($lock) \flock($lock,\LOCK_EX);
	try {
		$tmp = docsFilePath($id).".".\bin2hex(\random_bytes(4)).".tmp";
		if(@\file_put_contents($tmp,$json,\LOCK_EX) === false) return false;
		if(!@\rename($tmp,docsFilePath($id))) {
			@\unlink($tmp);
			return false;
		}
		return true;
	} finally {
		if($lock) {
			\flock($lock,\LOCK_UN);
			\fclose($lock);
		}
	}
}

/** 論理削除（trashへ移動） */
function docsTrash(array $doc): bool {
	$id = (string)($doc["id"] ?? "");
	if(!docsValidId($id)) return false;
	$file = docsFilePath($id);
	if(!\is_file($file)) return false;
	docsEnsureDir();
	$dir = docsTrashDir();
	if(!\is_dir($dir)) @\mkdir($dir,0755,true);
	return @\rename($file,$dir."/".$id.".json");
}

/**
 * 全資料を取得する
 * @param bool $includeHidden draft / deleted も含めるか
 */
function docsAll(bool $includeHidden = false): array {
	$dir = docsDir();
	if(!\is_dir($dir)) return [];
	$docs = [];
	foreach(\glob($dir."/*.json") ?: [] as $file) {
		$data = \json_decode((string)@\file_get_contents($file),true);
		if(!\is_array($data)) continue;
		$doc = docsNormalizeDoc($data);
		if(!docsValidId((string)$doc["id"])) continue;
		if(!$includeHidden && $doc["status"] !== "published") continue;
		$docs[] = $doc;
	}
	\usort($docs,fn($a,$b) => \strcmp((string)$b["updatedAt"],(string)$a["updatedAt"]));
	return $docs;
}

/** タイトルから探す（大文字小文字は同一視） */
function docsFindByTitle(string $title,bool $includeHidden = false): ?array {
	$key = \mb_strtolower(docsNormalizeTitle($title));
	if($key === "") return null;
	foreach(docsAll($includeHidden) as $doc) {
		if(\mb_strtolower(docsNormalizeTitle((string)$doc["title"])) === $key) return $doc;
	}
	return null;
}

/** 旧タイトルから探す（リネーム後の301リダイレクト用） */
function docsFindByOldTitle(string $title): ?array {
	$key = \mb_strtolower(docsNormalizeTitle($title));
	if($key === "") return null;
	foreach(docsAll(true) as $doc) {
		if($doc["status"] === "deleted") continue;
		foreach($doc["oldTitles"] as $old) {
			if(\mb_strtolower(docsNormalizeTitle((string)$old)) === $key) return $doc;
		}
	}
	return null;
}

function docsUrl($doc): string {
	$title = \is_array($doc) ? (string)($doc["title"] ?? "") : (string)$doc;
	return BASE."/docs/".\rawurlencode($title);
}

function docsImageUrl(string $id,string $name): string {
	return "https://img.highwayradio.f5.si/".$id."/".\rawurlencode($name);
}

/* ============================================================
   権限
   ============================================================ */

function docsIsOwner(array $doc,array $user): bool {
	$uid = (string)($user["id"] ?? "");
	return $uid !== "" && $uid === (string)($doc["owner"] ?? "");
}

/** 共同投稿者の状態（pending / approved / declined）。未招待は null */
function docsCoAuthorStatus(array $doc,string $userId): ?string {
	foreach($doc["coAuthors"] ?? [] as $c) {
		if((string)($c["user"] ?? "") === $userId) return (string)($c["status"] ?? "pending");
	}
	return null;
}

/** 本文を閲覧できるか */
function docsCanView(array $doc,?array $user): bool {
	if(($doc["status"] ?? "") === "published") return true;
	if($user === null) return false;
	if((int)($user["role"] ?? 0) >= 3) return true;
	if(docsIsOwner($doc,$user)) return true;
	return docsCoAuthorStatus($doc,(string)($user["id"] ?? "")) === "approved";
}

/** 編集（保存・公開）できるか。共同投稿者は閲覧のみ */
function docsCanEdit(array $doc,array $user): bool {
	return docsIsOwner($doc,$user) && (int)($user["role"] ?? 0) >= 1;
}

/** 非公開・削除ができるか（オーナー or モデレーター以上） */
function docsCanModerate(array $doc,array $user): bool {
	return docsIsOwner($doc,$user) || (int)($user["role"] ?? 0) >= 3;
}

/* ============================================================
   いいね
   ============================================================ */

function docsLikeDir(string $userId): string {
	return \HWR_ROOT."/data/account/{$userId}/doclike";
}

function docsIsLiked(string $userId,string $docId): bool {
	if(!\is_valid_uuid($userId) || !docsValidId($docId)) return false;
	return \is_file(docsLikeDir($userId)."/".$docId);
}

function docsSetLike(string $userId,string $docId,bool $on): bool {
	if(!\is_valid_uuid($userId) || !docsValidId($docId)) return false;
	$dir = docsLikeDir($userId);
	if($on) {
		if(!\is_dir($dir) && !@\mkdir($dir,0755,true)) return false;
		return @\touch($dir."/".$docId);
	}
	$file = $dir."/".$docId;
	if(\is_file($file)) return @\unlink($file);
	return true;
}

function docsLikeCount(string $docId): int {
	if(!docsValidId($docId)) return 0;
	$dir = \HWR_ROOT."/data/account";
	if(!\is_dir($dir)) return 0;
	$count = 0;
	foreach(\glob($dir."/*/doclike/{$docId}") ?: [] as $file) {
		if(\is_file($file)) $count++;
	}
	return $count;
}

/* ============================================================
   検索・並び替え
   ============================================================ */

function docsSearchText(array $doc): string {
	$parts = [
		(string)$doc["title"],
		(string)$doc["markdown"],
		(string)$doc["ownerName"],
		(string)$doc["ownerUserId"],
		\implode(" ",$doc["tags"]),
	];
	foreach($doc["coAuthors"] as $c) {
		$parts[] = (string)($c["name"] ?? "");
		$parts[] = (string)($c["userId"] ?? "");
	}
	return \implode("\n",$parts);
}

function docsFilter(array $docs,string $q = "",string $tag = "",string $author = ""): array {
	$q = \trim($q);
	$terms = $q === "" ? [] : (\preg_split('/[\s\x{3000}]+/u',$q) ?: []);
	$tag = \trim($tag);
	$author = \trim($author);
	$out = [];
	foreach($docs as $doc) {
		if($tag !== "" && !\in_array($tag,$doc["tags"],true)) continue;
		if($author !== "") {
			$names = [\mb_strtolower((string)$doc["ownerName"]),\mb_strtolower((string)$doc["ownerUserId"])];
			foreach($doc["coAuthors"] as $c) {
				$names[] = \mb_strtolower((string)($c["name"] ?? ""));
				$names[] = \mb_strtolower((string)($c["userId"] ?? ""));
			}
			if(!\in_array(\mb_strtolower($author),$names,true)) continue;
		}
		if($terms) {
			$hay = \mb_strtolower(docsSearchText($doc));
			$ok = true;
			foreach($terms as $term) {
				if($term === "") continue;
				if(\mb_strpos($hay,mb_strtolower($term)) === false) {
					$ok = false;
					break;
				}
			}
			if(!$ok) continue;
		}
		$out[] = $doc;
	}
	return $out;
}

function docsSort(array $docs,string $sort): array {
	switch($sort) {
		case "new":
			\usort($docs,fn($a,$b) => \strcmp((string)$b["createdAt"],(string)$a["createdAt"]));
			break;
		case "likes":
			\usort($docs,fn($a,$b) => docsLikeCount((string)$b["id"]) <=> docsLikeCount((string)$a["id"]));
			break;
		case "title":
			\usort($docs,fn($a,$b) => \strcmp((string)$a["title"],(string)$b["title"]));
			break;
		default:
			\usort($docs,fn($a,$b) => \strcmp((string)$b["updatedAt"],(string)$a["updatedAt"]));
	}
	return $docs;
}

/** タグ一覧（件数つき・多い順） */
function docsTags(array $docs): array {
	$counts = [];
	foreach($docs as $doc) {
		foreach($doc["tags"] as $tag) {
			$counts[$tag] = ($counts[$tag] ?? 0) + 1;
		}
	}
	\arsort($counts);
	return $counts;
}

/** サイトマップ用（公開資料のタイトル） */
function docsSitemapUrls(): array {
	return \array_map(fn($doc) => (string)$doc["title"],docsAll(false));
}

/* ============================================================
   Markdown描画（Parsedown + 許可リストでサニタイズ）
   ============================================================ */

function docsRender(string $markdown,array $doc): string {
	$markdown = \str_replace(
		["{base}","{radio_year}"],
		[BASE,\getDateSince("1983-12-01","%y年%mヶ月%d日")],
		$markdown
	);
	$md = new \Parsedown();
	$md->setBreaksEnabled(true);
	return docsSanitizeHtml($md->text($markdown),(string)$doc["id"]);
}

function docsAllowedTags(): array {
	return [
		"h1" => true,"h2" => true,"h3" => true,"h4" => true,"h5" => true,
		"p" => true,"div" => true,"span" => true,"strong" => true,"em" => true,
		"b" => true,"i" => true,"u" => true,"s" => true,"del" => true,"ins" => true,
		"code" => true,"pre" => true,"blockquote" => true,
		"ul" => true,"ol" => true,"li" => true,"dl" => true,"dt" => true,"dd" => true,
		"hr" => true,"br" => true,"small" => true,
		"table" => true,"thead" => true,"tbody" => true,"tfoot" => true,"tr" => true,"th" => true,"td" => true,"caption" => true,
		"a" => true,"img" => true,"details" => true,"summary" => true,"figure" => true,"figcaption" => true,
	];
}

function docsDropTags(): array {
	return ["script","style","iframe","frame","frameset","object","embed","applet","form","input","button","select","option","textarea","link","meta","base","svg","math","template","noscript","video","audio","source","canvas"];
}

function docsAllowedClasses(): array {
	return ["table-container","color-icon","text-red","text-orange","text-green","text-cyan","text-blue","text-gray","text-purple","text-bold","text-center","text-right","text-small"];
}

function docsFilterClasses(string $value): string {
	$out = [];
	foreach(\preg_split('/\s+/',\trim($value)) ?: [] as $class) {
		if($class !== "" && \in_array($class,docsAllowedClasses(),true)) $out[] = $class;
	}
	return \implode(" ",$out);
}

/** style属性はCSS変数（--bg-color など）のみ許可する */
function docsFilterStyle(string $value): string {
	$out = [];
	foreach(\explode(";",$value) as $decl) {
		$decl = \trim($decl);
		if($decl === "") continue;
		if(!\preg_match('/^(--[a-z0-9-]+)\s*:\s*([a-zA-Z0-9#(),.%\/ -]+)$/',$decl,$m)) continue;
		if(!\in_array($m[1],["--bg-color","--color","--size"],true)) continue;
		$out[] = $decl;
	}
	$result = \implode("; ",$out);
	if($result !== "" && \str_ends_with(\trim($value),";")) $result .= ";";
	return $result;
}

/** 画像URLを解決する（サイト内の静的画像・許可ホスト・資料の画像ディレクトリ） */
function docsResolveImageSrc(string $src,string $docId): ?string {
	$src = \trim($src);
	if($src === "") return null;
	if(\str_starts_with($src,"//")) return null;
	if(\preg_match('/^[a-z][a-z0-9+.\-]*:/i',$src)) {
		if(!\preg_match('#^https?://#i',$src)) return null;
		$host = \strtolower((string)\parse_url($src,PHP_URL_HOST));
		if(!\in_array($host,["img.highwayradio.f5.si","highwayradio.cloudfree.jp"],true)) return null;
		return $src;
	}
	if(\str_starts_with($src,"/")) {
		return \str_contains($src,"..") ? null : $src;
	}
	if(!\preg_match('/^[A-Za-z0-9._\-]+$/',$src)) return null;
	return docsImageUrl($docId,$src);
}

function docsIsSafeHref(string $href): bool {
	$href = \trim($href);
	if($href === "") return false;
	if(\preg_match('/^[a-z][a-z0-9+.\-]*:/i',$href)) {
		return (bool)\preg_match('#^(https?:|mailto:)#i',$href);
	}
	return !\str_starts_with($href,"//") && !\str_contains($href,"..");
}

function docsSanitizeNode(\DOMNode $node,string $docId): void {
	$allowed = docsAllowedTags();
	$drop = docsDropTags();
	$attrAllow = [
		"a" => ["href","target","rel","title"],
		"img" => ["src","alt","width","height","loading","data-img","data-desc"],
		"th" => ["colspan","rowspan","scope"],
		"td" => ["colspan","rowspan"],
		"span" => ["class","style"],
		"div" => ["class"],
	];
	$children = [];
	foreach($node->childNodes as $child) $children[] = $child;
	foreach($children as $child) {
		if($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
			$node->removeChild($child);
			continue;
		}
		if($child->nodeType !== XML_ELEMENT_NODE) continue;
		$tag = \strtolower($child->nodeName);
		if(\in_array($tag,$drop,true)) {
			$node->removeChild($child);
			continue;
		}
		if(!isset($allowed[$tag])) {
			docsSanitizeNode($child,$docId);
			while($child->firstChild !== null) $node->insertBefore($child->firstChild,$child);
			$node->removeChild($child);
			continue;
		}
		$names = [];
		foreach($child->attributes as $attr) $names[] = $attr->name;
		foreach($names as $name) {
			$lower = \strtolower($name);
			$keep = \in_array($lower,["class","style","title","dir","lang"],true) || \in_array($lower,$attrAllow[$tag] ?? [],true);
			if(!$keep) {
				$child->removeAttribute($name);
				continue;
			}
			$value = (string)$child->getAttribute($name);
			if($lower === "class") {
				$value = docsFilterClasses($value);
				if($value === "") {
					$child->removeAttribute($name);
					continue;
				}
			} elseif($lower === "style") {
				$value = docsFilterStyle($value);
				if($value === "") {
					$child->removeAttribute($name);
					continue;
				}
			} elseif($lower === "href") {
				if(!docsIsSafeHref($value)) {
					$child->removeAttribute($name);
					continue;
				}
			} elseif($lower === "src") {
				$resolved = docsResolveImageSrc($value,$docId);
				if($resolved === null) {
					if($child->parentNode) $child->parentNode->removeChild($child);
					continue 2;
				}
				$value = $resolved;
			}
			$child->setAttribute($name,$value);
		}
		if($tag === "a") {
			$child->setAttribute("rel","noopener noreferrer");
			if(\preg_match('#^https?://#i',(string)$child->getAttribute("href"))) $child->setAttribute("target","_blank");
		}
		if($tag === "img") {
			$child->setAttribute("loading","lazy");
			$child->setAttribute("decoding","async");
		}
		docsSanitizeNode($child,$docId);
	}
}

/** 本文HTMLを許可リスト方式でサニタイズする */
function docsSanitizeHtml(string $html,string $docId): string {
	if(\trim($html) === "") return "";
	$prev = \libxml_use_internal_errors(true);
	$doc = new \DOMDocument();
	$doc->loadHTML('<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div id="__docs_root">'.$html.'</div></body></html>',LIBXML_NONET);
	\libxml_clear_errors();
	\libxml_use_internal_errors($prev);
	$root = null;
	foreach($doc->getElementsByTagName("div") as $div) {
		if($div->getAttribute("id") === "__docs_root") {
			$root = $div;
			break;
		}
	}
	if($root === null) return "";
	docsSanitizeNode($root,$docId);
	$out = "";
	foreach($root->childNodes as $child) $out .= $doc->saveHTML($child);
	return \trim($out);
}

/* ============================================================
   表示用ヘルパー
   ============================================================ */

/** 本文中の最初の画像（サムネイル未設定時の代用） */
function docsFirstImage(array $doc): ?string {
	if(\preg_match_all('/!\[[^\]]*\]\(([^)\s]+)(?:\s+"[^"]*")?\)/',(string)$doc["markdown"],$m)) {
		foreach($m[1] as $src) {
			$resolved = docsResolveImageSrc(\trim($src),(string)$doc["id"]);
			if($resolved !== null) return $resolved;
		}
	}
	return null;
}

function docsThumbnailUrl(array $doc): ?string {
	$thumb = (string)($doc["thumbnail"] ?? "");
	if($thumb !== "") return docsImageUrl((string)$doc["id"],$thumb);
	return docsFirstImage($doc);
}

/** カード用の抜粋（Markdown記法をざっくり落とす） */
function docsExcerpt(array $doc,int $length = 140): string {
	$text = (string)$doc["markdown"];
	$text = \preg_replace('/!\[[^\]]*\]\([^)]*\)/u',"",$text) ?? "";
	$text = \preg_replace('/\[([^\]]*)\]\([^)]*\)/u',"$1",$text) ?? "";
	$text = \preg_replace('/^#{1,6}\s*/mu',"",$text) ?? "";
	$text = \preg_replace('/[\x60*_>#\-]/u',"",$text) ?? "";
	$text = \preg_replace('/\s+/u'," ",$text) ?? "";
	$text = \trim($text);
	return \mb_strlen($text) > $length ? \mb_substr($text,0,$length)."…" : $text;
}

/** 共同投稿者（承認済み）の表示名一覧 */
function docsApprovedCoAuthorNames(array $doc): array {
	$names = [];
	foreach($doc["coAuthors"] as $c) {
		if((string)($c["status"] ?? "") === "approved") {
			$name = (string)($c["name"] ?? "");
			if($name !== "") $names[] = $name;
		}
	}
	return $names;
}
