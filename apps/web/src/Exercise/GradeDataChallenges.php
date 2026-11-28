<?php

declare(strict_types=1);

namespace App\Exercise;

/** Tableaux, statistiques et probabilités avec données renouvelées. */
final class GradeDataChallenges
{
    /** @return array{story:string,table:null,steps:list<array<string,mixed>>} */
    public static function build(int $mode, int $rank, int $a, int $b, int $c, int $d, int $v): array
    {
        return match ($mode) {
            0 => self::survey($rank, $a, $b, $c, $v),
            1 => self::measure($rank, $a, $b, $v),
            default => self::chance($rank, $a, $b, $c, $v),
        };
    }

    private static function survey(int $rank, int $a, int $b, int $c, int $v): array
    {
        if ($rank >= 8) {
            $first = 10 * (2 + $v % 3);
            $second = 10 * (3 + $a % 3);
            $third = 100 - $first - $second;
            $other = $second + $third;
            return GradeSteps::pack(
                "Un sondage interroge 100 personnes : $first choisissent l'option A, $second l'option B et $third l'option C. On étudie les fréquences et leurs regroupements.",
                [
                    GradeSteps::number('first', "Combien de personnes ont choisi A ?", $first,
                        "$first personnes ont choisi A."),
                    GradeSteps::number('other', 'Combien ont choisi B ou C ?', $other,
                        "$second + $third = $other personnes."),
                    GradeSteps::number('percent', 'Quelle est la fréquence de A en pourcentage ?', $first,
                        "Sur 100 personnes, $first réponses correspondent à $first %.", 2),
                    GradeSteps::choice('method', 'Comment calculer une fréquence en pourcentage ?', 'b', [
                        'a' => 'Multiplier les effectifs par 100 sans diviser',
                        'b' => 'Diviser l’effectif par le total, puis multiplier par 100',
                        'c' => 'Soustraire le total à l’effectif',
                    ], 'Fréquence en % = 100 × effectif / effectif total.'),
                ],
            );
        }

        $first = $rank <= 1 ? 2 + $a % 6 : $a + 3;
        $second = $rank <= 1 ? 3 + $b % 6 : $b + 5;
        $third = $rank <= 1 ? 2 + $c % 6 : $c + 7;
        // Trois effectifs distincts : une seule catégorie est gagnante.
        if ($first === $second) {
            ++$second;
        }
        while ($third === $first || $third === $second) {
            ++$third;
        }
        $counts = ['a' => $first, 'b' => $second, 'c' => $third];
        $total = array_sum($counts);
        $max = max($counts);
        $winner = (string) array_search($max, $counts, true);
        $choices = ['a' => 'L’option A', 'b' => 'L’option B', 'c' => 'L’option C'];
        return GradeSteps::pack(
            "Une classe a voté pour trois activités. Tableau : A → {$counts['a']} voix ; B → {$counts['b']} voix ; C → {$counts['c']} voix. Chaque élève a voté une seule fois.",
            [
                GradeSteps::number('two', 'Combien de voix pour A et B réunis ?', $counts['a'] + $counts['b'],
                    "{$counts['a']} + {$counts['b']} = ".($counts['a'] + $counts['b'])."."),
                GradeSteps::choice('highest', 'Quelle activité reçoit le plus de voix ?', $winner, $choices,
                    "On compare les trois effectifs et on retient $max."),
                GradeSteps::number('total', 'Combien d’élèves ont participé au vote ?', $total,
                    "On additionne {$counts['a']}, {$counts['b']} et {$counts['c']} : $total voix.", 2),
                GradeSteps::choice('method', 'Pour connaître le total des votes, que faut-il faire ?', 'c', [
                    'a' => 'Garder uniquement l’activité gagnante',
                    'b' => 'Choisir le plus petit effectif',
                    'c' => 'Additionner les voix des trois activités',
                ], 'Les catégories ne se chevauchent pas : on additionne leurs effectifs.'),
            ],
        );
    }

    private static function measure(int $rank, int $a, int $b, int $v): array
    {
        $center = $a + 7;
        $delta = $rank >= 10 ? 3 * (1 + $v % 2) : 1 + $v % 4;
        $small = $center - $delta;
        $large = $center + $delta;
        $range = 2 * $delta;

        if ($rank >= 10) {
            $variance = intdiv(2 * $delta * $delta, 3);
            return GradeSteps::pack(
                "Trois mesures expérimentales sont $small, $center et $large. On veut étudier leur valeur centrale et leur variance (moyenne des carrés des écarts à la moyenne).",
                [
                    GradeSteps::number('mean', 'Quelle est la moyenne des trois mesures ?', $center,
                        "($small + $center + $large) ÷ 3 = $center."),
                    GradeSteps::number('range', 'Quelle est leur étendue ?', $range,
                        "$large − $small = $range."),
                    GradeSteps::number('variance', 'Quelle est leur variance (sans unité) ?', $variance,
                        "Les écarts sont −$delta, 0 et $delta ; la moyenne de leurs carrés vaut (2 × {$delta}²) ÷ 3 = $variance.", 2),
                    GradeSteps::choice('method', 'Que mesure la variance ?', 'a', [
                        'a' => 'La dispersion des valeurs autour de leur moyenne',
                        'b' => 'Le plus grand effectif seulement',
                        'c' => 'Le nombre de catégories du tableau',
                    ], 'La variance résume la dispersion par les carrés des écarts à la moyenne.'),
                ],
            );
        }

        $story = "Trois participants ont obtenu les mesures $small, $center et $large. On peut les ranger du plus petit au plus grand, puis les comparer.";
        if ($rank <= 1) {
            return GradeSteps::pack($story, [
                GradeSteps::number('small', 'Quelle est la plus petite mesure ?', $small,
                    "$small est la plus petite."),
                GradeSteps::number('large', 'Quelle est la plus grande mesure ?', $large,
                    "$large est la plus grande."),
                GradeSteps::number('gap', 'Quelle différence entre la plus grande et la plus petite ?', $range,
                    "$large − $small = $range.", 2),
                GradeSteps::choice('method', 'Comment identifier la plus grande mesure ?', 'b', [
                    'a' => 'Choisir toujours le nombre au milieu',
                    'b' => 'Comparer les valeurs pour les ranger',
                    'c' => 'Ajouter toutes les valeurs',
                ], 'La comparaison des nombres permet de les classer.'),
            ]);
        }

        return GradeSteps::pack($story.' On calcule maintenant moyenne et médiane.', [
            GradeSteps::number('mean', 'Quelle est la moyenne des trois mesures ?', $center,
                "($small + $center + $large) ÷ 3 = $center."),
            GradeSteps::number('median', 'Quelle est la médiane des trois mesures ?', $center,
                "Après classement, la valeur centrale est $center."),
            GradeSteps::number('range', 'Quelle est leur étendue ?', $range,
                "$large − $small = $range.", 2),
            GradeSteps::choice('method', 'Quelle différence entre moyenne et médiane ?', 'c', [
                'a' => 'La moyenne est toujours le plus grand nombre',
                'b' => 'La médiane est la somme de toutes les valeurs',
                'c' => 'La moyenne utilise la somme ; la médiane est la valeur centrale ordonnée',
            ], 'Les deux indicateurs ne sont pas définis de la même façon.'),
        ]);
    }

    private static function chance(int $rank, int $a, int $b, int $c, int $v): array
    {
        if ($rank >= 8) {
            $red = 3 + $a % 4;
            $blue = 3 + $b % 4;
            $total = $red + $blue;
            $pairs = intdiv($total * ($total - 1), 2);
            $redPairs = intdiv($red * ($red - 1), 2);
            return GradeSteps::pack(
                "Un sac contient $red jetons rouges et $blue bleus. On tire deux jetons sans remise et sans tenir compte de l'ordre. Compte les paires possibles avant d'écrire une probabilité.",
                [
                    GradeSteps::number('total', 'Combien y a-t-il de jetons ?', $total,
                        "$red + $blue = $total."),
                    GradeSteps::number('pairs', 'Combien de paires différentes parmi tous les jetons ?', $pairs,
                        "$total × ".($total - 1)." ÷ 2 = $pairs."),
                    GradeSteps::number('redpairs', 'Combien de paires sont entièrement rouges ?', $redPairs,
                        "$red × ".($red - 1)." ÷ 2 = $redPairs.", 2),
                    GradeSteps::choice('probability', 'Quelle fraction représente la probabilité de deux rouges ?', 'a', [
                        'a' => "$redPairs / $pairs",
                        'b' => "$red / $total",
                        'c' => "$pairs / $redPairs",
                    ], 'Les paires rouges favorables se divisent par le nombre total de paires possibles.'),
                ],
            );
        }

        $red = 2 + $a % 5;
        $blue = 2 + $b % 4;
        if ($red === $blue) {
            ++$red;
        }
        $total = $red + $blue;
        $most = $red > $blue ? 'a' : 'b';
        $difference = abs($red - $blue);
        if ($rank <= 3) {
            return GradeSteps::pack(
                "Dans un sac opaque, il y a $red billes rouges et $blue billes bleues. Avant de tirer une bille, on compare les couleurs et les quantités.",
                [
                    GradeSteps::number('total', 'Combien de billes dans le sac ?', $total,
                        "$red + $blue = $total."),
                    GradeSteps::choice('most', 'De quelle couleur y a-t-il le plus de billes ?', $most, [
                        'a' => 'Rouge', 'b' => 'Bleue', 'c' => 'Les deux couleurs sont en nombre égal',
                    ], "On compare $red et $blue."),
                    GradeSteps::number('difference', 'Combien de billes de plus pour cette couleur ?', $difference,
                        "La différence entre $red et $blue vaut $difference.", 2),
                    GradeSteps::choice('method', 'Que peut-on affirmer avant le tirage ?', 'c', [
                        'a' => 'La couleur majoritaire sortira avec certitude',
                        'b' => 'La couleur minoritaire est impossible',
                        'c' => 'La couleur majoritaire est plus représentée, sans résultat certain',
                    ], 'Une couleur davantage présente n’est pas garantie lors d’un tirage.'),
                ],
            );
        }

        return GradeSteps::pack(
            "Un sac contient $red billes rouges et $blue bleues ; chaque bille a la même chance d’être tirée. Étudie le nombre de cas et les probabilités simples.",
            [
                GradeSteps::number('total', 'Combien d’issues élémentaires possibles ?', $total,
                    "$red + $blue = $total billes."),
                GradeSteps::number('red', 'Combien d’issues favorables à « rouge » ?', $red,
                    "$red billes sont rouges."),
                GradeSteps::number('blue', 'Combien d’issues favorables à « bleu » ?', $blue,
                    "$blue billes sont bleues.", 2),
                GradeSteps::choice('method', 'Quelle écriture donne P(rouge) ?', 'b', [
                    'a' => "$total / $red",
                    'b' => "$red / $total",
                    'c' => "$blue / $red",
                ], 'Une probabilité se calcule par cas favorables / cas équiprobables.'),
            ],
        );
    }
}
