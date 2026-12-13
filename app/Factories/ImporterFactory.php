<?php

namespace App\Factories;

use App\Imports\FormResponseImport;
use App\Imports\UCOStudentImport;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

class ImporterFactory
{
    private const REFUSAL_MESSAGE = 'Unrecognized spreadsheet layout. Expected a Form Response sheet with "Email Address" and "Full Name" in row 1, or a UCO Student Profile sheet with "NIS", "Sub Prodi", and "Name" in row 3.';

    /**
     * Inspect the header rows (first three rows only) to choose the importer, or refuse unknown layouts.
     */
    public static function make(string $path, string $importId, string $originalName = ''): object
    {
        $ext = strtolower(pathinfo($originalName ?: $path, PATHINFO_EXTENSION));
        $rows = self::readFirstThreeRows($path, $ext);

        if (self::isFormResponseHeader($rows[0] ?? [])) {
            $type = self::hasSelectedIntrapreneur($path, $ext) ? 'intrapreneur' : self::typeFromName($originalName ?: basename($path));
            $formExt = in_array($ext, ['xlsx', 'xls'], true) ? 'xlsx' : 'csv';
            Log::info("Import: detected Form Response header ({$type})");

            return new FormResponseImport($importId, "{$type}.{$formExt}");
        }

        if (self::isUcoStudentHeader($rows[2] ?? [])) {
            Log::info('Import: detected UCO Student Profile header');

            return new UCOStudentImport($importId);
        }

        throw ValidationException::withMessages(['file' => self::REFUSAL_MESSAGE]);
    }

    // --- Header inspection (first three rows only) ---

    /**
     * @return array<int, array<int, mixed>>
     */
    private static function readFirstThreeRows(string $path, string $ext): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        if (in_array($ext, ['xlsx', 'xls'], true)) {
            return self::readSpreadsheetHeaderRows($path);
        }

        return self::readCsvHeaderRows($path);
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private static function readCsvHeaderRows(string $path): array
    {
        $handle = fopen($path, 'r');
        if (! $handle) {
            return [];
        }

        $rows = [];
        for ($i = 0; $i < 3; $i++) {
            $row = fgetcsv($handle, 0, ',', '"', '');
            if ($row === false) {
                break;
            }
            if ($i === 0 && isset($row[0]) && is_string($row[0])) {
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]);
            }
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private static function readSpreadsheetHeaderRows(string $path): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $reader->setReadFilter(new class implements IReadFilter
            {
                public function readCell($columnAddress, $row, $worksheetName = ''): bool
                {
                    return $row <= 3;
                }
            });

            $spreadsheet = $reader->load($path);
            $sheet = $spreadsheet->getActiveSheet();
            $highestCol = $sheet->getHighestDataColumn();

            $rows = [];
            for ($rowNum = 1; $rowNum <= 3; $rowNum++) {
                $slice = $sheet->rangeToArray("A{$rowNum}:{$highestCol}{$rowNum}", null, false, false, false);
                $rows[] = $slice[0] ?? [];
            }

            $spreadsheet->disconnectWorksheets();

            return $rows;
        } catch (\Throwable) {
            return [];
        }
    }

    private static function isFormResponseHeader(array $row): bool
    {
        if ($row === []) {
            return false;
        }

        $formatted = HeadingRowFormatter::format(array_map(fn ($cell) => is_scalar($cell) ? (string) $cell : '', $row));

        return in_array('email_address', $formatted, true) && in_array('full_name', $formatted, true);
    }

    private static function isUcoStudentHeader(array $row): bool
    {
        return self::normalizedCell($row[0] ?? null) === 'nis'
            && self::normalizedCell($row[2] ?? null) === 'sub prodi'
            && self::normalizedCell($row[3] ?? null) === 'name';
    }

    private static function normalizedCell(mixed $value): string
    {
        return is_scalar($value) ? strtolower(trim((string) $value)) : '';
    }

    // --- Form sheet type: a CSV with a selected intrapreneur row is the Intrapreneur sheet, otherwise the file name decides ---

    private static function hasSelectedIntrapreneur(string $path, string $ext): bool
    {
        if ($ext !== 'csv' || ! file_exists($path)) {
            return false;
        }

        $handle = fopen($path, 'r');
        if (! $handle) {
            return false;
        }

        $found = false;
        $headers = fgetcsv($handle, 0, ',', '"', '');
        if ($headers) {
            $normHeaders = array_map(fn ($h) => strtolower(trim(str_replace([' ', '_', '?'], '', (string) $h))), $headers);

            $selectedIdx = array_search('selected', $normHeaders);
            $categoryIdx = array_search('category', $normHeaders);

            if ($selectedIdx !== false && $categoryIdx !== false) {
                while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                    $selectedVal = strtolower(trim($row[$selectedIdx] ?? ''));
                    $categoryVal = strtolower(trim($row[$categoryIdx] ?? ''));

                    if (str_contains($categoryVal, 'intrapreneur') && in_array($selectedVal, ['true', '1', 'yes', 'selected', 'y'], true)) {
                        $found = true;
                        break;
                    }
                }
            }
        }
        fclose($handle);

        return $found;
    }

    private static function typeFromName(string $name): string
    {
        return str_contains(strtolower($name), 'intrapreneur') ? 'intrapreneur' : 'entrepreneur';
    }
}
