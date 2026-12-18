<?php

declare(strict_types=1);

namespace App\Gid\Domain\Service;

/** Stateless validation for versioned curricular content; no persistence side effects. */
final class CurricularContent
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public function normalize(string $kind, array $input): array
    {
        $fields = match ($kind) {
            'AREA' => ['title','competencies','outcomes','criteria','methodology','dua','resources'],
            'LESSON' => ['title','competencies','outcomes','activities','criteria','dua','resources'],
            'WEEK' => ['activities','results','difficulties','adjustments','feedback'],
            'ASSESSMENT' => ['competency','criterion','evidence','feedback','nextAction'],
            default => throw new \InvalidArgumentException('Tipo curricular inválido'),
        };
        if (array_diff(array_keys($input), $fields)) {
            throw new \InvalidArgumentException('Campo no reconocido');
        }
        $result = [];
        foreach ($fields as $field) {
            $value = $input[$field] ?? null;
            if (!is_string($value) || trim($value) === '' || strlen($value) > 12000 || !preg_match('//u', $value)) {
                throw new \InvalidArgumentException('Campo inválido: ' . $field);
            }
            $result[$field] = trim($value);
        }
        return $result;
    }

    public function assertWeek(string $date, \DateTimeImmutable $start, \DateTimeImmutable $end): void
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$day || $day->format('Y-m-d') !== $date || $day->format('N') !== '1' || $day > $end || $day->modify('+6 days') < $start) {
            throw new \InvalidArgumentException('Semana fuera del período o fecha inválida');
        }
    }
}
