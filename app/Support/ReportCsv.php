<?php

namespace App\Support;

class ReportCsv
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     */
    public static function stream(string $filename, array $metaLines, array $headers, array $rows)
    {
        return response()->streamDownload(function () use ($metaLines, $headers, $rows): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }
            fwrite($handle, "\xEF\xBB\xBF");
            foreach ($metaLines as $line) {
                fputcsv($handle, [self::cell($line)], ';');
            }
            fputcsv($handle, [], ';');
            fputcsv($handle, array_map([self::class, 'cell'], $headers), ';');
            foreach ($rows as $row) {
                fputcsv($handle, array_map([self::class, 'cell'], $row), ';');
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public static function cell(string|int|float|null $value): string
    {
        $text = $value === null ? '' : (string) $value;
        if ($text !== '' && preg_match('/^[=+\-@\t\r]/', $text) === 1) {
            return "'".$text;
        }

        return $text;
    }
}
