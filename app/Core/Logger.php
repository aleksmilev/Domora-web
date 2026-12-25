<?php
declare(strict_types=1);

namespace App\Core;

final class Logger
{
    private const REDACT_KEYS = ['email', 'phone', 'name', 'address', 'password', 'token'];

    private string $requestId = '';

    public function __construct(private string $dir)
    {
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0750, true);
        }
    }

    public function setRequestId(string $id): void
    {
        $this->requestId = $id;
    }

    /** @param array<string, mixed> $context */
    public function info(string $message, array $context = []): void
    {
        $this->write('info', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function warning(string $message, array $context = []): void
    {
        $this->write('warning', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function error(string $message, array $context = []): void
    {
        $this->write('error', $message, $context);
    }

    /** @param array<string, mixed> $context */
    private function write(string $level, string $message, array $context): void
    {
        $entry = [
            't' => gmdate('Y-m-d\TH:i:s\Z'),
            'level' => $level,
            'msg' => $message,
            'ctx' => $this->redact($context),
            'req' => $this->requestId,
        ];
        $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($line === false) {
            $line = '{"t":"' . gmdate('Y-m-d\TH:i:s\Z') . '","level":"error","msg":"log encode failed","ctx":{},"req":"' . $this->requestId . '"}';
        }
        $file = $this->dir . '/app-' . gmdate('Y-m-d') . '.log';
        file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function redact(array $context): array
    {
        $out = [];
        foreach ($context as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::REDACT_KEYS, true)) {
                $out[$key] = '[redacted]';
                continue;
            }
            if (is_array($value)) {
                /** @var array<string, mixed> $value */
                $out[$key] = $this->redact($value);
                continue;
            }
            $out[$key] = $value;
        }
        return $out;
    }
}
