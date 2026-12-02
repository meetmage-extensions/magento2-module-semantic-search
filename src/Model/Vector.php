<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model;

/**
 * Compact storage and simple maths for embedding vectors.
 */
class Vector
{
    /**
     * Pack floats as little-endian float32 (4 bytes each).
     *
     * @param float[] $vector
     * @return string
     */
    public function pack(array $vector): string
    {
        return pack('g*', ...array_map('floatval', $vector));
    }

    /**
     * Unpack float32 values.
     *
     * @param string $binary
     * @return float[]
     */
    public function unpack(string $binary): array
    {
        if ($binary === '' || strlen($binary) % 4 !== 0) {
            return [];
        }
        // Reads back float32 data this class packed itself; no untrusted input
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $values = unpack('g*', $binary);
        return $values === false ? [] : array_values(array_map(fn ($v) => round((float) $v, 6), $values));
    }

    /**
     * Cosine similarity (-1 to 1); 0 for empty or mismatched vectors.
     *
     * @param float[] $a
     * @param float[] $b
     * @return float
     */
    public function cosine(array $a, array $b): float
    {
        $n = count($a);
        if ($n === 0 || $n !== count($b)) {
            return 0.0;
        }
        $dot = $na = $nb = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $dot += $a[$i] * $b[$i];
            $na += $a[$i] * $a[$i];
            $nb += $b[$i] * $b[$i];
        }
        return $na > 0 && $nb > 0 ? $dot / (sqrt($na) * sqrt($nb)) : 0.0;
    }
}
