<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

/**
 * Where the progress of one import lives in the cache, read by the import progress card: a status entry with the
 * reasons of skipped rows (kept 60 minutes) and four counters, which the cache keeps until it is cleared.
 */
final class ImportProgress
{
    private const STATUS_MINUTES = 60;

    public static function start(string $importId, int $total): void
    {
        $prefix = self::prefix($importId);

        Cache::put($prefix, self::processing(), now()->addMinutes(self::STATUS_MINUTES));
        Cache::forever("{$prefix}_total", $total);
        Cache::forever("{$prefix}_current", 0);
        Cache::forever("{$prefix}_success", 0);
        Cache::forever("{$prefix}_skipped", 0);
    }

    public static function advance(string $importId, bool $success): void
    {
        $prefix = self::prefix($importId);

        Cache::increment("{$prefix}_current");
        Cache::increment($success ? "{$prefix}_success" : "{$prefix}_skipped");
    }

    public static function addError(string $importId, string $reason): void
    {
        $prefix = self::prefix($importId);
        $progress = Cache::get($prefix, self::processing());
        if (! is_array($progress)) {
            $progress = self::processing();
        }
        if (! isset($progress['errors']) || ! is_array($progress['errors'])) {
            $progress['errors'] = [];
        }
        $progress['errors'][] = $reason;
        Cache::put($prefix, $progress, now()->addMinutes(self::STATUS_MINUTES));
    }

    public static function complete(string $importId): void
    {
        $prefix = self::prefix($importId);
        $progress = Cache::get($prefix, self::processing());
        $progress['status'] = 'completed';
        Cache::put($prefix, $progress, now()->addMinutes(self::STATUS_MINUTES));
    }

    public static function fail(string $importId, string $message = 'The import failed before it could finish.'): void
    {
        $prefix = self::prefix($importId);
        $progress = Cache::get($prefix, self::processing());
        if (! is_array($progress)) {
            $progress = self::processing();
        }
        if (! isset($progress['errors']) || ! is_array($progress['errors'])) {
            $progress['errors'] = [];
        }
        $progress['status'] = 'failed';
        $progress['errors'][] = $message;
        Cache::put($prefix, $progress, now()->addMinutes(self::STATUS_MINUTES));
    }

    /**
     * Error text safe for logs: strips SQL and bound values from database errors and masks email addresses.
     */
    public static function safeErrorMessage(\Throwable $e): string
    {
        $message = $e instanceof QueryException
            ? ($e->errorInfo[2] ?? $e->getPrevious()?->getMessage() ?? class_basename($e))
            : $e->getMessage();

        return (string) preg_replace('/\S+@\S+/', '<email>', $message);
    }

    /**
     * @return array{total: int, current: int, success: int, skipped: int}
     */
    public static function counts(string $importId): array
    {
        $prefix = self::prefix($importId);

        return [
            'total' => (int) Cache::get("{$prefix}_total", 0),
            'current' => (int) Cache::get("{$prefix}_current", 0),
            'success' => (int) Cache::get("{$prefix}_success", 0),
            'skipped' => (int) Cache::get("{$prefix}_skipped", 0),
        ];
    }

    /**
     * What the progress card reads: an import the cache does not know yet counts as processing.
     */
    public static function snapshot(string $importId): array
    {
        $progress = Cache::get(self::prefix($importId)) ?: self::processing();

        foreach (self::counts($importId) as $key => $count) {
            $progress[$key] = $count;
        }

        return $progress;
    }

    private static function prefix(string $importId): string
    {
        return "import_{$importId}";
    }

    private static function processing(): array
    {
        return ['status' => 'processing', 'errors' => []];
    }
}
