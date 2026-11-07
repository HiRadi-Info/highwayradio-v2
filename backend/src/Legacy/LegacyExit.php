<?php
declare(strict_types=1);

namespace App\Legacy;

/** レガシーAPIが exit する代わりに投げる例外。 */
final class LegacyExit extends \RuntimeException
{
}
