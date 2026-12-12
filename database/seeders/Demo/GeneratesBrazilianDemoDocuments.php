<?php

namespace Database\Seeders\Demo;

trait GeneratesBrazilianDemoDocuments
{
    protected function demoCnpj(int $index): string
    {
        $base = str_pad((string) (10000000 + $index), 8, '0', STR_PAD_LEFT).'0001';

        return $this->appendCnpjCheckDigits($base);
    }

    protected function demoCpf(int $index): string
    {
        $base = str_pad((string) (100000000 + $index), 9, '0', STR_PAD_LEFT);

        return $this->appendCpfCheckDigits($base);
    }

    private function appendCnpjCheckDigits(string $base): string
    {
        $weights1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $weights2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $digits = array_map('intval', str_split($base));

        $sum = 0;
        foreach ($weights1 as $i => $weight) {
            $sum += $digits[$i] * $weight;
        }
        $remainder = $sum % 11;
        $digits[] = $remainder < 2 ? 0 : 11 - $remainder;

        $sum = 0;
        foreach ($weights2 as $i => $weight) {
            $sum += $digits[$i] * $weight;
        }
        $remainder = $sum % 11;
        $digits[] = $remainder < 2 ? 0 : 11 - $remainder;

        return implode('', $digits);
    }

    private function appendCpfCheckDigits(string $base): string
    {
        $digits = array_map('intval', str_split($base));

        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($i = 0; $i < $t; $i++) {
                $sum += $digits[$i] * (($t + 1) - $i);
            }
            $remainder = ($sum * 10) % 11;
            $digits[] = $remainder === 10 ? 0 : $remainder;
        }

        return implode('', $digits);
    }
}
