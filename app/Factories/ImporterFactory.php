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
     * The header rows choose the importer. Both importers read every tab of a spreadsheet: the form importer goes by
     * column names and skips rows of other tabs, the UCO importer by position, so there every filled tab must fit.
     */
    public static function make(string $path, string $importId, string $originalName = ''): object
    {
        $ext = strtolower(pathinfo($originalName ?: $path, PATHINFO_EXTENSION));
        $isSpreadsheet = in_array($ext, ['xlsx', 'xls'], true);
        $sheets = collect($isSpreadsheet ? self::spreadsheetHeaderRows($path) : [self::csvHeaderRows($path)]);

        if ($sheets->contains(fn (array $rows) => self::isFormResponseHeader($rows[0]))) {
            $type = self::hasSelectedIntrapreneur($path, $ext) ? 'intrapreneur' : self::typeFromName($originalName ?: basename($path));
            Log::info("Import: detected Form Response header ({$type})");

            return new FormResponseImport($importId, $type.($isSpreadsheet ? '.xlsx' : '.csv'));
        }

        if ($sheets->isNotEmpty() && $sheets->every(fn (array $rows) => self::isUcoStudentHeader($rows[2]))) {
            Log::info('Import: detected UCO Student Profile header');

            return new UCOStudentImport($importId);
        }

        throw ValidationException::withMessages(['file' => self::REFUSAL_MESSAGE]);
    }

    // --- Header inspection (first three rows only) ---

    /**
     * Rows 1 to 3 of every tab that has content there. A file that cannot be read has none.
     *
     * @return list<array<int, array<int, mixed>>>
     */
    private static function spreadsheetHeaderRows(string $path): array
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
            $sheets = [];
            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $rows = $sheet->rangeToArray("A1:{$sheet->getHighestDataColumn()}3", null, false, false);
                if (array_filter(array_merge(...$rows), fn ($cell) => $cell !== null && $cell !== '')) {
                    $sheets[] = $rows;
                }
            }
            $spreadsheet->disconnectWorksheets();

            return $sheets;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Rows 1 to 3 read with the separator that gives the most columns: Excel writes semicolons in some languages.
     *
     * @return array<int, array<int, mixed>>
     */
    private static function csvHeaderRows(string $path): array
    {
        return collect([',', ';', "\t"])
            ->map(function (string $separator) use ($path) {
                $file = new \SplFileObject($path);

                return array_map(fn () => $file->fgetcsv($separator, '"', '') ?: [], range(1, 3));
            })
            ->sortByDesc(fn (array $rows) => max(array_map('count', $rows)))
            ->first();
    }

    private static function isFormResponseHeader(array $row): bool
    {
        $formatted = HeadingRowFormatter::format(array_map(fn ($cell) => is_scalar($cell) ? ltrim((string) $cell, "\u{FEFF}") : '', $row));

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
