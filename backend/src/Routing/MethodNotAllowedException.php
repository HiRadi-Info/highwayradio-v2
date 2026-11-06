<?php
declare(strict_types=1);

namespace App\Routing;

/**
 * パスは存在するがメソッドが許可されていない（405）。
 */
final class MethodNotAllowedException extends \RuntimeException
{
	/** @var list<string> */
	private readonly array $allowed;

	/**
	 * @param list<string> $allowedMethods
	 */
	public function __construct(array $allowedMethods, string $message = 'Method Not Allowed')
	{
		$allowed = array_values(array_unique(array_map('strtoupper', $allowedMethods)));
		sort($allowed);
		$this->allowed = $allowed;
		parent::__construct($message);
	}

	/**
	 * @return list<string>
	 */
	public function allowedMethods(): array
	{
		return $this->allowed;
	}

	public function allowHeader(): string
	{
		return implode(', ', $this->allowed);
	}
}
