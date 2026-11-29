<?php

declare(strict_types=1);

namespace App\Exercise;

use InvalidArgumentException;

/** Schéma uniforme compatible avec le correcteur à cinq étoiles et trois paliers. */
final class GradeSteps
{
    /** @return array<string,mixed> */
    public static function number(string $id, string $question, int $value, string $why, int $weight = 1): array
    {
        if ($value < 0 || $value > 999999999) {
            throw new InvalidArgumentException('Résultat numérique hors du domaine du correcteur.');
        }

        return ['id' => $id, 'question' => $question, 'type' => 'number',
            'expected' => $value, 'weight' => $weight, 'explanation' => $why, 'choices' => []];
    }

    /** @return array<string,mixed> */
    public static function text(string $id, string $question, string $value, string $why, int $weight = 1): array
    {
        return ['id' => $id, 'question' => $question, 'type' => 'text',
            'expected' => $value, 'weight' => $weight, 'explanation' => $why, 'choices' => []];
    }

    /** @param array<string,string> $choices
     * @return array<string,mixed>
     */
    public static function choice(string $id, string $question, string $answer, array $choices,
        string $why, int $weight = 1): array
    {
        if (!isset($choices[$answer])) {
            throw new InvalidArgumentException('Réponse absente des possibilités.');
        }

        return ['id' => $id, 'question' => $question, 'type' => 'choice',
            'expected' => $answer, 'weight' => $weight, 'explanation' => $why, 'choices' => $choices];
    }

    /** @param list<array<string,mixed>> $steps
     * @return array{story:string,table:null,steps:list<array<string,mixed>>}
     */
    public static function pack(string $story, array $steps): array
    {
        if (count($steps) !== 4
            || count(array_unique(array_column($steps, 'id'))) !== 4
            || array_sum(array_column($steps, 'weight')) !== 5
            || !in_array(2, array_column($steps, 'weight'), true)
            || trim($story) === '') {
            throw new InvalidArgumentException('Les quatre étapes du défi doivent totaliser cinq étoiles.');
        }

        return ['story' => $story, 'table' => null, 'steps' => $steps];
    }
}
