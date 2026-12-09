<?php

namespace App\Domain\Identity\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

class StudentSpreadsheetReader
{
    private const CLASSROOM_ALIASES = [
        'kelas',
        'kelas smp',
        'nama kelas',
        'class',
        'classroom',
    ];

    private const NAME_ALIASES = [
        'nama',
        'nama siswa',
        'nama lengkap',
        'name',
        'student name',
    ];

    /**
     * @return list<array{row: int, classroom: string, name: string}>
     *
     * @throws ValidationException
     */
    public function read(string $filePath, string $originalFilename): array
    {
        $extension = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION));

        if (! in_array($extension, ['csv', 'xlsx'], true)) {
            throw ValidationException::withMessages([
                'file' => ['Format file harus CSV (.csv) atau Excel (.xlsx).'],
            ]);
        }

        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw ValidationException::withMessages([
                'file' => ['File import tidak dapat dibaca.'],
            ]);
        }

        $reader = $extension === 'xlsx'
            ? new XlsxReader
            : $this->makeCsvReader($filePath);

        $rows = [];
        $classroomIndex = null;
        $nameIndex = null;
        $headerParsed = false;

        $reader->open($filePath);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $rowNumber => $row) {
                    $cells = $this->extractCells($row);

                    if (! $headerParsed) {
                        if ($this->isBlankRow($cells)) {
                            continue;
                        }

                        [$classroomIndex, $nameIndex] = $this->resolveHeaderIndices($cells);
                        $headerParsed = true;

                        continue;
                    }

                    if ($this->isBlankRow($cells)) {
                        continue;
                    }

                    $classroom = trim((string) ($cells[$classroomIndex] ?? ''));
                    $name = trim((string) ($cells[$nameIndex] ?? ''));

                    $this->validateRow($rowNumber, $classroom, $name);

                    $rows[] = [
                        'row' => $rowNumber,
                        'classroom' => $classroom,
                        'name' => $name,
                    ];
                }

                break;
            }
        } finally {
            $reader->close();
        }

        if (! $headerParsed) {
            throw ValidationException::withMessages([
                'file' => ['File kosong atau tidak memiliki baris header (kelas, nama).'],
            ]);
        }

        if ($rows === []) {
            throw ValidationException::withMessages([
                'file' => ['Tidak ada data siswa yang ditemukan di dalam file.'],
            ]);
        }

        return $rows;
    }

    private function makeCsvReader(string $filePath): CsvReader
    {
        $options = new CsvOptions;
        $options->FIELD_DELIMITER = $this->detectCsvDelimiter($filePath);

        return new CsvReader($options);
    }

    private function detectCsvDelimiter(string $filePath): string
    {
        $handle = fopen($filePath, 'rb');

        if ($handle === false) {
            return ',';
        }

        try {
            $firstLine = '';

            while (($line = fgets($handle)) !== false) {
                $cleaned = $this->stripBom(trim($line));

                if ($cleaned !== '') {
                    $firstLine = $cleaned;
                    break;
                }
            }
        } finally {
            fclose($handle);
        }

        if ($firstLine === '') {
            return ',';
        }

        $candidates = [',', ';', "\t"];
        $bestDelimiter = ',';
        $bestCount = 0;

        foreach ($candidates as $delimiter) {
            $count = substr_count($firstLine, $delimiter);

            if ($count > $bestCount) {
                $bestCount = $count;
                $bestDelimiter = $delimiter;
            }
        }

        return $bestDelimiter;
    }

    /**
     * @return list<string>
     */
    private function extractCells(Row $row): array
    {
        return array_map(function (mixed $value): string {
            if ($value instanceof \DateTimeInterface) {
                return $value->format('Y-m-d H:i:s');
            }

            if ($value === null || is_bool($value) || is_array($value) || is_object($value) && ! $value instanceof \Stringable) {
                return '';
            }

            return $this->stripBom(trim((string) $value));
        }, $row->toArray());
    }

    /**
     * @param  list<string>  $cells
     */
    private function isBlankRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $headers
     * @return array{0: int, 1: int}
     */
    private function resolveHeaderIndices(array $headers): array
    {
        $classroomIndex = null;
        $nameIndex = null;

        foreach ($headers as $index => $header) {
            $normalized = Str::of($header)
                ->lower()
                ->replace(['_', '-'], ' ')
                ->squish()
                ->toString();

            if ($classroomIndex === null && in_array($normalized, self::CLASSROOM_ALIASES, true)) {
                $classroomIndex = $index;
            }

            if ($nameIndex === null && in_array($normalized, self::NAME_ALIASES, true)) {
                $nameIndex = $index;
            }
        }

        if ($classroomIndex === null || $nameIndex === null) {
            throw ValidationException::withMessages([
                'file' => ["Header file wajib memiliki kolom 'kelas' dan 'nama'."],
            ]);
        }

        return [$classroomIndex, $nameIndex];
    }

    private function validateRow(int $rowNumber, string $classroom, string $name): void
    {
        if ($classroom === '') {
            throw ValidationException::withMessages([
                'file' => ["Baris {$rowNumber}: kolom 'kelas' tidak boleh kosong."],
            ]);
        }

        if ($name === '') {
            throw ValidationException::withMessages([
                'file' => ["Baris {$rowNumber}: kolom 'nama' tidak boleh kosong."],
            ]);
        }

        if (mb_strlen($classroom) > 255) {
            throw ValidationException::withMessages([
                'file' => ["Baris {$rowNumber}: nama kelas maksimal 255 karakter."],
            ]);
        }

        if (mb_strlen($name) > 255) {
            throw ValidationException::withMessages([
                'file' => ["Baris {$rowNumber}: nama siswa maksimal 255 karakter."],
            ]);
        }
    }

    private function stripBom(string $value): string
    {
        return str_starts_with($value, "\xEF\xBB\xBF")
            ? substr($value, 3)
            : $value;
    }
}
