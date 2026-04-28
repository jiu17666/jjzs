<?php
declare(strict_types=1);

final class Dedup
{
    /**
     * @return array{lines: list<string>, existed: int, batch_dup: int, input_nonempty: int}
     */
    public static function run(array $rawLines, array $dbContentFlip): array
    {
        $lines = [];
        foreach ($rawLines as $t) {
            $s = trim((string) $t);
            if ($s !== '') {
                $lines[] = $s;
            }
        }
        $total = count($lines);
        $existed = 0;
        $batchDup = 0;
        $out = [];
        $seen = [];
        foreach ($lines as $text) {
            if (isset($dbContentFlip[$text])) {
                $existed++;
                continue;
            }
            if (isset($seen[$text])) {
                $batchDup++;
                continue;
            }
            $seen[$text] = true;
            $out[] = $text;
        }
        return [
            'lines' => $out,
            'existed' => $existed,
            'batch_dup' => $batchDup,
            'input_nonempty' => $total,
        ];
    }
}
