<?php

namespace App\Http\Controllers\Concerns;

use App\Factories\ImporterFactory;
use App\Imports\UCOStudentImport;
use App\Support\ImportProgress;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Stores an uploaded import file, picks the importer from its content and queues it; the JSON replies are the ones the
 * import progress card (components/import-manager.js) reads.
 */
trait QueuesImports
{
    /**
     * @return array{0: string, 1: string} the import id and the detected format label
     */
    private function queueImport(UploadedFile $file): array
    {
        $importId = (string) Str::uuid();
        $path = $file->store('imports', 'local');

        try {
            $importer = ImporterFactory::make((string) $file->getRealPath(), $importId, $file->getClientOriginalName())->deleteFileAfterImport($path);
            Excel::queueImport($importer, (string) $path, 'local');
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);

            throw $e;
        }

        return [$importId, $importer instanceof UCOStudentImport ? 'UCO Student Profile' : 'Form Response'];
    }

    /**
     * The two admin import actions keep their own session key, texts and replies to a request without JSON; the
     * page's import card always asks for JSON, so those redirects only answer a request made some other way.
     *
     * @param  Closure(string $format): string  $queuedText
     * @param  Closure(string $importId, string $format): RedirectResponse  $queuedRedirect
     * @param  Closure(\Throwable $e): RedirectResponse  $failedRedirect
     */
    private function startImport(Request $request, string $sessionKey, string $logLabel, Closure $queuedText, Closure $queuedRedirect, Closure $failedRedirect): RedirectResponse|JsonResponse
    {
        try {
            $file = $request->file('file');

            if (! $file instanceof UploadedFile) {
                throw new \RuntimeException('No valid file was uploaded.');
            }

            [$importId, $format] = $this->queueImport($file);

            session([$sessionKey => $importId]);

            if ($request->wantsJson()) {
                return new JsonResponse([
                    'success' => true,
                    'importId' => $importId,
                    'format' => $format,
                    'message' => $queuedText($format),
                ]);
            }

            return $queuedRedirect($importId, $format);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $safeMessage = ImportProgress::safeErrorMessage($e);
            Log::error($logLabel.': '.$safeMessage);
            if ($request->wantsJson()) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'Import failed: '.$safeMessage,
                ], 500);
            }

            return $failedRedirect($e);
        }
    }
}
