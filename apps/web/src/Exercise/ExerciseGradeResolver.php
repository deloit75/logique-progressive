<?php

declare(strict_types=1);

namespace App\Exercise;

use InvalidArgumentException;

/**
 * Un badge scolaire correspond au niveau du défi réellement réussi.
 * Il n'est jamais attribué en recopiant aveuglément la classe actuelle.
 */
final class ExerciseGradeResolver
{
    private const GRADES = [
        'CP', 'CE1', 'CE2', 'CM1', 'CM2', '6e', '5e', '4e', '3e', '2de', '1re', 'Tle',
    ];

    public function __construct(private readonly ExerciseLibrary $library)
    {
    }

    public function forChallenge(string $slug, string $learnerGrade): string
    {
        $metadata = $this->library->find($slug);
        if ($metadata === null) {
            throw new InvalidArgumentException('Modèle de défi inconnu.');
        }

        $available = $metadata['badge_grades'] ?? null;
        if (!is_array($available)) {
            $available = preg_split('/[–—-]/u', (string) ($metadata['level'] ?? ''));
        }
        $available = is_array($available) ? array_values(array_filter(
            array_map('trim', $available),
            static fn (string $grade): bool => in_array($grade, self::GRADES, true),
        )) : [];

        if ($available === []) {
            throw new InvalidArgumentException('Aucun niveau scolaire attribué au défi.');
        }

        if (in_array($learnerGrade, $available, true)) {
            return $learnerGrade;
        }

        // Pour un élève plus avancé, badge du niveau le plus élevé proposé.
        // Pour un élève plus jeune, badge du niveau le plus faible du défi.
        $indexes = array_map(static fn (string $grade): int =>
            array_search($grade, self::GRADES, true), $available);
        $learnerIndex = array_search($learnerGrade, self::GRADES, true);
        if ($learnerIndex === false) {
            throw new InvalidArgumentException('Niveau scolaire du profil invalide.');
        }

        $candidates = [];
        foreach ($indexes as $index => $gradeIndex) {
            $candidates[] = ['distance' => abs($learnerIndex - $gradeIndex),
                'index' => $gradeIndex, 'grade' => $available[$index]];
        }
        usort($candidates, static fn (array $a, array $b): int =>
            [$a['distance'], $a['index']] <=> [$b['distance'], $b['index']]);

        return $candidates[0]['grade'];
    }
}
