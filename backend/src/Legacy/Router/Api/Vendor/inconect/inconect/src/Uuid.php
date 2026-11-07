<?php
class Uuid {
	public static function V7(): string {
		$milliseconds = intval(microtime(true) * 1000);
		$random = random_bytes(10);
		
		// バイナリにパック
		$bytes = pack("J",$milliseconds); // 64bit
		// 先頭6バイト（48bit）+ ランダム10バイト = 16バイト
		$uuid = substr($bytes,2,6) . $random;
		
		// version & variant を設定
		$uuid[6] = chr((ord($uuid[6]) & 0x0F) | 0x70); // version 7
		$uuid[8] = chr((ord($uuid[8]) & 0x3F) | 0x80); // variant 10xx
		
		$hex = bin2hex($uuid);
		
		return sprintf("%s-%s-%s-%s-%s",
			substr($hex,0,8),
			substr($hex,8,4),
			substr($hex,12,4),
			substr($hex,16,4),
			substr($hex,20,12)
		);
	}
}