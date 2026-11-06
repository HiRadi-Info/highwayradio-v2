<?php
declare(strict_types=1);

namespace App\Http;

/**
 * 不変に近い HTTP レスポンス。ヘッダは withHeader で追加する。
 */
final class Response
{
	/**
	 * @param array<string,string> $headers
	 */
	private function __construct(
		private readonly string $body,
		private readonly int $status,
		private readonly array $headers,
	) {
	}

	/**
	 * @param array<string,string> $headers
	 */
	public static function make(string $body, int $status = 200, array $headers = []): self
	{
		return new self($body, $status, $headers);
	}

	/**
	 * @param array<string,string> $headers
	 */
	public static function html(string $body, int $status = 200, array $headers = []): self
	{
		$headers = ['Content-Type' => 'text/html; charset=UTF-8'] + $headers;
		return new self($body, $status, $headers);
	}

	public static function json(mixed $data, int $status = 200, array $headers = []): self
	{
		$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if ($json === false) {
			$json = '{"status":false,"error":"json encode failed"}';
			$status = 500;
		}
		$headers = ['Content-Type' => 'application/json; charset=UTF-8'] + $headers;
		return new self($json, $status, $headers);
	}

	public static function redirect(string $url, int $status = 302): self
	{
		return new self('', $status, ['Location' => $url]);
	}

	public static function noContent(int $status = 204): self
	{
		return new self('', $status, []);
	}

	public function withHeader(string $name, string $value): self
	{
		$headers = $this->headers;
		$headers[$name] = $value;
		return new self($this->body, $this->status, $headers);
	}

	public function withStatus(int $status): self
	{
		return new self($this->body, $status, $this->headers);
	}

	public function body(): string
	{
		return $this->body;
	}

	public function status(): int
	{
		return $this->status;
	}

	/**
	 * @return array<string,string>
	 */
	public function headers(): array
	{
		return $this->headers;
	}

	public function send(bool $suppressBody = false): void
	{
		if (!headers_sent()) {
			http_response_code($this->status);
			foreach ($this->headers as $name => $value) {
				header($name . ': ' . $value, true);
			}
		}
		if (!$suppressBody) {
			echo $this->body;
		}
	}
}
