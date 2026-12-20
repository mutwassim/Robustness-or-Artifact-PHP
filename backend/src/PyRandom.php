<?php
declare(strict_types=1);

namespace App;

/**
 * Port of CPython's random.Random (MT19937) for the methods the attack
 * operators use: randrange, choice and sample.
 *
 * The research results were produced with random.Random(seed); reproducing
 * its exact stream means /attack returns the same mutated URL for a seed as
 * ml/attacks.py does (checked by tests/ParityTest.php).
 */
final class PyRandom
{
    private const N = 624;
    private const M = 397;

    /** @var int[] */
    private array $mt = [];
    private int $index = self::N + 1;

    public function __construct(int $seed)
    {
        // random.seed(int): the key is abs(seed) split into 32-bit words, low word first.
        $n = abs($seed);
        $key = [];
        do {
            $key[] = $n & 0xFFFFFFFF;
            $n >>= 32;
        } while ($n > 0);
        $this->initByArray($key);
    }

    private function initGenrand(int $s): void
    {
        $this->mt[0] = $s & 0xFFFFFFFF;
        for ($i = 1; $i < self::N; $i++) {
            $prev = $this->mt[$i - 1] ^ ($this->mt[$i - 1] >> 30);
            $this->mt[$i] = (self::mul32(1812433253, $prev) + $i) & 0xFFFFFFFF;
        }
        $this->index = self::N;
    }

    /** @param int[] $key */
    private function initByArray(array $key): void
    {
        $this->initGenrand(19650218);
        $i = 1;
        $j = 0;
        $len = count($key);
        for ($k = max(self::N, $len); $k > 0; $k--) {
            $prev = $this->mt[$i - 1] ^ ($this->mt[$i - 1] >> 30);
            $this->mt[$i] = (($this->mt[$i] ^ self::mul32($prev, 1664525)) + $key[$j] + $j) & 0xFFFFFFFF;
            $i++;
            $j++;
            if ($i >= self::N) {
                $this->mt[0] = $this->mt[self::N - 1];
                $i = 1;
            }
            if ($j >= $len) {
                $j = 0;
            }
        }
        for ($k = self::N - 1; $k > 0; $k--) {
            $prev = $this->mt[$i - 1] ^ ($this->mt[$i - 1] >> 30);
            $this->mt[$i] = (($this->mt[$i] ^ self::mul32($prev, 1566083941)) - $i) & 0xFFFFFFFF;
            $i++;
            if ($i >= self::N) {
                $this->mt[0] = $this->mt[self::N - 1];
                $i = 1;
            }
        }
        $this->mt[0] = 0x80000000;
    }

    /** (a * b) mod 2^32 without overflowing PHP's signed 64-bit ints. */
    private static function mul32(int $a, int $b): int
    {
        $lo = ($a & 0xFFFF) * $b;
        $hi = (($a >> 16) * $b) & 0xFFFF;

        return ($lo + ($hi << 16)) & 0xFFFFFFFF;
    }

    private function genrandUint32(): int
    {
        if ($this->index >= self::N) {
            for ($kk = 0; $kk < self::N; $kk++) {
                $y = ($this->mt[$kk] & 0x80000000) | ($this->mt[($kk + 1) % self::N] & 0x7FFFFFFF);
                $this->mt[$kk] = $this->mt[($kk + self::M) % self::N] ^ ($y >> 1) ^ (($y & 1) ? 0x9908B0DF : 0);
            }
            $this->index = 0;
        }
        $y = $this->mt[$this->index++];
        $y ^= ($y >> 11);
        $y ^= ($y << 7) & 0x9D2C5680;
        $y ^= ($y << 15) & 0xEFC60000;
        $y ^= ($y >> 18);

        return $y & 0xFFFFFFFF;
    }

    /** random.getrandbits(k) for 1 <= k <= 32. */
    private function getrandbits(int $k): int
    {
        return $this->genrandUint32() >> (32 - $k);
    }

    /** random._randbelow_with_getrandbits(n). */
    private function randbelow(int $n): int
    {
        if ($n <= 0) {
            throw new \ValueError('empty range');
        }
        $k = self::bitLength($n);
        $r = $this->getrandbits($k);
        while ($r >= $n) {
            $r = $this->getrandbits($k);
        }

        return $r;
    }

    /** int.bit_length() for a positive int. */
    private static function bitLength(int $n): int
    {
        $bits = 0;
        while ($n > 0) {
            $bits++;
            $n >>= 1;
        }

        return $bits;
    }

    /** random.randrange(n). */
    public function randrange(int $n): int
    {
        return $this->randbelow($n);
    }

    /** random.choice(seq). */
    public function choice(array $seq): mixed
    {
        $seq = array_values($seq);
        if ($seq === []) {
            throw new \ValueError('Cannot choose from an empty sequence');
        }

        return $seq[$this->randbelow(count($seq))];
    }

    /** random.sample(population, k), both of CPython's selection strategies. */
    public function sample(array $population, int $k): array
    {
        $population = array_values($population);
        $n = count($population);
        if ($k < 0 || $k > $n) {
            throw new \ValueError('Sample larger than population or is negative');
        }
        $result = array_fill(0, $k, null);
        $setsize = 21;
        if ($k > 5) {
            $setsize += 4 ** (int) ceil(log($k * 3) / log(4));
        }
        if ($n <= $setsize) {
            $pool = $population;
            for ($i = 0; $i < $k; $i++) {
                $j = $this->randbelow($n - $i);
                $result[$i] = $pool[$j];
                $pool[$j] = $pool[$n - $i - 1];
            }
        } else {
            $selected = [];
            for ($i = 0; $i < $k; $i++) {
                $j = $this->randbelow($n);
                while (isset($selected[$j])) {
                    $j = $this->randbelow($n);
                }
                $selected[$j] = true;
                $result[$i] = $population[$j];
            }
        }

        return $result;
    }
}
