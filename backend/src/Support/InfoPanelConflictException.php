<?php
declare(strict_types=1);

namespace App\Support;

/**
 * 情報板の保存時に、他の管理者が先に更新していた場合の例外。
 */
final class InfoPanelConflictException extends \RuntimeException
{
}
