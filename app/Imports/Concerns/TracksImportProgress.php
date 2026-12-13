<?php

namespace App\Imports\Concerns;

use App\Support\ImportProgress;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Events\AfterImport;
use Maatwebsite\Excel\Events\BeforeImport;
use Maatwebsite\Excel\Events\ImportFailed;

/**
 * Progress of an import (ImportProgress, read by the import progress card): totals before, counters per row, skipped
 * rows with their reason, and the completed state. Needs $importId and $skippedCount on the importer,
 * plus the log lines it writes (startedLogLine, completedLogLine, skippedLogLine) and headerRows().
 * The progress card is for admins and may name an email; the log is read by more people and never carries personal data.
 * The uploaded sheet (names, phones, links) is deleted when the import has finished or failed.
 */
trait TracksImportProgress
{
    protected ?string $uploadedPath = null;

    abstract protected function headerRows(): int;

    abstract protected function startedLogLine(int $total): string;

    abstract protected function completedLogLine(): string;

    abstract protected function skippedLogLine(string $reason): string;

    public function registerEvents(): array
    {
        return [
            BeforeImport::class => function (BeforeImport $event) {
                if (! $this->importId) {
                    return;
                }
                $total = max(0, max($event->getReader()->getTotalRows()) - $this->headerRows());
                ImportProgress::start($this->importId, $total);

                Log::info($this->startedLogLine($total));
            },
            AfterImport::class => function () {
                $this->forgetUploadedFile();

                if (! $this->importId) {
                    return;
                }
                ImportProgress::complete($this->importId);
                Log::info($this->completedLogLine());
            },
            ImportFailed::class => function (ImportFailed $event) {
                $this->forgetUploadedFile();

                if (! $this->importId) {
                    return;
                }

                ImportProgress::fail($this->importId);
                Log::error($this->skippedLogLine('Import failed: '.ImportProgress::safeErrorMessage($event->getException())));
            },
        ];
    }

    // --- The uploaded sheet ---

    public function deleteFileAfterImport(string $path): static
    {
        $this->uploadedPath = $path;

        return $this;
    }

    private function forgetUploadedFile(): void
    {
        if ($this->uploadedPath) {
            Storage::disk('local')->delete($this->uploadedPath);
        }
    }

    private function updateProgress(bool $success): void
    {
        if (! $this->importId) {
            return;
        }

        ImportProgress::advance($this->importId, $success);
    }

    /**
     * The exception text without personal data: a database error keeps the driver's message, not the SQL and its values.
     */
    private function safeMessage(\Throwable $e): string
    {
        return ImportProgress::safeErrorMessage($e);
    }

    private function skip(string $reason): void
    {
        $this->skippedCount++;
        Log::warning($this->skippedLogLine(preg_replace('/\S+@\S+/', '<email>', $reason)));
        $this->updateProgress(false);

        if ($this->importId) {
            ImportProgress::addError($this->importId, $reason);
        }
    }
}
